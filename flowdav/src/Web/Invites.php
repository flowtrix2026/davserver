<?php
declare(strict_types=1);

namespace FlowDAV\Web;

use FlowDAV\Audit;
use FlowDAV\Mailer;
use PDO;
use Sabre\VObject;

/** Eingeladene je Termin merken; Einladung, Aenderung und Absage per E-Mail verschicken. */
trait Invites
{
    private const MAX_RECIPIENTS = 10;
    private const PER_HOUR = 30;

    private function calendarId(string $calKey): int
    {
        $q = $this->pdo->prepare('SELECT calendarid FROM calendarinstances WHERE principaluri = ? AND uri = ?');
        $q->execute(['principals/' . $this->user['username'], $calKey]);

        return (int) $q->fetchColumn();
    }

    /** @return array<string, string> Adresse => Stand beim letzten Versand */
    private function invitees(int $calendarId, string $uri): array
    {
        $q = $this->pdo->prepare('SELECT email, hash FROM fd_invite WHERE resid = ? AND uri = ? ORDER BY email');
        $q->execute([$calendarId, $uri]);

        return $q->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    /** Fingerabdruck dessen, was Eingeladene interessiert. */
    private static function fingerprint(string $data): string
    {
        $out = '';
        foreach (VObject\Reader::read($data)->select('VEVENT') as $event) {
            foreach (['SUMMARY', 'LOCATION', 'DESCRIPTION', 'DTSTART', 'DTEND', 'DURATION', 'RRULE', 'EXDATE', 'RECURRENCE-ID'] as $name) {
                foreach ($event->select($name) as $p) {
                    $out .= "$name=$p|" . ($p['TZID'] ?? '') . "\n";
                }
            }
        }

        return hash('sha256', $out);
    }

    /**
     * @param list<string> $recipients die diese Nachricht bekommen
     * @param list<string> $attendees alle, die in der Einladung stehen
     * @param string $kind 'invite', 'update' oder 'cancel'
     * @return array<string, string> Adresse => Fingerabdruck des Antwort-Links
     */
    private function mailEvent(string $data, string $uri, array $recipients, array $attendees, string $kind): array
    {
        $organizer = Mailer::address((string) $this->user['email'])
            ?? throw new SaveError('Für dein Konto ist keine gültige E-Mail-Adresse hinterlegt.', 400);
        $q = $this->pdo->prepare("SELECT COUNT(*) FROM fd_audit WHERE actor = ? AND action = 'invite_sent' AND ts > ?");
        $q->execute([$this->user['username'], time() - 3600]);
        if ((int) $q->fetchColumn() + count($recipients) > self::PER_HOUR) {
            throw new SaveError('Höchstens ' . self::PER_HOUR . ' Einladungs-Mails je Stunde. Bitte später erneut.', 429);
        }
        $method = $kind === 'cancel' ? 'CANCEL' : 'REQUEST';
        $cal = VObject\Reader::read($data);
        $master = EventForm::master($cal) ?? throw new SaveError('Kein Termin gefunden.', 404);
        $form = EventForm::read($master, $this->zone);
        unset($cal->METHOD);
        $cal->add('METHOD', $method);
        foreach ($cal->select('VEVENT') as $event) {
            unset($event->ORGANIZER, $event->ATTENDEE, $event->VALARM, $event->SEQUENCE, $event->DTSTAMP, $event->STATUS);
            $event->add('DTSTAMP', new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
            $event->add('SEQUENCE', time() - 1700000000);
            $event->add('STATUS', $kind === 'cancel' ? 'CANCELLED' : 'CONFIRMED');
            $event->add('ORGANIZER', "mailto:$organizer", ['CN' => (string) ($this->user['displayname'] ?: $this->user['username'])]);
            foreach ($attendees as $to) {
                $event->add('ATTENDEE', "mailto:$to", ['ROLE' => 'REQ-PARTICIPANT', 'PARTSTAT' => 'NEEDS-ACTION', 'RSVP' => 'TRUE']);
            }
        }
        $who = $this->user['displayname'] ?: $this->user['username'];
        [$subject, $intro] = match ($kind) {
            'cancel' => ['Abgesagt', "$who sagt diesen Termin ab:"],
            'update' => ['Geändert', "$who hat diesen Termin geändert:"],
            default => ['Einladung', "$who lädt dich ein:"],
        };
        $text = "$intro\n\n{$form['title']}\nBeginn: " . (new \DateTimeImmutable($form['start_date']))->format('d.m.Y')
            . ($form['allday'] ? ' (ganztägig)' : " um {$form['start_time']}") . ($form['location'] !== '' ? "\nOrt: {$form['location']}" : '')
            . ($kind === 'cancel' ? '' : "\n\nZusagen oder Absagen kannst du in deinem Kalenderprogramm; die Antwort geht an $organizer.");
        $mailer = new Mailer($this->settingsStore()->senderFor($this->tenantConfig()['mail'], $this->user['username']));
        $tokens = [];
        $base = rtrim((string) $this->tenantConfig()['url'], '/');
        foreach ($recipients as $to) {
            $link = '';
            if ($kind !== 'cancel') {
                // Jede Nachricht bekommt einen neuen Link; nur sein Fingerabdruck wird gespeichert.
                $token = bin2hex(random_bytes(24));
                $tokens[$to] = hash('sha256', $token);
                $link = "\n\nHier zu- oder absagen:\n$base/?p=rsvp&t=$token";
            }
            // Vor dem Versand gezaehlt, damit auch Fehlversuche die Grenze verbrauchen.
            Audit::log($this->pdo, $this->user['username'], 'invite_sent', $uri);
            $mailer->send($to, "$subject: {$form['title']}", $text . $link, $organizer, $cal->serialize());
        }

        return $tokens;
    }

    /** Fuehrt einen Versand aus und meldet Fehler als Hinweis, ohne die Aktion abzubrechen. */
    private function trySend(callable $send): bool
    {
        try {
            $send();

            return true;
        } catch (SaveError $e) {
            $_SESSION['error'] = $e->getMessage();
        } catch (\RuntimeException $e) {
            error_log('FlowDAV: Versand fehlgeschlagen: ' . $e->getMessage());
            $_SESSION['error'] = 'Der Versand ist fehlgeschlagen. Bitte den Administrator die Mail-Einstellungen prüfen lassen.';
        }

        return false;
    }

    private function remember(int $calendarId, string $uri, array $tokens, string $hash): void
    {
        $delete = $this->pdo->prepare('DELETE FROM fd_invite WHERE resid = ? AND uri = ? AND email = ?');
        $insert = $this->pdo->prepare('INSERT INTO fd_invite (resid, uri, email, hash, token_hash) VALUES (?, ?, ?, ?, ?)');
        foreach ($tokens as $email => $token) {
            $delete->execute([$calendarId, $uri, $email]);
            $insert->execute([$calendarId, $uri, $email, $hash, $token]);
        }
    }

    /** @return array<string, string> Adresse => 'yes', 'maybe', 'no' oder '' */
    private function answers(int $calendarId, string $uri): array
    {
        $q = $this->pdo->prepare('SELECT email, status FROM fd_invite WHERE resid = ? AND uri = ?');
        $q->execute([$calendarId, $uri]);

        return $q->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    /** Oeffentliche Seite: zu- oder absagen ueber den Link aus der E-Mail. */
    private function rsvp(string $token, string $answer): void
    {
        $row = null;
        if (preg_match('/^[a-f0-9]{48}$/D', $token)) {
            $q = $this->pdo->prepare('SELECT i.resid, i.uri, i.email, i.status, o.calendardata FROM fd_invite i JOIN calendarobjects o ON o.calendarid = i.resid AND o.uri = i.uri WHERE i.token_hash = ?');
            $q->execute([hash('sha256', $token)]);
            $row = $q->fetch();
        }
        if (!$row) {
            $this->render('message', ['title' => 'Link ungültig', 'text' => 'Dieser Link ist nicht mehr gültig. Es gilt immer der Link aus der neuesten Nachricht.'], 404);

            return;
        }
        if (in_array($answer, ['yes', 'maybe', 'no'], true)) {
            $this->pdo->prepare('UPDATE fd_invite SET status = ? WHERE token_hash = ?')->execute([$answer, hash('sha256', $token)]);
            $row['status'] = $answer;
        }
        $data = is_resource($row['calendardata']) ? stream_get_contents($row['calendardata']) : $row['calendardata'];
        $event = EventForm::master(VObject\Reader::read($data));
        $this->render('rsvp', ['title' => 'Einladung', 'token' => $token, 'answer' => $row['status'], 'form' => EventForm::read($event, $this->zone)]);
    }

    /** Aktionen der Karte "Eingeladene": einladen, Aenderung erneut senden, eine Person ausladen. */
    private function invite(): void
    {
        $library = new Library($this->pdo, $this->user['username']);
        $calendar = $library->calendar($this->field('cal'));
        $uri = $this->field('uri');
        $back = ['cal' => $this->field('cal'), 'uri' => $uri];
        $this->trySend(function () use ($library, $calendar, $uri): void {
            if (!$this->mailEnabled() || !$calendar || !$calendar['writable'] || $this->user['role'] === 'guest') {
                throw new SaveError('Einladungen sind hier nicht möglich.', 403);
            }
            $object = $library->object($calendar, $uri) ?? throw new SaveError('Der Termin ist nicht mehr vorhanden.', 404);
            $id = $this->calendarId($calendar['key']);
            $known = array_map('strval', array_keys($this->invitees($id, $uri)));
            $hash = self::fingerprint($object['data']);
            $action = $this->field('action');
            if ($action === 'remove') {
                $email = $this->field('email');
                if (!in_array($email, $known, true)) {
                    throw new SaveError('Diese Adresse ist nicht eingeladen.', 404);
                }
                $this->mailEvent($object['data'], $uri, [$email], [$email], 'cancel');
                $this->pdo->prepare('DELETE FROM fd_invite WHERE resid = ? AND uri = ? AND email = ?')->execute([$id, $uri, $email]);
                $_SESSION['flash'] = 'Ausgeladen und benachrichtigt.';

                return;
            }
            if ($action === 'resend') {
                if (!$known) {
                    throw new SaveError('Niemand ist eingeladen.', 400);
                }
                $this->remember($id, $uri, $this->mailEvent($object['data'], $uri, $known, $known, 'update'), $hash);
                $_SESSION['flash'] = 'Änderung verschickt.';

                return;
            }
            $this->sendInvitations($id, $uri, $object['data'], self::recipients($this->field('to')), $known);
        });
        $this->redirect('event', $back);
    }

    /** @return list<string> Gueltige Adressen aus einem Eingabefeld, ohne Doppelte. */
    private static function recipients(string $input): array
    {
        $out = [];
        foreach (preg_split('/[\s,;]+/', $input, -1, PREG_SPLIT_NO_EMPTY) as $raw) {
            $out[] = Mailer::address($raw) ?? throw new SaveError('Keine gültige Adresse: ' . mb_substr($raw, 0, 60), 400);
        }
        $out = array_values(array_unique($out));
        if (!$out || count($out) > self::MAX_RECIPIENTS) {
            throw new SaveError('Bitte 1 bis ' . self::MAX_RECIPIENTS . ' Adressen angeben.', 400);
        }

        return $out;
    }

    private function sendInvitations(int $calendarId, string $uri, string $data, array $recipients, array $known): void
    {
        $all = array_values(array_unique([...$known, ...$recipients]));
        if (count($all) > self::PER_HOUR) {
            throw new SaveError('Höchstens ' . self::PER_HOUR . ' Eingeladene je Termin.', 400);
        }
        $this->remember($calendarId, $uri, $this->mailEvent($data, $uri, $recipients, $all, 'invite'), self::fingerprint($data));
        $_SESSION['flash'] = count($recipients) === 1 ? 'Einladung verschickt.' : count($recipients) . ' Einladungen verschickt.';
    }

    /** @return list<array{0: string, 1: string}> Adresse und Name aus den sichtbaren Adressbuechern, fuer die Vorschlaege. */
    private function suggestions(): array
    {
        $out = [];
        foreach ((new Library($this->pdo, $this->user['username']))->contacts(null, '') as $contact) {
            foreach (array_column($contact['emails'], 1) as $email) {
                if (Mailer::address((string) $email)) {
                    $out[strtolower($email)] ??= [trim($email), (string) $contact['name']];
                }
            }
        }

        return array_slice(array_values($out), 0, 1000);
    }

    /** Nach dem Speichern in der Weboberflaeche: Eingeladene ueber die Aenderung informieren. */
    private function notifyChange(array $calendar, string $uri, bool $send): void
    {
        $library = new Library($this->pdo, $this->user['username']);
        $id = $this->calendarId($calendar['key']);
        $known = $this->invitees($id, $uri);
        $object = $known ? $library->object($library->calendar($calendar['key']), $uri) : null;
        if (!$object) {
            return;
        }
        $hash = self::fingerprint($object['data']);
        if (!array_diff($known, [$hash])) {
            return;
        }
        if (!$send || !$this->mailEnabled()) {
            $_SESSION['error'] = 'Die Eingeladenen wurden noch nicht über die Änderung informiert.';

            return;
        }
        $emails = array_map('strval', array_keys($known));
        if ($this->trySend(function () use ($object, $uri, $emails, $id, $hash): void {
            $this->remember($id, $uri, $this->mailEvent($object['data'], $uri, $emails, $emails, 'update'), $hash);
        })) {
            $_SESSION['flash'] = 'Termin gespeichert, Eingeladene informiert.';
        }
    }

    /** Vor dem Loeschen aufrufen; liefert den Versand, der nach erfolgreichem Loeschen laeuft. */
    private function prepareCancel(array $calendar, string $uri, string $data, bool $send): ?callable
    {
        $id = $this->calendarId($calendar['key']);
        $emails = array_map('strval', array_keys($this->invitees($id, $uri)));
        if (!$emails) {
            return null;
        }

        return function () use ($id, $uri, $data, $emails, $send): void {
            if ($send && $this->mailEnabled()) {
                if ($this->trySend(fn () => $this->mailEvent($data, $uri, $emails, $emails, 'cancel'))) {
                    $_SESSION['flash'] = 'Termin gelöscht und abgesagt.';
                }
            }
            $this->pdo->prepare('DELETE FROM fd_invite WHERE resid = ? AND uri = ?')->execute([$id, $uri]);
        };
    }
}
