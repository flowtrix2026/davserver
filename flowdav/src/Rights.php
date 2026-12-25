<?php
declare(strict_types=1);

namespace FlowDAV;

use PDO;

/** Berechnet Rollen und wirksame Rechtestufen innerhalb eines Mandanten. */
final class Rights
{
    public const LEVELS = ['none' => 0, 'read' => 1, 'write' => 2, 'manage' => 3];

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function user(string $username): ?array
    {
        $q = $this->pdo->prepare('SELECT username, role, active FROM fd_users WHERE username = ?');
        $q->execute([$username]);
        $u = $q->fetch();

        return $u && $u['username'] === $username ? $u : null;
    }

    public function isGuest(string $principalUri): bool
    {
        $u = $this->user(basename($principalUri));

        return $u !== null && $u['role'] === 'guest';
    }

    /** Direkte Freigabe oder "*" (alle Mitglieder, ohne Gaeste); Gaeste hoechstens lesend. */
    public function level(string $type, int $id, string $username): string
    {
        $u = $this->user($username);
        if (!$u || !(int) $u['active']) {
            return 'none';
        }
        $guest = $u['role'] === 'guest';
        $q = $this->pdo->prepare('SELECT grantee, level FROM fd_acl WHERE restype = ? AND resid = ? AND grantee IN (?, ?)');
        $q->execute([$type, $id, $username, $guest ? $username : '*']);
        $best = 'none';
        foreach ($q->fetchAll() as $row) {
            if (self::LEVELS[$row['level']] > self::LEVELS[$best]) {
                $best = $row['level'];
            }
        }

        return $guest && $best !== 'none' ? 'read' : $best;
    }

    /** Entfernt Freigaben geloeschter Sammlungen, damit sie nie auf eine neue mit gleicher Nummer uebergehen. */
    public static function prune(PDO $pdo): void
    {
        $pdo->exec("DELETE FROM fd_acl WHERE restype = 'calendar' AND resid NOT IN (SELECT calendarid FROM calendarinstances)");
        $pdo->exec("DELETE FROM fd_acl WHERE restype = 'addressbook' AND resid NOT IN (SELECT id FROM addressbooks)");
        $pdo->exec('DELETE FROM fd_feeds WHERE resid NOT IN (SELECT calendarid FROM calendarinstances)');
        $pdo->exec('DELETE FROM fd_resource WHERE resid NOT IN (SELECT calendarid FROM calendarinstances)');
    }

    /** @return list<array{info: array, level: string}> */
    public function sharedAddressBooks(string $principalUri): array
    {
        $backend = new \Sabre\CardDAV\Backend\PDO($this->pdo);
        $out = [];
        $books = $backend->getAddressBooksForUser(Schema::DOMAIN_PRINCIPAL);
        // Von Kollegen persoenlich freigegebene Adressbuecher (nur ausdruecklich, nie ueber "*").
        $q = $this->pdo->prepare("SELECT DISTINCT a.principaluri FROM fd_acl f JOIN addressbooks a ON a.id = f.resid WHERE f.restype = 'addressbook' AND f.grantee = ?");
        $q->execute([basename($principalUri)]);
        foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $owner) {
            if ($owner === Schema::DOMAIN_PRINCIPAL || $owner === $principalUri) {
                continue;
            }
            foreach ($backend->getAddressBooksForUser($owner) as $info) {
                $info['{DAV:}displayname'] = ($info['{DAV:}displayname'] ?? $info['uri']) . ' (' . basename($owner) . ')';
                $books[] = $info;
            }
        }
        foreach ($books as $info) {
            $level = $this->level('addressbook', (int) $info['id'], basename($principalUri));
            if ($level !== 'none') {
                $out[] = ['info' => $info, 'level' => $level];
            }
        }

        return $out;
    }
}
