<?php
declare(strict_types=1);

namespace FlowDAV\Dav;

use Sabre\DAV\Exception\Forbidden;

/** Freigaben entstehen nur ueber FlowDAV\Admin, nie direkt aus einem Client. */
final class CalendarBackend extends \Sabre\CalDAV\Backend\PDO
{
    public bool $allowSharing = false;

    public function updateInvites($calendarId, array $sharees)
    {
        if (!$this->allowSharing) {
            throw new Forbidden('Freigaben werden nur in der FlowDAV-Verwaltung vergeben');
        }
        parent::updateInvites($calendarId, $sharees);
    }

    public function setPublishStatus($calendarId, $value)
    {
        throw new Forbidden('Oeffentliche Freigaben sind nicht aktiviert');
    }
}
