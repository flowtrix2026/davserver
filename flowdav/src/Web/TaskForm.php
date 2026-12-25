<?php
declare(strict_types=1);

namespace FlowDAV\Web;

use Sabre\VObject;

/** Uebersetzt zwischen Aufgabenformular und VTODO; unbekannte Eigenschaften bleiben erhalten. */
final class TaskForm
{
    public const PRIORITY = [0 => 'keine', 1 => 'hoch', 5 => 'mittel', 9 => 'niedrig'];

    public static function read(VObject\Component $todo, \DateTimeZone $zone): array
    {
        $due = '';
        if (isset($todo->DUE)) {
            $d = \DateTimeImmutable::createFromInterface($todo->DUE->getDateTime($zone));
            $due = ($todo->DUE->hasTime() ? $d->setTimezone($zone) : $d)->format('Y-m-d');
        }
        $p = (int) (string) ($todo->PRIORITY ?? '0');

        return [
            'title' => (string) ($todo->SUMMARY ?? '(ohne Titel)'), 'description' => (string) ($todo->DESCRIPTION ?? ''),
            'due' => $due, 'priority' => $p === 0 ? 0 : ($p < 5 ? 1 : ($p === 5 ? 5 : 9)),
            'done' => strtoupper((string) ($todo->STATUS ?? '')) === 'COMPLETED' || isset($todo->COMPLETED),
            'series' => isset($todo->RRULE),
        ];
    }

    public static function create(array $in, \DateTimeZone $zone): string
    {
        $cal = new VObject\Component\VCalendar(['PRODID' => '-//FlowDAV//Web//DE']);
        $todo = $cal->add('VTODO', ['UID' => bin2hex(random_bytes(16)), 'DTSTAMP' => new \DateTime('now', new \DateTimeZone('UTC')), 'STATUS' => 'NEEDS-ACTION']);
        self::fill($todo, $in, $zone, null);

        return $cal->serialize();
    }

    public static function update(VObject\Component\VCalendar $cal, array $in, \DateTimeZone $zone): string
    {
        $todo = $cal->VTODO ?? throw new SaveError('Keine Aufgabe.', 400);
        self::fill($todo, $in, $zone, self::read($todo, $zone));
        self::touch($todo);

        return $cal->serialize();
    }

    /** Erledigen bzw. wieder oeffnen. */
    public static function toggle(VObject\Component\VCalendar $cal, bool $done): string
    {
        $todo = $cal->VTODO ?? throw new SaveError('Keine Aufgabe.', 400);
        if (isset($todo->RRULE)) {
            throw new SaveError('Wiederkehrende Aufgaben bitte in deiner Aufgaben-App abhaken.', 400);
        }
        unset($todo->COMPLETED, $todo->{'PERCENT-COMPLETE'}, $todo->STATUS);
        $todo->add('STATUS', $done ? 'COMPLETED' : 'NEEDS-ACTION');
        if ($done) {
            $todo->add('COMPLETED', new \DateTime('now', new \DateTimeZone('UTC')));
            $todo->add('PERCENT-COMPLETE', '100');
        }
        self::touch($todo);

        return $cal->serialize();
    }

    private static function fill(VObject\Component $todo, array $in, \DateTimeZone $zone, ?array $old): void
    {
        if (trim($in['title']) === '' || mb_strlen($in['title']) > 200 || mb_strlen($in['description']) > 5000) {
            throw new SaveError('Titel fehlt oder ein Feld ist zu lang.', 400);
        }
        foreach (['SUMMARY' => 'title', 'DESCRIPTION' => 'description'] as $property => $key) {
            $value = str_replace("\r\n", "\n", trim($in[$key]));
            unset($todo->$property);
            if ($value !== '') {
                $todo->add($property, $value);
            }
        }
        if ($old === null || $old['priority'] !== (int) $in['priority']) {
            unset($todo->PRIORITY);
            if (isset(self::PRIORITY[(int) $in['priority']]) && (int) $in['priority'] > 0) {
                $todo->add('PRIORITY', (string) (int) $in['priority']);
            }
        }
        // Faelligkeit nur anfassen, wenn sie geaendert wurde (eine Uhrzeit bleibt sonst erhalten).
        if ($old === null || $old['due'] !== $in['due']) {
            unset($todo->DUE, $todo->DURATION);
            if ($in['due'] !== '') {
                $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $in['due'], $zone);
                if (!$d || $d->format('Y-m-d') !== $in['due']) {
                    throw new SaveError('Das Datum ist ungültig.', 400);
                }
                $todo->add('DUE', $d->format('Ymd'), ['VALUE' => 'DATE']);
            }
            // DTSTART muss denselben Werttyp haben und vor DUE liegen; sonst entfaellt er.
            unset($todo->DTSTART);
        }
    }

    private static function touch(VObject\Component $todo): void
    {
        unset($todo->{'LAST-MODIFIED'}, $todo->DTSTAMP);
        $now = new \DateTime('now', new \DateTimeZone('UTC'));
        $todo->add('DTSTAMP', $now);
        $todo->add('LAST-MODIFIED', $now);
    }
}
