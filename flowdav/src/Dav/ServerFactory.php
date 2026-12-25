<?php
declare(strict_types=1);

namespace FlowDAV\Dav;

use FlowDAV\Auth\PasswordBackend;
use FlowDAV\Resources;
use FlowDAV\Rights;
use FlowDAV\Tenant;
use FlowDAV\Trash;
use PDO;
use Sabre\CalDAV;
use Sabre\CardDAV;
use Sabre\DAV;
use Sabre\DAVACL;
use Sabre\VObject;

final class ServerFactory
{
    public static function create(Tenant $tenant, PDO $pdo, string $ip, string $baseUri, ?DAV\Auth\Backend\BackendInterface $auth = null, bool $trash = true): DAV\Server
    {
        $rights = new Rights($pdo);
        $principals = new PrincipalBackend($pdo);
        $server = null;
        // Nur waehrend der Frei/Belegt-Abfrage; sonst bleiben fremde Namen unsichtbar.
        $current = static function () use (&$server): string {
            $request = $server?->httpRequest;
            if (!$request || $request->getMethod() !== 'POST' || !preg_match('#^calendars/[^/]+/outbox/?$#', $request->getPath())) {
                return '';
            }

            return (string) $server->getPlugin('auth')->getCurrentPrincipal();
        };
        $server = new DAV\Server([
            new Principals($principals, $rights, $current),
            new CalendarRoot($principals, new CalendarBackend($pdo), $rights),
            new AddressBookRoot($principals, new CardDAV\Backend\PDO($pdo), $rights),
        ]);
        $server->setBaseUri($baseUri);
        DAV\Server::$exposeVersion = false;

        $server->addPlugin(new DAV\Auth\Plugin($auth ?? new PasswordBackend($pdo, $ip), 'FlowDAV ' . $tenant->name));
        $acl = new DAVACL\Plugin();
        $acl->hideNodesFromListings = true;
        $acl->allowUnauthenticatedAccess = false;
        $server->addPlugin($acl);
        $server->addPlugin(new DAV\PropertyStorage\Plugin(new DAV\PropertyStorage\Backend\PDO($pdo)));
        $server->addPlugin(new DAV\Sync\Plugin());
        $server->addPlugin(new CalDAV\Plugin());
        $server->addPlugin(new CalDAV\ICSExportPlugin());
        // Einladungen und Frei/Belegt fuer Kalender-Apps.
        $server->addPlugin(new CalDAV\Schedule\Plugin());
        $server->addPlugin(new MailScheduling($pdo, $tenant->mail($pdo), static fn (): string => basename((string) $server->getPlugin('auth')->getCurrentPrincipal()),
            static fn (?array $mail, string $user): ?array => $tenant->settings($pdo)->senderFor($mail, $user)));
        $server->addPlugin(new DAV\Sharing\Plugin());
        $server->addPlugin(new CalDAV\SharingPlugin());
        $server->addPlugin(new CardDAV\Plugin());
        $server->addPlugin(new CardDAV\VCFExportPlugin());

        // Raeume und Fahrzeuge nie doppelt belegen, egal ob Web oder App.
        $server->on('calendarObjectChange', static function ($request, $response, $vcal, $calendarPath) use ($pdo, $tenant): void {
            (new Resources($pdo, $tenant->zone()))->guard((string) $calendarPath, basename($request->getPath()), $vcal);
        }, 90);
        // Verschieben und Kopieren loest kein calendarObjectChange aus. Erst nach der Rechtepruefung (Vorrang 20).
        $server->on('beforeBind', static function (string $path) use ($server, $pdo, $tenant): void {
            $request = $server->httpRequest;
            $method = $request->getMethod();
            if ($method !== 'MOVE' && $method !== 'COPY') {
                return;
            }
            $source = $request->getPath();
            $node = $server->tree->getNodeForPath($source);
            if (!$node instanceof CalDAV\ICalendarObject) {
                return;
            }
            $data = $node->get();
            $vcal = VObject\Reader::read(is_resource($data) ? stream_get_contents($data) : $data);
            $moved = $method === 'MOVE' && dirname($source) === dirname($path) ? basename($source) : '';
            (new Resources($pdo, $tenant->zone()))->guard(dirname($path), basename($path), $vcal, $moved);
        }, 90);
        if ($trash) {
            // Nach der Rechtepruefung (Vorrang 20), vor dem Loeschen.
            $server->on('beforeUnbind', static function (string $path) use ($server, $pdo): void {
                $request = $server->httpRequest;
                if ($request->getMethod() === 'MOVE' && $path === $request->getPath()) {
                    return;
                }
                $actor = basename((string) $server->getPlugin('auth')->getCurrentPrincipal());
                (new Trash($pdo))->keepPath($path, $actor);
            }, 200);
        }
        $server->on('afterUnbind', static function () use ($pdo): void {
            Rights::prune($pdo);
        });

        return $server;
    }
}
