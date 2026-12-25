<?php
declare(strict_types=1);

namespace FlowDAV;

use PDO;
use Sabre\CalDAV\Backend\PDO as CalendarPdo;
use Sabre\CalDAV\Xml\Property\SupportedCalendarComponentSet;
use Sabre\CardDAV\Backend\PDO as CardPdo;
use Sabre\VObject;

/**
 * Papierkorb: Geloeschtes bleibt 30 Tage wiederherstellbar.
 * Persoenliches sieht und holt nur die Eigentuemerin bzw. der Eigentuemer zurueck.
 * Aus gemeinsamen Ordnern: wer dort schreiben darf; ganze geloeschte Ordner nur Administratoren.
 */
final class Trash
{
    public const DAYS = 30;

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** Aufruf vor dem Loeschen. $path ist ein DAV-Pfad (calendars/… oder addressbooks/…). */
    public function keepPath(string $path, string $actor): void
    {
        $p = explode('/', trim($path, '/'));
        if (count($p) < 3 || !in_array($p[0], ['calendars', 'addressbooks'], true)) {
            return;
        }
        $type = $p[0] === 'calendars' ? 'calendar' : 'addressbook';
        if ($type === 'calendar') {
            $q = $this->pdo->prepare('SELECT calendarid, access FROM calendarinstances WHERE principaluri = ? AND uri = ?');
            $q->execute(["principals/{$p[1]}", $p[2]]);
            $row = $q->fetch();
            // Wer eine fremde Freigabe aus seiner Liste entfernt, loescht keine Daten.
            if (!$row || (count($p) === 3 && (int) $row['access'] !== 1)) {
                return;
            }
            $id = (int) $row['calendarid'];
        } elseif (preg_match('/^shared-(\d+)$/', $p[2], $m)) {
            if (count($p) === 3) {
                return;
            }
            $id = (int) $m[1];
        } else {
            $q = $this->pdo->prepare('SELECT id FROM addressbooks WHERE principaluri = ? AND uri = ?');
            $q->execute(["principals/{$p[1]}", $p[2]]);
            $id = (int) $q->fetchColumn();
        }
        if (count($p) === 3) {
            $this->keepCollection($type, $id, $actor);
        } elseif (count($p) === 4) {
            $this->keep($type, $id, $actor, $p[3], '');
        }
    }

    public function keepCollection(string $type, int $resid, string $actor): void
    {
        $this->keep($type, $resid, $actor, null, bin2hex(random_bytes(8)));
    }

    private function keep(string $type, int $resid, string $actor, ?string $uri, string $batch): void
    {
        $collection = $this->collection($type, $resid);
        if (!$collection) {
            return;
        }
        [$table, $column] = $type === 'calendar' ? ['calendarobjects', 'calendarid'] : ['cards', 'addressbookid'];
        $data = $type === 'calendar' ? 'calendardata' : 'carddata';
        $q = $this->pdo->prepare("SELECT uri, $data AS data FROM $table WHERE $column = ?" . ($uri === null ? '' : ' AND uri = ?'));
        $q->execute($uri === null ? [$resid] : [$resid, $uri]);
        $rows = $q->fetchAll();
        $insert = $this->pdo->prepare('INSERT INTO fd_trash (ts, actor, owner, restype, resid, colkey, colname, colmeta, batch, uri, title, data) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($rows as $row) {
            $content = is_resource($row['data']) ? stream_get_contents($row['data']) : (string) $row['data'];
            $values = [time(), $actor, $collection['owner'], $type, $resid, $collection['key'], $collection['name'], $collection['meta'], $batch, $row['uri'], $this->title($type, $content)];
            foreach ($values as $i => $v) {
                $insert->bindValue($i + 1, $v);
            }
            $insert->bindValue(12, $content, PDO::PARAM_LOB);
            $insert->execute();
        }
    }

