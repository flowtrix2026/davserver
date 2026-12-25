<?php
declare(strict_types=1);

namespace FlowDAV\Web;

use Sabre\VObject;

/** ICS- und VCF-Import/-Export. Eine fehlerhafte Datei wird als Ganzes abgewiesen. */
final class Transfer
{
    public const MAX_BYTES = 2097152;
    private const MAX_ENTRIES = 1000;

    /** @return array<string, string> UID => VCALENDAR je Termin bzw. Aufgabe */
    public static function splitCalendar(string $data): array
    {
        self::check($data);
        // Genau ein Kalender und nichts dahinter; der Parser wuerde Reste stillschweigend uebergehen.
        $plain = preg_replace('/^\xEF\xBB\xBF/', '', trim($data));
        if (preg_match_all('/^BEGIN:VCALENDAR\r?$/mi', $plain) !== 1 || !preg_match('/\nEND:VCALENDAR$/i', $plain)) {
            throw new SaveError('Die Datei ist keine vollständige Kalenderdatei.', 400);
        }
        try {
            $cal = VObject\Reader::read($data);
        } catch (\Throwable) {
            throw new SaveError('Die Datei ist keine gültige Kalenderdatei.', 400);
        }
        if (!$cal instanceof VObject\Component\VCalendar) {
            throw new SaveError('Die Datei ist keine Kalenderdatei.', 400);
        }
        $zones = [];
        foreach ($cal->select('VTIMEZONE') as $tz) {
            $zones[(string) $tz->TZID] = $tz;
        }
        $groups = [];
        foreach (['VEVENT', 'VTODO'] as $type) {
            foreach ($cal->select($type) as $component) {
                if (!isset($component->UID)) {
                    $component->add('UID', sha1($component->serialize()));
                }
                $groups[(string) $component->UID][] = $component;
            }
        }
        if (!$groups || count($groups) > self::MAX_ENTRIES) {
            throw new SaveError('Keine Einträge gefunden oder mehr als ' . self::MAX_ENTRIES . '.', 400);
        }
        $out = [];
        foreach ($groups as $uid => $components) {
            $single = new VObject\Component\VCalendar(['PRODID' => '-//FlowDAV//Import//DE']);
            $used = [];
            foreach ($components as $component) {
                if ($component->name === 'VEVENT' && !isset($component->DTSTART)) {
                    throw new SaveError('Ein Termin hat keinen Beginn. Nichts wurde importiert.', 400);
                }
                foreach ($component->children() as $property) {
                    if ($property instanceof VObject\Property && isset($property['TZID'], $zones[(string) $property['TZID']])) {
                        $used[(string) $property['TZID']] = true;
                    }
                }
            }
            foreach (array_keys($used) as $tzid) {
                $single->add(clone $zones[$tzid]);
            }
            foreach ($components as $component) {
                $single->add(clone $component);
            }
            $out[(string) $uid] = $single->serialize();
        }

        return $out;
    }

    /** @return array<string, string> UID => vCard */
    public static function splitContacts(string $data): array
    {
        self::check($data);
        $out = [];
        try {
            $splitter = new VObject\Splitter\VCard(self::stream($data));
            while ($card = $splitter->getNext()) {
                if (!isset($card->FN) || trim((string) $card->FN) === '') {
                    throw new SaveError('Ein Kontakt hat keinen Namen. Nichts wurde importiert.', 400);
                }
                if (!isset($card->UID)) {
                    $card->add('UID', sha1($card->serialize()));
                }
                $out[(string) $card->UID] = $card->serialize();
                if (count($out) > self::MAX_ENTRIES) {
                    throw new SaveError('Mehr als ' . self::MAX_ENTRIES . ' Kontakte.', 400);
                }
            }
        } catch (SaveError $e) {
            throw $e;
        } catch (\Throwable) {
            throw new SaveError('Die Datei ist keine gültige Kontaktdatei.', 400);
        }
        if (!$out) {
            throw new SaveError('Keine Kontakte gefunden.', 400);
        }

        return $out;
    }

    /** @param list<string> $objects */
    public static function mergeCalendar(array $objects): string
    {
        $all = new VObject\Component\VCalendar(['PRODID' => '-//FlowDAV//Export//DE']);
        $zones = [];
        foreach ($objects as $data) {
            foreach (VObject\Reader::read($data)->getComponents() as $component) {
                if ($component->name === 'VTIMEZONE') {
                    if (isset($zones[(string) $component->TZID])) {
                        continue;
                    }
                    $zones[(string) $component->TZID] = true;
                }
                $all->add(clone $component);
            }
        }

        return $all->serialize();
    }

    private static function check(string $data): void
    {
        if ($data === '' || strlen($data) > self::MAX_BYTES || !mb_check_encoding($data, 'UTF-8')) {
            throw new SaveError('Die Datei ist leer, größer als 2 MB oder nicht in UTF-8.', 400);
        }
    }

    private static function stream(string $data)
    {
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, preg_replace('/^\xEF\xBB\xBF/', '', $data));
        rewind($stream);

        return $stream;
    }
}
