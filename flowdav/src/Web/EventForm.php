<?php
declare(strict_types=1);

namespace FlowDAV\Web;

use Sabre\VObject;

/** Uebersetzt zwischen Terminformular und iCalendar; unbekannte Eigenschaften bleiben erhalten. */
final class EventForm
{
    public const REPEAT = ['' => 'nicht', 'DAILY' => 'täglich', 'WEEKLY' => 'wöchentlich', 'MONTHLY' => 'monatlich', 'YEARLY' => 'jährlich'];

    public const REMINDER = ['' => 'keine', '-PT0M' => 'zum Beginn', '-PT15M' => '15 Minuten vorher', '-PT1H' => '1 Stunde vorher', '-P1D' => '1 Tag vorher'];

    /** Kennung eines einzelnen Serientermins (entspricht RECURRENCE-ID). */
    public static function occurrenceKey(\DateTimeInterface $d, bool $allDay): string
    {
        $d = \DateTimeImmutable::createFromInterface($d);

        return $allDay ? $d->format('Ymd') : $d->setTimezone(new \DateTimeZone('UTC'))->format('Ymd\THis\Z');
    }

    /** Die Ausnahme zu diesem Serientermin; gibt es noch keine, wird sie aus der Serie abgeleitet. */
    public static function occurrence(VObject\Component\VCalendar $cal, string $key, \DateTimeZone $zone): ?VObject\Component\VEvent
    {
        $master = self::master($cal);
        if (!$master || !isset($master->RRULE)) {
            return null;
        }
        $allDay = !$master->DTSTART->hasTime();
        foreach ($cal->select('VEVENT') as $event) {
            if (isset($event->{'RECURRENCE-ID'}) && self::occurrenceKey($event->{'RECURRENCE-ID'}->getDateTime($zone), $allDay) === $key) {
                return $event;
            }
        }
        // Nur die Serie selbst durchlaufen, damit die urspruenglichen Zeitpunkte herauskommen.
        $plain = clone $cal;
        foreach ($plain->select('VEVENT') as $event) {
            if (isset($event->{'RECURRENCE-ID'})) {
                $plain->remove($event);
            }
        }
        $iterator = new VObject\Recur\EventIterator($plain, (string) $master->UID, $zone);
        for ($i = 0; $i < 4000 && $iterator->valid(); ++$i, $iterator->next()) {
            $start = $iterator->getDtStart();
            $found = self::occurrenceKey($start, $allDay);
            if ($found > $key) {
                break;
            }
            if ($found !== $key) {
                continue;
            }
            $from = \DateTimeImmutable::createFromInterface($start);
            $end = \DateTimeImmutable::createFromInterface($iterator->getDtEnd());
            $copy = clone $master;
            unset($copy->RRULE, $copy->EXDATE, $copy->RDATE, $copy->DURATION);
            $cal->add($copy);
            $timezone = $allDay ? $zone : $master->DTSTART->getDateTime($zone)->getTimezone();
            self::setTimes($copy, $from, $end, $allDay, $timezone);
            $copy->add('RECURRENCE-ID', $allDay ? $from->format('Ymd') : $from->setTimezone($timezone), $allDay ? ['VALUE' => 'DATE'] : []);

            return $copy;
        }

        return null;
    }

    /** Loescht nur diesen einen Serientermin. */
    public static function deleteOccurrence(VObject\Component\VCalendar $cal, string $key, \DateTimeZone $zone): string
    {
        $event = self::occurrence($cal, $key, $zone) ?? throw new SaveError('Diesen Termin gibt es in der Serie nicht.', 404);
        $master = self::master($cal);
        $id = $event->{'RECURRENCE-ID'};
        $allDay = !$id->hasTime();
        $original = \DateTimeImmutable::createFromInterface($id->getDateTime($zone));
        if (!$allDay) {
            $original = $original->setTimezone($master->DTSTART->getDateTime($zone)->getTimezone());
        }
        $master->add('EXDATE', $allDay ? $original->format('Ymd') : $original, $allDay ? ['VALUE' => 'DATE'] : []);
        $cal->remove($event);
        $master->SEQUENCE = (int) (string) ($master->SEQUENCE ?? '0') + 1;

        return $cal->serialize();
    }

