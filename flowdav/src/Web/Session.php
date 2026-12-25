<?php
declare(strict_types=1);

namespace FlowDAV\Web;

use FlowDAV\Transport;
use PDO;

/** Web-Sitzung, getrennt von der DAV-Anmeldung und an Mandant und Passwortstand gebunden. */
final class Session
{
    private const IDLE = 1800;
    private const MAX_AGE = 28800;

    public static function start(): void
    {
        $https = Transport::isHttps();
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_name($https ? '__Host-flowdav' : 'flowdav');
        session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Strict']);
        session_start();
    }

    public static function csrf(): string
    {
        return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
    }

    public static function checkCsrf(mixed $token): bool
    {
        return is_string($token) && isset($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $token);
    }

    public static function login(PDO $pdo, string $host, string $username): void
    {
        session_regenerate_id(true);
        $_SESSION = ['user' => $username, 'host' => $host, 'pw' => self::fingerprint($pdo, $username), 'created' => time(), 'seen' => time()];
    }

    /** Prueft bei jeder Anfrage neu; liefert den Benutzerdatensatz oder null. */
    public static function user(PDO $pdo, string $host): ?array
    {
        if (!isset($_SESSION['user'])) {
            return null;
        }
        $q = $pdo->prepare('SELECT u.username, u.role, u.active, p.displayname, p.email FROM fd_users u JOIN principals p ON p.uri = ? WHERE u.username = ?');
        $q->execute(['principals/' . $_SESSION['user'], $_SESSION['user']]);
        $user = $q->fetch();
        $valid = $user && (int) $user['active'] === 1
            && $_SESSION['host'] === $host
            && time() - $_SESSION['seen'] < self::IDLE
            && time() - $_SESSION['created'] < self::MAX_AGE
            && hash_equals($_SESSION['pw'], self::fingerprint($pdo, $_SESSION['user']));
        if (!$valid) {
            self::destroy();

            return null;
        }
        $_SESSION['seen'] = time();

        return $user;
    }

    public static function destroy(): void
    {
        $_SESSION = [];
        session_regenerate_id(true);
    }

    private static function fingerprint(PDO $pdo, string $username): string
    {
        // Passwort und zweiter Faktor: aendert sich eines davon, verfallen alle anderen Sitzungen.
        $q = $pdo->prepare('SELECT u.password_hash, t.secret FROM fd_users u LEFT JOIN fd_totp t ON t.username = u.username WHERE u.username = ?');
        $q->execute([$username]);
        $row = $q->fetch() ?: [];
        $q->closeCursor();

        return hash('sha256', ($row['password_hash'] ?? '') . '|' . ($row['secret'] ?? ''));
    }
}
