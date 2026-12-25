<?php
declare(strict_types=1);

namespace FlowDAV\Web;

use FlowDAV\Dav\ServerFactory;
use FlowDAV\Tenant;
use PDO;
use Sabre\DAV\Exception as DavException;
use Sabre\HTTP\Request;
use Sabre\HTTP\Response;

/**
 * Schreibt nur ueber den DAV-Server selbst (im selben Prozess). Damit gelten Rechtepruefung,
 * Formatpruefung, ETag-Vergleich und Sync-Token genau wie fuer Kalender- und Kontakte-Apps.
 */
final class DavWriter
{
    public function __construct(private readonly Tenant $tenant, private readonly PDO $pdo, private readonly string $username)
    {
    }

    /** $etag null = neu anlegen (nie ueberschreiben), sonst nur bei unveraendertem Stand. */
    /** $moving true beim Verschieben: keine Einladungen oder Absagen ausloesen, nichts in den Papierkorb. */
    public function put(string $path, string $data, string $type, ?string $etag, bool $moving = false): void
    {
        $this->send('PUT', $path, ['Content-Type' => "$type; charset=utf-8"] + ($etag === null ? ['If-None-Match' => '*'] : ['If-Match' => $etag])
            + ($moving ? ['Schedule-Reply' => 'F'] : []), $data);
    }

    /** $trash false nur, wenn der Eintrag anderswo weiterlebt (Verschieben). */
    public function delete(string $path, string $etag, bool $trash = true): void
    {
        $this->send('DELETE', $path, ['If-Match' => $etag] + ($trash ? [] : ['Schedule-Reply' => 'F']), null, $trash);
    }

    private function send(string $method, string $path, array $headers, ?string $body = null, bool $trash = true): void
    {
        $server = ServerFactory::create($this->tenant, $this->pdo, '', '/', new SessionAuth($this->username), $trash);
        $url = '/' . implode('/', array_map('rawurlencode', explode('/', $path)));
        $server->httpRequest = new Request($method, $url, $headers, $body);
        $server->httpResponse = new Response();
        try {
            $server->invokeMethod($server->httpRequest, $server->httpResponse, false);
        } catch (DavException\PreconditionFailed) {
            throw new SaveError('Der Eintrag wurde inzwischen geändert oder gelöscht. Nichts wurde überschrieben. Bitte neu öffnen.', 409);
        } catch (DavException\Forbidden | \Sabre\DAVACL\Exception\NeedPrivileges) {
            throw new SaveError('Dafür fehlt dir das Schreibrecht.', 403);
        } catch (DavException\Conflict $e) {
            throw new SaveError($e->getMessage(), 409);
        } catch (DavException\NotFound) {
            throw new SaveError('Der Eintrag ist nicht mehr vorhanden.', 404);
        } catch (DavException $e) {
            error_log('FlowDAV: Speichern abgelehnt: ' . get_class($e) . ': ' . $e->getMessage());
            throw new SaveError('Der Inhalt wurde als ungültig abgelehnt.', 400);
        }
    }
}
