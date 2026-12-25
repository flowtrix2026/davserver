<?php
declare(strict_types=1);

namespace FlowDAV;

use PDO;
use Sabre\DAV\Exception\Conflict;
use Sabre\VObject;

/** Raeume und Fahrzeuge: gemeinsame Kalender, in denen sich Termine nicht ueberschneiden duerfen. */
final class Resources
{
    public const KINDS = ['room' => 'Raum', 'vehicle' => 'Fahrzeug', 'device' => 'Gerät'];

    public function __construct(private readonly PDO $pdo, private readonly string $zone = 'Europe/Berlin')
    {
    }

    /** @return list<array{resid: int, kind: string, name: string}> */
    public function all(): array
    {
        return $this->pdo->query('SELECT r.resid, r.kind, i.displayname AS name FROM fd_resource r JOIN calendarinstances i ON i.calendarid = r.resid AND i.access = 1 ORDER BY r.kind, i.displayname')->fetchAll();
    }

    /** Vor dem Speichern: wirft Conflict, wenn die Ressource in dieser Zeit schon belegt ist. */
    public function guard(string $calendarPath, string $uri, VObject\Component\VCalendar $vcal, string $moved = ''): void
    {
        $p = explode('/', trim($calendarPath, '/'));
        if (count($p) < 3 || $p[0] !== 'calendars') {
            return;
        }
        $q = $this->pdo->prepare('SELECT r.resid FROM calendarinstances i JOIN fd_resource r ON r.resid = i.calendarid WHERE i.principaluri = ? AND i.uri = ?');
        $q->execute(["principals/{$p[1]}", $p[2]]);
        $resid = $q->fetchColumn();
        $q->closeCursor();
        if ($resid === false || !isset($vcal->VEVENT)) {
            return;
        }
        $zone = new \DateTimeZone('UTC');
        $available = new Availability($this->pdo, new \DateTimeZone($this->zone));
        $from = \DateTimeImmutable::createFromInterface($vcal->VEVENT->DTSTART->getDateTime($zone))->modify('-1 day');
        // Serien werden fuer zwei Jahre ab ihrem Beginn geprueft, fruehestens ab heute.
        $from = max($from, new \DateTimeImmutable('-1 day'));
        $to = $from->modify('+2 years');
        $mine = $available->periods($vcal, $from, $to);
        if (!$mine) {
            return;
        }
        // $moved: der Eintrag, der gerade innerhalb desselben Kalenders umbenannt wird.
        $busy = $available->calendar((int) $resid, $from, $to, [$uri, $moved]);
        foreach ($mine as [$start, $end]) {
            if (!Availability::isFree($busy, $start, $end)) {
                throw new Conflict('Schon belegt am ' . $start->format('d.m.Y H:i') . '. Bitte eine andere Zeit wählen.');
            }
        }
    }
}
