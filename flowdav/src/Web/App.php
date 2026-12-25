<?php
declare(strict_types=1);

namespace FlowDAV\Web;

use FlowDAV\Schema;
use FlowDAV\Admin;
use FlowDAV\Audit;
use FlowDAV\Auth\PasswordBackend;
use FlowDAV\Rights;
use FlowDAV\Tenant;
use FlowDAV\Transport;
use FlowDAV\TwoFactor;
use PDO;
use Sabre\VObject;

final class App
{
    use FolderPages;
    use TaskPages;
    use SecurityPages;
    use MinePages;
    use MailPages;
    use Invites;
    use TrashPages;
    use SearchPages;
    use PlanPages;
    use BookingPages;
    use ExtraPages;
    use OrganisationPages;

    public const ROLES = ['superadmin' => 'Superadmin', 'domainadmin' => 'Domainadmin', 'user' => 'Benutzer', 'guest' => 'Gast'];
    private const PER_PAGE = 50;

    private Tenant $tenant;
    private PDO $pdo;
    private ?array $user = null;
    private \DateTimeZone $zone;

    public function __construct(private readonly array $config)
    {
    }

    public function run(): void
    {
        $tenant = Tenant::forHost($this->config, $_SERVER['HTTP_HOST'] ?? '');
        if (!$tenant) {
            http_response_code(404);

            return;
        }
        if (!Transport::allowed($this->config)) {
            http_response_code(403);
            echo 'HTTPS erforderlich';

            return;
        }
        header("Content-Security-Policy: default-src 'none'; style-src 'self'; font-src 'self'; manifest-src 'self'; script-src 'self'; img-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: same-origin');
        header('Cache-Control: no-store');
        if (Transport::isHttps()) {
            header('Strict-Transport-Security: max-age=31536000');
        }

        $this->tenant = $tenant;
        $this->pdo = $tenant->connect();
        $this->zone = new \DateTimeZone($this->config['tenants'][$tenant->host]['timezone'] ?? 'Europe/Berlin');
        if (!Schema::current($this->pdo)) {
            http_response_code(503);
            header('Content-Type: text/plain; charset=utf-8');
            echo "FlowDAV wurde aktualisiert. Die Administration muss einmal ausführen: php bin/flowdav.php {$tenant->host} aktualisieren";

            return;
        }
        // Firmenfarbe und Logo sind oeffentlich (Anmeldeseite) und brauchen keine Sitzung.
        if (in_array($_GET['p'] ?? '', ['brand', 'logo'], true)) {
            $this->brandFile($_GET['p']);

            return;
        }
        Session::start();
        $this->user = Session::user($this->pdo, $tenant->host);

        $page = $this->query('p') ?: 'overview';
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            if (!Session::checkCsrf($_POST['csrf'] ?? null)) {
                $this->render('message', ['title' => 'Anfrage abgelehnt', 'text' => 'Das Formular ist abgelaufen. Bitte die Seite neu laden.'], 400);

                return;
            }
            $this->post($page);

            return;
        }
        if ($page === 'book') {
            $this->book($this->query('t'), false);

            return;
        }
        if ($page === 'rsvp') {
            $this->rsvp($this->query('t'), '');

            return;
        }
        if (!$this->user && ($page === 'forgot' || $page === 'reset')) {
            $page === 'forgot' ? $this->forgot() : $this->reset();

            return;
        }
        if (!$this->user) {
            $this->render('login', ['title' => 'Anmelden', 'error' => null]);

            return;
        }
        match ($page) {
            'overview' => $this->overview(),
            'calendar' => $this->calendar(),
            'event' => $this->event(),
            'export' => $this->export(),
            'contact_edit' => $this->contactEdit(),
            'contacts' => $this->contacts(),
            'tasks' => $this->tasks(),
            'task' => $this->task(),
            'mine' => $this->mine(),
            'devices' => $this->devices(),
            'trash' => $this->trash(),
            'search' => $this->search(),
            'availability' => $this->availability(),
            'resources' => $this->resources(),
            'booking' => $this->booking(),
            'extras' => $this->extras(),
            'news' => $this->render('news', ['title' => 'Neuerungen']),
            'help' => $this->render('help', ['title' => 'Anleitung']),
            'folders' => $this->folders(),
            'folder' => $this->folder(),
            'users' => $this->users(),
            'security' => $this->security(),
            'organisation' => $this->organisation(),
            'settings' => $this->settings(),
            default => $this->render('message', ['title' => 'Nicht gefunden', 'text' => 'Diese Seite gibt es nicht.'], 404),
        };
    }

