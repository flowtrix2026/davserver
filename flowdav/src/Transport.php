<?php
declare(strict_types=1);

namespace FlowDAV;

/** HTTPS ist Pflicht; unverschluesselt nur lokal und nur, wenn die Konfiguration es erlaubt. */
final class Transport
{
    public static function isHttps(): bool
    {
        return !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    }

    public static function allowed(array $config): bool
    {
        return self::isHttps() || (($config['allow_insecure_loopback'] ?? false)
            && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true));
    }
}
