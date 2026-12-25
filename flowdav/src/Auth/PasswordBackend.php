<?php
declare(strict_types=1);

namespace FlowDAV\Auth;

use FlowDAV\Audit;
use PDO;
use Sabre\DAV\Auth\Backend\AbstractBasic;

/** Basic-Anmeldung gegen password_hash, mit Sperre nach Fehlversuchen. */
final class PasswordBackend extends AbstractBasic
{
    private const MAX_FAILS = 10;        // je Benutzer und Netz, 15 Minuten
    private const MAX_FAILS_USER = 100;  // je Benutzer ueber alle Netze, 1 Stunde
    private const MAX_FAILS_NET = 100;   // je Netz ueber alle Benutzer, 15 Minuten
    private const WINDOW = 900;

    /** IPv6 auf das /64-Netz kuerzen: ein Anschluss hat darin beliebig viele Adressen. */
    public static function network(string $ip): string
    {
        $raw = @inet_pton($ip);

        return $raw !== false && strlen($raw) === 16 && !str_starts_with($raw, str_repeat("\0", 10) . "\xff\xff")
            ? inet_ntop(substr($raw, 0, 8) . str_repeat("\0", 8)) . '/64'
            : $ip;
    }

    /** $dav: fuer Apps gelten auch App-Passwoerter; mit aktivem 2FA nur noch diese. */
    public function __construct(private readonly PDO $pdo, private readonly string $ip, private readonly bool $dav = true)
    {
    }

    /** Gleiche Pruefung und Sperre fuer die Weboberflaeche. */
    public function verify(string $username, string $password): bool
    {
        return $this->validateUserPass($username, $password);
    }

    protected function validateUserPass($username, $password)
    {
        // Benutzernamen enthalten nie einen Doppelpunkt; TwoFactor nutzt ihn fuer seine eigenen Zaehler.
        if (str_contains($username, ':')) {
            return false;
        }
        $net = self::network($this->ip);
        $name = substr($username, 0, 64);
        foreach ([['username = ? AND ip = ?', [$name, $net], self::WINDOW, self::MAX_FAILS],
            ['username = ?', [$name], 3600, self::MAX_FAILS_USER],
            ['ip = ?', [$net], self::WINDOW, self::MAX_FAILS_NET]] as [$where, $args, $window, $max]) {
            $q = $this->pdo->prepare("SELECT COUNT(*) FROM fd_login_fail WHERE $where AND ts > ?");
            $q->execute([...$args, time() - $window]);
            if ((int) $q->fetchColumn() >= $max) {
                return false;
            }
        }

        $q = $this->pdo->prepare('SELECT username, password_hash, active FROM fd_users WHERE username = ?');
        $q->execute([$username]);
        $user = $q->fetch();
        // Unbekannte Benutzer kosten etwa gleich viel Zeit wie bekannte.
        if ($user) {
            $app = $this->dav ? $this->appPassword($user['username'], $password) : null;
            // App-Passwoerter haben das Format kennung-geheimnis.
            $ok = $app ?? (password_verify($password, $user['password_hash']) && !($this->dav && $this->has2fa($user['username'])));
        } else {
            password_hash($password, PASSWORD_DEFAULT);
            $ok = false;
        }

        // Exakte Schreibweise verlangen (MariaDB vergleicht ohne Gross-/Kleinschreibung).
        if ($ok && $user && $user['username'] === $username && (int) $user['active'] === 1) {
            return true;
        }
        $this->pdo->prepare('DELETE FROM fd_login_fail WHERE ts <= ?')->execute([time() - 3600]);
        $this->pdo->prepare('INSERT INTO fd_login_fail (username, ip, ts) VALUES (?, ?, ?)')
            ->execute([$name, $net, time()]);
        Audit::log($this->pdo, $username, 'login_failed', $this->ip);

        return false;
    }

    private function has2fa(string $username): bool
    {
        $q = $this->pdo->prepare('SELECT 1 FROM fd_totp WHERE username = ?');
        $q->execute([$username]);

        return (bool) $q->fetchColumn();
    }

    /** null, wenn die Eingabe nicht wie ein App-Passwort dieses Benutzers aussieht. */
    private function appPassword(string $username, string $password): ?bool
    {
        if (!preg_match('/^([0-9a-f]{8})-([0-9a-f]{32})$/', $password, $m)) {
            return null;
        }
        $q = $this->pdo->prepare('SELECT password_hash FROM fd_apppw WHERE id = ? AND username = ?');
        $q->execute([$m[1], $username]);
        $hash = $q->fetchColumn();

        return $hash === false ? null : password_verify($m[2], (string) $hash);
    }
}
