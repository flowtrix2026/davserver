<?php
declare(strict_types=1);

namespace FlowDAV\Web;

use FlowDAV\Admin;
use FlowDAV\Audit;
use FlowDAV\Auth\PasswordBackend;
use FlowDAV\Mailer;
use FlowDAV\Settings;
use FlowDAV\UserData;

/** Seite "Organisation": Aussehen der Firma und E-Mail-Versand. Dazu der Download der eigenen Daten. */
trait OrganisationPages
{
    private function settingsStore(): Settings
    {
        return $this->tenant->settings($this->pdo);
    }

    /** @return array{name: string, css: bool, logo: bool, version: string} */
    private function brand(): array
    {
        $s = $this->settingsStore();

        return ['name' => $s->get('name') ?: $this->tenant->name, 'css' => $s->get('color') !== '', 'logo' => $s->get('logo_type') !== '', 'version' => $s->get('brand_version')];
    }

    private function brandFile(string $which): void
    {
        $s = $this->settingsStore();
        if ($which === 'brand') {
            header('Content-Type: text/css; charset=utf-8');
            header('Cache-Control: private, max-age=86400');
            echo $s->css();

            return;
        }
        $type = $s->get('logo_type');
        if (!in_array($type, ['image/png', 'image/jpeg', 'image/webp'], true)) {
            http_response_code(404);

            return;
        }
        header("Content-Type: $type");
        header('Cache-Control: private, max-age=86400');
        echo $s->get('logo');
    }

    private function organisation(): void
    {
        if (!$this->isAdmin()) {
            Audit::log($this->pdo, $this->user['username'], 'denied', 'web:organisation');
            $this->forbidden();

            return;
        }
        $users = (new Admin($this->pdo))->listUsers($this->user['username']);
        $s = $this->settingsStore();
        $stored = json_decode($s->get('mail'), true);
        $this->render('organisation', [
            'title' => 'Organisation', 'total' => count($users),
            'active' => count(array_filter($users, static fn ($u) => (int) $u['active'] === 1)),
            'name' => $s->get('name'), 'color' => $s->get('color') ?: '#0b6f96', 'customColor' => $s->get('color') !== '',
            'smtp' => is_array($stored) ? $stored : null, 'keyMissing' => is_array($stored) && ($stored['password'] ?? '') !== '' && $s->decrypt($stored['password']) === '',
            'fromFile' => !is_array($stored) && isset($this->config['tenants'][$this->tenant->host]['mail']),
        ]);
    }

    private function organisationAction(): void
    {
        $actor = $this->user['username'];
        try {
            match ($this->field('action')) {
                'brand' => $this->saveBrand(),
                'mail' => $this->saveMail(),
                'mailoff' => $this->removeMail(),
                'mailtest' => $this->testMail(),
                default => throw new \InvalidArgumentException('Unbekannte Aktion'),
            };
        } catch (\InvalidArgumentException | \RuntimeException $e) {
            error_log('FlowDAV: Organisation: ' . $e->getMessage());
            $_SESSION['error'] = $e->getMessage();
        }
        $this->redirect('organisation');
    }

    private function saveBrand(): void
    {
        $name = trim($this->field('name'));
        $color = strtolower($this->field('color'));
        if (mb_strlen($name) > 60 || !preg_match('/^#[0-9a-f]{6}$/', $color)) {
            throw new \InvalidArgumentException('Name (höchstens 60 Zeichen) oder Farbe passt nicht.');
        }
        $s = $this->settingsStore();
        $file = $_FILES['logo'] ?? null;
        if ($file && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            if ($file['error'] !== UPLOAD_ERR_OK || !is_string($file['tmp_name']) || !is_uploaded_file($file['tmp_name']) || $file['size'] > Settings::LOGO_BYTES) {
                throw new \InvalidArgumentException('Das Logo ist zu groß (höchstens 200 KB).');
            }
            $data = (string) file_get_contents($file['tmp_name']);
            $s->set('logo_type', Settings::imageType($data));
            $s->set('logo', $data);
        } elseif (isset($_POST['nologo'])) {
            $s->set('logo_type', '');
            $s->set('logo', '');
        }
        $s->set('name', $name);
        $s->set('color', isset($_POST['owncolor']) ? $color : '');
        $s->set('brand_version', (string) time() . bin2hex(random_bytes(2)));
        Audit::log($this->pdo, $this->user['username'], 'settings_brand');
        $_SESSION['flash'] = 'Aussehen gespeichert.';
    }

