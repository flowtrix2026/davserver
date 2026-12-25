<?php
declare(strict_types=1);

namespace FlowDAV;

/**
 * Ersteinrichtung im Browser. Nur solange keine Konfiguration existiert, nur ueber HTTPS (oder lokal) und nur
 * mit dem Schluessel aus config/setup-schluessel.txt - den kann nur lesen, wer Zugriff auf die Dateien hat.
 */
final class Setup
{
    public static function run(string $root): void
    {
        header("Content-Security-Policy: default-src 'none'; style-src 'self'; font-src 'self'; img-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store');
        header('Content-Type: text/html; charset=utf-8');
        $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        if (!$https && !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
            http_response_code(403);
            echo 'Die Einrichtung geht nur über HTTPS.';

            return;
        }
        if (!preg_match('/^([a-z0-9.-]{1,190})(?::\d{1,5})?$/D', strtolower($_SERVER['HTTP_HOST'] ?? ''), $m)) {
            http_response_code(400);

            return;
        }
        $host = $m[1];
        $keyFile = "$root/config/setup-schluessel.txt";
        if (!is_file($keyFile)) {
            $old = umask(0077);
            $made = (is_dir("$root/config") || @mkdir("$root/config", 0700)) && @file_put_contents($keyFile, bin2hex(random_bytes(16)) . "\n", LOCK_EX);
            umask($old);
            if (!$made) {
                self::page('<p class="notice error">Der Ordner <code>config</code> ist nicht beschreibbar. Bitte Rechte anpassen und neu laden.</p>');

                return;
            }
        }
        $error = null;
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            $in = array_map(static fn ($v) => is_string($v) ? trim($v) : '', $_POST);
            try {
                if (!hash_equals(trim((string) file_get_contents($keyFile)), $in['key'] ?? '')) {
                    throw new \InvalidArgumentException('Der Einrichtungsschlüssel stimmt nicht.');
                }
                self::install($root, $host, $in, $https);
                unlink($keyFile);
                self::page('<p class="notice">Fertig. <a href="/">Jetzt anmelden</a></p>');

                return;
            } catch (\InvalidArgumentException $e) {
                $error = $e->getMessage();
            } catch (\PDOException $e) {
                error_log('FlowDAV Einrichtung: ' . $e->getMessage());
                $error = 'Die Datenbank ist mit diesen Angaben nicht erreichbar.';
            }
            http_response_code(400);
        }
        $h = static fn (string $v) => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
        $field = static fn (string $name, string $label, string $type = 'text', string $value = '') => '<label>' . $label . '<input type="' . $type . '" name="' . $name . '" value="' . $h($type === 'password' ? '' : ($_POST[$name] ?? $value)) . '" autocomplete="off"></label>';
        self::page(($error ? '<p class="notice error" role="alert">' . $h($error) . '</p>' : '')
            . '<p>Adresse dieser Installation: <strong>' . $h($host) . '</strong></p>'
            . '<form method="post" action="/" class="stack">'
            . $field('key', 'Einrichtungsschlüssel (steht in der Datei <code>config/setup-schluessel.txt</code>)', 'password')
            . $field('tenant', 'Name der Firma')
            . '<label>Datenbank<select name="db"><option value="mysql">MySQL / MariaDB</option><option value="sqlite">SQLite (eine Datei, für kleine Teams)</option></select></label>'
            . $field('dbhost', 'Datenbank-Server', 'text', 'localhost') . $field('dbname', 'Datenbank-Name') . $field('dbuser', 'Datenbank-Benutzer') . $field('dbpass', 'Datenbank-Passwort', 'password')
            . $field('admin', 'Benutzername des Administrators (klein, ohne Leerzeichen)') . $field('email', 'E-Mail des Administrators', 'email')
            . $field('password', 'Passwort des Administrators (mindestens 12 Zeichen)', 'password') . $field('password2', 'Passwort wiederholen', 'password')
            . '<div><button class="primary">Einrichten</button></div></form>');
    }

