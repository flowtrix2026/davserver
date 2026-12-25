<?php
declare(strict_types=1);

namespace FlowDAV;

use FlowDAV\Dav\CalendarBackend;
use PDO;
use Sabre\CalDAV\Xml\Property\SupportedCalendarComponentSet;
use Sabre\DAV\PropPatch;
use Sabre\DAV\Sharing\Plugin as Sharing;
use Sabre\DAV\Xml\Element\Sharee;

/**
 * Alle Verwaltungsaktionen. $actor = null ist die Systemverwaltung (nur Kommandozeile);
 * sonst muss der Akteur im selben Mandanten existieren und berechtigt sein.
 */
final class Admin
{
    private const ADMINS = ['superadmin', 'domainadmin'];

    private readonly Rights $rights;
    private readonly CalendarBackend $calendars;
    private readonly \Sabre\CardDAV\Backend\PDO $books;

    public function __construct(private readonly PDO $pdo)
    {
        $this->rights = new Rights($pdo);
        $this->calendars = new CalendarBackend($pdo);
        $this->calendars->allowSharing = true;
        $this->books = new \Sabre\CardDAV\Backend\PDO($pdo);
    }

    public function createUser(?string $actor, string $name, string $password, string $role, string $display, string $email): void
    {
        $this->requireAdmin($actor, $role);
        if (!preg_match('/^[a-z0-9][a-z0-9._-]{1,63}$/', $name)) {
            throw new \InvalidArgumentException('Ungueltiger Benutzername');
        }
        if (!in_array($role, ['superadmin', 'domainadmin', 'user', 'guest'], true) || strlen($password) < 12) {
            throw new \InvalidArgumentException('Ungueltige Rolle oder Passwort kuerzer als 12 Zeichen');
        }
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('INSERT INTO fd_users (username, password_hash, role, active) VALUES (?, ?, ?, 1)')
                ->execute([$name, password_hash($password, PASSWORD_DEFAULT), $role]);
            $this->pdo->prepare('INSERT INTO principals (uri, email, displayname) VALUES (?, ?, ?)')
                ->execute(["principals/$name", $email, $display]);
            if ($role !== 'guest') {
                $this->calendars->createCalendar("principals/$name", 'default', ['{DAV:}displayname' => 'Kalender']);
                $this->books->createAddressBook("principals/$name", 'default', ['{DAV:}displayname' => 'Kontakte']);
            }
            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
        $this->syncCalendarShares();
        Audit::log($this->pdo, $actor ?? 'system', 'user_created', "$name ($role)");
    }

