<?php
declare(strict_types=1);

namespace FlowDAV\Dav;

use FlowDAV\Audit;
use FlowDAV\Mailer;
use PDO;
use Sabre\CalDAV\Schedule\IMipPlugin;
use Sabre\VObject\ITip;

/**
 * Einladungen aus Kalender-Apps per E-Mail verschicken, ueber den eigenen SMTP-Versand statt mail().
 * Die interne Zustellung an Benutzer desselben Mandanten erledigt das Schedule-Plugin selbst.
 */
final class MailScheduling extends IMipPlugin
{
    public const PER_HOUR = 30;

    public function __construct(private readonly PDO $pdo, private readonly ?array $mail, private readonly \Closure $actor, private readonly \Closure $sender)
    {
        parent::__construct((string) ($mail['from'] ?? 'kalender@invalid'));
    }

    public function schedule(ITip\Message $message)
    {
        if (!$message->significantChange) {
            $message->scheduleStatus = $message->scheduleStatus ?: '1.0;Keine wesentliche Aenderung';

            return;
        }
        $recipient = str_starts_with(strtolower((string) $message->recipient), 'mailto:') ? Mailer::address(substr($message->recipient, 7)) : null;
        $sender = str_starts_with(strtolower((string) $message->sender), 'mailto:') ? Mailer::address(substr($message->sender, 7)) : null;
        $delivered = str_starts_with((string) $message->scheduleStatus, '1.2');
        if ($recipient === null || $sender === null || !$this->mail) {
            $message->scheduleStatus = $delivered ? $message->scheduleStatus : '5.2;Kein E-Mail-Versand eingerichtet';

            return;
        }
        $actor = ($this->actor)();
        $q = $this->pdo->prepare("SELECT COUNT(*) FROM fd_audit WHERE actor = ? AND action = 'invite_sent' AND ts > ?");
        $q->execute([$actor, time() - 3600]);
        if ((int) $q->fetchColumn() >= self::PER_HOUR) {
            $message->scheduleStatus = '5.1;Stundengrenze erreicht';

            return;
        }
        $event = $message->message->VEVENT;
        $title = (string) ($event->SUMMARY ?? '(ohne Titel)');
        $who = (string) ($message->senderName ?: $sender);
        [$subject, $intro] = match (strtoupper((string) $message->method)) {
            'CANCEL' => ['Abgesagt', "$who sagt diesen Termin ab:"],
            'REPLY' => ['Antwort', "$who hat auf deine Einladung geantwortet:"],
            default => ['Einladung', "$who lädt dich ein:"],
        };
        $text = "$intro\n\n$title";
        if (isset($event->DTSTART)) {
            $start = $event->DTSTART->getDateTime();
            $text .= "\nBeginn: " . $start->format($event->DTSTART->hasTime() ? 'd.m.Y H:i T' : 'd.m.Y');
        }
        Audit::log($this->pdo, $actor, 'invite_sent', 'app');
        try {
            (new Mailer(($this->sender)($this->mail, $actor)))->send($recipient, "$subject: $title", $text, $sender, $message->message->serialize());
            $message->scheduleStatus = '1.1;Per E-Mail verschickt';
        } catch (\RuntimeException $e) {
            error_log('FlowDAV: Einladung nicht verschickt: ' . $e->getMessage());
            $message->scheduleStatus = '5.1;Versand fehlgeschlagen';
        }
    }
}
