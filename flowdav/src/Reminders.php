<?php
declare(strict_types=1);

namespace FlowDAV;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use Sabre\VObject;

/** Erinnerungen aus Terminen per E-Mail an alle, die das eingeschaltet haben (Aufruf per Cron). */
final class Reminders
{
    public function __construct(private readonly PDO $pdo, private readonly array $mail, private readonly DateTimeZone $zone)
    {
    }

    public function run(?DateTimeImmutable $now = null): int
    {
        $now ??= new DateTimeImmutable('now', $this->zone);
        $sent = 0;
        $users = $this->pdo->query("SELECT u.username FROM fd_pref f JOIN fd_users u ON u.username = f.username AND u.active = 1 WHERE f.name = 'remind_mail' AND f.value = '1'")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($users as $user) {
            $q = $this->pdo->prepare('SELECT email FROM principals WHERE uri = ?');
            $q->execute(["principals/$user"]);
            $email = Mailer::address((string) $q->fetchColumn());
            $q->closeCursor();
            if ($email === null) {
                continue;
            }
            $q = $this->pdo->prepare("SELECT o.calendardata FROM calendarinstances i JOIN calendarobjects o ON o.calendarid = i.calendarid WHERE i.principaluri = ? AND i.access = 1 AND o.componenttype = 'VEVENT' AND o.lastoccurence > ? AND o.firstoccurence < ?");
            $q->execute(["principals/$user", $now->getTimestamp() - 86400, $now->getTimestamp() + 32 * 86400]);
            foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $data) {
                try {
                    $sent += $this->event($user, $email, is_resource($data) ? stream_get_contents($data) : $data, $now);
                } catch (\Throwable $e) {
                    error_log('FlowDAV: Erinnerung nicht verschickt: ' . $e->getMessage());
                }
            }
        }
        $this->pdo->prepare('DELETE FROM fd_sent WHERE ts < ?')->execute([time() - 60 * 86400]);

        return $sent;
    }

    private function event(string $user, string $email, string $data, DateTimeImmutable $now): int
    {
        $sent = 0;
        $cal = VObject\Reader::read($data)->expand($now->modify('-1 day'), $now->modify('+31 days'), $this->zone);
        foreach ($cal->select('VEVENT') as $event) {
            $start = DateTimeImmutable::createFromInterface($event->DTSTART->getDateTime($this->zone))->setTimezone($this->zone);
            foreach ($event->select('VALARM') as $alarm) {
                $due = DateTimeImmutable::createFromInterface($alarm->getEffectiveTriggerTime());
                // Nur was in der letzten Stunde faellig wurde; aeltere Erinnerungen waeren wertlos.
                if ($due > $now || $due < $now->modify('-1 hour')) {
                    continue;
                }
                $key = hash('sha256', "$user|{$event->UID}|{$start->getTimestamp()}|{$due->getTimestamp()}");
                try {
                    $this->pdo->prepare('INSERT INTO fd_sent (name, ts) VALUES (?, ?)')->execute([$key, time()]);
                } catch (\PDOException) {
                    continue;
                }
                $title = (string) ($event->SUMMARY ?? '(ohne Titel)');
                $when = $start->format($event->DTSTART->hasTime() ? 'd.m.Y H:i' : 'd.m.Y');
                (new Mailer($this->mail))->send($email, "Erinnerung: $title", "$title\nBeginn: $when" . (isset($event->LOCATION) ? "\nOrt: {$event->LOCATION}" : ''));
                ++$sent;
            }
        }

        return $sent;
    }
}
