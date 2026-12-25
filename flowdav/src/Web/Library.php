<?php
declare(strict_types=1);

namespace FlowDAV\Web;

use FlowDAV\Dav\AddressBookRoot;
use FlowDAV\Dav\CalendarBackend;
use FlowDAV\Dav\CalendarRoot;
use FlowDAV\Dav\PrincipalBackend;
use FlowDAV\Dav\SharedAddressBook;
use FlowDAV\Rights;
use PDO;
use Sabre\CalDAV\Calendar;
use Sabre\CalDAV\SharedCalendar;
use Sabre\CardDAV\AddressBook;
use Sabre\VObject;

/**
 * Lesender Zugriff fuer die Oberflaeche. Geht immer ueber das DAV-Home des angemeldeten
 * Benutzers, also ueber dieselben Freigaben wie CalDAV/CardDAV. Kein eigenes SQL auf Inhalte.
 */
final class Library
{
    public const PALETTE = ['#0E9F8E' => 'Türkis', '#3B82F6' => 'Blau', '#C2770E' => 'Orange', '#A855F7' => 'Violett', '#DB4C77' => 'Rosa', '#65A30D' => 'Grün'];

    public function __construct(private readonly PDO $pdo, private readonly string $username)
    {
    }

    /** @return list<array{name: string, shared: bool, color: int, node: Calendar}> */
    public function calendars(): array
    {
        $root = new CalendarRoot(new PrincipalBackend($this->pdo), new CalendarBackend($this->pdo), new Rights($this->pdo));
        $out = [];
        foreach ($root->getChild($this->username)->getChildren() as $node) {
            if ($node instanceof Calendar) {
                $props = $node->getProperties(['{DAV:}displayname', '{urn:ietf:params:xml:ns:caldav}supported-calendar-component-set', '{http://apple.com/ns/ical/}calendar-color']);
                $access = $node instanceof SharedCalendar ? $node->getShareAccess() : \Sabre\DAV\Sharing\Plugin::ACCESS_NOTSHARED;
                $out[] = [
                    'key' => $node->getName(),
                    'hex' => strtoupper(substr((string) ($props['{http://apple.com/ns/ical/}calendar-color'] ?? ''), 0, 7)),
                    'components' => ($props['{urn:ietf:params:xml:ns:caldav}supported-calendar-component-set'] ?? null)?->getValue() ?? ['VEVENT', 'VTODO'],
                    'writable' => $access !== \Sabre\DAV\Sharing\Plugin::ACCESS_READ && !(new Rights($this->pdo))->isGuest('principals/' . $this->username),
                    'name' => (string) ($props['{DAV:}displayname'] ?? $node->getName()),
                    'shared' => $node instanceof SharedCalendar && $node->getShareAccess() !== \Sabre\DAV\Sharing\Plugin::ACCESS_SHAREDOWNER
                        && $node->getShareAccess() !== \Sabre\DAV\Sharing\Plugin::ACCESS_NOTSHARED,
                    'node' => $node,
                ];
            }
        }
        usort($out, static fn ($a, $b) => [$a['shared'], $a['name']] <=> [$b['shared'], $b['name']]);
        foreach ($out as $i => &$c) {
            // Ohne Inline-Stile (CSP): gewaehlte Farbe auf eine der festen Klassen abbilden.
            $chosen = array_search($c['hex'], array_keys(self::PALETTE), true);
            $c['color'] = $chosen === false ? $i % count(self::PALETTE) : $chosen;
        }

        return $out;
    }

    /** @return list<array> Nur Sammlungen, die diese Art von Eintraegen fassen. */
    public function calendarsFor(string $component): array
    {
        return array_values(array_filter($this->calendars(), static fn ($c) => in_array($component, $c['components'], true)));
    }

    /** @return list<array> Aufgaben aus allen sichtbaren Listen. */
    public function tasks(\DateTimeZone $zone): array
    {
        $filters = [
            'name' => 'VCALENDAR', 'is-not-defined' => false, 'prop-filters' => [], 'time-range' => null,
            'comp-filters' => [['name' => 'VTODO', 'is-not-defined' => false, 'comp-filters' => [], 'prop-filters' => [], 'time-range' => null]],
        ];
        $out = [];
        foreach ($this->calendarsFor('VTODO') as $list) {
            foreach ($list['node']->calendarQuery($filters) as $uri) {
                try {
                    $child = $list['node']->getChild($uri);
                    $data = $child->get();
                    $todo = VObject\Reader::read(is_resource($data) ? stream_get_contents($data) : $data)->VTODO;
                    if ($todo) {
                        $out[] = TaskForm::read($todo, $zone) + [
                            'cal' => $list['key'], 'uri' => $uri, 'etag' => $child->getETag(),
                            'list' => $list['name'], 'writable' => $list['writable'], 'color' => $list['color'],
                        ];
                    }
                } catch (\Throwable $e) {
                    error_log('FlowDAV: Aufgabe nicht lesbar: ' . get_class($e));
                }
            }
        }
        usort($out, static fn ($a, $b) => [$a['done'], $a['due'] === '', $a['due'], $a['priority'] ?: 10, $a['title']] <=> [$b['done'], $b['due'] === '', $b['due'], $b['priority'] ?: 10, $b['title']]);

        return $out;
    }

