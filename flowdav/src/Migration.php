<?php
declare(strict_types=1);

namespace FlowDAV;

use PDO;

/**
 * Uebernimmt Benutzer einer bestehenden Baikal-Datenbank. Nur additiv: Kalender und Kontakte
 * werden nicht angefasst. Die alten Digest-Passwoerter lassen sich nicht uebertragen.
 */
final class Migration
{
    /** @return array{users: array<string, ?string>, skipped: list<string>} */
    public static function run(PDO $pdo, string $schemaDir, string $tenantName, bool $dryRun): array
    {
        $names = $pdo->query('SELECT username FROM users ORDER BY username')->fetchAll(PDO::FETCH_COLUMN);
        if (!$dryRun) {
            Schema::ensure($pdo, $schemaDir, $tenantName);
        }
        $users = [];
        $skipped = [];
        foreach ($names as $name) {
            $exists = false;
            try {
                $q = $pdo->prepare('SELECT 1 FROM fd_users WHERE username = ?');
                $q->execute([$name]);
                $exists = (bool) $q->fetchColumn();
            } catch (\PDOException) {
                // Probelauf: fd_users gibt es noch nicht.
            }
            if ($exists || strlen($name) > 64) {
                $skipped[] = $name;
                continue;
            }
            if ($dryRun) {
                $users[$name] = null;
                continue;
            }
            $secret = bin2hex(random_bytes(12));
            $pdo->prepare("INSERT INTO fd_users (username, password_hash, role, active) VALUES (?, ?, 'user', 1)")
                ->execute([$name, password_hash($secret, PASSWORD_DEFAULT)]);
            Audit::log($pdo, 'system', 'migrated', $name);
            $users[$name] = $secret;
        }

        return ['users' => $users, 'skipped' => $skipped];
    }
}
