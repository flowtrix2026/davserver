<?php
declare(strict_types=1);

namespace FlowDAV\Web;

use Sabre\VObject;

/** CSV (Outlook, Excel; deutsch oder englisch) in vCards uebersetzen. */
final class CsvImport
{
    private const COLUMNS = [
        'given' => ['vorname', 'first name', 'given name'],
        'family' => ['nachname', 'last name', 'family name', 'surname'],
        'name' => ['name', 'anzeigename', 'display name', 'full name'],
        'org' => ['firma', 'unternehmen', 'company', 'organization', 'organisation'],
        'email' => ['e-mail', 'email', 'e-mail-adresse', 'e-mail address', 'e-mail 1 - value'],
        'email2' => ['e-mail 2: adresse', 'e-mail 2 address', 'e-mail 2 - value'],
        'phone' => ['telefon', 'telefon geschäftlich', 'business phone', 'phone', 'phone 1 - value'],
        'mobile' => ['mobiltelefon', 'mobil', 'handy', 'mobile phone', 'mobile'],
        'street' => ['straße', 'strasse', 'straße geschäftlich', 'business street', 'street'],
        'zip' => ['plz', 'postleitzahl', 'postleitzahl geschäftlich', 'business postal code', 'zip', 'postal code'],
        'city' => ['ort', 'stadt', 'ort geschäftlich', 'business city', 'city'],
        'country' => ['land', 'land/region geschäftlich', 'business country/region', 'country'],
        'note' => ['notizen', 'notiz', 'notes', 'note'],
    ];

    public static function toVcf(string $data): string
    {
        if ($data === '' || strlen($data) > Transfer::MAX_BYTES) {
            throw new SaveError('Die Datei ist leer oder größer als 2 MB.', 400);
        }
        if (!mb_check_encoding($data, 'UTF-8')) {
            $data = mb_convert_encoding($data, 'UTF-8', 'Windows-1252');
        }
        $data = preg_replace('/^\xEF\xBB\xBF/', '', $data);
        $first = strtok($data, "\r\n") ?: '';
        $separator = substr_count($first, ';') > substr_count($first, ',') ? ';' : (str_contains($first, "\t") ? "\t" : ',');
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $data);
        rewind($stream);
        $header = array_map(static fn ($h) => mb_strtolower(trim((string) $h)), fgetcsv($stream, null, $separator, '"', '') ?: []);
        $map = [];
        foreach (self::COLUMNS as $field => $names) {
            foreach ($names as $n) {
                if (($i = array_search($n, $header, true)) !== false) {
                    $map[$field] = $i;
                    break;
                }
            }
        }
        if (!array_intersect_key($map, array_flip(['given', 'family', 'name', 'org', 'email']))) {
            throw new SaveError('Keine bekannte Spaltenüberschrift gefunden (z. B. Vorname, Nachname, Firma, E-Mail).', 400);
        }
        $out = '';
        $rows = 0;
        while (($row = fgetcsv($stream, null, $separator, '"', '')) !== false) {
            $v = [];
            foreach (self::COLUMNS as $field => $unused) {
                $v[$field] = isset($map[$field]) ? trim((string) ($row[$map[$field]] ?? '')) : '';
            }
            $full = trim($v['given'] . ' ' . $v['family']) ?: ($v['name'] ?: ($v['org'] ?: $v['email']));
            if ($full === '') {
                continue;
            }
            if (++$rows > 1000) {
                throw new SaveError('Mehr als 1000 Zeilen.', 400);
            }
            // Stabile Kennung: erneuter Import derselben Zeile erzeugt keine Dublette.
            $card = new VObject\Component\VCard(['VERSION' => '3.0', 'UID' => 'csv-' . sha1(implode("\0", $v)), 'FN' => $full]);
            $card->add('N', [$v['family'], $v['given'], '', '', '']);
            if ($v['org'] !== '') {
                $card->add('ORG', [$v['org']]);
            }
            foreach (['email', 'email2'] as $k) {
                if ($v[$k] !== '') {
                    $card->add('EMAIL', $v[$k], ['TYPE' => 'INTERNET']);
                }
            }
            foreach (['phone' => 'WORK', 'mobile' => 'CELL'] as $k => $type) {
                if ($v[$k] !== '') {
                    $card->add('TEL', $v[$k], ['TYPE' => $type]);
                }
            }
            if ($v['street'] . $v['zip'] . $v['city'] . $v['country'] !== '') {
                $card->add('ADR', ['', '', $v['street'], $v['city'], '', $v['zip'], $v['country']]);
            }
            if ($v['note'] !== '') {
                $card->add('NOTE', $v['note']);
            }
            $out .= $card->serialize();
        }
        if ($out === '') {
            throw new SaveError('Keine Kontakte gefunden.', 400);
        }

        return $out;
    }
}