    /**
     * Konto endgueltig loeschen: eigene Kalender, Kontakte und alles Persoenliche, ohne Papierkorb.
     * Eintraege in gemeinsamen Ordnern gehoeren der Firma und bleiben; das Protokoll wird anonymisiert.
     */
    public function deleteUser(?string $actor, string $name): void
    {
        $target = $this->rights->user($name);
        if (!$target || $name === $actor) {
            throw new \InvalidArgumentException('Dieses Konto kann nicht gelöscht werden');
        }
        $this->requireAdmin($actor, $target['role']);
        $principal = "principals/$name";
        $run = fn (string $sql, array $args) => $this->pdo->prepare($sql)->execute($args);
        foreach ($this->calendars->getCalendarsForUser($principal) as $calendar) {
            $owned = $this->pdo->prepare('SELECT 1 FROM calendarinstances WHERE id = ? AND access = 1');
            $owned->execute([$calendar['id'][1]]);
            if ($owned->fetchColumn()) {
                $run('DELETE FROM fd_invite WHERE resid = ?', [$calendar['id'][0]]);
            }
            $owned->closeCursor();
            $this->calendars->deleteCalendar($calendar['id']);
        }
        foreach ($this->books->getAddressBooksForUser($principal) as $book) {
            $this->books->deleteAddressBook($book['id']);
        }
        foreach (['calendarsubscriptions', 'schedulingobjects'] as $table) {
            $run("DELETE FROM $table WHERE principaluri = ?", [$principal]);
        }
        foreach (['calendars/', 'addressbooks/', 'principals/'] as $root) {
            $prefix = "$root$name/";
            $run('DELETE FROM propertystorage WHERE path = ? OR SUBSTR(path, 1, ' . strlen($prefix) . ') = ?', [$root . $name, $prefix]);
        }
        $ids = $this->pdo->prepare('SELECT id FROM principals WHERE uri = ? OR SUBSTR(uri, 1, ' . (strlen($principal) + 1) . ') = ?');
        $ids->execute([$principal, "$principal/"]);
        foreach ($ids->fetchAll(PDO::FETCH_COLUMN) as $id) {
            $run('DELETE FROM groupmembers WHERE principal_id = ? OR member_id = ?', [$id, $id]);
            $run('DELETE FROM principals WHERE id = ?', [$id]);
        }
        $links = $this->pdo->prepare('SELECT id FROM fd_booking WHERE username = ?');
        $links->execute([$name]);
        foreach ($links->fetchAll(PDO::FETCH_COLUMN) as $id) {
            $run('DELETE FROM fd_setting WHERE name IN (?, ?)', ['themen:' . (int) $id, 'link:' . (int) $id]);
        }
        $key = substr(hash('sha256', $name), 0, 24);
        $run('DELETE FROM fd_setting WHERE name IN (?, ?)', ["imp:$key", "dse:$key"]);
        foreach (['fd_users', 'fd_totp', 'fd_apppw', 'fd_login_fail', 'fd_reset', 'fd_booking', 'fd_pref', 'fd_sub', 'fd_mailbox'] as $table) {
            $run("DELETE FROM $table WHERE username = ?", [$name]);
        }
        $run('DELETE FROM fd_acl WHERE grantee = ?', [$name]);
        $run('DELETE FROM fd_trash WHERE owner = ?', [$principal]);
        $gone = '(gelöscht)';
        $run('UPDATE fd_trash SET actor = ? WHERE actor = ?', [$gone, $name]);
        $run('UPDATE fd_audit SET actor = ? WHERE actor = ?', [$gone, $name]);
        $run('UPDATE fd_audit SET target = ? WHERE target = ? OR SUBSTR(target, 1, ' . (strlen($name) + 2) . ') = ?', [$gone, $name, "$name ("]);
        // Freigaben stehen als "art:nr name=stufe" im Protokoll.
        $run("UPDATE fd_audit SET target = REPLACE(target, ?, ?) WHERE action IN ('share', 'share_personal')", [" $name=", " $gone="]);
        Rights::prune($this->pdo);
        Audit::log($this->pdo, $actor ?? 'system', 'user_deleted', $gone);
    }

    /** @return list<array> Benutzer dieses Mandanten, nur fuer Administratoren. */
    public function listUsers(?string $actor): array
    {
        $this->requireAdmin($actor);

        return $this->pdo->query("SELECT u.username, u.role, u.active, p.displayname, p.email FROM fd_users u JOIN principals p ON p.uri = " . $this->concat("'principals/'", 'u.username') . ' ORDER BY u.username')->fetchAll();
    }

    private function concat(string $a, string $b): string
    {
        return $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? "CONCAT($a, $b)" : "$a || $b";
    }

    /** Passwort setzen: fuer sich selbst mit altem Passwort (in der Oberflaeche geprueft) oder durch Administratoren. */
    public function setPassword(?string $actor, string $name, string $password, bool $revokeApps = false): void
    {
        $target = $this->rights->user($name) ?? throw new \InvalidArgumentException('Unbekannter Benutzer');
        if ($actor !== $name) {
            $this->requireAdmin($actor, $target['role']);
        }
        if (strlen($password) < 12 || strlen($password) > 72) {
            throw new \InvalidArgumentException('Das Passwort muss 12 bis 72 Zeichen lang sein');
        }
        $this->pdo->prepare('UPDATE fd_users SET password_hash = ? WHERE username = ?')->execute([password_hash($password, PASSWORD_DEFAULT), $name]);
        $this->pdo->prepare('DELETE FROM fd_login_fail WHERE username IN (?, ?)')->execute([$name, "2fa:$name"]);
        // Offene "Passwort vergessen"-Links verfallen mit jeder Passwortaenderung.
        $this->pdo->prepare("UPDATE fd_reset SET used = 1 WHERE username = ?")->execute([$name]);
        if ($actor !== $name) {
            // Zuruecksetzen durch Administratoren entfernt auch 2FA und App-Passwoerter.
            $this->pdo->prepare('DELETE FROM fd_totp WHERE username = ?')->execute([$name]);
        }
        if ($actor !== $name || $revokeApps) {
            $this->pdo->prepare('DELETE FROM fd_apppw WHERE username = ?')->execute([$name]);
        }
        Audit::log($this->pdo, $actor ?? 'system', 'password_set', $name);
    }

