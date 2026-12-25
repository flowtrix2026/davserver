<?php
declare(strict_types=1);

namespace FlowDAV;

use PDO;
use Sabre\VObject;

/**
 * Fremde Kalender (ICS) nur lesend abonnieren. Der Server ruft die Adresse ab, daher streng:
 * nur https, nur oeffentliche IP-Adressen (fest verbunden), keine Weiterleitungen, Groessen- und Zeitgrenze.
 */
final class Subscriptions
{
    public const MAX = 5;
    private const MAX_BYTES = 2_000_000;

    /** @param bool $allowLocal nur fuer Tests: http://127.0.0.1 zulassen (Konfiguration 'allow_local_subscriptions') */
    public function __construct(private readonly PDO $pdo, private readonly bool $allowLocal = false)
    {
    }

    public static function publicIp(string $ip): bool
    {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }
        // Zusaetzlich: Carrier-NAT, Multicast und in IPv6 eingepackte IPv4-Adressen.
        if (preg_match('/^(100\.(6[4-9]|[7-9]\d|1[01]\d|12[0-7])\.|2(2[4-9]|[3-5]\d)\.)/', $ip)) {
            return false;
        }

        return !str_contains($ip, ':') || !preg_match('/^(::|64:ff9b:|2002:|ff)/i', $ip);
    }

    public function fetch(string $url): string
    {
        $url = preg_replace('#^webcal://#i', 'https://', trim($url));
        $p = parse_url($url);
        $scheme = strtolower($p['scheme'] ?? '');
        $host = strtolower($p['host'] ?? '');
        $local = $this->allowLocal && $scheme === 'http' && $host === '127.0.0.1';
        if (!$local && ($scheme !== 'https' || $host === '' || isset($p['user']) || isset($p['pass']) || (isset($p['port']) && $p['port'] !== 443))) {
            throw new \RuntimeException('Nur https-Adressen ohne Zugangsdaten');
        }
        $options = [];
        if (!$local) {
            $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);
            if (!$ips || array_filter($ips, static fn ($ip) => !self::publicIp($ip))) {
                throw new \RuntimeException('Adresse nicht erreichbar oder nicht erlaubt');
            }
            $options[CURLOPT_RESOLVE] = ["$host:443:{$ips[0]}"];
        }
        $body = '';
        $curl = curl_init($url);
        curl_setopt_array($curl, $options + [
            CURLOPT_FOLLOWLOCATION => false, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 10, CURLOPT_PROXY => '',
            CURLOPT_PROTOCOLS => $local ? CURLPROTO_HTTP : CURLPROTO_HTTPS, CURLOPT_USERAGENT => 'FlowDAV',
            CURLOPT_WRITEFUNCTION => static function ($c, string $chunk) use (&$body): int {
                $body .= $chunk;

                return strlen($body) > self::MAX_BYTES ? 0 : strlen($chunk);
            },
        ]);
        $ok = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        if (!$ok || $status !== 200) {
            throw new \RuntimeException($status >= 300 && $status < 400 ? 'Die Adresse leitet weiter; bitte die Zieladresse eintragen' : 'Abruf fehlgeschlagen');
        }
        try {
            $cal = VObject\Reader::read($body, VObject\Reader::OPTION_FORGIVING);
        } catch (\Throwable) {
            throw new \RuntimeException('Das ist kein Kalender (ICS)');
        }
        if ($cal->name !== 'VCALENDAR') {
            throw new \RuntimeException('Das ist kein Kalender (ICS)');
        }

        return $body;
    }

    public function refresh(int $id): bool
    {
        $q = $this->pdo->prepare('SELECT url FROM fd_sub WHERE id = ?');
        $q->execute([$id]);
        $url = (string) $q->fetchColumn();
        $q->closeCursor();
        try {
            $data = $this->fetch($url);
            $u = $this->pdo->prepare("UPDATE fd_sub SET data = ?, fetched = ?, error = '' WHERE id = ?");
            $u->bindValue(1, $data, PDO::PARAM_LOB);
            $u->bindValue(2, time(), PDO::PARAM_INT);
            $u->bindValue(3, $id, PDO::PARAM_INT);
            $u->execute();

            return true;
        } catch (\RuntimeException $e) {
            $this->pdo->prepare('UPDATE fd_sub SET fetched = ?, error = ? WHERE id = ?')->execute([time(), mb_substr($e->getMessage(), 0, 100), $id]);

            return false;
        }
    }

    public function refreshStale(int $age = 21600): int
    {
        $q = $this->pdo->prepare('SELECT id FROM fd_sub WHERE fetched < ?');
        $q->execute([time() - $age]);
        $ids = $q->fetchAll(PDO::FETCH_COLUMN);
        foreach ($ids as $id) {
            $this->refresh((int) $id);
        }

        return count($ids);
    }
}
