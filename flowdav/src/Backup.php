<?php
declare(strict_types=1);

namespace FlowDAV;

use PDO;

/**
 * Logische Sicherung eines Mandanten in eine Datei (gzip, JSON-Zeilen), ohne mysqldump.
 * Funktioniert mit SQLite und MariaDB. Die Datei enthaelt alle Daten und Passwort-Hashes.
 */
final class Backup
{
    private const FORMAT = 'flowdav-backup-1';
    private const MAGIC = 'FDENC1';
    private const OWN_TABLES = ['fd_users', 'fd_acl', 'fd_audit', 'fd_login_fail', 'fd_totp', 'fd_apppw', 'fd_feeds', 'fd_trash', 'fd_invite', 'fd_resource', 'fd_booking', 'fd_pref', 'fd_sub', 'fd_sent', 'fd_setting', 'fd_mailbox'];

    /** @return array<string, int> Zeilen je Tabelle */
    public static function create(PDO $pdo, string $schemaDir, string $file, string $key = ''): array
    {
        if (file_exists($file)) {
            throw new \RuntimeException('Zieldatei besteht bereits');
        }
        $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
        // Ein gemeinsamer Lesestand fuer alle Tabellen.
        $pdo->exec($mysql ? 'START TRANSACTION WITH CONSISTENT SNAPSHOT' : 'BEGIN');
        $counts = [];
        $body = '';
        try {
            foreach (self::tables($schemaDir) as $table) {
                // Vor der Uebernahme einer reinen Baikal-Datenbank fehlen die fd_-Tabellen noch.
                if (in_array($table, self::OWN_TABLES, true) && !self::exists($pdo, $table)) {
                    continue;
                }
                $counts[$table] = 0;
                foreach ($pdo->query("SELECT * FROM $table") as $row) {
                    $encoded = [];
                    foreach ($row as $column => $value) {
                        $value = is_resource($value) ? stream_get_contents($value) : $value;
                        $encoded[$column] = is_string($value) ? ['b', base64_encode($value)] : $value;
                    }
                    $body .= json_encode([$table, $encoded], JSON_THROW_ON_ERROR) . "\n";
                    ++$counts[$table];
                }
            }
        } finally {
            $pdo->exec('COMMIT');
        }
        $header = json_encode(['format' => self::FORMAT, 'created' => time(), 'rows' => $counts, 'sha256' => hash('sha256', $body)], JSON_THROW_ON_ERROR);
        $old = umask(0077);
        $data = gzencode("$header\n$body");
        $written = file_put_contents($file, $key === '' ? $data : self::encrypt($data, $key), LOCK_EX);
        umask($old);
        if (!$written) {
            throw new \RuntimeException('Sicherung konnte nicht geschrieben werden');
        }

        return $counts;
    }

    /**
     * Stellt in eine leere Datenbank wieder her; mit $replace wird der Bestand vorher geleert.
     * Pruefsumme und Zeilenzahlen werden geprueft, sonst bleibt alles unveraendert.
     *
     * @return array<string, int>
     */
    public static function restore(PDO $pdo, string $schemaDir, string $tenantName, string $file, bool $replace = false, string $key = ''): array
    {
        $raw = (string) @file_get_contents($file);
        if (str_starts_with($raw, self::MAGIC)) {
            $raw = self::decrypt($raw, $key);
        }
        $data = @gzdecode($raw);
        if ($data === false || !str_contains($data, "\n")) {
            throw new \RuntimeException('Datei ist keine lesbare Sicherung');
        }
        [$first, $body] = explode("\n", $data, 2);
        $header = json_decode($first, true);
        if (($header['format'] ?? '') !== self::FORMAT || !hash_equals($header['sha256'], hash('sha256', $body))) {
            throw new \RuntimeException('Sicherung ist beschaedigt oder hat ein unbekanntes Format');
        }
        Schema::ensure($pdo, $schemaDir, $tenantName);
        $tables = self::tables($schemaDir);
        if (!$replace && (int) $pdo->query('SELECT COUNT(*) FROM fd_users')->fetchColumn() > 0) {
            throw new \RuntimeException('Zieldatenbank ist nicht leer (--ersetzen verwenden)');
        }
        $pdo->beginTransaction();
        try {
            foreach ($tables as $table) {
                $pdo->exec("DELETE FROM $table");
            }
            $counts = array_fill_keys($tables, 0);
            foreach (array_filter(explode("\n", $body)) as $line) {
                [$table, $row] = json_decode($line, true, 8, JSON_THROW_ON_ERROR);
                $columns = array_keys($row);
                if (!in_array($table, $tables, true) || array_filter($columns, static fn ($c) => !preg_match('/^[a-z0-9_]+$/i', $c))) {
                    throw new \RuntimeException('Unerwarteter Inhalt in der Sicherung');
                }
                $sql = "INSERT INTO $table (" . implode(', ', $columns) . ') VALUES (' . implode(', ', array_fill(0, count($columns), '?')) . ')';
                $pdo->prepare($sql)->execute(array_map(static fn ($v) => is_array($v) ? base64_decode($v[1], true) : $v, array_values($row)));
                ++$counts[$table];
            }
            foreach ($header['rows'] as $table => $expected) {
                if (($counts[$table] ?? -1) !== $expected) {
                    throw new \RuntimeException("Zeilenzahl stimmt nicht: $table");
                }
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        return $counts;
    }

    private static function encrypt(string $data, string $passphrase): string
    {
        $salt = random_bytes(16);
        $iv = random_bytes(12);
        $secret = hash_pbkdf2('sha256', $passphrase, $salt, 200000, 32, true);
        $cipher = openssl_encrypt($data, 'aes-256-gcm', $secret, OPENSSL_RAW_DATA, $iv, $tag, self::MAGIC);
        if ($cipher === false) {
            throw new \RuntimeException('Verschluesselung fehlgeschlagen');
        }

        return self::MAGIC . $salt . $iv . $tag . $cipher;
    }

    private static function decrypt(string $raw, string $passphrase): string
    {
        if ($passphrase === '') {
            throw new \RuntimeException('Die Sicherung ist verschluesselt: FLOWDAV_BACKUP_KEY setzen');
        }
        $start = strlen(self::MAGIC);
        $secret = hash_pbkdf2('sha256', $passphrase, substr($raw, $start, 16), 200000, 32, true);
        $data = openssl_decrypt(substr($raw, $start + 44), 'aes-256-gcm', $secret, OPENSSL_RAW_DATA, substr($raw, $start + 16, 12), substr($raw, $start + 28, 16), self::MAGIC);
        if ($data === false) {
            throw new \RuntimeException('Falscher Schluessel oder beschaedigte Sicherung');
        }

        return $data;
    }

    private static function exists(PDO $pdo, string $table): bool
    {
        $sql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'
            ? 'SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?'
            : "SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = ?";
        $q = $pdo->prepare($sql);
        $q->execute([$table]);
        $found = (bool) $q->fetchColumn();
        $q->closeCursor();

        return $found;
    }

    /** @return list<string> */
    public static function tables(string $schemaDir): array
    {
        preg_match_all('/CREATE TABLE (?:IF NOT EXISTS )?[`"]?(\w+)/i', file_get_contents("$schemaDir/SQLite/db.sql"), $m);

        return [...array_values(array_unique($m[1])), ...self::OWN_TABLES];
    }
}
