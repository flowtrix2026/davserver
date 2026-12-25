<?php
declare(strict_types=1);

namespace FlowDAV\Web;

use FlowDAV\Admin;
use FlowDAV\Dav\CalendarBackend;
use FlowDAV\Rights;
use FlowDAV\Trash;
use FlowDAV\Transport;
use Sabre\CalDAV\Xml\Property\SupportedCalendarComponentSet;
use Sabre\DAV\PropPatch;

/** Eigene Kalender und Adressbuecher sowie die Geraete-Anleitung. */
trait MinePages
{
    private const MAX_CALENDARS = 20;

    private function mine(): void
    {
        $name = $this->user['username'];
        if ($this->user['role'] === 'guest') {
            $this->forbidden();

            return;
        }
        $admin = new Admin($this->pdo);
        $items = [];
        foreach ((new CalendarBackend($this->pdo))->getCalendarsForUser("principals/$name") as $c) {
            if (($c['share-access'] ?? 1) == 1) {
                $items[] = ['type' => 'calendar', 'id' => (int) $c['id'][0], 'uri' => $c['uri'], 'name' => (string) ($c['{DAV:}displayname'] ?? $c['uri']),
                    'hex' => strtoupper(substr((string) ($c['{http://apple.com/ns/ical/}calendar-color'] ?? ''), 0, 7))];
            }
        }
        foreach ((new \Sabre\CardDAV\Backend\PDO($this->pdo))->getAddressBooksForUser("principals/$name") as $b) {
            $items[] = ['type' => 'addressbook', 'id' => (int) $b['id'], 'uri' => $b['uri'], 'name' => (string) ($b['{DAV:}displayname'] ?? $b['uri']), 'hex' => ''];
        }
        foreach ($items as &$item) {
            $item['shares'] = $admin->personalShares($name, $item['type'], $item['id']);
        }
        $q = $this->pdo->prepare('SELECT username FROM fd_users WHERE active = 1 AND username <> ? ORDER BY username');
        $q->execute([$name]);
        $this->render('mine', ['title' => 'Meine Kalender', 'items' => $items, 'colleagues' => $q->fetchAll(\PDO::FETCH_COLUMN)]);
    }

    private function mineAction(): void
    {
        $name = $this->user['username'];
        $admin = new Admin($this->pdo);
        $backend = new CalendarBackend($this->pdo);
        $backend->allowSharing = true;
        $type = $this->field('type') === 'addressbook' ? 'addressbook' : 'calendar';
        $id = (int) $this->field('id');
        $color = isset(Library::PALETTE[$this->field('color')]) ? $this->field('color') : array_key_first(Library::PALETTE);
        try {
            if ($this->user['role'] === 'guest') {
                throw new \RuntimeException('Gast');
            }
            $own = array_values(array_filter($backend->getCalendarsForUser("principals/$name"), static fn ($c) => ($c['share-access'] ?? 1) == 1));
            $find = static function () use ($own, $id): array {
                foreach ($own as $c) {
                    if ((int) $c['id'][0] === $id) {
                        return $c;
                    }
                }
                throw new \RuntimeException('Fremder Kalender');
            };
            switch ($this->field('action')) {
                case 'create':
                    if (count($own) >= self::MAX_CALENDARS) {
                        throw new \InvalidArgumentException('Mehr als ' . self::MAX_CALENDARS . ' Kalender sind nicht möglich');
                    }
                    $backend->createCalendar("principals/$name", 'p-' . bin2hex(random_bytes(8)), [
                        '{DAV:}displayname' => $admin->folderName($this->field('name')),
                        '{http://apple.com/ns/ical/}calendar-color' => $color,
                        '{urn:ietf:params:xml:ns:caldav}supported-calendar-component-set' => new SupportedCalendarComponentSet(['VEVENT']),
                    ]);
                    $_SESSION['flash'] = 'Kalender angelegt.';
                    break;
                case 'save':
                    $c = $find();
                    $patch = new PropPatch(['{DAV:}displayname' => $admin->folderName($this->field('name')), '{http://apple.com/ns/ical/}calendar-color' => $color]);
                    $backend->updateCalendar($c['id'], $patch);
                    $patch->commit();
                    $_SESSION['flash'] = 'Gespeichert.';
                    break;
                case 'delete':
                    $c = $find();
                    if ($c['uri'] === 'default' || $this->field('confirm') !== (string) ($c['{DAV:}displayname'] ?? $c['uri'])) {
                        throw new \InvalidArgumentException('Zum Löschen den Namen genau eingeben (der Standardkalender bleibt)');
                    }
                    (new Trash($this->pdo))->keepCollection('calendar', $id, $name);
                    $backend->deleteCalendar($c['id']);
                    Rights::prune($this->pdo);
                    $_SESSION['flash'] = 'Kalender gelöscht.';
                    break;
                case 'share':
                    $admin->sharePersonal($name, $type, $id, $this->field('grantee'), $this->field('level'));
                    $_SESSION['flash'] = 'Freigabe gespeichert.';
                    break;
                default:
                    throw new \InvalidArgumentException('Unbekannte Aktion');
            }
        } catch (\InvalidArgumentException $e) {
            $_SESSION['error'] = $e->getMessage();
        } catch (\PDOException $e) {
            error_log('FlowDAV: Eigene Kalender: ' . $e->getCode());
            $_SESSION['error'] = 'Speichern fehlgeschlagen.';
        } catch (\RuntimeException) {
            $this->forbidden();

            return;
        }
        $this->redirect('mine');
    }

    private function devices(): void
    {
        $new = $_SESSION['apppw'] ?? null;
        unset($_SESSION['apppw']);
        $host = $_SERVER['HTTP_HOST'] ?? $this->tenant->host;
        $this->render('devices', ['title' => 'Geräte einrichten', 'newPassword' => $new, 'https' => Transport::isHttps(),
            'host' => $host, 'server' => (Transport::isHttps() ? 'https://' : 'http://') . $host]);
    }
}