    /** E-Mail nur fuer Superadmins: Wer den Versand umlenkt, bekaeme die Links zum Zuruecksetzen. */
    private function requireSuperadminPassword(): void
    {
        $backend = new PasswordBackend($this->pdo, $_SERVER['REMOTE_ADDR'] ?? '', false);
        if ($this->user['role'] !== 'superadmin' || !$backend->verify($this->user['username'], $this->field('current', false))) {
            throw new \InvalidArgumentException('Nur Superadmins mit richtigem eigenem Passwort.');
        }
    }

    private function saveMail(): void
    {
        $this->requireSuperadminPassword();
        $s = $this->settingsStore();
        $old = json_decode($s->get('mail'), true) ?: [];
        $host = strtolower(trim($this->field('host')));
        $port = (int) $this->field('port');
        $security = $this->field('security');
        $user = trim($this->field('user'));
        $from = Mailer::address($this->field('from'));
        $url = rtrim(trim($this->field('url')), '/');
        $local = !empty($this->config['allow_local_mail']) && $host === '127.0.0.1' && $security === 'none';
        $urlOk = preg_match($this->config['allow_insecure_loopback'] ?? false ? '#^https?://[a-z0-9.-]+(:\d+)?$#i' : '#^https://[a-z0-9.-]+(:\d+)?$#i', $url);
        if (!preg_match('/^[a-z0-9.-]{1,190}$/D', $host) || $from === null || !$urlOk
            || (!$local && (!in_array($security, ['tls', 'starttls'], true) || !in_array($port, [25, 465, 587, 2525], true)))) {
            throw new \InvalidArgumentException('Bitte Server, Port (25, 465, 587, 2525), Verschlüsselung, Absender und Adresse (https://…) prüfen.');
        }
        $password = $this->field('password', false);
        if ($password !== '') {
            $password = $s->encrypt($password);
        } elseif (($old['host'] ?? '') === $host && ($old['user'] ?? '') === $user) {
            // Ein gespeichertes Passwort geht nie an einen anderen Server.
            $password = $old['password'] ?? '';
        }
        $s->set('mail', json_encode(['host' => $host, 'port' => $port, 'security' => $security, 'user' => $user, 'password' => $password, 'from' => $from, 'url' => $url]));
        Audit::log($this->pdo, $this->user['username'], 'settings_mail', $host);
        $_SESSION['flash'] = 'Gespeichert. Bitte jetzt eine Test-Mail senden.';
    }

    private function removeMail(): void
    {
        $this->requireSuperadminPassword();
        $this->settingsStore()->set('mail', '');
        Audit::log($this->pdo, $this->user['username'], 'settings_mail', 'entfernt');
        $_SESSION['flash'] = 'E-Mail-Einstellungen aus der Oberfläche entfernt.';
    }

    private function testMail(): void
    {
        $to = Mailer::address((string) $this->user['email']);
        if ($this->user['role'] !== 'superadmin' || !$this->mailEnabled() || $to === null) {
            throw new \InvalidArgumentException('Test nicht möglich: E-Mail-Einstellungen und deine eigene Adresse prüfen.');
        }
        $q = $this->pdo->prepare("SELECT COUNT(*) FROM fd_audit WHERE actor = ? AND action = 'mail_test' AND ts > ?");
        $q->execute([$this->user['username'], time() - 3600]);
        if ((int) $q->fetchColumn() >= 10) {
            throw new \InvalidArgumentException('Höchstens 10 Test-Mails je Stunde.');
        }
        Audit::log($this->pdo, $this->user['username'], 'mail_test');
        (new Mailer($this->tenantConfig()['mail']))->send($to, 'FlowDAV Test-Mail', 'Der E-Mail-Versand von FlowDAV funktioniert.');
        $_SESSION['flash'] = "Test-Mail an $to verschickt.";
    }

