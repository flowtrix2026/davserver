<?php
declare(strict_types=1);

/** Laedt die Konfiguration (ausserhalb des Webroots) und die Klassen. */
// Installationspaket: config/ neben src/; Projektordner: eine Ebene darueber.
$configFile = getenv('FLOWDAV_CONFIG') ?: (is_file(dirname(__DIR__) . '/config/flowdav.php')
    ? dirname(__DIR__) . '/config/flowdav.php' : dirname(__DIR__, 2) . '/config/flowdav.php');
if (!is_file($configFile)) {
    error_log('FlowDAV: Konfiguration fehlt');
    http_response_code(500);
    exit;
}
$config = require $configFile;
$config['config_dir'] = dirname($configFile);
require $config['vendor_autoload'];

spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'FlowDAV\\')) {
        require __DIR__ . '/' . str_replace('\\', '/', substr($class, 8)) . '.php';
    }
});

return $config;