    /** @return array{repeat: string, interval: string, until: string, count: string} "keep" = Regel, die das Formular nicht abbilden kann. */
    private static function rule(VObject\Component\VEvent $event, \DateTimeZone $zone): array
    {
        $out = ['repeat' => '', 'interval' => '1', 'until' => '', 'count' => ''];
        if (!isset($event->RRULE)) {
            return $out;
        }
        $parts = $event->RRULE->getParts();
        if (array_diff(array_keys($parts), ['FREQ', 'INTERVAL', 'UNTIL', 'COUNT', 'WKST']) || !isset(self::REPEAT[$parts['FREQ'] ?? ''])) {
            return ['repeat' => 'keep'] + $out;
        }
        $out['repeat'] = $parts['FREQ'];
        $out['interval'] = (string) ($parts['INTERVAL'] ?? '1');
        $out['count'] = (string) ($parts['COUNT'] ?? '');
        if (isset($parts['UNTIL'])) {
            $until = new \DateTimeImmutable($parts['UNTIL'], $zone);
            $out['until'] = (str_ends_with($parts['UNTIL'], 'Z') ? $until->setTimezone($zone) : $until)->format('Y-m-d');
        }

        return $out;
    }

    private static function buildRule(array $in, \DateTimeImmutable $start, \DateTimeZone $zone): string
    {
        $rule = 'FREQ=' . $in['repeat'];
        $interval = $in['interval'] === '' ? 1 : (int) $in['interval'];
        if ($interval < 1 || $interval > 99) {
            throw new SaveError('Der Abstand muss zwischen 1 und 99 liegen.', 400);
        }
        if ($interval > 1) {
            $rule .= ";INTERVAL=$interval";
        }
        if ($in['until'] !== '' && $in['count'] !== '') {
            throw new SaveError('Bitte nur Enddatum oder Anzahl angeben.', 400);
        }
        if ($in['count'] !== '') {
            if (!ctype_digit($in['count']) || (int) $in['count'] < 1 || (int) $in['count'] > 1000) {
                throw new SaveError('Die Anzahl muss zwischen 1 und 1000 liegen.', 400);
            }
            $rule .= ';COUNT=' . (int) $in['count'];
        }
        if ($in['until'] !== '') {
            $until = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $in['until'] . ' 23:59:59', $zone);
            if (!$until || $until->format('Y-m-d') !== $in['until'] || $until < $start) {
                throw new SaveError('Das Ende der Wiederholung ist ungültig.', 400);
            }
            $rule .= ';UNTIL=' . ($in['allday'] ? $until->format('Ymd') : $until->setTimezone(new \DateTimeZone('UTC'))->format('Ymd\THis\Z'));
        }