    /** @return list<array> Neueste Eintraege zuerst, nur fuer Administratoren. */
    public function auditEntries(string $actor, int $offset, int $limit): array
    {
        $this->requireAdmin($actor);
        $q = $this->pdo->prepare('SELECT ts, actor, action, target FROM fd_audit ORDER BY id DESC LIMIT ? OFFSET ?');
        $q->bindValue(1, $limit, PDO::PARAM_INT);
        $q->bindValue(2, $offset, PDO::PARAM_INT);
        $q->execute();

        return $q->fetchAll();
    }

    public function lastBackup(): ?int
    {
        $ts = $this->pdo->query("SELECT MAX(ts) FROM fd_audit WHERE action = 'backup_created'")->fetchColumn();

        return $ts === null || $ts === false ? null : (int) $ts;
    }

    public function setActive(?string $actor, string $name, bool $active): void
    {
        $target = $this->rights->user($name) ?? throw new \InvalidArgumentException('Unbekannter Benutzer');
        $this->requireAdmin($actor, $target['role']);
        if (!$active && $actor === $name) {
            throw new \InvalidArgumentException('Das eigene Konto kann nicht deaktiviert werden');
        }
        $this->pdo->prepare('UPDATE fd_users SET active = ? WHERE username = ?')->execute([(int) $active, $name]);
        $this->syncCalendarShares();
        Audit::log($this->pdo, $actor ?? 'system', $active ? 'user_enabled' : 'user_disabled', $name);
    }

    public function createSharedCalendar(?string $actor, string $uri, string $display, string $component = 'VEVENT'): int
    {
        $this->requireAdmin($actor);
        $id = $this->calendars->createCalendar(Schema::DOMAIN_PRINCIPAL, $uri, [
            '{DAV:}displayname' => $display,
            '{urn:ietf:params:xml:ns:caldav}supported-calendar-component-set' => new SupportedCalendarComponentSet([$component]),
        ]);
        Audit::log($this->pdo, $actor ?? 'system', 'calendar_created', $uri);

        return (int) $id[0];
    }

    public function createSharedAddressBook(?string $actor, string $uri, string $display): int
    {
        $this->requireAdmin($actor);
        $id = $this->books->createAddressBook(Schema::DOMAIN_PRINCIPAL, $uri, ['{DAV:}displayname' => $display]);
        Audit::log($this->pdo, $actor ?? 'system', 'addressbook_created', $uri);

        return (int) $id;
    }

    /** Stufe "none" entzieht die Freigabe. $grantee "*" = alle Mitglieder. */
    public function share(?string $actor, string $type, int $resid, string $grantee, string $level): void
    {
        if (!in_array($type, ['calendar', 'addressbook'], true) || !isset(Rights::LEVELS[$level])) {
            throw new \InvalidArgumentException('Ungueltige Freigabe');
        }
        if (!$this->domainOwns($type, $resid)) {
            throw new \InvalidArgumentException('Keine gemeinsame Ressource dieses Mandanten');
        }
        if ($grantee !== '*' && !$this->rights->user($grantee)) {
            throw new \InvalidArgumentException('Unbekannter Empfaenger');
        }
        if ($actor !== null && $this->rights->level($type, $resid, $actor) !== 'manage') {
            $this->requireAdmin($actor);
        }
        $this->pdo->prepare('DELETE FROM fd_acl WHERE restype = ? AND resid = ? AND grantee = ?')->execute([$type, $resid, $grantee]);
        if ($level !== 'none') {
            $this->pdo->prepare('INSERT INTO fd_acl (restype, resid, grantee, level) VALUES (?, ?, ?, ?)')->execute([$type, $resid, $grantee, $level]);
        }
        if ($type === 'calendar') {
            $this->syncCalendarShares();
        }
        Audit::log($this->pdo, $actor ?? 'system', 'share', "$type:$resid $grantee=$level");
    }