    /**
     * Termine im Zeitraum, Serien aufgeloest.
     * @return array{events: list<array>, errors: int}
     */
    public function events(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $filters = [
            'name' => 'VCALENDAR', 'is-not-defined' => false, 'prop-filters' => [], 'time-range' => null,
            'comp-filters' => [[
                'name' => 'VEVENT', 'is-not-defined' => false, 'comp-filters' => [], 'prop-filters' => [],
                'time-range' => ['start' => $from, 'end' => $to],
            ]],
        ];
        $zone = $from->getTimezone();
        $events = [];
        $errors = 0;
        foreach ($this->calendarsFor('VEVENT') as $calendar) {
            foreach ($calendar['node']->calendarQuery($filters) as $uri) {
                try {
                    $child = $calendar['node']->getChild($uri);
                    $etag = $child->getETag();
                    $data = $child->get();
                    $data = is_resource($data) ? stream_get_contents($data) : $data;
                    $original = VObject\Reader::read($data);
                    $master = EventForm::master($original);
                    $series = $master && isset($master->RRULE);
                    $expanded = $original->expand($from, $to, $zone);
                    foreach ($expanded->select('VEVENT') as $event) {
                        $allDay = !$event->DTSTART->hasTime();
                        $start = \DateTimeImmutable::createFromInterface($event->DTSTART->getDateTime($zone));
                        $end = isset($event->DTEND) ? \DateTimeImmutable::createFromInterface($event->DTEND->getDateTime($zone)) : null;
                        if (!$allDay) {
                            $start = $start->setTimezone($zone);
                            $end = $end?->setTimezone($zone);
                        }
                        $events[] = [
                            'cal' => $calendar['key'], 'uri' => $uri, 'etag' => $etag, 'writable' => $calendar['writable'],
                            'rid' => $series ? EventForm::occurrenceKey(($event->{'RECURRENCE-ID'} ?? $event->DTSTART)->getDateTime($zone), $allDay) : null,
                            'title' => (string) ($event->SUMMARY ?? '(ohne Titel)'),
                            'location' => (string) ($event->LOCATION ?? ''),
                            'start' => $start, 'end' => $end, 'allDay' => $allDay,
                            'calendar' => $calendar['name'], 'color' => $calendar['color'],
                        ];
                    }
                } catch (\Throwable $e) {
                    // Ein defekter Eintrag darf die Ansicht nicht abbrechen.
                    error_log('FlowDAV: Termin nicht lesbar: ' . get_class($e));
                    ++$errors;
                }
            }
        }
        usort($events, static fn ($a, $b) => [$a['start']->format('Y-m-d'), !$a['allDay'], $a['start']] <=> [$b['start']->format('Y-m-d'), !$b['allDay'], $b['start']]);

        return ['events' => $events, 'errors' => $errors];
    }

    public function pref(string $name): string
    {
        $q = $this->pdo->prepare('SELECT value FROM fd_pref WHERE username = ? AND name = ?');
        $q->execute([$this->username, $name]);

        return (string) $q->fetchColumn();
    }

    /** Abonnierte Kalender als eigene Eintraege in der Legende, jeder mit eigener Farbe. @return list<array{id: int, key: string, name: string, color: int}> */
    public function subscriptions(): array
    {
        $q = $this->pdo->prepare('SELECT id, name FROM fd_sub WHERE username = ? ORDER BY id');
        $q->execute([$this->username]);
        $out = [];
        foreach ($q->fetchAll() as $i => $sub) {
            $out[] = ['id' => (int) $sub['id'], 'key' => '_sub' . (int) $sub['id'], 'name' => $sub['name'], 'color' => [5, 1, 3, 4, 2][$i % 5]];
        }

        return $out;
    }

