<?php
declare(strict_types=1);

namespace FlowDAV;

use PDO;

/** TOTP nach RFC 6238 (SHA-1, 6 Stellen, 30 s) fuer die Web-Anmeldung. */
final class TwoFactor
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public function __construct(private readonly PDO $pdo)
    {
    }

    public static function newSecret(): string
    {
        $out = '';
        for ($i = 0; $i < 32; ++$i) {
            $out .= self::ALPHABET[random_int(0, 31)];
        }

        return $out;
    }

    public static function code(string $secret, int $step): string
    {
        $bits = '';
        foreach (str_split($secret) as $c) {
            $bits .= str_pad(decbin((int) strpos(self::ALPHABET, $c)), 5, '0', STR_PAD_LEFT);
        }
        $key = implode('', array_map(static fn ($b) => chr(bindec($b)), str_split(substr($bits, 0, intdiv(strlen($bits), 8) * 8), 8)));
        $hash = hash_hmac('sha1', pack('J', $step), $key, true);
        $offset = ord($hash[19]) & 0x0F;

        return str_pad((string) ((unpack('N', substr($hash, $offset, 4))[1] & 0x7FFFFFFF) % 1000000), 6, '0', STR_PAD_LEFT);
    }

    /** Passender Zeitschritt (+-30 s) oder null. */
    public static function match(string $secret, string $code, int $after = 0): ?int
    {
        $code = str_replace(' ', '', $code);
        $now = intdiv(time(), 30);
        foreach ([$now, $now - 1, $now + 1] as $step) {
            if ($step > $after && hash_equals(self::code($secret, $step), $code)) {
                return $step;
            }
        }

        return null;
    }

    public function enabled(string $username): bool
    {
        $q = $this->pdo->prepare('SELECT 1 FROM fd_totp WHERE username = ?');
        $q->execute([$username]);

        return (bool) $q->fetchColumn();
    }

    public function enable(string $username, string $secret, string $code): bool
    {
        $step = self::match($secret, $code);
        if ($step === null) {
            return false;
        }
        $this->disable($username);
        $this->pdo->prepare('INSERT INTO fd_totp (username, secret, last_step) VALUES (?, ?, ?)')->execute([$username, $secret, $step]);
        Audit::log($this->pdo, $username, '2fa_enabled', $username);

        return true;
    }

    private const MAX_CODE_FAILS = 10; // je Konto und Stunde, egal von wo

    /** Jeder Code gilt nur einmal; falsche Codes sind je Konto begrenzt. */
    public function verify(string $username, string $code, string $ip): bool
    {
        if ($code === '') {
            return false;
        }
        // Erst eintragen, dann zaehlen: sonst kommen gleichzeitige Versuche an der Grenze vorbei.
        $bucket = substr("2fa:$username", 0, 64);
        $mark = bin2hex(random_bytes(8));
        $this->pdo->prepare('DELETE FROM fd_login_fail WHERE ts <= ?')->execute([time() - 3600]);
        $this->pdo->prepare('INSERT INTO fd_login_fail (username, ip, ts) VALUES (?, ?, ?)')->execute([$bucket, $mark, time()]);
        $q = $this->pdo->prepare('SELECT COUNT(*) FROM fd_login_fail WHERE username = ? AND ts > ?');
        $q->execute([$bucket, time() - 3600]);
        $drop = fn () => $this->pdo->prepare('DELETE FROM fd_login_fail WHERE username = ? AND ip = ?')->execute([$bucket, $mark]);
        if ((int) $q->fetchColumn() > self::MAX_CODE_FAILS) {
            $drop();

            return false;
        }
        $q = $this->pdo->prepare('SELECT secret, last_step FROM fd_totp WHERE username = ?');
        $q->execute([$username]);
        $row = $q->fetch();
        $step = $row ? self::match($row['secret'], $code, (int) $row['last_step']) : null;
        if ($step === null) {
            Audit::log($this->pdo, $username, 'login_failed', $ip);

            return false;
        }
        $drop();
        $this->pdo->prepare('UPDATE fd_totp SET last_step = ? WHERE username = ?')->execute([$step, $username]);

        return true;
    }

    public function disable(string $username): void
    {
        $this->pdo->prepare('DELETE FROM fd_totp WHERE username = ?')->execute([$username]);
    }
}
