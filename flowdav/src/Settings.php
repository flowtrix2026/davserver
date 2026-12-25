<?php
declare(strict_types=1);

namespace FlowDAV;

use PDO;

/**
 * Einstellungen je Mandant aus der Oberflaeche (E-Mail, Aussehen). Das SMTP-Passwort liegt verschluesselt in der
 * Datenbank; der Schluessel steht in einer Datei neben der Konfiguration, also nie in Datenbank oder Sicherung.
 */
final class Settings
{
    public const LOGO_BYTES = 204800;
    private const KEY_FILE = 'flowdav-geheim.key';

    public function __construct(private readonly PDO $pdo, private readonly string $configDir)
    {
    }

    public function get(string $name): string
    {
        $q = $this->pdo->prepare('SELECT value FROM fd_setting WHERE name = ?');
        $q->execute([$name]);
        $value = $q->fetchColumn();
        $q->closeCursor();

        return is_resource($value) ? stream_get_contents($value) : (string) $value;
    }

    public function set(string $name, string $value): void
    {
        $this->pdo->prepare('DELETE FROM fd_setting WHERE name = ?')->execute([$name]);
        if ($value !== '') {
            $q = $this->pdo->prepare('INSERT INTO fd_setting (name, value) VALUES (?, ?)');
            $q->bindValue(1, $name);
            $q->bindValue(2, $value, PDO::PARAM_LOB);
            $q->execute();
        }
    }

    /** Konfiguration des Mandanten, ergaenzt um das in der Oberflaeche Eingestellte ('mail', 'url'). */
    public function overlay(array $file): array
    {
        $mail = json_decode($this->get('mail'), true);
        if (!is_array($mail)) {
            return $file;
        }
        $mail['password'] = $this->decrypt((string) ($mail['password'] ?? ''));
        $url = (string) ($mail['url'] ?? '');
        unset($mail['url']);
        // Zertifikatsdatei nur aus der Serverkonfiguration.
        if (isset($file['mail']['cafile'])) {
            $mail['cafile'] = $file['mail']['cafile'];
        }

        return ['mail' => $mail, 'url' => $url] + $file;
    }

    /** @return ?array{host: string, user: string, password: string} Eigenes Postfach einer Person, Passwort noch verschluesselt. */
    public function mailbox(string $username): ?array
    {
        $q = $this->pdo->prepare('SELECT value FROM fd_mailbox WHERE username = ?');
        $q->execute([$username]);
        $box = json_decode((string) $q->fetchColumn(), true);
        $q->closeCursor();

        return is_array($box) ? $box : null;
    }

    public function setMailbox(string $username, ?array $box): void
    {
        $this->pdo->prepare('DELETE FROM fd_mailbox WHERE username = ?')->execute([$username]);
        if ($box !== null) {
            $this->pdo->prepare('INSERT INTO fd_mailbox (username, value) VALUES (?, ?)')->execute([$username, json_encode($box)]);
        }
    }

    /**
     * Versandeinstellung fuer eine Person: mit hinterlegtem Postfach die eigene Adresse als Absender, sonst die
     * der Firma. Das Passwort gilt nur fuer den Server, fuer den es eingegeben wurde.
     */
    public function senderFor(?array $company, string $username): ?array
    {
        $box = $company ? $this->mailbox($username) : null;
        if (!$box || ($box['host'] ?? '') !== ($company['host'] ?? '')) {
            return $company;
        }
        $q = $this->pdo->prepare('SELECT email FROM principals WHERE uri = ?');
        $q->execute(["principals/$username"]);
        $from = Mailer::address((string) $q->fetchColumn());
        $q->closeCursor();
        $password = $this->decrypt((string) $box['password']);

        return $from === null || $password === '' ? $company : ['from' => $from, 'user' => $box['user'], 'password' => $password] + $company;
    }

    public function encrypt(string $plain): string
    {
        if ($plain === '') {
            return '';
        }
        $iv = random_bytes(12);
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', $this->key(true), OPENSSL_RAW_DATA, $iv, $tag);

        return base64_encode($iv . $tag . $cipher);
    }

    /** Leer, wenn der Schluessel fehlt oder nicht passt. */
    public function decrypt(string $stored): string
    {
        $raw = (string) base64_decode($stored, true);
        $key = $this->key(false);
        if (strlen($raw) < 29 || $key === '') {
            return '';
        }

        return (string) openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
    }

    private function key(bool $create): string
    {
        $file = $this->configDir . '/' . self::KEY_FILE;
        if (!is_file($file)) {
            if (!$create) {
                return '';
            }
            $old = umask(0077);
            $handle = @fopen($file, 'x');
            umask($old);
            if ($handle) {
                fwrite($handle, bin2hex(random_bytes(32)));
                fclose($handle);
            } elseif (!is_file($file)) {
                throw new \RuntimeException('Der Konfigurationsordner ist nicht beschreibbar; das Passwort kann nicht sicher gespeichert werden.');
            }
        }

        return (string) hex2bin(trim((string) file_get_contents($file)));
    }

    /** CSS fuer die Firmenfarbe, hell und dunkel; leer ohne eigene Farbe. */
    public function css(): string
    {
        $color = $this->get('color');
        if (!preg_match('/^#[0-9a-f]{6}$/', $color)) {
            return '';
        }
        $rgb = array_map('hexdec', str_split(substr($color, 1), 2));
        $on = static function (array $c): string {
            [$r, $g, $b] = array_map(static fn ($v) => ($v /= 255) <= 0.04045 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4, $c);

            return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b > 0.3 ? '#0E2035' : '#FFFFFF';
        };
        // Im dunklen Design heller, damit Verweise lesbar bleiben.
        $light = array_map(static fn ($v) => (int) round($v + (255 - $v) * 0.45), $rgb);

        return ':root.theme-light{--accent:' . $color . ';--on-accent:' . $on($rgb) . "}\n"
            . ':root.theme-dark{--accent:' . sprintf('#%02x%02x%02x', ...$light) . ';--on-accent:' . $on($light) . "}\n";
    }

    /** Nur Rasterbilder; SVG ist wegen moeglicher Skripte ausgeschlossen. @return string MIME-Typ */
    public static function imageType(string $data): string
    {
        $info = strlen($data) <= self::LOGO_BYTES ? @getimagesizefromstring($data) : false;
        if (!$info || !in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP], true) || $info[0] > 2000 || $info[1] > 2000) {
            throw new \InvalidArgumentException('Logo: PNG, JPEG oder WebP bis 200 KB und 2000 Pixel.');
        }

        return image_type_to_mime_type($info[2]);
    }
}