    /** Feiertage (nach Einstellung) und abonnierte Kalender als nur lesbare Eintraege. @return list<array> */
    public function extras(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $out = [];
        $zone = $from->getTimezone();
        $entry = static fn (string $title, \DateTimeImmutable $start, \DateTimeImmutable $end, bool $allDay, string $calendar, int $color, string $location = '', string $key = '') => [
            'cal' => $key, 'uri' => '', 'etag' => '', 'writable' => false, 'rid' => null, 'link' => 'extras',
            'title' => $title, 'location' => $location, 'start' => $start, 'end' => $end, 'allDay' => $allDay, 'calendar' => $calendar, 'color' => $color,
        ];
        $state = $this->pref('holidays');
        for ($year = (int) $from->format('Y'); $year <= (int) $to->format('Y'); ++$year) {
            foreach (\FlowDAV\Holidays::year($year, $state) as $date => $title) {
                $day = new \DateTimeImmutable($date, $zone);
                if ($day >= $from && $day < $to) {
                    $out[] = $entry($title, $day, $day->modify('+1 day'), true, 'Feiertage', 6);
                }
            }
        }
        $legend = array_column($this->subscriptions(), null, 'id');
        $q = $this->pdo->prepare('SELECT id, name, data FROM fd_sub WHERE username = ?');
        $q->execute([$this->username]);
        foreach ($q->fetchAll() as $sub) {
            ['key' => $key, 'color' => $color] = $legend[(int) $sub['id']];
            $data = is_resource($sub['data']) ? stream_get_contents($sub['data']) : (string) $sub['data'];
            if ($data === '') {
                continue;
            }
            try {
                $cal = VObject\Reader::read($data, VObject\Reader::OPTION_FORGIVING)->expand($from, $to, $zone);
                foreach (array_slice($cal->select('VEVENT'), 0, 1000) as $event) {
                    $allDay = !$event->DTSTART->hasTime();
                    $start = \DateTimeImmutable::createFromInterface($event->DTSTART->getDateTime($zone));
                    $end = isset($event->DTEND) ? \DateTimeImmutable::createFromInterface($event->DTEND->getDateTime($zone)) : ($allDay ? $start->modify('+1 day') : $start);
                    if (!$allDay) {
                        [$start, $end] = [$start->setTimezone($zone), $end->setTimezone($zone)];
                    }
                    $out[] = $entry((string) ($event->SUMMARY ?? '(ohne Titel)'), $start, $end, $allDay, $sub['name'], $color, (string) ($event->LOCATION ?? ''), $key);
                }
            } catch (\Throwable $e) {
                error_log('FlowDAV: Abo nicht lesbar: ' . get_class($e));
            }
        }

        return $out;
    }

    /**
     * Geburtstage aus den sichtbaren Adressbuechern als ganztaegige Eintraege (nur lesen).
     * @return list<array>
     */
    public function birthdays(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $out = [];
        $seen = [];
        foreach ($this->contacts(null, '') as $contact) {
            if (!$contact['birthday']) {
                continue;
            }
            [$born, $month, $day] = $contact['birthday'];
            for ($year = (int) $from->format('Y'); $year <= (int) $to->format('Y'); ++$year) {
                // 29. Februar faellt in Nicht-Schaltjahren auf den 28.
                $date = $from->setDate($year, $month, $month === 2 && $day === 29 && !checkdate(2, 29, $year) ? 28 : $day)->setTime(0, 0);
                // Derselbe Kontakt in zwei Adressbuechern erscheint nur einmal.
                $once = $contact['name'] . $date->format('Ymd');
                if ($date < $from || $date >= $to || ($born && $year < $born) || isset($seen[$once])) {
                    continue;
                }
                $seen[$once] = true;
                $out[] = [
                    'cal' => '', 'uri' => '', 'etag' => '', 'writable' => false, 'rid' => null,
                    'card' => [$contact['book'], $contact['uri']],
                    'title' => 'Geburtstag: ' . $contact['name'] . ($born && $year > $born ? ' (' . ($year - $born) . ')' : ''),
                    'location' => '', 'start' => $date, 'end' => $date->modify('+1 day'), 'allDay' => true,
                    'calendar' => 'Geburtstage', 'color' => 6,
                ];
            }
        }

        return $out;
    }

