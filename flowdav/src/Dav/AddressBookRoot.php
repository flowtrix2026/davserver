<?php
declare(strict_types=1);

namespace FlowDAV\Dav;

use FlowDAV\Rights;

final class AddressBookRoot extends \Sabre\CardDAV\AddressBookRoot
{
    public function __construct($principalBackend, $carddavBackend, private readonly Rights $rights)
    {
        parent::__construct($principalBackend, $carddavBackend);
    }

    public function getChildForPrincipal(array $principal)
    {
        return new AddressBookHome($this->carddavBackend, $principal['uri'], $this->rights);
    }
}
