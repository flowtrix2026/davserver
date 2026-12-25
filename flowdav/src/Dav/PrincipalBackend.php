<?php
declare(strict_types=1);

namespace FlowDAV\Dav;

use Sabre\DAV\Exception\Forbidden;
use Sabre\DAV\PropPatch;

/**
 * Benutzer duerfen ihren Principal nicht aendern: Gruppenmitglieder (Stellvertreter)
 * wuerden sonst Rechte an der Verwaltung vorbei vergeben.
 */
final class PrincipalBackend extends \Sabre\DAVACL\PrincipalBackend\PDO
{
    public function setGroupMemberSet($principal, array $members)
    {
        throw new Forbidden('Stellvertreter werden nur in der Verwaltung vergeben');
    }

    public function updatePrincipal($path, PropPatch $propPatch)
    {
    }
}
