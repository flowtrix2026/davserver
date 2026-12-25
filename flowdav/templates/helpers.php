<?php
declare(strict_types=1);

function e(?string $text): string
{
    return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function url(string $page, array $args = []): string
{
    return e('/?' . http_build_query(['p' => $page] + array_filter($args, static fn ($v) => $v !== null && $v !== '')));
}

/** Eigene, schlichte Strichsymbole; keine externe Bibliothek. */
function icon(string $name): string
{
    $paths = [
        'overview' => 'M3 11l9-8 9 8M5 10v10h14V10',
        'calendar' => 'M4 6h16v14H4zM4 10h16M8 3v4M16 3v4',
        'contacts' => 'M8 8a4 4 0 1 0 8 0 4 4 0 1 0-8 0M4 21c1-5 15-5 16 0',
        'tasks' => 'M4 6l2 2 3-3M4 17l2 2 3-3M12 7h8M12 18h8',
        'folders' => 'M3 6h6l2 2h10v11H3z',
        'security' => 'M12 3l8 3v6c0 5-4 8-8 9-4-1-8-4-8-9V6z',
        'news' => 'M12 3l2.5 5.5L20 9.5l-4 4 1 6-5-3-5 3 1-6-4-4 5.5-1z',
        'help' => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM9.5 9.5a2.5 2.5 0 1 1 3.5 2.300c-.7.4-1 .9-1 1.700M12 17h.01',
        'availability' => 'M12 3a9 9 0 1 0 0 18 9 9 0 0 0 0-18zM12 7v5l4 2',
        'resources' => 'M5 21V3h14v18M3 21h18M9 8h2M13 8h2M9 12h2M13 12h2M10 21v-4h4v4',
        'booking' => 'M10 13a5 5 0 0 0 7 0l3-3a5 5 0 0 0-7-7l-1 1M14 11a5 5 0 0 0-7 0l-3 3a5 5 0 0 0 7 7l1-1',
        'extras' => 'M12 3l3 6 6 1-4 4 1 6-6-3-6 3 1-6-4-4 6-1z',
        'trash' => 'M4 7h16M9 7V4h6v3M6 7l1 14h10l1-14M10 11v6M14 11v6',
        'mine' => 'M4 6h16v14H4zM4 10h16M9 3v4M15 3v4M12 13v4M10 15h4',
        'devices' => 'M7 3h10v18H7zM11 18h2',
        'users' => 'M6 9a3 3 0 1 0 6 0 3 3 0 1 0-6 0M3 20c1-5 11-5 12 0M16 6a3 3 0 0 1 0 6M18 15c2 1 3 3 3 5',
        'organisation' => 'M4 21V4h10v17M14 9h6v12M7 8h4M7 12h4M7 16h4M3 21h18',
        'settings' => 'M4 7h10M18 7h2M4 17h2M10 17h10M14 5v4M6 15v4',
    ];

    return '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="' . $paths[$name] . '"/></svg>';
}

function weekday(\DateTimeInterface $d): string
{
    return ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'][(int) $d->format('N') - 1];
}

function monthName(\DateTimeInterface $d): string
{
    return ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'][(int) $d->format('n') - 1] . ' ' . $d->format('Y');
}

function timeText(array $event): string
{
    if ($event['allDay']) {
        return 'ganztägig';
    }
    $end = $event['end'] && $event['end']->format('Ymd') === $event['start']->format('Ymd') ? '–' . $event['end']->format('H:i') : '';

    return $event['start']->format('H:i') . $end;
}

function eventLink(array $event): string
{
    if (isset($event['link'])) {
        return url($event['link']);
    }

    return isset($event['card']) ? url('contacts', ['book' => $event['card'][0], 'card' => $event['card'][1]])
        : url('event', ['cal' => $event['cal'], 'uri' => $event['uri'], 'rid' => $event['rid']]);
}

function eventRow(array $event): string
{
    return '<li class="event"><span class="dot c' . (int) $event['color'] . '"></span>'
        . '<span class="when"><strong>' . weekday($event['start']) . ', ' . $event['start']->format('d.m.') . '</strong> ' . e(timeText($event)) . '</span>'
        . '<span class="what"><a href="' . eventLink($event) . '">' . e($event['title']) . '</a><small>' . e(implode(' · ', array_filter([$event['calendar'], $event['location']]))) . '</small></span></li>';
}
