<?php
declare(strict_types=1);

namespace FlowDAV;

use PDO;
use Sabre\VObject;

/** Oeffentlicher ICS-Feed mit Datenminimierung: nur Zeiten, Titel und Ort. */
final class Feed
{
    private const KEEP = ['UID', 'DTSTAMP', 'DTSTART', 'DTEND', 'DURATION', 'RRULE', 'EXDATE', 'RDATE', 'RECURRENCE-ID', 'SUMMARY', 'LOCATION', 'STATUS', 'TRANSP'];

    public static function ics(PDO $pdo, string $token): ?string
    {
        if (!preg_match('/^[0-9a-f]{64}$/', $token)) {
            return null;
        }
        $q = $pdo->prepare('SELECT resid FROM fd_feeds WHERE token_hash = ?');
        $q->execute([hash('sha256', $token)]);
        $calendar = $q->fetchColumn();
        if ($calendar === false) {
            return null;
        }
        $q = $pdo->prepare("SELECT calendardata FROM calendarobjects WHERE calendarid = ? AND componenttype = 'VEVENT' ORDER BY id LIMIT 5000");
        $q->execute([(int) $calendar]);
        $out = new VObject\Component\VCalendar(['PRODID' => '-//FlowDAV//Feed//DE']);
        $zones = [];
        foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $data) {
            try {
                $source = VObject\Reader::read(is_resource($data) ? stream_get_contents($data) : $data);
                foreach ($source->select('VTIMEZONE') as $zone) {
                    if (!isset($zones[(string) $zone->TZID])) {
                        $zones[(string) $zone->TZID] = true;
                        $out->add(clone $zone);
                    }
                }
                foreach ($source->select('VEVENT') as $event) {
                    $private = in_array(strtoupper((string) ($event->CLASS ?? '')), ['PRIVATE', 'CONFIDENTIAL'], true);
                    $copy = $out->createComponent('VEVENT', [], false);
                    foreach ($event->children() as $property) {
                        if ($property instanceof VObject\Property && in_array($property->name, self::KEEP, true)) {
                            $copy->add(clone $property);
                        }
                    }
                    if ($private) {
                        unset($copy->LOCATION, $copy->SUMMARY);
                        $copy->add('SUMMARY', 'Belegt');
                    }
                    $out->add($copy);
                }
            } catch (\Throwable $e) {
                error_log('FlowDAV: Feed-Eintrag nicht lesbar: ' . get_class($e));
            }
        }

        return $out->serialize();
    }
}
