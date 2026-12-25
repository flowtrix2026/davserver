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
    private const MAX_TOPICS = 10;
    private const MAX_LEGAL = 20000;

    /** Schluessel in fd_setting fuer Impressum ('imp') und Datenschutz ('dse') einer Person. */
    private static function legalKey(string $kind, string $username): string
    {
        return "$kind:" . substr(hash('sha256', $username), 0, 24);
    }

    /** @return array{imp: string, dse: string} */
    private function legal(string $username): array
    {
        return ['imp' => $this->settingsStore()->get(self::legalKey('imp', $username)), 'dse' => $this->settingsStore()->get(self::legalKey('dse', $username))];
    }

    /** Themen eines Links, je Zeile eines. Liegen in fd_setting, damit ein Update keine Datenbankaenderung braucht. @return list<string> */
    private function topics(int $id): array
    {
        $raw = $this->settingsStore()->get("themen:$id");

        return $raw === '' ? [] : explode("\n", $raw);
    }

    /** @return ?list<string> null bei zu vielen oder zu langen Zeilen */
    private function topicsInput(): ?array
    {
        $lines = preg_split('/\R/u', $this->field('topics')) ?: [];
        $lines = array_map(static fn ($l) => trim((string) preg_replace('/[\x00-\x1f\x7f]+/', ' ', $l)), $lines);
        $lines = array_values(array_unique(array_filter($lines, static fn ($l) => $l !== '')));

        return count($lines) > self::MAX_TOPICS || array_filter($lines, static fn ($l) => mb_strlen($l) > 60) ? null : $lines;
    }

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
        $links = array_map(fn ($l) => $l + ['topics' => $this->topics((int) $l['id']), 'url' => $this->settingsStore()->get('link:' . (int) $l['id'])], $q->fetchAll());
        $this->render('booking', [
            'title' => 'Buchungslinks', 'links' => $links, 'legal' => $this->legal($this->user['username']), 'newLink' => $link,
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
            $delete = $this->pdo->prepare('DELETE FROM fd_booking WHERE id = ? AND username = ?');
            $delete->execute([(int) $this->field('id'), $name]);
            if ($delete->rowCount()) {
                $this->settingsStore()->set('themen:' . (int) $this->field('id'), '');
                $this->settingsStore()->set('link:' . (int) $this->field('id'), '');
            }
            $_SESSION['flash'] = 'Link gelöscht.';
            $this->redirect('booking');

            return;
        }
        if ($this->field('action') === 'legal') {
            $values = ['imp' => trim($this->field('imp')), 'dse' => trim($this->field('dse'))];
            if (max(array_map('mb_strlen', $values)) > self::MAX_LEGAL) {
                $_SESSION['error'] = 'Jeder Text darf höchstens ' . self::MAX_LEGAL . ' Zeichen haben.';
            } else {
                foreach ($values as $kind => $value) {
                    $this->settingsStore()->set(self::legalKey($kind, $name), $value);
                }
                $_SESSION['flash'] = 'Impressum und Datenschutz gespeichert.';
            }
            $this->redirect('booking');

            return;
        }
        // Ueberschrift eines bestehenden Links aendern: die Adresse bleibt, die Webseite muss nicht angepasst werden.
        if ($this->field('action') === 'rename') {
            $title = trim((string) preg_replace('/[\x00-\x1f\x7f]+/', ' ', $this->field('title')));
            $topics = $this->topicsInput();
            // Nur eigene Links: die Themen haengen an der Nummer.
            $own = $this->pdo->prepare('SELECT 1 FROM fd_booking WHERE id = ? AND username = ?');
            $own->execute([(int) $this->field('id'), $name]);
            $isOwn = (bool) $own->fetchColumn();
            $own->closeCursor();
            if ($title === '' || mb_strlen($title) > 80) {
                $_SESSION['error'] = 'Die Überschrift braucht 1 bis 80 Zeichen.';
            } elseif ($topics === null) {
                $_SESSION['error'] = 'Höchstens ' . self::MAX_TOPICS . ' Themen mit je höchstens 60 Zeichen.';
            } elseif ($isOwn) {
                $this->pdo->prepare('UPDATE fd_booking SET title = ? WHERE id = ? AND username = ?')->execute([$title, (int) $this->field('id'), $name]);
                $this->settingsStore()->set('themen:' . (int) $this->field('id'), implode("\n", $topics));
                $_SESSION['flash'] = 'Gespeichert. Der Link bleibt gleich.';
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
        $topics = $this->topicsInput();
        if ($topics === null || !$calendar || $calendar['shared'] || $title === '' || mb_strlen($title) > 80 || !in_array($duration, [15, 30, 45, 60, 90], true)
            || $days < 1 || $days > 60 || $from < 0 || $to > 23 || $from >= $to || (int) $count->fetchColumn() >= self::MAX_LINKS) {
            $_SESSION['error'] = 'Bitte die Angaben prüfen (höchstens ' . self::MAX_LINKS . ' Links).';
        } else {
            $token = bin2hex(random_bytes(24));
            $this->pdo->prepare('INSERT INTO fd_booking (token_hash, username, caluri, title, duration, days, hfrom, hto) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([hash('sha256', $token), $name, $calendar['key'], $title, $duration, $days, $from, $to]);
            $id = (int) $this->pdo->lastInsertId();
            $this->settingsStore()->set("themen:$id", implode("\n", $topics));
            Audit::log($this->pdo, $name, 'booking_link_created', $title);
            $base = rtrim((string) ($this->tenantConfig()['url'] ?? ''), '/');
            $_SESSION['booking_link'] = ($base !== '' ? $base : ((Transport::isHttps() ? 'https' : 'http') . '://' . $this->tenant->host . (preg_match('/:\d+$/', $_SERVER['HTTP_HOST'], $port) ? $port[0] : ''))) . "/?p=book&t=$token";
            // Die Adresse ist zum Weitergeben gedacht und wird deshalb beim Eintrag dauerhaft angezeigt.
            $this->settingsStore()->set("link:$id", $_SESSION['booking_link']);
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
            'name' => '', 'email' => '', 'note' => '', 'topics' => $this->topics((int) $link['id']), 'topic' => '', 'legal' => $this->legal($link['username'])];
        $available = new Availability($this->pdo, $this->zone);
        $slots = function () use ($available, $link): array {
            $today = new \DateTimeImmutable('today', $this->zone);
            $busy = $available->user($link['username'], $today, $today->modify('+' . ((int) $link['days'] + 1) . ' days'));

            return Availability::slots($busy, $today, (int) $link['days'], (int) $link['hfrom'], (int) $link['hto'], (int) $link['duration'], 200, \FlowDAV\Holidays::closed($this->pdo, $link['username']));
        };
        if ($submit) {
            $view = ['name' => mb_substr(trim($this->field('name')), 0, 80), 'email' => trim($this->field('email')), 'note' => mb_substr(trim($this->field('note')), 0, 500), 'topic' => trim($this->field('topic'))] + $view;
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
        // Nur vom Eigentuemer vorgegebene Themen, nie freier Text in Betreff oder Titel.
        if ($view['topics'] && !in_array($view['topic'], $view['topics'], true)) {
            return 'Bitte auswählen, worum es geht.';
        }
        $subject = $link['title'] . ($view['topics'] ? " – {$view['topic']}" : '');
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
            $form = ['title' => mb_substr("$subject: {$view['name']}", 0, 200), 'location' => '', 'allday' => false, 'repeat' => '', 'interval' => '1', 'until' => '', 'count' => '', 'reminder' => '',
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
                (new Mailer($this->tenant->settings($this->pdo)->senderFor($this->tenantConfig()['mail'], $link['username'])))->send($email, "$subject am $done", "Dein Termin ist eingetragen: $done ({$link['duration']} Minuten).\n\nFalls du nicht gebucht hast oder absagen möchtest, antworte auf diese E-Mail.", $owner['email']);
                if (Mailer::address((string) $owner['email'])) {
                    (new Mailer($this->tenantConfig()['mail']))->send($owner['email'], "Neue Buchung: $subject am $done", "{$view['name']} <$email> hat „{$subject}“ gebucht: $done.\n\n{$view['note']}", $email);
                }
            } catch (\RuntimeException $e) {
                error_log('FlowDAV: Buchungsmail nicht verschickt: ' . $e->getMessage());
            }
        }

        return null;
    }
}
