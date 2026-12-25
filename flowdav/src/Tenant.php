<?php
declare(strict_types=1);

namespace FlowDAV;

use PDO;

/** Ein Mandant = ein Host, eine eigene Datenbank, ein eigener DB-Benutzer. */
final class Tenant
{
    private function __construct(public readonly string $host, public readonly string $name, private readonly array $db, private readonly string $configDir)
    {
    }

    /** Nur exakte Treffer in der Konfigurationsliste; sonst null. */
    public static function forHost(array $config, string $host): ?self
    {
        $host = strtolower($host);
        // Clients duerfen den Port mitsenden; verglichen wird nur der Name.
        if (!preg_match('/^([a-z0-9.-]+)(?::[0-9]{1,5})?$/D', $host, $m)) {
            return null;
        }
        $host = $m[1];
        $t = $config['tenants'][$host] ?? null;

        return $t ? new self($host, $t['name'], $t, (string) ($config['config_dir'] ?? '')) : null;
    }

    public function zone(): string
    {
        return $this->db['timezone'] ?? 'Europe/Berlin';
    }

    public function settings(PDO $pdo): Settings
    {
        return new Settings($pdo, $this->configDir);
    }

    /** Aus der Oberflaeche, sonst aus der Konfigurationsdatei. */
    public function mail(PDO $pdo): ?array
    {
        return $this->settings($pdo)->overlay($this->db)['mail'] ?? null;
    }

    public function connect(): PDO
    {
        $pdo = new PDO($this->db['dsn'], $this->db['user'] ?? null, $this->db['password'] ?? null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
            $pdo->exec('SET NAMES utf8mb4');
        }

        return $pdo;
    }
}