    /**
     * Gemeinsame Ordner, die der Akteur sieht: Administratoren alle, andere nur freigegebene.
     * @return list<array{type: string, id: int, kind: string, name: string, level: string, manage: bool}>
     */
    public function folders(string $actor): array
    {
        $user = $this->rights->user($actor);
        $admin = $user && (int) $user['active'] && in_array($user['role'], self::ADMINS, true);
        $all = [];
        foreach ($this->calendars->getCalendarsForUser(Schema::DOMAIN_PRINCIPAL) as $c) {
            $components = $c['{urn:ietf:params:xml:ns:caldav}supported-calendar-component-set']->getValue();
            $all[] = ['type' => 'calendar', 'id' => (int) $c['id'][0], 'name' => (string) ($c['{DAV:}displayname'] ?? $c['uri']),
                'kind' => $components === ['VTODO'] ? 'Aufgabenliste' : 'Kalender'];
        }
        foreach ($this->books->getAddressBooksForUser(Schema::DOMAIN_PRINCIPAL) as $b) {
            $all[] = ['type' => 'addressbook', 'id' => (int) $b['id'], 'name' => (string) ($b['{DAV:}displayname'] ?? $b['uri']), 'kind' => 'Adressbuch'];
        }
        $out = [];
        foreach ($all as $f) {
            $f['level'] = $this->rights->level($f['type'], $f['id'], $actor);
            $f['manage'] = $admin || $f['level'] === 'manage';
            if ($admin || $f['level'] !== 'none') {
                $out[] = $f;
            }
        }
        usort($out, static fn ($a, $b) => strcoll(mb_strtolower($a['name']), mb_strtolower($b['name'])));

        return $out;
    }

    /** "Wer hat Zugriff?" - nur fuer Verwalter des Ordners. */
    public function access(string $actor, string $type, int $resid): array
    {
        $this->requireManage($actor, $type, $resid);
        $q = $this->pdo->prepare('SELECT grantee, level FROM fd_acl WHERE restype = ? AND resid = ?');
        $q->execute([$type, $resid]);
        $direct = $q->fetchAll(PDO::FETCH_KEY_PAIR);
        $users = [];
        foreach ($this->pdo->query('SELECT username, role, active FROM fd_users ORDER BY username')->fetchAll() as $u) {
            $users[] = $u + ['direct' => $direct[$u['username']] ?? 'none', 'effective' => $this->rights->level($type, $resid, $u['username'])];
        }

        return ['everyone' => $direct['*'] ?? 'none', 'users' => $users];
    }

    public function renameFolder(?string $actor, string $type, int $resid, string $name): void
    {
        $this->requireAdmin($actor);
        $this->requireDomainResource($type, $resid);
        $name = $this->folderName($name);
        if ($type === 'addressbook') {
            $patch = new PropPatch(['{DAV:}displayname' => $name]);
            $this->books->updateAddressBook($resid, $patch);
            $patch->commit();
        } else {
            // Jede Freigabe hat ihren eigenen Anzeigenamen.
            $principals = [Schema::DOMAIN_PRINCIPAL, ...array_map(static fn ($u) => "principals/$u", $this->pdo->query('SELECT username FROM fd_users')->fetchAll(PDO::FETCH_COLUMN))];
            foreach ($principals as $principal) {
                foreach ($this->calendars->getCalendarsForUser($principal) as $c) {
                    if ((int) $c['id'][0] === $resid) {
                        $patch = new PropPatch(['{DAV:}displayname' => $name]);
                        $this->calendars->updateCalendar($c['id'], $patch);
                        $patch->commit();
                    }
                }
            }
        }
        Audit::log($this->pdo, $actor ?? 'system', 'folder_renamed', "$type:$resid");
    }

    /** Loescht den Ordner samt Inhalt. */
    public function deleteFolder(?string $actor, string $type, int $resid): void
    {
        $this->requireAdmin($actor);
        $this->requireDomainResource($type, $resid);
        $this->pdo->prepare('DELETE FROM fd_acl WHERE restype = ? AND resid = ?')->execute([$type, $resid]);
        if ($type === 'calendar') {
            $this->pdo->prepare('DELETE FROM fd_feeds WHERE resid = ?')->execute([$resid]);
        }
        (new Trash($this->pdo))->keepCollection($type, $resid, $actor ?? 'system');
        if ($type === 'addressbook') {
            $this->books->deleteAddressBook($resid);
        } else {
            $this->syncCalendarShares();
            foreach ($this->calendars->getCalendarsForUser(Schema::DOMAIN_PRINCIPAL) as $c) {
                if ((int) $c['id'][0] === $resid) {
                    $this->calendars->deleteCalendar($c['id']);
                }
            }
        }
        Audit::log($this->pdo, $actor ?? 'system', 'folder_deleted', "$type:$resid");
    }

