<?php
declare(strict_types=1);

namespace FlowDAV\Dav;

use Sabre\DAV\Exception\Forbidden;
use Sabre\DAV\MkCol;

/** Gaeste sehen nur Zugewiesenes und legen nichts an. */
final class GuestCalendarHome extends \Sabre\CalDAV\CalendarHome
{
    public function createExtendedCollection($name, MkCol $mkCol)
    {
        throw new Forbidden('Gaeste duerfen keine Kalender anlegen');
    }

    public function getACL()
    {
        return [['privilege' => '{DAV:}read', 'principal' => $this->principalInfo['uri'], 'protected' => true]];
    }
}
