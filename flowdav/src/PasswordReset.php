<?php
declare(strict_types=1);

namespace FlowDAV;

use PDO;

/** "Passwort vergessen": Einmal-Link, 30 Minuten gueltig, nur der Hashwert wird gespeichert. */
final class PasswordReset
{
    public const TTL = 1800;
    private const PER_USER = 3;
    private const PER_IP = 10;

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return ?array{username: string, email: string, token: string} null, wenn nichts verschickt wird */
    public function request(string $login, string $ip): ?array
    {
        $now = time();
        $this->pdo->prepare('DELETE FROM fd_reset WHERE created < ?')->execute([$now - 3600]);
        $q = $this->pdo->prepare('SELECT COUNT(*) FROM fd_reset WHERE ip = ?');
        $q->execute([$ip]);
        if ((int) $q->fetchColumn() >= self::PER_IP) {
            return null;
        }
        $q = $this->pdo->prepare("SELECT u.username, p.email FROM fd_users u JOIN principals p ON p.uri = " . $this->concat() . " WHERE u.active = 1 AND (u.username = ? OR LOWER(p.email) = ?)");
        $q->execute([$login, mb_strtolower($login)]);
        $rows = $q->fetchAll();
        $user = count($rows) === 1 ? $rows[0] : null;
        $email = $user ? Mailer::address((string) $user['email']) : null;
        if ($email !== null) {
            $q = $this->pdo->prepare('SELECT COUNT(*) FROM fd_reset WHERE username = ?');
            $q->execute([$user['username']]);
            if ((int) $q->fetchColumn() >= self::PER_USER) {
                return null;
            }
        }
        $token = bin2hex(random_bytes(32));
        // Auch unbekannte Eingaben zaehlen fuer die IP-Grenze.
        $this->pdo->prepare('INSERT INTO fd_reset (token_hash, username, ip, created) VALUES (?, ?, ?, ?)')
            ->execute([hash('sha256', $token), $email === null ? '' : $user['username'], $ip, $now]);

        return $email === null ? null : ['username' => $user['username'], 'email' => $email, 'token' => $token];
    }

    public function username(string $token): ?string
    {
        $q = $this->pdo->prepare("SELECT r.username FROM fd_reset r JOIN fd_users u ON u.username = r.username WHERE r.token_hash = ? AND r.used = 0 AND r.created > ? AND u.active = 1");
        $q->execute([hash('sha256', $token), time() - self::TTL]);
        $name = $q->fetchColumn();

        return $name === false ? null : (string) $name;
    }

    /** 2FA und App-Passwoerter bleiben bestehen: das Postfach allein soll sie nicht aushebeln. */
    public function redeem(string $token, string $password): ?string
    {
        $name = $this->username($token);
        if ($name === null) {
            return null;
        }
        if (strlen($password) < 12 || strlen($password) > 72) {
            throw new \InvalidArgumentException('Das Passwort muss 12 bis 72 Zeichen lang sein');
        }
        $q = $this->pdo->prepare("UPDATE fd_reset SET used = 1 WHERE token_hash = ? AND username = ? AND used = 0");
        $q->execute([hash('sha256', $token), $name]);
        if ($q->rowCount() !== 1) {
            return null;
        }
        (new Admin($this->pdo))->setPassword($name, $name, $password, true);
        Audit::log($this->pdo, $name, 'password_reset', $name);

        return $name;
    }

    private function concat(): string
    {
        return $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? "CONCAT('principals/', u.username)" : "'principals/' || u.username";
    }
}