    /** @return ?array{owner: string, key: string, name: string, meta: string} */
    private function collection(string $type, int $resid): ?array
    {
        $sql = $type === 'calendar'
            ? 'SELECT principaluri, uri, displayname, calendarcolor, components FROM calendarinstances WHERE calendarid = ? AND access = 1'
            : 'SELECT principaluri, uri, displayname FROM addressbooks WHERE id = ?';
        if ($type === 'calendar') {
            // Die Komponenten stehen in der Tabelle calendars.
            $sql = 'SELECT i.principaluri, i.uri, i.displayname, i.calendarcolor, c.components FROM calendarinstances i JOIN calendars c ON c.id = i.calendarid WHERE i.calendarid = ? AND i.access = 1';
        }
        $q = $this->pdo->prepare($sql);
        $q->execute([$resid]);
        $r = $q->fetch();
        if (!$r) {
            return null;
        }
        $text = static fn ($v) => is_resource($v) ? stream_get_contents($v) : (string) $v;

        return ['owner' => $text($r['principaluri']), 'key' => $text($r['uri']), 'name' => $text($r['displayname']) ?: $text($r['uri']),
            'meta' => json_encode(['color' => $text($r['calendarcolor'] ?? ''), 'components' => $text($r['components'] ?? '')])];
    }

    private function title(string $type, string $content): string
    {
        try {
            $v = VObject\Reader::read($content, VObject\Reader::OPTION_FORGIVING);
            $title = $type === 'addressbook' ? (string) $v->FN : (string) ($v->VEVENT->SUMMARY ?? $v->VTODO->SUMMARY ?? '');
        } catch (\Throwable) {
            $title = '';
        }

        return mb_substr($title !== '' ? $title : '(ohne Titel)', 0, 190);
    }

    public function purge(): void
    {
        $this->pdo->prepare('DELETE FROM fd_trash WHERE ts < ?')->execute([time() - self::DAYS * 86400]);
    }

    /**
     * Alles, was dieser Benutzer zurueckholen darf; geloeschte Ordner als eine Zeile.
     * @return array<string, array{ids: list<int>, title: string, type: string, collection: string, whole: bool, ts: int, actor: string}>
     */
    public function visible(string $username): array
    {
        $this->purge();
        $rights = new Rights($this->pdo);
        $user = $rights->user($username);
        if (!$user || $user['role'] === 'guest') {
            return [];
        }
        $admin = in_array($user['role'], ['superadmin', 'domainadmin'], true);
        $out = [];
        $allowed = [];
        $rows = $this->pdo->query('SELECT id, ts, actor, owner, restype, resid, colkey, colname, batch, title FROM fd_trash ORDER BY ts DESC, id DESC');
        foreach ($rows->fetchAll() as $r) {
            if ($r['owner'] === Schema::DOMAIN_PRINCIPAL) {
                $c = $r['restype'] . ':' . $r['resid'] . ':' . $r['colkey'];
                $allowed[$c] ??= $this->exists($r)
                    ? in_array($rights->level($r['restype'], (int) $r['resid'], $username), ['write', 'manage'], true)
                    : $admin;
                if (!$allowed[$c]) {
                    continue;
                }
            } elseif ($r['owner'] !== "principals/$username") {
                continue;
            }
            $key = $r['batch'] !== '' ? 'b' . $r['batch'] : 'i' . $r['id'];
            $out[$key] ??= ['ids' => [], 'title' => $r['batch'] !== '' ? $r['colname'] : $r['title'], 'type' => $r['restype'],
                'collection' => $r['colname'], 'whole' => $r['batch'] !== '', 'ts' => (int) $r['ts'], 'actor' => $r['actor']];
            $out[$key]['ids'][] = (int) $r['id'];
        }

        return $out;
    }

    private function exists(array $r): bool
    {
        $c = $this->collection($r['restype'], (int) $r['resid']);

        // Nummern koennen nach dem Loeschen neu vergeben werden; Eigentuemer und Kurzname muessen passen.
        return $c !== null && $c['owner'] === $r['owner'] && $c['key'] === $r['colkey'];
    }

    public function discard(string $username, string $key): void
    {
        $item = $this->visible($username)[$key] ?? throw new \InvalidArgumentException('Nicht im Papierkorb');
        $q = $this->pdo->prepare('DELETE FROM fd_trash WHERE id = ?');
        foreach ($item['ids'] as $id) {
            $q->execute([$id]);
        }
    }

