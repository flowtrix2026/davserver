<?php
declare(strict_types=1);

// Oeffentlicher Nur-Lese-Feed; nur fuer ausdruecklich freigeschaltete Kalender.
ini_set('display_errors', '0');
$config = require dirname(__DIR__) . '/src/bootstrap.php';

$tenant = FlowDAV\Tenant::forHost($config, $_SERVER['HTTP_HOST'] ?? '');
if (!$tenant || !FlowDAV\Transport::allowed($config) || ($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') {
    http_response_code(404);
    exit;
}
try {
    $ics = FlowDAV\Feed::ics($tenant->connect(), is_string($_GET['t'] ?? null) ? $_GET['t'] : '');
} catch (\Throwable $e) {
    error_log('FlowDAV: ' . get_class($e) . ': ' . $e->getMessage());
    http_response_code(500);
    exit;
}
if ($ics === null) {
    http_response_code(404);
    exit;
}
header('Content-Type: text/calendar; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=300');
header('X-Robots-Tag: noindex');
echo $ics;
