<?php
declare(strict_types=1);

namespace FlowDAV\Web;

use FlowDAV\Audit;
use FlowDAV\Mailer;
use FlowDAV\PasswordReset;

/** E-Mail: "Passwort vergessen" und Termin-Einladungen. Nur aktiv, wenn der Mandant 'mail' konfiguriert hat. */
trait MailPages
{
    private ?array $effective = null;

    private function tenantConfig(): array
    {
        return $this->effective ??= $this->tenant->settings($this->pdo)->overlay($this->config['tenants'][$this->tenant->host]);
    }

    private function mailEnabled(): bool
    {
        $t = $this->tenantConfig();

        // 'url' kommt aus der Konfiguration, nie aus dem Host-Header der Anfrage.
        return !empty($t['mail']['host']) && !empty($t['mail']['from']) && !empty($t['url']);
    }

    private function forgot(?string $notice = null): void
    {
        if (!$this->mailEnabled()) {
            $this->render('message', ['title' => 'Nicht verfügbar', 'text' => 'Für diese Organisation ist kein E-Mail-Versand eingerichtet. Bitte wende dich an deinen Administrator.'], 404);

            return;
        }
        $this->render('forgot', ['title' => 'Passwort vergessen', 'notice' => $notice]);
    }

    private function forgotAction(): void
    {
        if (!$this->mailEnabled()) {
            $this->forgot();

            return;
        }
        $mail = (new PasswordReset($this->pdo))->request($this->field('login'), $_SERVER['REMOTE_ADDR'] ?? '');
        // Immer dieselbe Antwort; der Versand passiert erst danach, damit die Dauer nichts verraet.
        ob_start();
        $this->forgot('Falls es dazu ein Konto mit E-Mail-Adresse gibt, ist eine Nachricht mit einem Link unterwegs. Er gilt 30 Minuten.');
        header('Content-Length: ' . ob_get_length());
        header('Connection: close');
        ob_end_flush();
        flush();
        session_write_close();
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        } elseif (function_exists('litespeed_finish_request')) {
            litespeed_finish_request();
        }
        if ($mail !== null) {
            try {
                $link = rtrim($this->tenantConfig()['url'], '/') . '/?p=reset&t=' . $mail['token'];
                (new Mailer($this->tenantConfig()['mail']))->send($mail['email'], 'Neues Passwort für ' . $this->tenant->name,
                    "Für dein Konto \"{$mail['username']}\" wurde ein neues Passwort angefordert.\n\n$link\n\nDer Link gilt 30 Minuten und nur einmal.\nWarst du das nicht, ignoriere diese Nachricht; dein Passwort bleibt unverändert.");
                Audit::log($this->pdo, $mail['username'], 'password_reset_sent', $mail['username']);
            } catch (\RuntimeException $e) {
                error_log('FlowDAV: Versand fehlgeschlagen: ' . $e->getMessage());
            }
        }
    }

    private function reset(): void
    {
        $token = $this->query('t');
        $this->render('reset', ['title' => 'Neues Passwort', 'token' => (new PasswordReset($this->pdo))->username($token) === null ? '' : $token, 'error' => null]);
    }

    private function resetAction(): void
    {
        $token = $this->field('t');
        $password = $this->field('password', false);
        try {
            if ($password !== $this->field('repeat', false)) {
                throw new \InvalidArgumentException('Die beiden Eingaben stimmen nicht überein');
            }
            if ((new PasswordReset($this->pdo))->redeem($token, $password) === null) {
                $this->render('reset', ['title' => 'Neues Passwort', 'token' => '', 'error' => null], 400);

                return;
            }
        } catch (\InvalidArgumentException $e) {
            $this->render('reset', ['title' => 'Neues Passwort', 'token' => $token, 'error' => $e->getMessage()], 400);

            return;
        }
        $_SESSION['flash'] = 'Passwort geändert. Bitte anmelden.';
        $this->redirect('overview');
    }
}