    /** Eigenes Postfach auf dem Mailserver der Firma. Gespeichert wird erst, wenn die Test-Mail ankommt. */
    private function mailboxAction(): void
    {
        $name = $this->user['username'];
        $s = $this->settingsStore();
        try {
            if ($this->user['role'] === 'guest' || !$this->mailEnabled()) {
                throw new \InvalidArgumentException('E-Mail ist nicht eingerichtet.');
            }
            if ($this->field('action') === 'remove') {
                $s->setMailbox($name, null);
                $_SESSION['flash'] = 'Postfach entfernt. Deine Einladungen kommen wieder von der Firmenadresse.';
            } else {
                $company = $this->tenantConfig()['mail'];
                $from = Mailer::address((string) $this->user['email']);
                $user = trim($this->field('user')) ?: (string) $from;
                $password = $this->field('password', false);
                if ($from === null || $password === '' || strlen($password) > 200 || strlen($user) > 190) {
                    throw new \InvalidArgumentException('Bitte Passwort eingeben und deine E-Mail-Adresse prüfen.');
                }
                $q = $this->pdo->prepare("SELECT COUNT(*) FROM fd_audit WHERE actor = ? AND action = 'mail_test' AND ts > ?");
                $q->execute([$name, time() - 3600]);
                if ((int) $q->fetchColumn() >= 10) {
                    throw new \InvalidArgumentException('Zu viele Versuche. Bitte in einer Stunde noch einmal.');
                }
                $box = ['host' => $company['host'], 'user' => $user, 'password' => $s->encrypt($password)];
                Audit::log($this->pdo, $name, 'mail_test');
                try {
                    (new Mailer(['from' => $from, 'user' => $user, 'password' => $password] + $company))
                        ->send($from, 'FlowDAV Test-Mail', 'Dein Postfach ist mit FlowDAV verbunden.');
                } catch (\RuntimeException $e) {
                    throw new \RuntimeException('Der Mailserver hat die Anmeldung oder den Versand abgelehnt. Nichts gespeichert. Manche Anbieter verlangen ein eigenes App-Passwort.');
                }
                $s->setMailbox($name, $box);
                $_SESSION['flash'] = "Verbunden. Eine Test-Mail ging an $from.";
            }
        } catch (\InvalidArgumentException | \RuntimeException $e) {
            $_SESSION['error'] = $e->getMessage();
        }
        $this->redirect('settings');
    }

    /** Die eigenen Daten als ZIP; nur mit Passwort, nur das eigene Konto. */
    private function myData(): void
    {
        $name = $this->user['username'];
        $backend = new PasswordBackend($this->pdo, $_SERVER['REMOTE_ADDR'] ?? '', false);
        if (!$backend->verify($name, $this->field('current', false))) {
            $_SESSION['error'] = 'Das Passwort stimmt nicht.';
            $this->redirect('settings');

            return;
        }
        if (!class_exists(\ZipArchive::class)) {
            $_SESSION['error'] = 'Auf dem Server fehlt die PHP-Erweiterung zip.';
            $this->redirect('settings');

            return;
        }
        $file = tempnam(sys_get_temp_dir(), 'fd-export-');
        try {
            (new UserData($this->pdo))->export($name, $file);
            Audit::log($this->pdo, $name, 'user_export', $name);
            header('Content-Type: application/zip');
            header('Content-Disposition: attachment; filename="meine-daten.zip"');
            header('X-Content-Type-Options: nosniff');
            readfile($file);
        } finally {
            unlink($file);
        }
    }
}
