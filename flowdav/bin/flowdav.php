<?php
// Verwaltung auf der Kommandozeile:
//   php bin/flowdav.php <host> setup <benutzer> <email>        Schema anlegen, ersten Superadmin anlegen
//   php bin/flowdav.php <host> passwort <benutzer>             Passwort neu setzen
//   php bin/flowdav.php <host> backup <datei>                  Mandant sichern
//   php bin/flowdav.php <host> restore <datei> [--ersetzen]    Mandant wiederherstellen
//   php bin/flowdav.php <host> sicherung <ordner> [--tage=30] [--mail=adresse]
//                                                              Sicherung mit Datum, alte entfernen (Cron);
//                                                              --mail verschickt sie, nur verschluesselt
//   php bin/flowdav.php <host> aktualisieren                   neue Tabellen nach einem Update anlegen
//   php bin/flowdav.php <host> zeitdienst                      Erinnerungs-Mails und Abos (Cron)
// Sicherungen werden verschluesselt, wenn config/sicherung-schluessel.txt (oder FLOWDAV_BACKUP_KEY) gesetzt ist.
//   php bin/flowdav.php <host> uebernehmen [--probelauf]       bestehende Baikal-Benutzer uebernehmen
// Passwoerter werden von der Standardeingabe gelesen, nie als Argument uebergeben.
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$config = require dirname(__DIR__) . '/src/bootstrap.php';
[, $host, $command] = $argv + [null, '', ''];
$args = array_slice($argv, 3);

$password = static function (): string {
    $tty = function_exists('stream_isatty') && stream_isatty(STDIN);
    fwrite(STDERR, 'Passwort (12 bis 72 Zeichen): ');
    if ($tty) {
        shell_exec('stty -echo');
    }
    $value = rtrim((string) fgets(STDIN), "\r\n");
    if ($tty) {
        shell_exec('stty echo');
        fwrite(STDERR, "\n");
    }

    return $value;
};
// Der Webordner heisst je nach Hosting public oder public_html. Fehlt einer, gibt realpath()
// false zurueck; ein leerer Vergleichswert haette jedes Ziel abgelehnt.
$inWebFolder = static function (string $file): bool {
    $target = realpath(dirname($file)) . '/';
    foreach (['public', 'public_html'] as $name) {
        $web = realpath(dirname(__DIR__) . "/$name");
        if ($web !== false && str_starts_with($target, "$web/")) {
            return true;
        }
    }

    return false;
};
$report = static function (array $counts): void {
    foreach (array_filter($counts) as $table => $rows) {
        echo "  $table: $rows\n";
    }
};

