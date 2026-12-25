<?php
declare(strict_types=1);

namespace FlowDAV;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Sabre\VObject;

/** Belegte Zeiten aus Kalendern. Liefert nur Zeitraeume, nie Titel oder Inhalte. */
final class Availability
{
    public function __construct(private readonly PDO $pdo, private readonly DateTimeZone $zone)
    {
    }

    /** Alle eigenen Kalender eines Benutzers (nicht die mit ihm geteilten). @return list<array{0: DateTimeImmutable, 1: DateTimeImmutable}> */
    public function user(string $username, DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $q = $this->pdo->prepare('SELECT calendarid FROM calendarinstances WHERE principaluri = ? AND access = 1');
        $q->execute(["principals/$username"]);
        $out = [];
        foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $id) {
            array_push($out, ...$this->calendar((int) $id, $from, $to));
        }
        sort($out);

        return $out;
    }

    /** @return list<array{0: DateTimeImmutable, 1: DateTimeImmutable}> */
    public function calendar(int $calendarId, DateTimeImmutable $from, DateTimeImmutable $to, string|array $without = ''): array
    {
        $q = $this->pdo->prepare("SELECT uri, calendardata FROM calendarobjects WHERE calendarid = ? AND componenttype = 'VEVENT' AND lastoccurence > ? AND firstoccurence < ?");
        $q->execute([$calendarId, $from->getTimestamp() - 86400, $to->getTimestamp() + 86400]);
        $out = [];
        foreach ($q->fetchAll() as $row) {
            if (in_array($row['uri'], (array) $without, true)) {
                continue;
            }
            $data = is_resource($row['calendardata']) ? stream_get_contents($row['calendardata']) : $row['calendardata'];
            try {
                array_push($out, ...$this->periods(VObject\Reader::read($data), $from, $to));
            } catch (\Throwable $e) {
                error_log('FlowDAV: Termin nicht auswertbar: ' . get_class($e));
            }
        }
        sort($out);

        return $out;
    }

    /** @return list<array{0: DateTimeImmutable, 1: DateTimeImmutable}> */
    public function periods(VObject\Component\VCalendar $cal, DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $out = [];
        foreach ($cal->expand($from, $to, $this->zone)->select('VEVENT') as $event) {
            if (strtoupper((string) $event->TRANSP) === 'TRANSPARENT' || strtoupper((string) $event->STATUS) === 'CANCELLED') {
                continue;
            }
            $start = DateTimeImmutable::createFromInterface($event->DTSTART->getDateTime($this->zone));
            if (isset($event->DTEND)) {
                $end = DateTimeImmutable::createFromInterface($event->DTEND->getDateTime($this->zone));
            } elseif (isset($event->DURATION)) {
                $end = $start->add($event->DURATION->getDateInterval());
            } else {
                $end = $event->DTSTART->hasTime() ? $start : $start->modify('+1 day');
            }
            if ($end > $from && $start < $to) {
                $out[] = [$start->setTimezone($this->zone), $end->setTimezone($this->zone)];
            }
        }

        return $out;
    }

    /** @param list<array{0: DateTimeImmutable, 1: DateTimeImmutable}> $busy */
    public static function isFree(array $busy, DateTimeImmutable $start, DateTimeImmutable $end): bool
    {
        foreach ($busy as [$a, $b]) {
            if ($a < $end && $b > $start) {
                return false;
            }
        }

        return true;
    }

    /**
     * Freie Zeitfenster werktags, im Raster von 30 Minuten.
     * @return list<DateTimeImmutable>
     */
    public static function slots(array $busy, DateTimeImmutable $from, int $days, int $hourFrom, int $hourTo, int $minutes, int $max, array $closed = []): array
    {
        $out = [];
        $now = new DateTimeImmutable('+1 hour');
        for ($i = 0; $i < $days && count($out) < $max; ++$i) {
            $day = $from->setTime(0, 0)->modify("+$i day");
            if ((int) $day->format('N') > 5 || in_array($day->format('Y-m-d'), $closed, true)) {
                continue;
            }
            $start = $day->setTime($hourFrom, 0);
            while (count($out) < $max) {
                $end = $start->modify("+$minutes minutes");
                if ($end > $day->setTime($hourTo, 0)) {
                    break;
                }
                if ($start >= $now && self::isFree($busy, $start, $end)) {
                    $out[] = $start;
                }
                $start = $start->modify('+30 minutes');
            }
        }

        return $out;
    }
}