    /** @return string Meldung fuer die Oberflaeche */
    public function restore(string $username, string $key): string
    {
        $item = $this->visible($username)[$key] ?? throw new \InvalidArgumentException('Nicht im Papierkorb');
        $q = $this->pdo->prepare('SELECT * FROM fd_trash WHERE id = ?');
        $done = 0;
        $skipped = 0;
        $target = null;
        $note = '';
        foreach ($item['ids'] as $id) {
            $q->execute([$id]);
            $r = $q->fetch();
            $q->closeCursor();
            $r['data'] = is_resource($r['data']) ? stream_get_contents($r['data']) : $r['data'];
            if ($target === null) {
                if ($this->exists($r)) {
                    $target = (int) $r['resid'];
                } else {
                    [$target, $note] = $this->recreate($username, $r, $item['whole']);
                }
            }
            if ($this->insert($r['restype'], $target, $r['uri'], $r['data'])) {
                $this->pdo->prepare('DELETE FROM fd_trash WHERE id = ?')->execute([$id]);
                ++$done;
            } else {
                ++$skipped;
            }
        }
        Audit::log($this->pdo, $username, 'trash_restored', $item['type'] . " $done");

        return ($done === 1 ? '1 Eintrag' : "$done Einträge") . ' wiederhergestellt.'
            . ($skipped ? " $skipped gibt es schon und wurden nicht überschrieben." : '') . $note;
    }

    /** @return array{0: int, 1: string} */
    private function recreate(string $username, array $r, bool $whole): array
    {
        $domain = $r['owner'] === Schema::DOMAIN_PRINCIPAL;
        $calendar = $r['restype'] === 'calendar';
        if (!$whole) {
            // Die Sammlung gibt es nicht mehr: persoenliche Eintraege in die erste eigene.
            $sql = $calendar ? "SELECT calendarid FROM calendarinstances WHERE principaluri = ? AND access = 1 ORDER BY calendarid"
                : 'SELECT id FROM addressbooks WHERE principaluri = ? ORDER BY id';
            $q = $this->pdo->prepare($sql);
            $q->execute([$r['owner']]);
            $id = $q->fetchColumn();
            if ($domain || $id === false) {
                throw new \InvalidArgumentException('Den Ordner gibt es nicht mehr. Stelle zuerst den ganzen Ordner wieder her.');
            }

            return [(int) $id, ' Die ursprüngliche Sammlung gibt es nicht mehr.'];
        }
        $meta = json_decode($r['colmeta'], true) ?: [];
        $uri = 'w-' . bin2hex(random_bytes(8));
        if ($calendar) {
            $props = ['{DAV:}displayname' => $r['colname'],
                '{urn:ietf:params:xml:ns:caldav}supported-calendar-component-set' => new SupportedCalendarComponentSet(array_filter(explode(',', $meta['components'] ?? '')) ?: ['VEVENT'])];
            if (!empty($meta['color'])) {
                $props['{http://apple.com/ns/ical/}calendar-color'] = $meta['color'];
            }
            $id = (int) (new CalendarPdo($this->pdo))->createCalendar($r['owner'], $uri, $props)[0];
        } else {
            $id = (int) (new CardPdo($this->pdo))->createAddressBook($r['owner'], $uri, ['{DAV:}displayname' => $r['colname']]);
        }

        return [$id, $domain ? ' Die Freigaben des Ordners bitte neu vergeben.' : ' Freigaben bitte neu vergeben.'];
    }

    private function insert(string $type, int $resid, string $uri, string $data): bool
    {
        if ($type === 'addressbook') {
            $q = $this->pdo->prepare('SELECT 1 FROM cards WHERE addressbookid = ? AND uri = ?');
            $q->execute([$resid, $uri]);
            if ($q->fetchColumn()) {
                return false;
            }
            (new CardPdo($this->pdo))->createCard($resid, $uri, $data);

            return true;
        }
        preg_match('/^UID:(.*)$/m', preg_replace('/\r?\n[ \t]/', '', $data), $m);
        $q = $this->pdo->prepare('SELECT 1 FROM calendarobjects WHERE calendarid = ? AND (uri = ? OR uid = ?)');
        $q->execute([$resid, $uri, trim($m[1] ?? '')]);
        if ($q->fetchColumn()) {
            return false;
        }
        $q = $this->pdo->prepare('SELECT id FROM calendarinstances WHERE calendarid = ? AND access = 1');
        $q->execute([$resid]);
        (new CalendarPdo($this->pdo))->createCalendarObject([$resid, (int) $q->fetchColumn()], $uri, $data);

        return true;
    }
}
