<?php
declare(strict_types=1);

namespace FlowDAV\Web;

use FlowDAV\Audit;
use FlowDAV\Availability;
use FlowDAV\Mailer;
use FlowDAV\Rights;
use FlowDAV\Transport;

/** Buchungslinks: Kunden waehlen ohne Konto eine freie Zeit. Sie sehen nur freie Fenster, keine Termine. */
trait BookingPages
{
    private const MAX_LINKS = 5;
    private const PER_LINK_DAY = 20;
    private const PER_IP_HOUR = 5;

    private function booking(): void
    {
        if ($this->user['role'] === 'guest') {
            $this->forbidden();

            return;
        }
        $library = new Library($this->pdo, $this->user['username']);
        $q = $this->pdo->prepare('SELECT * FROM fd_booking WHERE username = ? ORDER BY id');
        $q->execute([$this->user['username']]);
        $link = $_SESSION['booking_link'] ?? null;
        unset($_SESSION['booking_link']);
        $this->render('booking', [
            'title' => 'Buchungslinks', 'links' => $q->fetchAll(), 'newLink' => $link,
            'calendars' => array_filter($library->calendarsFor('VEVENT'), static fn ($c) => !$c['shared']),
        ]);
    }

    private function bookingAction(): void
    {
        if ($this->user['role'] === 'guest') {
            $this->forbidden();

            return;
        }
        $name = $this->user['username'];
        if ($this->field('action') === 'delete') {
            $this->pdo->prepare('DELETE FROM fd_booking WHERE id = ? AND username = ?')->execute([(int) $this->field('id'), $name]);
            $_SESSION['flash'] = 'Link gelöscht.';
            $this->redirect('booking');

            return;
        }
        // Ueberschrift eines bestehenden Links aendern: die Adresse bleibt, die Webseite muss nicht angepasst werden.
        if ($this->field('action') === 'rename') {
            $title = trim((string) preg_replace('/[\x00-\x1f\x7f]+/', ' ', $this->field('title')));
            if ($title === '' || mb_strlen($title) > 80) {
                $_SESSION['error'] = 'Die Überschrift braucht 1 bis 80 Zeichen.';
            } else {
                $this->pdo->prepare('UPDATE fd_booking SET title = ? WHERE id = ? AND username = ?')->execute([$title, (int) $this->field('id'), $name]);
                $_SESSION['flash'] = 'Überschrift geändert. Der Link bleibt gleich.';
            }
            $this->redirect('booking');

            return;
        }
        $library = new Library($this->pdo, $name);
        $calendar = $library->calendar($this->field('cal'));
        $title = trim($this->field('title'));
        [$duration, $days, $from, $to] = array_map(fn ($k) => (int) $this->field($k), ['duration', 'days', 'from', 'to']);
        $count = $this->pdo->prepare('SELECT COUNT(*) FROM fd_booking WHERE username = ?');
        $count->execute([$name]);
        if (!$calendar || $calendar['shared'] || $title === '' || mb_strlen($title) > 80 || !in_array($duration, [15, 30, 45, 60, 90], true)
            || $days < 1 || $days > 60 || $from < 0 || $to > 23 || $from >= $to || (int) $count->fetchColumn() >= self::MAX_LINKS) {
            $_SESSION['error'] = 'Bitte die Angaben prüfen (höchstens ' . self::MAX_LINKS . ' Links).';
        } else {
            $token = bin2hex(random_bytes(24));
            $this->pdo->prepare('INSERT INTO fd_booking (token_hash, username, caluri, title, duration, days, hfrom, hto) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([hash('sha256', $token), $name, $calendar['key'], $title, $duration, $days, $from, $to]);
            Audit::log($this->pdo, $name, 'booking_link_created', $title);
            $base = rtrim((string) ($this->tenantConfig()['url'] ?? ''), '/');
            $_SESSION['booking_link'] = ($base !== '' ? $base : ((Transport::isHttps() ? 'https' : 'http') . '://' . $this->tenant->host . (preg_match('/:\d+$/', $_SERVER['HTTP_HOST'], $port) ? $port[0] : ''))) . "/?p=book&t=$token";
        }
        $this->redirect('booking');
    }

    /** Oeffentliche Buchungsseite. */
    private function book(string $token, bool $submit): void
    {
        $link = null;
        if (preg_match('/^[a-f0-9]{48}$/D', $token)) {
            $q = $this->pdo->prepare('SELECT b.* FROM fd_booking b JOIN fd_users u ON u.username = b.username AND u.active = 1 WHERE b.token_hash = ?');
            $q->execute([hash('sha256', $token)]);
            $link = $q->fetch();
            // Offene Abfragen halten bei SQLite eine Lesesperre, die das Schreiben einer gleichzeitigen Buchung blockiert.
            $q->closeCursor();
        }
        if (!$link || (new Rights($this->pdo))->isGuest("principals/{$link['username']}")) {
            $this->render('message', ['title' => 'Link ungültig', 'text' => 'Diesen Buchungslink gibt es nicht (mehr).'], 404);

            return;
        }
        $p = $this->pdo->prepare('SELECT displayname, email FROM principals WHERE uri = ?');
        $p->execute(["principals/{$link['username']}"]);
        $owner = $p->fetch();
        $p->closeCursor();
        $view = ['title' => $link['title'], 'link' => $link, 'token' => $token, 'owner' => $owner['displayname'], 'done' => null, 'error' => null,
            'name' => '', 'email' => '', 'note' => ''];
        $available = new Availability($this->pdo, $this->zone);
        $slots = function () use ($available, $link): array {
            $today = new \DateTimeImmutable('today', $this->zone);
            $busy = $available->user($link['username'], $today, $today->modify('+' . ((int) $link['days'] + 1) . ' days'));

            return Availability::slots($busy, $today, (int) $link['days'], (int) $link['hfrom'], (int) $link['hto'], (int) $link['duration'], 200, \FlowDAV\Holidays::closed($this->pdo, $link['username']));
        };
        if ($submit) {
            $view = ['name' => mb_substr(trim($this->field('name')), 0, 80), 'email' => trim($this->field('email')), 'note' => mb_substr(trim($this->field('note')), 0, 500)] + $view;
            $view['error'] = $this->reserve($link, $owner, $view, $slots, $done);
            $view['done'] = $done;
        }
        $this->render('book', $view + ['slots' => $view['done'] ? [] : $slots()], $view['error'] ? 400 : 200);
    }

    private function reserve(array $link, array $owner, array $view, callable $slots, ?string &$done): ?string
    {
        $done = null;
        $email = Mailer::address($view['email']);
        if ($view['name'] === '' || $email === null) {
            return 'Bitte Name und gültige E-Mail-Adresse angeben.';
        }
        $ip = 'ip ' . ($_SERVER['REMOTE_ADDR'] ?? '');
        $count = function (string $column, string $value, int $since): int {
            $q = $this->pdo->prepare("SELECT COUNT(*) FROM fd_audit WHERE action = 'booked' AND $column = ? AND ts > ?");
            $q->execute([$value, $since]);

            return (int) $q->fetchColumn();
        };
        // Eine Sperre je Mandant: Zaehlen, Buchen und Protokollieren passieren nacheinander, sonst
        // kommen gleichzeitige Anfragen an den Grenzen vorbei.
        $lock = fopen(sys_get_temp_dir() . '/fd-book-' . hash('sha256', $this->tenant->host), 'c');
        flock($lock, LOCK_EX);
        try {
            if ($count('target', $ip, time() - 3600) >= self::PER_IP_HOUR || $count('actor', $link['username'], time() - 86400) >= self::PER_LINK_DAY) {
                return 'Gerade sind keine weiteren Buchungen möglich. Bitte später erneut.';
            }
            $start = null;
            foreach ($slots() as $slot) {
                if ((string) $slot->getTimestamp() === $this->field('slot')) {
                    $start = $slot;
                }
            }
            if (!$start) {
                return 'Diese Zeit ist inzwischen vergeben. Bitte eine andere wählen.';
            }
            $end = $start->modify('+' . (int) $link['duration'] . ' minutes');
            $form = ['title' => mb_substr("{$link['title']}: {$view['name']}", 0, 200), 'location' => '', 'allday' => false, 'repeat' => '', 'interval' => '1', 'until' => '', 'count' => '', 'reminder' => '',
                'description' => "Gebucht über den Buchungslink.\nName: {$view['name']}\nE-Mail: $email" . ($view['note'] !== '' ? "\nNachricht: {$view['note']}" : ''),
                'start_date' => $start->format('Y-m-d'), 'start_time' => $start->format('H:i'), 'end_date' => $end->format('Y-m-d'), 'end_time' => $end->format('H:i')];
            (new DavWriter($this->tenant, $this->pdo, $link['username']))->put(
                "calendars/{$link['username']}/{$link['caluri']}/" . bin2hex(random_bytes(16)) . '.ics', EventForm::create($form, $this->zone), 'text/calendar', null);
            Audit::log($this->pdo, $link['username'], 'booked', $ip);
        } catch (SaveError $e) {
            return 'Die Buchung konnte nicht gespeichert werden.';
        } finally {
            fclose($lock);
        }
        $done = $start->format('d.m.Y \u\m H:i') . ' Uhr';
        if ($this->mailEnabled()) {
            // Die Nachricht an die buchende Person enthaelt bewusst keinen frei eingegebenen Text.
            try {
                (new Mailer($this->tenant->settings($this->pdo)->senderFor($this->tenantConfig()['mail'], $link['username'])))->send($email, "{$link['title']} am $done", "Dein Termin ist eingetragen: $done ({$link['duration']} Minuten).\n\nFalls du nicht gebucht hast oder absagen möchtest, antworte auf diese E-Mail.", $owner['email']);
                if (Mailer::address((string) $owner['email'])) {
                    (new Mailer($this->tenantConfig()['mail']))->send($owner['email'], "Neue Buchung: {$link['title']} am $done", "{$view['name']} <$email> hat „{$link['title']}“ gebucht: $done.\n\n{$view['note']}", $email);
                }
            } catch (\RuntimeException $e) {
                error_log('FlowDAV: Buchungsmail nicht verschickt: ' . $e->getMessage());
            }
        }

        return null;
    }
}