    private function post(string $page): void
    {
        if ($page === 'login') {
            $name = $this->field('username');
            $backend = new PasswordBackend($this->pdo, $_SERVER['REMOTE_ADDR'] ?? '', false);
            if ($name !== '' && $backend->verify($name, $this->field('password', false))) {
                $twofactor = new TwoFactor($this->pdo);
                if ($twofactor->enabled($name) && !$twofactor->verify($name, $this->field('code'), $_SERVER['REMOTE_ADDR'] ?? '')) {
                    $this->render('login', ['title' => 'Anmelden', 'askCode' => true, 'error' => 'Bitte zusätzlich den Code aus deiner Authenticator-App eingeben.'], 401);

                    return;
                }
                Session::login($this->pdo, $this->tenant->host, $name);
                Audit::log($this->pdo, $name, 'web_login');
                $this->redirect('overview');

                return;
            }
            $this->render('login', ['title' => 'Anmelden', 'error' => 'Anmeldung nicht möglich. Benutzer oder Passwort prüfen; nach vielen Fehlversuchen 15 Minuten warten.'], 401);

            return;
        }
        if ($page === 'theme') {
            $theme = $this->field('theme') === 'light' ? 'light' : 'dark';
            setcookie('theme', $theme, ['expires' => time() + 31536000, 'path' => '/', 'secure' => Transport::isHttps(), 'httponly' => true, 'samesite' => 'Lax']);
            $back = $this->field('back');
            $this->redirect(preg_match('/^[a-z]+$/', $back) ? $back : 'overview');

            return;
        }
        if ($page === 'book') {
            $this->book($this->field('t'), true);

            return;
        }
        if ($page === 'rsvp') {
            $this->rsvp($this->field('t'), $this->field('answer'));

            return;
        }
        if (!$this->user && ($page === 'forgot' || $page === 'reset')) {
            $page === 'forgot' ? $this->forgotAction() : $this->resetAction();

            return;
        }
        if (!$this->user) {
            $this->redirect('overview');

            return;
        }
        if ($page === 'logout') {
            Session::destroy();
            $this->redirect('overview');

            return;
        }
        if ($page === 'organisation' && $this->isAdmin()) {
            $this->organisationAction();

            return;
        }
        if ($page === 'mailbox') {
            $this->mailboxAction();

            return;
        }
        if ($page === 'mydata') {
            $this->myData();

            return;
        }
        if ($page === 'booking') {
            $this->bookingAction();

            return;
        }
        if ($page === 'extras') {
            $this->extrasAction();

            return;
        }
        if ($page === 'resources') {
            $this->createResource();

            return;
        }
        if ($page === 'trash') {
            $this->trashAction();

            return;
        }
        if ($page === 'invite') {
            $this->invite();

            return;
        }
        if ($page === 'mine') {
            $this->mineAction();

            return;
        }
        if ($page === 'move') {
            $this->moveEvent();

            return;
        }
        if ($page === 'twofactor') {
            $this->twoFactorAction();

            return;
        }
        if ($page === 'apppassword') {
            $this->appPasswordAction();

            return;
        }
        if ($page === 'password') {
            $this->changePassword();

            return;
        }
        if ($page === 'task') {
            $this->saveTask();

            return;
        }
        if ($page === 'folder') {
            $this->folderAction();

            return;
        }
        if (in_array($page, ['event', 'contact_edit', 'import'], true)) {
            match ($page) {
                'event' => $this->saveEvent(),
                'contact_edit' => $this->saveContact(),
                'import' => $this->import(),
            };

            return;
        }
        if ($page === 'users' && $this->isAdmin()) {
            $this->userAction();

            return;
        }
        Audit::log($this->pdo, $this->user['username'], 'denied', 'web:post ' . preg_replace('/[^a-z]/', '', $page));
        $this->forbidden();
    }

