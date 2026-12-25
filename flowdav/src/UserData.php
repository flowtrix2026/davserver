<?php
declare(strict_types=1);

namespace FlowDAV;

use PDO;

/** Alles, was zu einem Konto gehoert: als ZIP herausgeben. */
final class UserData
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /** Schreibt ein ZIP nach $file: eigene Kalender, Adressbuecher und Kontodaten. Keine Passwoerter oder Schluessel. */
    public function export(string $username, string $file): void
    {
        $rows = function (string $sql, array $args): array {
            $q = $this->pdo->prepare($sql);
            $q->execute($args);

            return array_map(static fn ($r) => array_map(static fn ($v) => is_resource($v) ? stream_get_contents($v) : $v, $r), $q->fetchAll());
        };
        $account = $rows('SELECT u.username, u.role, u.active, p.displayname, p.email FROM fd_users u JOIN principals p ON p.uri = ? WHERE u.username = ?', ["principals/$username", $username]);
        if (!$account) {
            throw new \InvalidArgumentException('Unbekannter Benutzer');
        }
        $zip = new \ZipArchive();
        if ($zip->open($file, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \RuntimeException('Export konnte nicht angelegt werden');
        }
        $json = static fn ($v) => json_encode($v, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        $zip->addFromString('konto.json', $json([
            'konto' => $account[0],
            'einstellungen' => $rows('SELECT name, value FROM fd_pref WHERE username = ?', [$username]),
            'abos' => $rows('SELECT name, url FROM fd_sub WHERE username = ?', [$username]),
            'buchungslinks' => $rows('SELECT title, duration, days, hfrom, hto FROM fd_booking WHERE username = ?', [$username]),
            'app_passwoerter' => $rows('SELECT label, created FROM fd_apppw WHERE username = ?', [$username]),
            'protokoll' => $rows('SELECT ts, action, target FROM fd_audit WHERE actor = ? ORDER BY ts', [$username]),
            'papierkorb' => $rows('SELECT ts, title, colname, data FROM fd_trash WHERE owner = ?', ["principals/$username"]),
        ]));
        foreach ($rows('SELECT calendarid, uri, displayname FROM calendarinstances WHERE principaluri = ? AND access = 1', ["principals/$username"]) as $c) {
            foreach ($rows('SELECT uri, calendardata FROM calendarobjects WHERE calendarid = ?', [$c['calendarid']]) as $o) {
                $zip->addFromString('kalender/' . self::safe($c['displayname'] ?: $c['uri']) . '-' . (int) $c['calendarid'] . '/' . self::safe($o['uri']), $o['calendardata']);
            }
        }
        foreach ($rows('SELECT id, uri, displayname FROM addressbooks WHERE principaluri = ?', ["principals/$username"]) as $b) {
            foreach ($rows('SELECT uri, carddata FROM cards WHERE addressbookid = ?', [$b['id']]) as $o) {
                $zip->addFromString('kontakte/' . self::safe($b['displayname'] ?: $b['uri']) . '-' . (int) $b['id'] . '/' . self::safe($o['uri']), $o['carddata']);
            }
        }
        if (!$zip->close()) {
            throw new \RuntimeException('Export konnte nicht geschrieben werden');
        }
    }

    /** Dateiname im ZIP ohne Pfadanteile. */
    private static function safe(string $name): string
    {
        return ltrim(preg_replace('/[^\p{L}\p{N}._ -]+/u', '_', $name) ?? 'datei', '.') ?: 'datei';
    }
}