    /** Oeffentlicher Nur-Lese-Link fuer einen gemeinsamen Kalender; liefert das neue Token genau einmal. */
    public function setFeed(string $actor, int $resid, bool $on): ?string
    {
        $this->requireAdmin($actor);
        $this->requireDomainResource('calendar', $resid);
        $this->pdo->prepare('DELETE FROM fd_feeds WHERE resid = ?')->execute([$resid]);
        $token = null;
        if ($on) {
            $token = bin2hex(random_bytes(32));
            $this->pdo->prepare('INSERT INTO fd_feeds (token_hash, resid, created) VALUES (?, ?, ?)')->execute([hash('sha256', $token), $resid, time()]);
        }
        Audit::log($this->pdo, $actor, $on ? 'feed_created' : 'feed_removed', "calendar:$resid");

        return $token;
    }

    /**
     * Eigene Kalender und Adressbuecher teilen. Nur der Eigentuemer, nur an einzelne Kollegen,
     * nur lesen oder schreiben. Administratoren haben hier bewusst kein Zugriffsrecht.
     */
    public function sharePersonal(string $owner, string $type, int $resid, string $grantee, string $level): void
    {
        $this->requireOwn($owner, $type, $resid);
        $user = $this->rights->user($grantee);
        if (!$user || $grantee === $owner || !in_array($level, ['none', 'read', 'write'], true)) {
            throw new \InvalidArgumentException('Ungueltige Freigabe');
        }
        $this->pdo->prepare('DELETE FROM fd_acl WHERE restype = ? AND resid = ? AND grantee = ?')->execute([$type, $resid, $grantee]);
        if ($level !== 'none') {
            $this->pdo->prepare('INSERT INTO fd_acl (restype, resid, grantee, level) VALUES (?, ?, ?, ?)')->execute([$type, $resid, $grantee, $level]);
        }
        if ($type === 'calendar') {
            // Auch wenn die letzte Freigabe entfaellt, muss die Instanz beim Kollegen verschwinden.
            foreach ($this->calendars->getCalendarsForUser("principals/$owner") as $c) {
                if ((int) $c['id'][0] === $resid) {
                    $email = $this->pdo->prepare('SELECT email FROM principals WHERE uri = ?');
                    $email->execute(["principals/$grantee"]);
                    $effective = $this->rights->level('calendar', $resid, $grantee);
                    $this->calendars->updateInvites($c['id'], [new Sharee([
                        'href' => 'mailto:' . $email->fetchColumn(), 'principal' => "principals/$grantee",
                        'access' => match ($effective) {
                            'none' => Sharing::ACCESS_NOACCESS,
                            'read' => Sharing::ACCESS_READ,
                            default => Sharing::ACCESS_READWRITE,
                        },
                        'inviteStatus' => Sharing::INVITE_ACCEPTED, 'properties' => ['{DAV:}displayname' => $grantee],
                    ])]);
                }
            }
        }
        if ($type === 'calendar' && $level !== 'none') {
            // Beim Kollegen mit Namen des Eigentuemers anzeigen, sonst sind gleichnamige Kalender nicht zu unterscheiden.
            $q = $this->pdo->prepare('SELECT displayname FROM calendarinstances WHERE calendarid = ? AND access = 1');
            $q->execute([$resid]);
            $this->pdo->prepare('UPDATE calendarinstances SET displayname = ? WHERE calendarid = ? AND principaluri = ? AND access <> 1')
                ->execute([mb_substr($q->fetchColumn() . " ($owner)", 0, 100), $resid, "principals/$grantee"]);
        }
        Audit::log($this->pdo, $owner, 'share_personal', "$type:$resid $grantee=$level");
    }