        return $rule;
    }

    private static function reminder(VObject\Component\VEvent $event): string
    {
        $alarms = $event->select('VALARM');
        if (!$alarms) {
            return '';
        }
        $trigger = (string) (reset($alarms)->TRIGGER ?? '');
        $trigger = $trigger === 'PT0S' || $trigger === '-PT0S' || $trigger === 'PT0M' ? '-PT0M' : $trigger;

        return count($alarms) === 1 && $trigger !== '' && isset(self::REMINDER[$trigger]) ? $trigger : 'keep';
    }

    private static function setReminder(VObject\Component\VEvent $event, string $value): void
    {
        if ($value === 'keep' || !isset(self::REMINDER[$value])) {
            return;
        }
        foreach ($event->select('VALARM') as $alarm) {
            $event->remove($alarm);
        }
        if ($value !== '') {
            $event->add('VALARM', ['ACTION' => 'DISPLAY', 'DESCRIPTION' => (string) $event->SUMMARY, 'TRIGGER' => $value]);
        }
    }

    public static function blank(\DateTimeImmutable $day): array
    {
        return ['title' => '', 'location' => '', 'description' => '', 'allday' => false, 'repeat' => '', 'interval' => '1', 'until' => '', 'count' => '', 'series' => false, 'reminder' => '',
            'start_date' => $day->format('Y-m-d'), 'start_time' => '09:00', 'end_date' => $day->format('Y-m-d'), 'end_time' => '10:00'];
    }

    public static function master(VObject\Component\VCalendar $cal): ?VObject\Component\VEvent
    {
        foreach ($cal->select('VEVENT') as $event) {
            if (!isset($event->{'RECURRENCE-ID'})) {
                return $event;
            }
        }

        return null;
    }

    public static function read(VObject\Component\VEvent $event, \DateTimeZone $zone): array
    {
        $allDay = !$event->DTSTART->hasTime();
        $start = self::local($event->DTSTART->getDateTime($zone), $allDay, $zone);
        if (isset($event->DTEND)) {
            $end = self::local($event->DTEND->getDateTime($zone), $allDay, $zone);
        } elseif (isset($event->DURATION)) {
            $end = $start->add($event->DURATION->getDateInterval());
        } else {
            $end = $allDay ? $start->modify('+1 day') : $start;
        }
        if ($allDay) {
            $end = max($start, $end->modify('-1 day'));
        }
        $rule = self::rule($event, $zone);

        return [
            'title' => (string) ($event->SUMMARY ?? ''), 'location' => (string) ($event->LOCATION ?? ''),
            'description' => (string) ($event->DESCRIPTION ?? ''), 'allday' => $allDay,
            'repeat' => $rule['repeat'], 'interval' => $rule['interval'], 'until' => $rule['until'], 'count' => $rule['count'], 'reminder' => self::reminder($event), 'series' => isset($event->RRULE) || isset($event->RDATE),
            'start_date' => $start->format('Y-m-d'), 'start_time' => $allDay ? '09:00' : $start->format('H:i'),
            'end_date' => $end->format('Y-m-d'), 'end_time' => $allDay ? '10:00' : $end->format('H:i'),
        ];
    }

    /** Neuer Termin als VCALENDAR. */
    public static function create(array $in, \DateTimeZone $zone): string
    {
        $repeat = isset(self::REPEAT[$in['repeat']]) ? $in['repeat'] : '';
        $in['repeat'] = $repeat;
        $cal = new VObject\Component\VCalendar(['PRODID' => '-//FlowDAV//Web//DE']);
        $event = $cal->add('VEVENT', ['UID' => bin2hex(random_bytes(16)), 'DTSTAMP' => new \DateTime('now', new \DateTimeZone('UTC'))]);
        self::text($event, $in);
        [$start, $end] = self::times($in, $zone);
        // Serien brauchen die Zeitzone (Sommerzeit), Einzeltermine sind in UTC eindeutig.
        if (!$in['allday'] && $repeat !== '') {
            self::timezone($cal, $zone, (int) $start->format('Y'));
        }
        self::setTimes($event, $start, $end, (bool) $in['allday'], !$in['allday'] && $repeat !== '' ? $zone : new \DateTimeZone('UTC'));
        if ($repeat !== '') {
            $event->add('RRULE', self::buildRule($in, $start, $zone));
        }
        self::setReminder($event, $in['reminder']);

        return $cal->serialize();
    }

    /** Aendert nur die Formularfelder des bestehenden Termins (bei Serien: der ganzen Serie). */
    public static function update(VObject\Component\VCalendar $cal, array $in, \DateTimeZone $zone, string $key = ''): string
    {
        $event = ($key === '' ? self::master($cal) : self::occurrence($cal, $key, $zone)) ?? throw new SaveError('Dieser Eintrag kann hier nicht bearbeitet werden.', 400);
        $old = self::read($event, $zone);
        self::text($event, $in);
        $timeChanged = array_filter(['allday', 'start_date', 'start_time', 'end_date', 'end_time'], static fn ($k) => $old[$k] != $in[$k]);
        if ($timeChanged) {
            $hasExceptions = count($cal->select('VEVENT')) > 1 || isset($event->EXDATE) || isset($event->RDATE);
            if ($old['series'] && $hasExceptions) {
                throw new SaveError('Diese Serie hat Ausnahmen. Zeiten bitte in deiner Kalender-App ändern.', 400);
            }
            [$start, $end] = self::times($in, $zone);
            // Urspruengliche Zeitzone beibehalten.
            $keep = $event->DTSTART->hasTime() ? $event->DTSTART->getDateTime($zone)->getTimezone() : new \DateTimeZone('UTC');
            if ($old['series'] && $old['allday'] && !$in['allday']) {
                self::timezone($cal, $zone, (int) $start->format('Y'));
                $keep = $zone;
            }
            unset($event->DURATION);
            self::setTimes($event, $start, $end, (bool) $in['allday'], $keep);
        }
        $ruleChanged = $key === '' && array_filter(['repeat', 'interval', 'until', 'count'], static fn ($k) => $old[$k] !== $in[$k]);
        if ($ruleChanged && $in['repeat'] !== 'keep' && isset(self::REPEAT[$in['repeat']])) {
            if (count($cal->select('VEVENT')) > 1 || isset($event->EXDATE) || isset($event->RDATE)) {
                throw new SaveError('Diese Serie hat Ausnahmen. Die Wiederholung lässt sich dann nicht ändern.', 400);
            }
            unset($event->RRULE);
            if ($in['repeat'] !== '') {
                [$start, $end] = self::times($in, $zone);
                // Serien brauchen die Zeitzone, damit die Uhrzeit ueber die Zeitumstellung gleich bleibt.
                if (!$in['allday'] && !isset($event->DTSTART['TZID'])) {
                    self::timezone($cal, $zone, (int) $start->format('Y'));
                    unset($event->DURATION);
                    self::setTimes($event, $start, $end, false, $zone);
                }
                $event->add('RRULE', self::buildRule($in, $start, $zone));
            }
        }
        if ($old['reminder'] !== $in['reminder']) {
            self::setReminder($event, $in['reminder']);
        }
        $event->DTSTAMP = new \DateTime('now', new \DateTimeZone('UTC'));
        $event->{'LAST-MODIFIED'} = new \DateTime('now', new \DateTimeZone('UTC'));
        $event->SEQUENCE = (int) (string) ($event->SEQUENCE ?? '0') + 1;

        return $cal->serialize();
    }

    private static function local(\DateTimeInterface $d, bool $allDay, \DateTimeZone $zone): \DateTimeImmutable
    {
        $d = \DateTimeImmutable::createFromInterface($d);

        return $allDay ? $d : $d->setTimezone($zone);
    }

    private static function text(VObject\Component\VEvent $event, array $in): void
    {
        if (trim($in['title']) === '' || mb_strlen($in['title']) > 200 || mb_strlen($in['location']) > 200 || mb_strlen($in['description']) > 5000) {
            throw new SaveError('Titel fehlt oder ein Feld ist zu lang.', 400);
        }
        foreach (['SUMMARY' => 'title', 'LOCATION' => 'location', 'DESCRIPTION' => 'description'] as $property => $key) {
            $value = str_replace("\r\n", "\n", trim($in[$key]));
            if ($value === '') {
                unset($event->$property);
            } elseif (isset($event->$property)) {
                $event->$property->setValue($value);
            } else {
                $event->add($property, $value);
            }
        }
    }

    /** @return array{\DateTimeImmutable, \DateTimeImmutable} Ende bei Ganztag exklusiv. */
    private static function times(array $in, \DateTimeZone $zone): array
    {
        $parse = static function (string $date, string $time) use ($zone): \DateTimeImmutable {
            $d = \DateTimeImmutable::createFromFormat('!Y-m-d H:i', "$date $time", $zone);
            if (!$d || $d->format('Y-m-d') !== $date || (int) $d->format('Y') < 1900 || (int) $d->format('Y') > 2200) {
                throw new SaveError('Datum oder Uhrzeit ist ungültig.', 400);
            }

            return $d;
        };
        $start = $parse($in['start_date'], $in['allday'] ? '00:00' : $in['start_time']);
        $end = $parse($in['end_date'], $in['allday'] ? '00:00' : $in['end_time']);
        if ($in['allday']) {
            $end = $end->modify('+1 day');
        }
        if ($end <= $start) {
            throw new SaveError('Das Ende muss nach dem Beginn liegen.', 400);
        }

        return [$start, $end];
    }

    private static function setTimes(VObject\Component\VEvent $event, \DateTimeImmutable $start, \DateTimeImmutable $end, bool $allDay, \DateTimeZone $zone): void
    {
        foreach (['DTSTART' => $start, 'DTEND' => $end] as $name => $value) {
            unset($event->$name);
            if ($allDay) {
                $event->add($name, $value->format('Ymd'), ['VALUE' => 'DATE']);
            } else {
                $event->add($name, $value->setTimezone($zone));
            }
        }
    }

    /** VTIMEZONE aus den Zeitumstellungen der naechsten Jahre. */
    private static function timezone(VObject\Component\VCalendar $cal, \DateTimeZone $zone, int $year): void
    {
        foreach ($cal->select('VTIMEZONE') as $existing) {
            if ((string) $existing->TZID === $zone->getName()) {
                return;
            }
        }
        $tz = $cal->add('VTIMEZONE', ['TZID' => $zone->getName()]);
        $transitions = $zone->getTransitions(gmmktime(0, 0, 0, 1, 1, $year - 1), gmmktime(0, 0, 0, 1, 1, $year + 11));
        $offset = static fn (int $s): string => sprintf('%s%02d%02d', $s < 0 ? '-' : '+', intdiv(abs($s), 3600), intdiv(abs($s) % 3600, 60));
        $previous = $transitions[0]['offset'];
        foreach (count($transitions) > 1 ? array_slice($transitions, 1) : $transitions as $t) {
            $tz->add($cal->createComponent($t['isdst'] ? 'DAYLIGHT' : 'STANDARD', [
                'DTSTART' => gmdate('Ymd\THis', count($transitions) > 1 ? $t['ts'] + $previous : 0),
                'TZOFFSETFROM' => $offset($previous), 'TZOFFSETTO' => $offset($t['offset']),
            ], false));
            $previous = $t['offset'];
        }
    }
}
