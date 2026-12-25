<?php
declare(strict_types=1);

namespace FlowDAV\Dav;

use FlowDAV\Rights;

final class CalendarRoot extends \Sabre\CalDAV\CalendarRoot
{
    public function __construct($principalBackend, $caldavBackend, private readonly Rights $rights)
    {
        parent::__construct($principalBackend, $caldavBackend);
    }

    public function getChildForPrincipal(array $principal)
    {
        return $this->rights->isGuest($principal['uri'])
            ? new GuestCalendarHome($this->caldavBackend, $principal)
            : new \Sabre\CalDAV\CalendarHome($this->caldavBackend, $principal);
    }
}