    private function userAction(): void
    {
        $admin = new Admin($this->pdo);
        $actor = $this->user['username'];
        try {
            if ($this->field('action') === 'create') {
                $email = $this->field('email');
                $display = $this->field('displayname');
                if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $display === '' || mb_strlen($display) > 80) {
                    throw new \InvalidArgumentException('Name oder E-Mail-Adresse ist ungültig');
                }
                $admin->createUser($actor, $this->field('username'), $this->field('password', false), $this->field('role'), $display, $email);
                $_SESSION['flash'] = 'Benutzer angelegt.';
            } elseif ($this->field('action') === 'delete') {
                if ($this->field('confirm') !== $this->field('username')) {
                    throw new \InvalidArgumentException('Zur Bestätigung bitte den Benutzernamen eingeben');
                }
                $admin->deleteUser($actor, $this->field('username'));
                $_SESSION['flash'] = 'Konto gelöscht.';
            } elseif ($this->field('action') === 'password') {
                if ($this->field('username') === $actor) {
                    throw new \InvalidArgumentException('Das eigene Passwort bitte unter Einstellungen ändern');
                }
                $admin->setPassword($actor, $this->field('username'), $this->field('password', false));
                $_SESSION['flash'] = 'Neues Passwort gesetzt.';
            } else {
                $admin->setActive($actor, $this->field('username'), $this->field('action') === 'enable');
                $_SESSION['flash'] = 'Status geändert.';
            }
        } catch (\PDOException $e) {
            error_log('FlowDAV: Benutzerverwaltung: ' . $e->getCode());
            $_SESSION['error'] = 'Speichern fehlgeschlagen. Gibt es den Benutzernamen oder die E-Mail-Adresse schon?';
        } catch (\InvalidArgumentException | \RuntimeException $e) {
            $_SESSION['error'] = $e->getMessage();
        }
        $this->redirect('users');
    }

    private function overview(): void
    {
        $library = new Library($this->pdo, $this->user['username']);
        $now = new \DateTimeImmutable('now', $this->zone);
        $events = $library->events($now->setTime(0, 0), $now->modify('+14 days'))['events'];
        $events = [...$events, ...$library->birthdays($now->setTime(0, 0), $now->setTime(0, 0)->modify('+14 days')), ...$library->extras($now->setTime(0, 0), $now->setTime(0, 0)->modify('+14 days'))];
        usort($events, static fn ($a, $b) => [$a['start']->format('Y-m-d'), !$a['allDay'], $a['start']] <=> [$b['start']->format('Y-m-d'), !$b['allDay'], $b['start']]);
        $events = array_values(array_filter($events, static fn ($e) => $e['allDay'] || ($e['end'] ?? $e['start']) >= $now));
        $shared = [];
        foreach ($library->calendars() as $c) {
            if ($c['shared']) {
                $shared[] = ['Kalender', $c['name'], 'calendar'];
            }
        }
        foreach ($library->addressBooks() as $b) {
            if ($b['shared']) {
                $shared[] = ['Adressbuch', $b['name'], 'contacts'];
            }
        }
        $tasks = array_filter($library->tasks($this->zone), static fn ($t) => !$t['done']);
        $backup = $this->isAdmin() ? (new Admin($this->pdo))->lastBackup() : null;
        $this->render('overview', ['backup' => $backup, 'backupOld' => $this->isAdmin() && (!$backup || $backup < time() - 7 * 86400), 'zone' => $this->zone, 'tasks' => array_slice($tasks, 0, 8), 'title' => 'Übersicht', 'events' => array_slice($events, 0, 8), 'shared' => $shared]);
    }

    private function calendar(): void
    {
        $view = in_array($this->query('v'), ['week', 'day', 'list'], true) ? $this->query('v') : 'month';
        $date = $this->day($this->query('d') ?: ($this->query('m') !== '' ? $this->query('m') . '-01' : ''));
        $library = new Library($this->pdo, $this->user['username']);
        $calendars = $library->calendarsFor('VEVENT');
        $subscriptions = $library->subscriptions();
        $toggle = $this->query('toggle');
        $hidden = $_SESSION['hidden'] ?? [];
        if ($toggle !== '' && ($toggle === '_birthdays' || in_array($toggle, [...array_column($calendars, 'key'), ...array_column($subscriptions, 'key')], true))) {
            $hidden = in_array($toggle, $hidden, true) ? array_values(array_diff($hidden, [$toggle])) : [...$hidden, $toggle];
            $_SESSION['hidden'] = $hidden;
        }
        [$from, $to] = match ($view) {
            'day' => [$date, $date->modify('+1 day')],
            'week' => [$monday = $date->modify('-' . ((int) $date->format('N') - 1) . ' days'), $monday->modify('+7 days')],
            default => [$date->modify('first day of this month'), $date->modify('first day of next month')],
        };
        if ($view === 'month') {
            $from = $from->modify('-' . ((int) $from->format('N') - 1) . ' days');
            $to = $to->modify('+' . ((8 - (int) $to->format('N')) % 7) . ' days');
        }
        $result = $library->events($from, $to);
        $search = mb_substr($this->query('q'), 0, 80);
        $all = [...$result['events'], ...(in_array('_birthdays', $hidden, true) ? [] : $library->birthdays($from, $to)), ...$library->extras($from, $to)];
        usort($all, static fn ($a, $b) => [$a['start']->format('Y-m-d'), !$a['allDay'], $a['start']] <=> [$b['start']->format('Y-m-d'), !$b['allDay'], $b['start']]);
        $events = array_filter($all, static fn ($e) => !in_array($e['cal'], $hidden, true)
            && ($search === '' || mb_stripos($e['title'] . ' ' . $e['location'], $search) !== false));
        $days = [];
        foreach ($events as $event) {
            // Mehrtaegige Termine an jedem betroffenen Tag zeigen; das Ende ist exklusiv.
            $day = max($event['start']->setTime(0, 0), $from);
            $end = $event['end'] ?? $event['start'];
            do {
                if ($day < $to) {
                    $days[$day->format('Y-m-d')][] = $event;
                }
                $day = $day->modify('+1 day');
            } while ($day < $end && $day < $to);
        }
        ksort($days);
        $this->render('calendar', [
            'title' => 'Kalender', 'view' => $view, 'date' => $date, 'from' => $from, 'to' => $to, 'days' => $days,
            'calendars' => $calendars, 'subscriptions' => $subscriptions, 'hidden' => $hidden, 'search' => $search, 'errors' => $result['errors'],
            'today' => (new \DateTimeImmutable('now', $this->zone))->format('Y-m-d'),
        ]);
    }

    private function day(string $value): \DateTimeImmutable
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, $this->zone);
        if (!$d || (int) $d->format('Y') < 1970 || (int) $d->format('Y') > 2100) {
            $d = new \DateTimeImmutable('today', $this->zone);
        }

        return $d;
    }

    private function event(): void
    {
        $library = new Library($this->pdo, $this->user['username']);
        $writable = array_values(array_filter($library->calendarsFor('VEVENT'), static fn ($c) => $c['writable']));
        $uri = $this->query('uri');
        if ($uri === '') {
            if (!$writable) {
                $this->forbidden();

                return;
            }
            $form = EventForm::blank($this->day($this->query('d')));
            // Vorbelegung aus "Wer hat Zeit?" und "Raeume".
            if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $this->query('t'))) {
                $start = new \DateTimeImmutable($form['start_date'] . ' ' . $this->query('t'));
                $end = $start->modify('+' . max(15, min(480, (int) ($this->query('len') ?: 60))) . ' minutes');
                [$form['start_time'], $form['end_date'], $form['end_time']] = [$start->format('H:i'), $end->format('Y-m-d'), $end->format('H:i')];
            }
            $preset = current(array_filter($writable, fn ($c) => $c['key'] === $this->query('to'))) ?: null;
            $this->eventPage($form, $preset, '', '', $writable);

            return;
        }
        $calendar = $library->calendar($this->query('cal'));
        $object = $library->object($calendar, $uri);
        $rid = $this->query('rid');
        $cal = $object ? VObject\Reader::read($object['data']) : null;
        $master = !$cal ? null : ($rid === '' ? EventForm::master($cal) : EventForm::occurrence($cal, $rid, $this->zone));
        if (!$master) {
            $this->render('message', ['title' => 'Nicht gefunden', 'text' => 'Diesen Termin gibt es nicht oder er ist nicht freigegeben.'], 404);

            return;
        }
        $this->eventPage(EventForm::read($master, $this->zone), $calendar, $uri, $object['etag'], $writable, null, $rid);
    }

    private function eventPage(array $form, ?array $calendar, string $uri, string $etag, array $writable, ?SaveError $error = null, string $rid = ''): void
    {
        $invitees = $uri !== '' && $calendar ? $this->invitees($this->calendarId($calendar['key']), $uri) : [];
        $changed = false;
        if ($invitees && ($object = (new Library($this->pdo, $this->user['username']))->object($calendar, $uri))) {
            $changed = (bool) array_diff($invitees, [self::fingerprint($object['data'])]);
        }
        $canInvite = $this->mailEnabled() && $this->user['role'] !== 'guest';
        $this->render('event', [
            'canInvite' => $canInvite, 'contacts' => $canInvite ? $this->suggestions() : [], 'invite' => $this->field('invite'),
            'invitees' => array_map('strval', array_keys($invitees)), 'changed' => $changed,
            'answers' => $invitees ? $this->answers($this->calendarId($calendar['key']), $uri) : [],
            'rid' => $rid,
            'title' => $uri === '' ? 'Neuer Termin' : ($form['title'] ?: 'Termin'), 'form' => $form, 'calendar' => $calendar,
            'uri' => $uri, 'etag' => $etag, 'writable' => $writable, 'problem' => $error?->getMessage(),
            'editable' => $uri === '' || ($calendar['writable'] ?? false),
        ], $error?->getCode() ?: 200);
    }

    private function saveEvent(): void
    {
        $library = new Library($this->pdo, $this->user['username']);
        $calendar = $library->calendar($this->field('cal'));
        $uri = $this->field('uri');
        $etag = $this->field('etag', false);
        $rid = $this->field('rid');
        $form = ['allday' => isset($_POST['allday']), 'series' => false];
        foreach (['title', 'location', 'description', 'repeat', 'interval', 'until', 'count', 'reminder', 'start_date', 'start_time', 'end_date', 'end_time'] as $k) {
            $form[$k] = $this->field($k);
        }
        try {
            if (!$calendar || !$calendar['writable']) {
                throw new SaveError('Dafür fehlt dir das Schreibrecht.', 403);
            }
            $writer = new DavWriter($this->tenant, $this->pdo, $this->user['username']);
            $path = "calendars/{$this->user['username']}/{$calendar['key']}/";
            if ($uri === '') {
                // Adressen vor dem Anlegen pruefen: bei einem Tippfehler entsteht noch kein Termin.
                $recipients = $this->field('invite') !== '' && $this->mailEnabled() && $this->user['role'] !== 'guest'
                    ? self::recipients($this->field('invite')) : [];
                $new = bin2hex(random_bytes(16)) . '.ics';
                $writer->put($path . $new, EventForm::create($form, $this->zone), 'text/calendar', null);
                if ($recipients) {
                    $sent = $this->trySend(function () use ($calendar, $new, $recipients): void {
                        $library = new Library($this->pdo, $this->user['username']);
                        $object = $library->object($library->calendar($calendar['key']), $new) ?? throw new SaveError('Termin nicht gefunden.', 404);
                        $this->sendInvitations($this->calendarId($calendar['key']), $new, $object['data'], $recipients, []);
                    });
                    if (!$sent) {
                        // Der Termin ist gespeichert; auf seiner Seite kann erneut eingeladen werden.
                        $_SESSION['error'] = 'Termin gespeichert, aber nicht verschickt. ' . $_SESSION['error'];
                        $this->redirect('event', ['cal' => $calendar['key'], 'uri' => $new]);

                        return;
                    }
                    $this->redirect('calendar', ['d' => $form['start_date']]);

                    return;
                }
            } else {
                $object = $library->object($calendar, $uri) ?? throw new SaveError('Der Eintrag ist nicht mehr vorhanden.', 404);
                if ($this->field('action') === 'delete') {
                    $_SESSION['flash'] = 'Termin gelöscht.';
                    if ($rid === '') {
                        $cancel = $this->prepareCancel($calendar, $uri, $object['data'], isset($_POST['notify']));
                        $writer->delete($path . $uri, $etag);
                        $cancel && $cancel();
                    } else {
                        $writer->put($path . $uri, EventForm::deleteOccurrence(VObject\Reader::read($object['data']), $rid, $this->zone), 'text/calendar', $etag);
                        $this->notifyChange($calendar, $uri, isset($_POST['notify']));
                    }
                    $this->redirect('calendar', ['d' => $form['start_date']]);

                    return;
                }
                if ($object['etag'] !== $etag) {
                    throw new SaveError('Der Eintrag wurde inzwischen geändert. Nichts wurde überschrieben. Bitte neu öffnen.', 409);
                }
                $data = EventForm::update(VObject\Reader::read($object['data']), $form, $this->zone, $rid);
                $target = $this->field('target') !== '' && $rid === '' ? $library->calendar($this->field('target')) : null;
                if (!$target || $target['key'] === $calendar['key']) {
                    $writer->put($path . $uri, $data, 'text/calendar', $etag);
                } else {
                    if (!$target['writable'] || !in_array('VEVENT', $target['components'], true)) {
                        throw new SaveError('Im Zielkalender fehlt dir das Schreibrecht.', 403);
                    }
                    // Erst im Ziel anlegen, dann die Quelle entfernen; klappt das nicht, bleibt nur die Quelle.
                    $new = "calendars/{$this->user['username']}/{$target['key']}/$uri";
                    $writer->put($new, $data, 'text/calendar', null, true);
                    try {
                        $writer->delete($path . $uri, $etag, false);
                    } catch (SaveError $e) {
                        $writer->delete($new, '', false);
                        throw $e;
                    }
                    $this->pdo->prepare('UPDATE fd_invite SET resid = ? WHERE resid = ? AND uri = ?')
                        ->execute([$this->calendarId($target['key']), $this->calendarId($calendar['key']), $uri]);
                    $calendar = $target;
                }
            }
        } catch (SaveError $e) {
            $writable = array_values(array_filter($library->calendarsFor('VEVENT'), static fn ($c) => $c['writable']));
            $this->eventPage($form, $calendar, $uri, $etag, $writable, $e, $rid);

            return;
        }
        $_SESSION['flash'] = 'Termin gespeichert.';
        if ($uri !== '') {
            $this->notifyChange($calendar, $uri, isset($_POST['notify']));
        }
        $this->redirect('calendar', ['d' => $form['start_date']]);
    }

    /** Ziehen mit der Maus: verschiebt Beginn und Ende um ganze Tage. */
    private function moveEvent(): void
    {
        $library = new Library($this->pdo, $this->user['username']);
        $calendar = $library->calendar($this->field('cal'));
        $uri = $this->field('uri');
        $etag = $this->field('etag', false);
        $rid = $this->field('rid');
        $from = $this->day($this->field('from'));
        $to = $this->day($this->field('to'));
        try {
            if (!$calendar || !$calendar['writable']) {
                throw new SaveError('Dafür fehlt dir das Schreibrecht.', 403);
            }
            $object = $library->object($calendar, $uri) ?? throw new SaveError('Der Eintrag ist nicht mehr vorhanden.', 404);
            if ($object['etag'] !== $etag) {
                throw new SaveError('Der Termin wurde inzwischen geändert. Bitte neu laden.', 409);
            }
            $cal = VObject\Reader::read($object['data']);
            $event = $rid === '' ? EventForm::master($cal) : EventForm::occurrence(clone $cal, $rid, $this->zone);
            if (!$event) {
                throw new SaveError('Diesen Termin gibt es nicht.', 404);
            }
            $form = EventForm::read($event, $this->zone);
            $shift = $from->diff($to)->format('%r%a') . ' days';
            foreach (['start_date', 'end_date'] as $k) {
                $form[$k] = (new \DateTimeImmutable($form[$k]))->modify($shift)->format('Y-m-d');
            }
            $writer = new DavWriter($this->tenant, $this->pdo, $this->user['username']);
            $writer->put("calendars/{$this->user['username']}/{$calendar['key']}/$uri", EventForm::update($cal, $form, $this->zone, $rid), 'text/calendar', $etag);
            $_SESSION['flash'] = 'Termin verschoben.';
            $this->notifyChange($calendar, $uri, false);
        } catch (SaveError $e) {
            $_SESSION['error'] = $e->getMessage();
        }
        $this->redirect('calendar', ['d' => $to->format('Y-m-d')]);
    }

    private function contactEdit(): void
    {
        $library = new Library($this->pdo, $this->user['username']);
        $books = $library->addressBooks();
        $uri = $this->query('card');
        if ($uri === '') {
            $this->contactPage(CardForm::read(null), $this->query('book'), '', '', $books);

            return;
        }
        $book = $books[$this->query('book')] ?? null;
        $object = $library->object($book, $uri);
        if (!$object || !$book['writable']) {
            $this->forbidden();

            return;
        }
        $this->contactPage(CardForm::read(VObject\Reader::read($object['data'])), $this->query('book'), $uri, $object['etag'], $books);
    }

    private function contactPage(array $form, string $book, string $uri, string $etag, array $books, ?SaveError $error = null): void
    {
        $writable = array_filter($books, static fn ($b) => $b['writable']);
        if (!$writable) {
            $this->forbidden();

            return;
        }
        $this->render('contact_edit', [
            'title' => $uri === '' ? 'Neuer Kontakt' : 'Kontakt bearbeiten', 'form' => $form, 'book' => $book,
            'uri' => $uri, 'etag' => $etag, 'writable' => $writable, 'problem' => $error?->getMessage(),
        ], $error?->getCode() ?: 200);
    }

    private function saveContact(): void
    {
        $library = new Library($this->pdo, $this->user['username']);
        $books = $library->addressBooks();
        $key = $this->field('book');
        $book = $books[$key] ?? null;
        $uri = $this->field('uri');
        $etag = $this->field('etag', false);
        $form = [];
        foreach (['given', 'family', 'org', 'title', 'street', 'city', 'zip', 'country', 'note', 'birthday'] as $k) {
            $form[$k] = $this->field($k);
        }
        foreach (['emails', 'phones'] as $k) {
            $form[$k] = array_values(array_filter(is_array($_POST[$k] ?? null) ? $_POST[$k] : [], 'is_string'));
        }
        try {
            if (!$book || !$book['writable']) {
                throw new SaveError('Dafür fehlt dir das Schreibrecht.', 403);
            }
            $writer = new DavWriter($this->tenant, $this->pdo, $this->user['username']);
            $path = "addressbooks/{$this->user['username']}/$key/";
            if ($uri === '') {
                $writer->put($path . bin2hex(random_bytes(16)) . '.vcf', CardForm::write(null, $form), 'text/vcard', null);
            } else {
                $object = $library->object($book, $uri) ?? throw new SaveError('Der Eintrag ist nicht mehr vorhanden.', 404);
                if ($this->field('action') === 'delete') {
                    $writer->delete($path . $uri, $etag);
                    $_SESSION['flash'] = 'Kontakt gelöscht.';
                    $this->redirect('contacts');

                    return;
                }
                if ($object['etag'] !== $etag) {
                    throw new SaveError('Der Eintrag wurde inzwischen geändert. Nichts wurde überschrieben. Bitte neu öffnen.', 409);
                }
                $writer->put($path . $uri, CardForm::write(VObject\Reader::read($object['data']), $form), 'text/vcard', $etag);
            }
        } catch (SaveError $e) {
            $this->contactPage($form, $key, $uri, $etag, $books, $e);

            return;
        }
        $_SESSION['flash'] = 'Kontakt gespeichert.';
        $this->redirect('contacts');
    }

    private function export(): void
    {
        $library = new Library($this->pdo, $this->user['username']);
        $isCalendar = $this->query('cal') !== '';
        $collection = $isCalendar ? $library->calendar($this->query('cal')) : ($library->addressBooks()[$this->query('book')] ?? null);
        if (!$collection) {
            $this->render('message', ['title' => 'Nicht gefunden', 'text' => 'Diese Sammlung gibt es nicht oder sie ist nicht freigegeben.'], 404);

            return;
        }
        $objects = $library->objects($collection);
        $body = $isCalendar ? Transfer::mergeCalendar($objects) : implode('', $objects);
        Audit::log($this->pdo, $this->user['username'], 'export', $collection['name']);
        header('Content-Type: ' . ($isCalendar ? 'text/calendar' : 'text/vcard') . '; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . ($isCalendar ? 'kalender.ics' : 'kontakte.vcf') . '"');
        echo $body;
    }

    private function import(): void
    {
        $library = new Library($this->pdo, $this->user['username']);
        $isCalendar = $this->field('cal') !== '';
        $back = $isCalendar ? 'calendar' : 'contacts';
        $key = $this->field($isCalendar ? 'cal' : 'book');
        $collection = $isCalendar ? $library->calendar($key) : ($library->addressBooks()[$key] ?? null);
        try {
            if (!$collection || !$collection['writable']) {
                throw new SaveError('Dafür fehlt dir das Schreibrecht.', 403);
            }
            $file = $_FILES['file'] ?? null;
            if (!$file || !is_string($file['tmp_name']) || $file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])
                || $file['size'] > Transfer::MAX_BYTES) {
                throw new SaveError('Keine Datei oder größer als 2 MB.', 400);
            }
            $data = (string) file_get_contents($file['tmp_name']);
            if (!$isCalendar && str_ends_with(strtolower((string) $file['name']), '.csv')) {
                $data = CsvImport::toVcf($data);
            }
            $items = $isCalendar ? Transfer::splitCalendar($data) : Transfer::splitContacts($data);
            $known = [];
            foreach ($library->objects($collection) as $existing) {
                if (preg_match_all('/^UID:(.*)$/m', preg_replace('/\r?\n[ \t]/', '', $existing), $m)) {
                    foreach ($m[1] as $uid) {
                        $known[stripslashes(trim($uid))] = true;
                    }
                }
            }
            $writer = new DavWriter($this->tenant, $this->pdo, $this->user['username']);
            $path = ($isCalendar ? 'calendars' : 'addressbooks') . "/{$this->user['username']}/$key/";
            $done = $duplicate = $rejected = 0;
            foreach ($items as $uid => $item) {
                if (isset($known[(string) $uid])) {
                    ++$duplicate;
                    continue;
                }
                try {
                    $writer->put($path . bin2hex(random_bytes(16)) . ($isCalendar ? '.ics' : '.vcf'), $item, $isCalendar ? 'text/calendar' : 'text/vcard', null, true);
                    ++$done;
                } catch (SaveError) {
                    ++$rejected;
                }
            }
            $_SESSION['flash'] = "Import: $done neu, $duplicate schon vorhanden, $rejected abgelehnt.";
            Audit::log($this->pdo, $this->user['username'], 'import', "{$collection['name']} $done");
        } catch (SaveError $e) {
            $_SESSION['error'] = $e->getMessage();
        }
        $this->redirect($back);
    }

    private function contacts(): void
    {
        $library = new Library($this->pdo, $this->user['username']);
        if ($this->query('card') !== '') {
            $contact = $library->contact($this->query('book'), $this->query('card'));
            if (!$contact) {
                $this->render('message', ['title' => 'Nicht gefunden', 'text' => 'Diesen Kontakt gibt es nicht oder er ist nicht freigegeben.'], 404);

                return;
            }
            $this->render('contact', ['title' => $contact['name'], 'contact' => $contact,
                'canEdit' => $library->addressBooks()[$contact['book']]['writable']]);

            return;
        }
        $books = $library->addressBooks();
        $book = isset($books[$this->query('book')]) ? $this->query('book') : null;
        $search = mb_substr($this->query('q'), 0, 80);
        $all = $library->contacts($book, $search);
        $pages = max(1, (int) ceil(count($all) / self::PER_PAGE));
        $current = min($pages, max(1, (int) $this->query('page')));
        $this->render('contacts', [
            'title' => 'Kontakte', 'books' => $books, 'book' => $book, 'search' => $search, 'total' => count($all),
            'contacts' => array_slice($all, ($current - 1) * self::PER_PAGE, self::PER_PAGE),
            'current' => $current, 'pages' => $pages,
        ]);
    }

    private function changePassword(): void
    {
        $name = $this->user['username'];
        $new = $this->field('new', false);
        try {
            $backend = new PasswordBackend($this->pdo, $_SERVER['REMOTE_ADDR'] ?? '', false);
            if (!$backend->verify($name, $this->field('current', false))) {
                throw new \InvalidArgumentException('Das bisherige Passwort stimmt nicht');
            }
            if ($new !== $this->field('repeat', false)) {
                throw new \InvalidArgumentException('Die Wiederholung stimmt nicht überein');
            }
            (new Admin($this->pdo))->setPassword($name, $name, $new, $this->field('revoke') === '1');
            // Andere Sitzungen verfallen durch den neuen Passwortstand; diese wird erneuert.
            Session::login($this->pdo, $this->tenant->host, $name);
            $_SESSION['flash'] = 'Passwort geändert. Bitte auch in deinen Kalender- und Kontakte-Apps neu eintragen.';
        } catch (\InvalidArgumentException $e) {
            $_SESSION['error'] = $e->getMessage();
        }
        $this->redirect('settings');
    }

    private function security(): void
    {
        if (!$this->isAdmin()) {
            Audit::log($this->pdo, $this->user['username'], 'denied', 'web:security');
            $this->forbidden();

            return;
        }
        $admin = new Admin($this->pdo);
        $page = min(1000, max(1, (int) $this->query('page')));
        $entries = $admin->auditEntries($this->user['username'], ($page - 1) * self::PER_PAGE, self::PER_PAGE + 1);
        $this->render('security', [
            'title' => 'Sicherheit', 'entries' => array_slice($entries, 0, self::PER_PAGE), 'current' => $page,
            'more' => count($entries) > self::PER_PAGE, 'lastBackup' => $admin->lastBackup(), 'https' => Transport::isHttps(), 'zone' => $this->zone,
        ]);
    }

    private function users(): void
    {
        if (!$this->isAdmin()) {
            Audit::log($this->pdo, $this->user['username'], 'denied', 'web:users');
            $this->forbidden();

            return;
        }
        $this->render('users', ['title' => 'Benutzer', 'users' => (new Admin($this->pdo))->listUsers($this->user['username'])]);
    }

    private function isAdmin(): bool
    {
        return in_array($this->user['role'] ?? '', ['superadmin', 'domainadmin'], true);
    }

    private function forbidden(): void
    {
        $this->render('message', ['title' => 'Keine Berechtigung', 'text' => 'Dafür fehlt dir das Recht.'], 403);
    }

    private function query(string $name): string
    {
        return is_string($_GET[$name] ?? null) ? $_GET[$name] : '';
    }

    private function field(string $name, bool $trim = true): string
    {
        $v = is_string($_POST[$name] ?? null) ? $_POST[$name] : '';

        return $trim ? trim($v) : $v;
    }

    private function redirect(string $page, array $args = []): void
    {
        header('Location: /?' . http_build_query(['p' => $page] + $args), true, 303);
    }

    private function render(string $template, array $vars, int $status = 200): void
    {
        http_response_code($status);
        $vars += [
            'tenant' => $this->tenant, 'user' => $this->user, 'isAdmin' => $this->isAdmin(), 'csrf' => Session::csrf(),
            'theme' => in_array($_COOKIE['theme'] ?? '', ['light', 'dark'], true) ? $_COOKIE['theme'] : 'light',
            'page' => $template,
            'flash' => $_SESSION['flash'] ?? null,
            'mail' => $this->mailEnabled(),
            'brand' => $this->brand(),
        ];
        $vars['errorMessage'] = $_SESSION['error'] ?? null;
        unset($_SESSION['flash'], $_SESSION['error']);
        $dir = dirname(__DIR__, 2) . '/templates';
        require_once $dir . '/helpers.php';
        extract($vars, EXTR_SKIP);
        ob_start();
        require "$dir/$template.php";
        $content = ob_get_clean();
        require "$dir/layout.php";
    }
}
