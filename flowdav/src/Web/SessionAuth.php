<?php
declare(strict_types=1);

namespace FlowDAV\Web;

use Sabre\HTTP\RequestInterface;
use Sabre\HTTP\ResponseInterface;

/** Nur fuer Anfragen innerhalb der Oberflaeche: der Benutzer der bereits geprueften Web-Sitzung. */
final class SessionAuth implements \Sabre\DAV\Auth\Backend\BackendInterface
{
    public function __construct(private readonly string $username)
    {
    }

    public function check(RequestInterface $request, ResponseInterface $response)
    {
        return [true, 'principals/' . $this->username];
    }

    public function challenge(RequestInterface $request, ResponseInterface $response)
    {
    }
}