try {
    $tenant = FlowDAV\Tenant::forHost($config, $host) ?? throw new RuntimeException('Unbekannter Host');
    $pdo = $tenant->connect();
    $key = (string) getenv('FLOWDAV_BACKUP_KEY');
    // Ohne Variable: Schluesseldatei neben der Konfiguration, damit er nicht in der Cron-Zeile steht.
    $keyFile = $config['config_dir'] . '/sicherung-schluessel.txt';
    if ($key === '' && is_file($keyFile)) {
        $key = trim((string) file_get_contents($keyFile));
        // Eine leere oder unlesbare Datei darf nie zu einer unverschluesselten Sicherung fuehren.
        if ($key === '') {
            throw new RuntimeException('config/sicherung-schluessel.txt ist leer oder nicht lesbar');
        }
    }
    if ($key !== '' && strlen($key) < 16) {
        throw new RuntimeException('Der Sicherungsschluessel braucht mindestens 16 Zeichen');
    }
    switch ($command) {
        case 'aktualisieren':
            FlowDAV\Schema::ensure($pdo, $config['schema_dir'], $tenant->name);
            echo "Datenbank ist aktuell.\n";
            break;
        case 'setup':
            [$name, $email] = $args + [null, null];
            if (!$name || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException('Benutzername und E-Mail-Adresse angeben');
            }
            FlowDAV\Schema::ensure($pdo, $config['schema_dir'], $tenant->name);
            if ((int) $pdo->query('SELECT COUNT(*) FROM fd_users')->fetchColumn() > 0) {
                throw new RuntimeException('Es gibt bereits Benutzer; setup ist nur fuer die erste Einrichtung');
            }
            $secret = $password();
            if (strlen($secret) > 72) {
                throw new RuntimeException('Passwort ist zu lang');
            }
            (new FlowDAV\Admin($pdo))->createUser(null, $name, $secret, 'superadmin', $name, $email);
            echo "Superadmin $name angelegt.\n";
            break;
        case 'passwort':
            (new FlowDAV\Admin($pdo))->setPassword(null, $args[0] ?? '', $password());
            echo "Passwort gesetzt.\n";
            break;
        case 'export':
            [$name, $file] = $args + ['', ''];
            if ($file === '' || $inWebFolder($file)) {
                throw new RuntimeException('Benutzer und Zieldatei ausserhalb des Webordners angeben');
            }
            $old = umask(0077);
            (new FlowDAV\UserData($pdo))->export($name, $file);
            umask($old);
            FlowDAV\Audit::log($pdo, 'system', 'user_export', $name);
            echo "Exportiert: $file\n";
            break;
        case 'zeitdienst':
            // Alle 5 bis 15 Minuten per Cron: Erinnerungen verschicken, Abos auffrischen.
            $mail = $tenant->mail($pdo);
            if ($mail) {
                $zone = new DateTimeZone($config['tenants'][$tenant->host]['timezone'] ?? 'Europe/Berlin');
                echo (new FlowDAV\Reminders($pdo, $mail, $zone))->run() . " Erinnerungen verschickt.\n";
            }
            echo (new FlowDAV\Subscriptions($pdo, !empty($config['allow_local_subscriptions'])))->refreshStale() . " Abos aktualisiert.\n";
            break;
        case 'sicherung':
        case 'backup':
            $file = $args[0] ?? throw new RuntimeException('Ziel angeben');
            $rotate = $command === 'sicherung';
            if ($rotate) {
                if (!is_dir($file)) {
                    throw new RuntimeException('Zielordner fehlt');
                }
                $folder = realpath($file);
                $file = "$folder/{$tenant->host}-" . date('Ymd-His') . '.fdbackup';
            }
            if ($inWebFolder($file)) {
                throw new RuntimeException('Sicherungen gehoeren nicht in den Webordner');
            }
            $report(FlowDAV\Backup::create($pdo, $config['schema_dir'], $file, $key));
            try {
                FlowDAV\Audit::log($pdo, 'system', 'backup_created', basename($file));
            } catch (PDOException) {
                // Reine Baikal-Datenbank vor der Uebernahme: noch kein Protokoll.
            }
            echo "Gesichert: $file\n";
            if ($rotate && FlowDAV\Schema::current($pdo)) {
                (new FlowDAV\Trash($pdo))->purge();
            }
            if ($rotate) {
                $days = 30;
                foreach ($args as $a) {
                    if (preg_match('/^--tage=([1-9]\d{0,3})$/', $a, $m)) {
                        $days = (int) $m[1];
                    }
                }
                // Nur eigene, datierte Dateien dieses Mandanten entfernen.
                foreach (glob("$folder/{$tenant->host}-????????-??????.fdbackup") as $old) {
                    if (filemtime($old) < time() - $days * 86400) {
                        unlink($old);
                        echo "Entfernt: " . basename($old) . "\n";
                    }
                }
                // Erst jetzt verschicken: die Datei liegt schon sicher auf dem Server.
                foreach (preg_grep('/^--mail=/', $args) as $a) {
                    $to = FlowDAV\Mailer::address(substr($a, 7)) ?? throw new RuntimeException('Ungueltige Adresse bei --mail');
                    if ($key === '') {
                        throw new RuntimeException('Versand nur verschluesselt: config/sicherung-schluessel.txt anlegen oder FLOWDAV_BACKUP_KEY setzen');
                    }
                    $mail = $tenant->mail($pdo) ?? throw new RuntimeException('E-Mail-Versand ist nicht eingerichtet');
                    if (filesize($file) > 15 * 1024 * 1024) {
                        throw new RuntimeException('Sicherung ist groesser als 15 MB und wird nicht per E-Mail verschickt');
                    }
                    (new FlowDAV\Mailer($mail))->send($to, "FlowDAV Sicherung {$tenant->host} " . date('d.m.Y'),
                        "Im Anhang die verschluesselte Sicherung von {$tenant->host}.\n\nZum Wiederherstellen brauchst du den Schluessel (FLOWDAV_BACKUP_KEY). Er steht nicht in dieser E-Mail.",
                        null, null, [basename($file), (string) file_get_contents($file)]);
                    echo "Verschickt an $to\n";
                }
            }
            break;
        case 'restore':
            $report(FlowDAV\Backup::restore($pdo, $config['schema_dir'], $tenant->name, $args[0] ?? '', in_array('--ersetzen', $args, true), $key));
            FlowDAV\Audit::log($pdo, 'system', 'restored', basename($args[0]));
            echo "Wiederhergestellt.\n";
            break;
        case 'uebernehmen':
            $result = FlowDAV\Migration::run($pdo, $config['schema_dir'], $tenant->name, in_array('--probelauf', $args, true));
            foreach ($result['users'] as $name => $secret) {
                echo "  $name" . ($secret === null ? ' (wuerde uebernommen)' : "  neues Passwort: $secret") . "\n";
            }
            echo count($result['users']) . " Benutzer" . ($result['skipped'] ? ', uebersprungen: ' . implode(', ', $result['skipped']) : '') . "\n";
            break;
        default:
            throw new RuntimeException('Befehle: setup, aktualisieren, zeitdienst, export, passwort, sicherung, backup, restore, uebernehmen');
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'Fehler: ' . $e->getMessage() . "\n");
    exit(1);
}
