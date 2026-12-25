<?php
declare(strict_types=1);

namespace FlowDAV\Web;

use FlowDAV\Admin;
use FlowDAV\Transport;

/** Oeffentliche (domaininterne) Ordner und ihre Freigaben. Rechte prueft durchweg Admin. */
trait FolderPages
{
    public const LEVEL_NAMES = ['none' => 'kein Zugriff', 'read' => 'lesen', 'write' => 'lesen und schreiben', 'manage' => 'verwalten'];

    private function folders(): void
    {
        $this->render('folders', ['title' => 'Öffentliche Ordner', 'folders' => (new Admin($this->pdo))->folders($this->user['username'])]);
    }

    private function folder(): void
    {
        $admin = new Admin($this->pdo);
        $type = $this->query('type');
        $id = (int) $this->query('id');
        try {
            $access = $admin->access($this->user['username'], $type, $id);
        } catch (\RuntimeException | \InvalidArgumentException) {
            $this->forbidden();

            return;
        }
        $folder = array_values(array_filter($admin->folders($this->user['username']), static fn ($f) => $f['type'] === $type && $f['id'] === $id))[0];
        $feed = null;
        $feedUrl = $_SESSION['feed'] ?? null;
        unset($_SESSION['feed']);
        if ($folder['kind'] === 'Kalender') {
            $q = $this->pdo->prepare('SELECT created FROM fd_feeds WHERE resid = ?');
            $q->execute([$id]);
            $feed = $q->fetchColumn();
        }
        $this->render('folder', ['title' => $folder['name'], 'folder' => $folder, 'access' => $access, 'feed' => $feed, 'feedUrl' => $feedUrl]);
    }

    private function folderAction(): void
    {
        $admin = new Admin($this->pdo);
        $actor = $this->user['username'];
        $type = $this->field('type');
        $id = (int) $this->field('id');
        $back = ['folders', []];
        try {
            switch ($this->field('action')) {
                case 'create':
                    $name = $admin->folderName($this->field('name'));
                    $uri = 'f-' . bin2hex(random_bytes(8));
                    match ($this->field('kind')) {
                        'calendar' => $admin->createSharedCalendar($actor, $uri, $name),
                        'tasks' => $admin->createSharedCalendar($actor, $uri, $name, 'VTODO'),
                        'addressbook' => $admin->createSharedAddressBook($actor, $uri, $name),
                        default => throw new \InvalidArgumentException('Unbekannte Art'),
                    };
                    $_SESSION['flash'] = 'Ordner angelegt. Er ist noch für niemanden freigegeben.';
                    break;
                case 'share':
                    $back = ['folder', ['type' => $type, 'id' => $id]];
                    $admin->share($actor, $type, $id, $this->field('grantee'), $this->field('level'));
                    $_SESSION['flash'] = 'Freigabe gespeichert.';
                    break;
                case 'rename':
                    $back = ['folder', ['type' => $type, 'id' => $id]];
                    $admin->renameFolder($actor, $type, $id, $this->field('name'));
                    $_SESSION['flash'] = 'Umbenannt.';
                    break;
                case 'delete':
                    $current = array_values(array_filter($admin->folders($actor), static fn ($f) => $f['type'] === $type && $f['id'] === $id))[0] ?? null;
                    if (!$current || $this->field('confirm') !== $current['name']) {
                        $back = ['folder', ['type' => $type, 'id' => $id]];
                        throw new \InvalidArgumentException('Zum Löschen den Namen genau eingeben');
                    }
                    $admin->deleteFolder($actor, $type, $id);
                    $_SESSION['flash'] = 'Ordner gelöscht.';
                    break;
                case 'feed':
                case 'feed_off':
                    $back = ['folder', ['type' => $type, 'id' => $id]];
                    $token = $admin->setFeed($actor, $id, $this->field('action') === 'feed');
                    if ($token !== null) {
                        $_SESSION['feed'] = (Transport::isHttps() ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? $this->tenant->host) . '/feed.php?t=' . $token;
                    }
                    $_SESSION['flash'] = $token === null ? 'Öffentlicher Link entfernt.' : 'Öffentlicher Link erzeugt.';
                    break;
                default:
                    throw new \InvalidArgumentException('Unbekannte Aktion');
            }
        } catch (\PDOException $e) {
            error_log('FlowDAV: Ordner: ' . $e->getCode());
            $_SESSION['error'] = 'Speichern fehlgeschlagen.';
        } catch (\InvalidArgumentException $e) {
            $_SESSION['error'] = $e->getMessage();
        } catch (\RuntimeException) {
            $this->forbidden();

            return;
        }
        $this->redirect(...$back);
    }
}
