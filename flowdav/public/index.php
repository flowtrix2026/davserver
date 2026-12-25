<?php
declare(strict_types=1);

// Weboberflaeche. Alle Seiten laufen hier durch; Adressen ueber ?p=, ohne Rewrite-Regeln.
ini_set('display_errors', '0');
// Ersteinrichtung nur im Installationspaket und nur, solange es noch keine Konfiguration gibt.
$root = dirname(__DIR__);
if (!getenv('FLOWDAV_CONFIG') && !file_exists("$root/config/flowdav.php") && !file_exists(dirname($root) . '/config/flowdav.php') && is_file("$root/vendor/autoload.php")) {
    spl_autoload_register(static function (string $class) use ($root): void {
        if (str_starts_with($class, 'FlowDAV\\')) {
            require "$root/src/" . str_replace('\\', '/', substr($class, 8)) . '.php';
        }
    });
    try {
        FlowDAV\Setup::run($root);
    } catch (\Throwable $e) {
        error_log('FlowDAV Einrichtung: ' . get_class($e) . ': ' . $e->getMessage());
        http_response_code(500);
        echo 'Interner Fehler';
    }
    exit;
}
$config = require dirname(__DIR__) . '/src/bootstrap.php';

try {
    (new FlowDAV\Web\App($config))->run();
} catch (\Throwable $e) {
    error_log('FlowDAV: ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
    http_response_code(500);
    echo 'Interner Fehler';
}
