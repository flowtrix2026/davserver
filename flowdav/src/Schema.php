<?php
declare(strict_types=1);

namespace FlowDAV;

use PDO;

/** Legt das Baikal-Schema und die eigenen fd_-Tabellen an (nur additiv). */
final class Schema
{
    public const DOMAIN_PRINCIPAL = 'principals/_domain';
    /** Bei jeder Aenderung an den fd_-Tabellen erhoehen. */
    public const VERSION = 5;

    public static function current(PDO $pdo): bool
    {
        try {
            return (int) $pdo->query("SELECT value FROM fd_meta WHERE name = 'schema'")->fetchColumn() >= self::VERSION;
        } catch (\PDOException) {
            return false;
        }
    }

    public static function ensure(PDO $pdo, string $schemaDir, string $tenantName): void
    {
        $mysql = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
        try {
            $pdo->query('SELECT 1 FROM principals LIMIT 1');
        } catch (\PDOException) {
            $sql = file_get_contents($schemaDir . ($mysql ? '/MySQL/db.sql' : '/SQLite/db.sql'));
            foreach (preg_split('/;\s*$/m', $sql) as $statement) {
                if (trim($statement) !== '') {
                    $pdo->exec($statement);
                }
            }
        }
        $id = $mysql ? 'INTEGER AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
        $blobType = $mysql ? 'MEDIUMBLOB' : 'BLOB';
        $pdo->exec('CREATE TABLE IF NOT EXISTS fd_users (username VARCHAR(64) NOT NULL PRIMARY KEY, password_hash VARCHAR(255) NOT NULL, role VARCHAR(16) NOT NULL, active INTEGER NOT NULL DEFAULT 1)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS fd_acl (restype VARCHAR(16) NOT NULL, resid INTEGER NOT NULL, grantee VARCHAR(64) NOT NULL, level VARCHAR(8) NOT NULL, PRIMARY KEY (restype, resid, grantee))');
        $pdo->exec("CREATE TABLE IF NOT EXISTS fd_audit (id $id, ts INTEGER NOT NULL, actor VARCHAR(64) NOT NULL, action VARCHAR(32) NOT NULL, target VARCHAR(190) NOT NULL)");
        $pdo->exec('CREATE TABLE IF NOT EXISTS fd_login_fail (username VARCHAR(64) NOT NULL, ip VARCHAR(45) NOT NULL, ts INTEGER NOT NULL)');

        $pdo->exec('CREATE TABLE IF NOT EXISTS fd_totp (username VARCHAR(64) NOT NULL PRIMARY KEY, secret VARCHAR(64) NOT NULL, last_step INTEGER NOT NULL DEFAULT 0)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS fd_apppw (id VARCHAR(16) NOT NULL PRIMARY KEY, username VARCHAR(64) NOT NULL, label VARCHAR(64) NOT NULL, password_hash VARCHAR(255) NOT NULL, created INTEGER NOT NULL)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS fd_feeds (token_hash VARCHAR(64) NOT NULL PRIMARY KEY, resid INTEGER NOT NULL, created INTEGER NOT NULL)');

        $pdo->exec('CREATE TABLE IF NOT EXISTS fd_reset (token_hash VARCHAR(64) NOT NULL PRIMARY KEY, username VARCHAR(64) NOT NULL, ip VARCHAR(45) NOT NULL, created INTEGER NOT NULL, used INTEGER NOT NULL DEFAULT 0)');

        $blob = $mysql ? 'MEDIUMBLOB' : 'BLOB';
        $pdo->exec("CREATE TABLE IF NOT EXISTS fd_trash (id $id, ts INTEGER NOT NULL, actor VARCHAR(64) NOT NULL, owner VARCHAR(190) NOT NULL, restype VARCHAR(16) NOT NULL, resid INTEGER NOT NULL, colkey VARCHAR(200) NOT NULL, colname VARCHAR(200) NOT NULL, colmeta VARCHAR(250) NOT NULL, batch VARCHAR(16) NOT NULL, uri VARCHAR(200) NOT NULL, title VARCHAR(200) NOT NULL, data $blob NOT NULL)");
        $pdo->exec('CREATE TABLE IF NOT EXISTS fd_invite (resid INTEGER NOT NULL, uri VARCHAR(200) NOT NULL, email VARCHAR(254) NOT NULL, hash VARCHAR(64) NOT NULL, status VARCHAR(12) NOT NULL DEFAULT \'\', token_hash VARCHAR(64) NOT NULL DEFAULT \'\', PRIMARY KEY (resid, uri, email))');
        try {
            $pdo->query('SELECT status, token_hash FROM fd_invite LIMIT 1')->closeCursor();
        } catch (\PDOException) {
            $pdo->exec("ALTER TABLE fd_invite ADD COLUMN status VARCHAR(12) NOT NULL DEFAULT ''");
            $pdo->exec("ALTER TABLE fd_invite ADD COLUMN token_hash VARCHAR(64) NOT NULL DEFAULT ''");
        }
        $pdo->exec('CREATE TABLE IF NOT EXISTS fd_resource (resid INTEGER NOT NULL PRIMARY KEY, kind VARCHAR(16) NOT NULL)');
        $pdo->exec("CREATE TABLE IF NOT EXISTS fd_booking (id $id, token_hash VARCHAR(64) NOT NULL, username VARCHAR(64) NOT NULL, caluri VARCHAR(200) NOT NULL, title VARCHAR(100) NOT NULL, duration INTEGER NOT NULL, days INTEGER NOT NULL, hfrom INTEGER NOT NULL, hto INTEGER NOT NULL)");
        $pdo->exec('CREATE TABLE IF NOT EXISTS fd_pref (username VARCHAR(64) NOT NULL, name VARCHAR(32) NOT NULL, value VARCHAR(100) NOT NULL, PRIMARY KEY (username, name))');
        $pdo->exec("CREATE TABLE IF NOT EXISTS fd_sub (id $id, username VARCHAR(64) NOT NULL, name VARCHAR(100) NOT NULL, url VARCHAR(500) NOT NULL, data $blobType, fetched INTEGER NOT NULL DEFAULT 0, error VARCHAR(100) NOT NULL DEFAULT ''" . ')');
        $pdo->exec("CREATE TABLE IF NOT EXISTS fd_setting (name VARCHAR(32) NOT NULL PRIMARY KEY, value $blobType NOT NULL)");
        $pdo->exec('CREATE TABLE IF NOT EXISTS fd_mailbox (username VARCHAR(64) NOT NULL PRIMARY KEY, value VARCHAR(1500) NOT NULL)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS fd_sent (name VARCHAR(64) NOT NULL PRIMARY KEY, ts INTEGER NOT NULL)');
        $pdo->exec('CREATE TABLE IF NOT EXISTS fd_meta (name VARCHAR(32) NOT NULL PRIMARY KEY, value VARCHAR(64) NOT NULL)');
        $pdo->exec("DELETE FROM fd_meta WHERE name = 'schema'");
        $pdo->prepare("INSERT INTO fd_meta (name, value) VALUES ('schema', ?)")->execute([(string) self::VERSION]);

        $q = $pdo->prepare('SELECT 1 FROM principals WHERE uri = ?');
        $q->execute([self::DOMAIN_PRINCIPAL]);
        if (!$q->fetch()) {
            $pdo->prepare('INSERT INTO principals (uri, email, displayname) VALUES (?, NULL, ?)')
                ->execute([self::DOMAIN_PRINCIPAL, $tenantName]);
        }
    }
}
