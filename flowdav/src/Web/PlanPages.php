<?php
declare(strict_types=1);

namespace FlowDAV\Web;

use FlowDAV\Admin;
use FlowDAV\Audit;
use FlowDAV\Availability;
use FlowDAV\Resources;
use PDO;

/** "Wer hat Zeit?" und die Uebersicht der Raeume und Fahrzeuge. */
trait PlanPages
{
    private const DAY_FROM = 7;
    private const DAY_TO = 19;

    /** @return array<string, string> Benutzername => Anzeigename, ohne Gaeste */
    private function members(): array
    {
        // Verkettung heisst in MySQL und SQLite verschieden.
        $uri = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? "CONCAT('principals/', u.username)" : "'principals/' || u.username";

        return $this->pdo->query("SELECT u.username, p.displayname FROM fd_users u JOIN principals p ON p.uri = $uri WHERE u.active = 1 AND u.role <> 'guest' ORDER BY p.displayname")->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    private function availability(): void
    {
        if ($this->user['role'] === 'guest') {
            $this->forbidden();

            return;
        }
        $members = $this->members();
        $day = $this->day($this->query('d'))->setTime(0, 0);
        $minutes = in_array((int) $this->query('len'), [30, 60, 90, 120], true) ? (int) $this->query('len') : 60;
        $chosen = array_values(array_intersect(array_keys($members), is_array($_GET['who'] ?? null) ? array_filter($_GET['who'], 'is_string') : []));
        $chosen = $chosen ?: array_slice(array_keys($members), 0, 25);
        $available = new Availability($this->pdo, $this->zone);
        $rows = [];
        $all = [];
        foreach ($chosen as $name) {
            $busy = $available->user((string) $name, $day, $day->modify('+14 days'));
            array_push($all, ...$busy);
            $cells = [];
            for ($i = 0; $i < (self::DAY_TO - self::DAY_FROM) * 2; ++$i) {
                $start = $day->setTime(self::DAY_FROM, $i * 30);
                $cells[] = !Availability::isFree($busy, $start, $start->modify('+30 minutes'));
            }
            $rows[$members[$name]] = $cells;
        }
        $this->render('availability', [
            'title' => 'Wer hat Zeit?', 'members' => $members, 'chosen' => $chosen, 'rows' => $rows, 'day' => $day, 'len' => $minutes,
            'hours' => range(self::DAY_FROM, self::DAY_TO - 1), 'slots' => Availability::slots($all, $day, 14, 8, 18, $minutes, 12, \FlowDAV\Holidays::closed($this->pdo, $this->user['username'])),
        ]);
    }

    private function resources(): void
    {
        $library = new Library($this->pdo, $this->user['username']);
        $mine = [];
        foreach ($library->calendarsFor('VEVENT') as $c) {
            $mine[$this->calendarId($c['key'])] = $c;
        }
        $available = new Availability($this->pdo, $this->zone);
        $today = new \DateTimeImmutable('today', $this->zone);
        $items = [];
        foreach ((new Resources($this->pdo))->all() as $r) {
            $calendar = $mine[(int) $r['resid']] ?? null;
            if (!$calendar) {
                continue;
            }
            $items[] = $r + ['key' => $calendar['key'], 'writable' => $calendar['writable'],
                'busy' => $available->calendar((int) $r['resid'], $today, $today->modify('+7 days'))];
        }
        $this->render('resources', ['title' => 'Räume und Fahrzeuge', 'items' => $items, 'kinds' => Resources::KINDS]);
    }

    private function createResource(): void
    {
        $name = trim($this->field('name'));
        $kind = $this->field('kind');
        if (!$this->isAdmin()) {
            $this->forbidden();

            return;
        }
        if ($name === '' || mb_strlen($name) > 80 || !isset(Resources::KINDS[$kind])) {
            $_SESSION['error'] = 'Bitte Namen (höchstens 80 Zeichen) und Art angeben.';
        } else {
            $admin = new Admin($this->pdo);
            $id = $admin->createSharedCalendar($this->user['username'], 'r-' . bin2hex(random_bytes(8)), $name);
            $admin->share($this->user['username'], 'calendar', $id, '*', 'write');
            $this->pdo->prepare('INSERT INTO fd_resource (resid, kind) VALUES (?, ?)')->execute([$id, $kind]);
            Audit::log($this->pdo, $this->user['username'], 'resource_created', $name);
            $_SESSION['flash'] = 'Angelegt. Alle Mitglieder können jetzt buchen.';
        }
        $this->redirect('resources');
    }
}