    /** @return array<string, array{name: string, shared: bool, node: AddressBook}> */
    public function addressBooks(): array
    {
        $root = new AddressBookRoot(new PrincipalBackend($this->pdo), new \Sabre\CardDAV\Backend\PDO($this->pdo), new Rights($this->pdo));
        $out = [];
        foreach ($root->getChild($this->username)->getChildren() as $node) {
            if ($node instanceof AddressBook) {
                $props = $node->getProperties(['{DAV:}displayname']);
                $out[$node->getName()] = [
                    'name' => (string) ($props['{DAV:}displayname'] ?? $node->getName()),
                    'shared' => $node instanceof SharedAddressBook,
                    'writable' => !(new Rights($this->pdo))->isGuest('principals/' . $this->username) && (!$node instanceof SharedAddressBook
                        || in_array('{DAV:}write', array_column($node->getChildACL(), 'privilege'), true)),
                    'node' => $node,
                ];
            }
        }

        return $out;
    }

    /** @return list<array> Kontakte aus einem oder allen sichtbaren Adressbuechern. */
    public function contacts(?string $bookKey, string $search): array
    {
        $out = [];
        foreach ($this->addressBooks() as $key => $book) {
            if ($bookKey !== null && $bookKey !== (string) $key) {
                continue;
            }
            foreach ($book['node']->getChildren() as $card) {
                $contact = $this->parse((string) $key, $book['name'], $card);
                if (!$contact) {
                    continue;
                }
                $haystack = implode(' ', [$contact['name'], $contact['org'], ...array_column($contact['emails'], 1), ...array_column($contact['phones'], 1)]);
                if ($search === '' || mb_stripos($haystack, $search) !== false) {
                    $out[] = $contact;
                }
            }
        }
        usort($out, static fn ($a, $b) => strcoll(mb_strtolower($a['name']), mb_strtolower($b['name'])));

        return $out;
    }

    public function contact(string $bookKey, string $uri): ?array
    {
        $book = $this->addressBooks()[$bookKey] ?? null;
        if (!$book) {
            return null;
        }
        try {
            return $this->parse($bookKey, $book['name'], $book['node']->getChild($uri));
        } catch (\Sabre\DAV\Exception\NotFound) {
            return null;
        }
    }

    public function calendar(string $key): ?array
    {
        foreach ($this->calendars() as $c) {
            if ($c['key'] === $key) {
                return $c;
            }
        }

        return null;
    }

    /** Rohdaten und ETag eines Objekts aus einer sichtbaren Sammlung; sonst null. */
    public function object(?array $collection, string $uri): ?array
    {
        if (!$collection || $uri === '' || str_contains($uri, '/')) {
            return null;
        }
        try {
            $child = $collection['node']->getChild($uri);
        } catch (\Sabre\DAV\Exception\NotFound) {
            return null;
        }
        $data = $child->get();

        return ['data' => is_resource($data) ? stream_get_contents($data) : $data, 'etag' => $child->getETag()];
    }

    /** @return list<string> Alle Objekte einer Sammlung (Export, Dublettenpruefung). */
    public function objects(array $collection): array
    {
        $out = [];
        foreach ($collection['node']->getChildren() as $child) {
            $data = $child->get();
            $out[] = is_resource($data) ? stream_get_contents($data) : $data;
        }

        return $out;
    }

    private function parse(string $key, string $bookName, $card): ?array
    {
        try {
            $data = $card->get();
            $v = VObject\Reader::read(is_resource($data) ? stream_get_contents($data) : $data, VObject\Reader::OPTION_FORGIVING);
        } catch (\Throwable $e) {
            error_log('FlowDAV: Kontakt nicht lesbar: ' . get_class($e));

            return null;
        }
        $typed = static function (string $prop) use ($v): array {
            $list = [];
            foreach ($v->select($prop) as $p) {
                $list[] = [strtolower((string) ($p['TYPE'] ?? '')), (string) $p];
            }

            return $list;
        };

        return [
            'book' => $key, 'bookName' => $bookName, 'uri' => $card->getName(),
            'name' => trim((string) ($v->FN ?? '')) ?: '(ohne Namen)',
            'org' => isset($v->ORG) ? trim(implode(' ', $v->ORG->getParts())) : '',
            'title' => (string) ($v->TITLE ?? ''),
            'emails' => $typed('EMAIL'), 'phones' => $typed('TEL'),
            'note' => (string) ($v->NOTE ?? ''),
            'birthday' => CardForm::birthdayParts($v instanceof VObject\Component\VCard ? $v : null),
            'address' => isset($v->ADR) ? (static function (array $a): string {
                $a = array_pad($a, 7, '');

                return implode("\n", array_filter([$a[2], trim($a[5] . ' ' . $a[3]), $a[6]]));
            })($v->ADR->getParts()) : '',
        ];
    }
}