    private static function install(string $root, string $host, array $in, bool $https): void
    {
        $tenant = $in['tenant'] ?? '';
        $email = $in['email'] ?? '';
        $password = (string) ($_POST['password'] ?? '');
        if ($tenant === '' || mb_strlen($tenant) > 80 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('Bitte Firmenname und gültige E-Mail-Adresse angeben.');
        }
        if (!preg_match('/^[a-z0-9][a-z0-9._-]{1,63}$/', $in['admin'] ?? '')) {
            throw new \InvalidArgumentException('Der Benutzername passt nicht.');
        }
        if (strlen($password) < 12 || strlen($password) > 72 || $password !== ($_POST['password2'] ?? '')) {
            throw new \InvalidArgumentException('Passwort: 12 bis 72 Zeichen, zweimal gleich.');
        }
        if (($in['db'] ?? '') === 'sqlite') {
            $dir = "$root/data";
            if (!is_dir($dir) && !@mkdir($dir, 0700)) {
                throw new \InvalidArgumentException('Der Ordner data lässt sich nicht anlegen.');
            }
            file_put_contents("$dir/.htaccess", "Require all denied\n");
            $db = ['dsn' => "sqlite:$dir/" . bin2hex(random_bytes(8)) . '.sqlite'];
        } else {
            if (!preg_match('/^[A-Za-z0-9.-]{1,190}$/D', $in['dbhost'] ?? '') || !preg_match('/^[A-Za-z0-9_$-]{1,64}$/D', $in['dbname'] ?? '')) {
                throw new \InvalidArgumentException('Datenbank-Server oder -Name passt nicht.');
            }
            $db = ['dsn' => "mysql:host={$in['dbhost']};dbname={$in['dbname']};charset=utf8mb4", 'user' => $in['dbuser'] ?? '', 'password' => (string) ($_POST['dbpass'] ?? '')];
        }
        $pdo = new \PDO($db['dsn'], $db['user'] ?? null, $db['password'] ?? null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC, \PDO::ATTR_EMULATE_PREPARES => false]);
        require_once "$root/vendor/autoload.php";
        Schema::ensure($pdo, "$root/db", $tenant);
        if ((int) $pdo->query('SELECT COUNT(*) FROM fd_users')->fetchColumn() > 0) {
            throw new \InvalidArgumentException('In dieser Datenbank gibt es schon Benutzer. Bitte eine leere Datenbank verwenden.');
        }
        // Erst pruefen, dass sich die Konfiguration anlegen laesst (nie ueberschreiben), dann den Benutzer anlegen.
        $old = umask(0077);
        $file = @fopen("$root/config/flowdav.php", 'x');
        umask($old);
        if (!$file) {
            throw new \InvalidArgumentException('Die Konfiguration kann nicht geschrieben werden.');
        }
        try {
            (new Admin($pdo))->createUser(null, $in['admin'], $password, 'superadmin', $in['admin'], $email);
            $entry = ['name' => $tenant] + $db + ['url' => ($https ? 'https' : 'http') . '://' . strtolower($_SERVER['HTTP_HOST'])];
            fwrite($file, "<?php\n// Von der Einrichtung im Browser erzeugt. E-Mail ('mail') laut INSTALLATION.md ergaenzen.\nreturn [\n"
                . "    'vendor_autoload' => __DIR__ . '/../vendor/autoload.php',\n    'schema_dir' => __DIR__ . '/../db',\n"
                . "    'allow_insecure_loopback' => " . ($https ? 'false' : 'true') . ",\n    'tenants' => " . var_export([$host => $entry], true) . ",\n];\n");
            fclose($file);
        } catch (\Throwable $e) {
            fclose($file);
            unlink("$root/config/flowdav.php");
            throw $e;
        }
    }

    private static function page(string $body): void
    {
        echo '<!doctype html><html lang="de" class="theme-light"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            . '<title>Einrichtung · FlowDAV</title><link rel="stylesheet" href="/app.css"></head><body><main class="center"><section class="card"><h1>FlowDAV einrichten</h1>' . $body . '</section></main></body></html>';
    }
}
