<?php
declare(strict_types=1);

namespace FlowDAV\Web;

use FlowDAV\Holidays;
use FlowDAV\Subscriptions;

/** Feiertage, Erinnerungen per E-Mail und abonnierte Kalender. */
trait ExtraPages
{
    private function subscriber(): Subscriptions
    {
        return new Subscriptions($this->pdo, !empty($this->config['allow_local_subscriptions']));
    }

    private function extras(): void
    {
        $library = new Library($this->pdo, $this->user['username']);
        $q = $this->pdo->prepare('SELECT id, name, url, fetched, error FROM fd_sub WHERE username = ? ORDER BY name');
        $q->execute([$this->user['username']]);
        $this->render('extras', [
            'title' => 'Feiertage und Abos', 'states' => Holidays::STATES, 'state' => $library->pref('holidays'),
            'remind' => $library->pref('remind_mail') === '1', 'subs' => $q->fetchAll(), 'zone' => $this->zone,
        ]);
    }

    private function extrasAction(): void
    {
        $name = $this->user['username'];
        $action = $this->field('action');
        if ($action === 'prefs') {
            $state = $this->field('holidays');
            $values = ['holidays' => isset(Holidays::STATES[$state]) ? $state : '', 'remind_mail' => isset($_POST['remind']) ? '1' : '0'];
            foreach ($values as $key => $value) {
                $this->pdo->prepare('DELETE FROM fd_pref WHERE username = ? AND name = ?')->execute([$name, $key]);
                $this->pdo->prepare('INSERT INTO fd_pref (username, name, value) VALUES (?, ?, ?)')->execute([$name, $key, $value]);
            }
            $_SESSION['flash'] = 'Gespeichert.';
        } elseif ($action === 'add' && $this->user['role'] !== 'guest') {
            $title = trim($this->field('name'));
            $url = trim($this->field('url'));
            $q = $this->pdo->prepare('SELECT COUNT(*) FROM fd_sub WHERE username = ?');
            $q->execute([$name]);
            if ($title === '' || mb_strlen($title) > 80 || strlen($url) > 500 || (int) $q->fetchColumn() >= Subscriptions::MAX) {
                $_SESSION['error'] = 'Bitte Name und Adresse angeben (höchstens ' . Subscriptions::MAX . ' Abos).';
            } else {
                $this->pdo->prepare('INSERT INTO fd_sub (username, name, url) VALUES (?, ?, ?)')->execute([$name, $title, $url]);
                $id = (int) $this->pdo->lastInsertId();
                if ($this->subscriber()->refresh($id)) {
                    $_SESSION['flash'] = 'Abonniert.';
                } else {
                    $q = $this->pdo->prepare('SELECT error FROM fd_sub WHERE id = ?');
                    $q->execute([$id]);
                    $_SESSION['error'] = 'Nicht abonniert: ' . $q->fetchColumn() . '.';
                    $this->pdo->prepare('DELETE FROM fd_sub WHERE id = ?')->execute([$id]);
                }
            }
        } else {
            $q = $this->pdo->prepare('SELECT id FROM fd_sub WHERE id = ? AND username = ?');
            $q->execute([(int) $this->field('id'), $name]);
            $id = (int) $q->fetchColumn();
            $q->closeCursor();
            if ($id && $action === 'refresh') {
                $this->subscriber()->refresh($id);
            } elseif ($id && $action === 'delete') {
                $this->pdo->prepare('DELETE FROM fd_sub WHERE id = ?')->execute([$id]);
                $_SESSION['flash'] = 'Abo entfernt.';
            }
        }
        $this->redirect('extras');
    }
}
