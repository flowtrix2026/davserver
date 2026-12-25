<?php
declare(strict_types=1);

// Einziger DAV-Einstiegspunkt. Baikal bleibt unveraendert; wir nutzen nur dessen Bibliotheken.
ini_set('display_errors', '0');
$config = require dirname(__DIR__) . '/src/bootstrap.php';

$tenant = FlowDAV\Tenant::forHost($config, $_SERVER['HTTP_HOST'] ?? '');
if (!$tenant) {
    http_response_code(404);
    exit;
}
$ip = $_SERVER['REMOTE_ADDR'] ?? '';
$https = FlowDAV\Transport::isHttps();
// Basic-Anmeldung nur ueber HTTPS; Ausnahme ausschliesslich lokal zum Testen.
if (!FlowDAV\Transport::allowed($config)) {
    http_response_code(403);
    exit('HTTPS erforderlich');
}
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'");
if ($https) {
    header('Strict-Transport-Security: max-age=31536000');
}

try {
    FlowDAV\Dav\ServerFactory::create($tenant, $tenant->connect(), $ip, $_SERVER['SCRIPT_NAME'] . '/')->start();
} catch (\Throwable $e) {
    error_log('FlowDAV: ' . get_class($e) . ': ' . $e->getMessage());
    http_response_code(500);
}