    /** @return array<string, string> Kollege => Stufe */
    public function personalShares(string $owner, string $type, int $resid): array
    {
        $this->requireOwn($owner, $type, $resid);
        $q = $this->pdo->prepare('SELECT grantee, level FROM fd_acl WHERE restype = ? AND resid = ?');
        $q->execute([$type, $resid]);

        return $q->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    public function requireOwn(string $owner, string $type, int $resid): void
    {
        $sql = $type === 'calendar'
            ? 'SELECT 1 FROM calendarinstances WHERE calendarid = ? AND principaluri = ? AND access = 1'
            : 'SELECT 1 FROM addressbooks WHERE id = ? AND principaluri = ?';
        $q = $this->pdo->prepare($sql);
        $q->execute([$resid, "principals/$owner"]);
        $user = $this->rights->user($owner);
        if (!in_array($type, ['calendar', 'addressbook'], true) || !$q->fetchColumn() || !$user || $user['role'] === 'guest') {
            Audit::log($this->pdo, $owner, 'denied', "own:$type:$resid");
            throw new \RuntimeException('Keine Berechtigung');
        }
    }

    public function folderName(string $name): string
    {
        $name = trim($name);
        if ($name === '' || mb_strlen($name) > 80) {
            throw new \InvalidArgumentException('Der Name muss 1 bis 80 Zeichen lang sein');
        }

        return $name;
    }

    private function requireDomainResource(string $type, int $resid): void
    {
        if (!in_array($type, ['calendar', 'addressbook'], true) || !$this->domainOwns($type, $resid)) {
            throw new \InvalidArgumentException('Keine gemeinsame Ressource dieses Mandanten');
        }
    }

    private function requireManage(string $actor, string $type, int $resid): void
    {
        $this->requireDomainResource($type, $resid);
        if ($this->rights->level($type, $resid, $actor) !== 'manage') {
            $this->requireAdmin($actor);
        }
    }

    /** Uebertraegt die wirksamen Stufen auf die CalDAV-Freigaben (calendarinstances). */
    private function syncCalendarShares(): void
    {
        $emails = $this->pdo->query('SELECT uri, email FROM principals')->fetchAll(PDO::FETCH_KEY_PAIR);
        $users = $this->pdo->query('SELECT username FROM fd_users')->fetchAll(PDO::FETCH_COLUMN);
        // Gemeinsame Kalender und persoenlich freigegebene.
        $calendars = $this->calendars->getCalendarsForUser(Schema::DOMAIN_PRINCIPAL);
        $q = $this->pdo->query("SELECT DISTINCT i.principaluri, i.calendarid FROM calendarinstances i WHERE i.access = 1 AND i.principaluri <> '" . Schema::DOMAIN_PRINCIPAL . "' AND i.calendarid IN (SELECT resid FROM fd_acl WHERE restype = 'calendar')");
        foreach ($q->fetchAll() as $row) {
            foreach ($this->calendars->getCalendarsForUser($row['principaluri']) as $c) {
                if ((int) $c['id'][0] === (int) $row['calendarid']) {
                    $calendars[] = $c;
                }
            }
        }
        foreach ($calendars as $calendar) {
            $owner = basename((string) $calendar['principaluri']);
            $sharees = [];
            foreach ($users as $user) {
                if ($user === $owner) {
                    continue;
                }
                $level = $this->rights->level('calendar', (int) $calendar['id'][0], $user);
                $sharees[] = new Sharee([
                    'href' => 'mailto:' . $emails["principals/$user"],
                    'principal' => "principals/$user",
                    'access' => match ($level) {
                        'none' => Sharing::ACCESS_NOACCESS,
                        'read' => Sharing::ACCESS_READ,
                        default => Sharing::ACCESS_READWRITE,
                    },
                    'inviteStatus' => Sharing::INVITE_ACCEPTED,
                    'properties' => ['{DAV:}displayname' => $user],
                ]);
            }
            $this->calendars->updateInvites($calendar['id'], $sharees);
        }
    }

    private function domainOwns(string $type, int $resid): bool
    {
        $list = $type === 'calendar'
            ? array_map(static fn ($c) => (int) $c['id'][0], $this->calendars->getCalendarsForUser(Schema::DOMAIN_PRINCIPAL))
            : array_map(static fn ($b) => (int) $b['id'], $this->books->getAddressBooksForUser(Schema::DOMAIN_PRINCIPAL));

        return in_array($resid, $list, true);
    }

    private function requireAdmin(?string $actor, string $targetRole = 'user'): void
    {
        if ($actor === null) {
            return;
        }
        $a = $this->rights->user($actor);
        $ok = $a && (int) $a['active'] && in_array($a['role'], self::ADMINS, true)
            && ($targetRole !== 'superadmin' || $a['role'] === 'superadmin');
        if (!$ok) {
            Audit::log($this->pdo, $actor, 'denied', $targetRole);
            throw new \RuntimeException('Keine Berechtigung');
        }
    }
}
