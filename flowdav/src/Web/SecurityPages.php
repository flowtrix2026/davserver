<?php
declare(strict_types=1);

namespace FlowDAV\Web;

use FlowDAV\Audit;
use FlowDAV\Auth\PasswordBackend;
use FlowDAV\TwoFactor;

/** 2FA und App-Passwoerter unter "Einstellungen". */
trait SecurityPages
{
    private function settings(): void
    {
        $name = $this->user['username'];
        $q = $this->pdo->prepare('SELECT id, label, created FROM fd_apppw WHERE username = ? ORDER BY created DESC');
        $q->execute([$name]);
        $enabled = (new TwoFactor($this->pdo))->enabled($name);
        // Neues App-Passwort wird genau einmal angezeigt.
        $new = $_SESSION['apppw'] ?? null;
        unset($_SESSION['apppw']);
        $company = $this->mailEnabled() && $this->user['role'] !== 'guest' ? $this->tenantConfig()['mail'] : null;
        $this->render('settings', [
            'mailbox' => $company ? ['server' => $company['host'], 'saved' => $this->settingsStore()->mailbox($name)] : null,
            'title' => 'Einstellungen', 'apps' => $q->fetchAll(), 'newPassword' => $new, 'twofactor' => $enabled,
            'secret' => $enabled ? null : ($_SESSION['totp_secret'] ??= TwoFactor::newSecret()),
        ]);
    }

    private function confirmPassword(): bool
    {
        $backend = new PasswordBackend($this->pdo, $_SERVER['REMOTE_ADDR'] ?? '', false);
        if ($backend->verify($this->user['username'], $this->field('current', false))) {
            return true;
        }
        $_SESSION['error'] = 'Das Passwort stimmt nicht.';

        return false;
    }

    private function twoFactorAction(): void
    {
        $name = $this->user['username'];
        $twofactor = new TwoFactor($this->pdo);
        if ($this->confirmPassword()) {
            if ($this->field('action') === 'disable') {
                $twofactor->disable($name);
                Audit::log($this->pdo, $name, '2fa_disabled', $name);
                Session::login($this->pdo, $this->tenant->host, $name);
                $_SESSION['flash'] = '2FA ausgeschaltet.';
            } elseif ($twofactor->enable($name, (string) ($_SESSION['totp_secret'] ?? ''), $this->field('code'))) {
                // Beendet alle anderen Sitzungen; diese wird erneuert.
                Session::login($this->pdo, $this->tenant->host, $name);
                $_SESSION['flash'] = '2FA ist aktiv. Deine Apps brauchen jetzt ein App-Passwort.';
            } else {
                $_SESSION['error'] = 'Der Code passt nicht. Uhrzeit auf dem Telefon prüfen.';
            }
        }
        $this->redirect('settings');
    }

    private function appPasswordAction(): void
    {
        $name = $this->user['username'];
        if ($this->field('action') === 'revoke') {
            $this->pdo->prepare('DELETE FROM fd_apppw WHERE id = ? AND username = ?')->execute([$this->field('id'), $name]);
            Audit::log($this->pdo, $name, 'apppw_revoked', $this->field('id'));
            $_SESSION['flash'] = 'App-Passwort widerrufen.';
        } elseif ($this->confirmPassword()) {
            $label = trim($this->field('label'));
            if ($label === '' || mb_strlen($label) > 60) {
                $_SESSION['error'] = 'Bitte einen Namen mit höchstens 60 Zeichen angeben.';
            } else {
                $id = bin2hex(random_bytes(4));
                $secret = bin2hex(random_bytes(16));
                $this->pdo->prepare('INSERT INTO fd_apppw (id, username, label, password_hash, created) VALUES (?, ?, ?, ?, ?)')
                    ->execute([$id, $name, $label, password_hash($secret, PASSWORD_DEFAULT), time()]);
                Audit::log($this->pdo, $name, 'apppw_created', $id);
                $_SESSION['apppw'] = "$id-$secret";
            }
        }
        $this->redirect($this->field('back') === 'devices' ? 'devices' : 'settings');
    }
}
