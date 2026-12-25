<?php
declare(strict_types=1);

namespace FlowDAV\Dav;

use FlowDAV\Rights;
use Sabre\DAV\Exception\Forbidden;
use Sabre\DAV\MkCol;

/** Eigene Adressbuecher plus die freigegebenen Adressbuecher der Domain ("shared-<id>"). */
final class AddressBookHome extends \Sabre\CardDAV\AddressBookHome
{
    public function __construct($carddavBackend, $principalUri, private readonly Rights $rights)
    {
        parent::__construct($carddavBackend, $principalUri);
    }

    public function getChildren()
    {
        $children = parent::getChildren();
        foreach ($this->rights->sharedAddressBooks($this->principalUri) as $book) {
            $info = $book['info'];
            $info['uri'] = 'shared-' . $info['id'];
            $children[] = new SharedAddressBook($this->carddavBackend, $info, $this->principalUri, $book['level']);
        }

        return $children;
    }

    public function createExtendedCollection($name, MkCol $mkCol)
    {
        if (str_starts_with(strtolower($name), 'shared-') || $this->rights->isGuest($this->principalUri)) {
            throw new Forbidden('Adressbuch darf hier nicht angelegt werden');
        }
        parent::createExtendedCollection($name, $mkCol);
    }

    public function getACL()
    {
        $acl = [['privilege' => '{DAV:}read', 'principal' => $this->principalUri, 'protected' => true]];
        if (!$this->rights->isGuest($this->principalUri)) {
            $acl[] = ['privilege' => '{DAV:}write', 'principal' => $this->principalUri, 'protected' => true];
        }

        return $acl;
    }
}
