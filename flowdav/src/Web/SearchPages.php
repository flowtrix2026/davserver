<?php
declare(strict_types=1);

namespace FlowDAV\Web;

use Sabre\VObject;

/** Suche ueber Termine, Aufgaben und Kontakte, nur in dem, was der Benutzer sehen darf. */
trait SearchPages
{
    private const HITS = 50;

    private function search(): void
    {
        $q = mb_substr(trim($this->query('q')), 0, 80);
        $events = $tasks = $contacts = [];
        if (mb_strlen($q) >= 2) {
            $library = new Library($this->pdo, $this->user['username']);
            $events = $this->findEvents($library, $q);
            $tasks = array_filter($library->tasks($this->zone), static fn ($t) => mb_stripos($t['title'] . ' ' . ($t['description'] ?? ''), $q) !== false);
            $contacts = $library->contacts(null, $q);
        }
        $this->render('search', [
            'title' => 'Suche', 'q' => $q, 'events' => array_slice($events, 0, self::HITS),
            'tasks' => array_slice($tasks, 0, self::HITS), 'contacts' => array_slice($contacts, 0, self::HITS), 'limit' => self::HITS,
        ]);
    }

    private function findEvents(Library $library, string $q): array
    {
        $out = [];
        foreach ($library->calendarsFor('VEVENT') as $calendar) {
            foreach ($calendar['node']->getChildren() as $child) {
                try {
                    $data = $child->get();
                    $data = is_resource($data) ? stream_get_contents($data) : $data;
                    $event = EventForm::master(VObject\Reader::read($data));
                    if (!$event || mb_stripos($event->SUMMARY . "\n" . $event->LOCATION . "\n" . $event->DESCRIPTION, $q) === false) {
                        continue;
                    }
                    $allDay = !$event->DTSTART->hasTime();
                    $start = \DateTimeImmutable::createFromInterface($event->DTSTART->getDateTime($this->zone));
                    $out[] = [
                        'cal' => $calendar['key'], 'uri' => $child->getName(), 'title' => (string) ($event->SUMMARY ?? '(ohne Titel)'),
                        'start' => $allDay ? $start : $start->setTimezone($this->zone), 'allDay' => $allDay, 'series' => isset($event->RRULE),
                        'calendar' => $calendar['name'], 'color' => $calendar['color'], 'location' => (string) ($event->LOCATION ?? ''),
                    ];
                } catch (\Throwable $e) {
                    error_log('FlowDAV: Termin nicht durchsuchbar: ' . get_class($e));
                }
            }
        }
        // Kuenftiges zuerst (naechstes oben), danach Vergangenes (juengstes oben).
        $today = new \DateTimeImmutable('today', $this->zone);
        usort($out, static fn ($a, $b) => [$a['start'] < $today, abs($a['start']->getTimestamp() - $today->getTimestamp())] <=> [$b['start'] < $today, abs($b['start']->getTimestamp() - $today->getTimestamp())]);

        return $out;
    }
}
