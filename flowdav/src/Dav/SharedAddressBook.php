<?php
declare(strict_types=1);

namespace FlowDAV\Dav;

use Sabre\DAV\Exception\Forbidden;
use Sabre\DAV\Exception\NotFound;
use Sabre\DAV\PropPatch;

/** Sicht eines Benutzers auf ein gemeinsames Adressbuch mit seiner Rechtestufe. */
final class SharedAddressBook extends \Sabre\CardDAV\AddressBook
{
    public function __construct($carddavBackend, array $info, private readonly string $viewer, private readonly string $level)
    {
        parent::__construct($carddavBackend, $info);
    }

    public function getChildACL()
    {
        $acl = [['privilege' => '{DAV:}read', 'principal' => $this->viewer, 'protected' => true]];
        if ($this->level === 'write' || $this->level === 'manage') {
            $acl[] = ['privilege' => '{DAV:}write', 'principal' => $this->viewer, 'protected' => true];
        }

        return $acl;
    }

    public function getACL()
    {
        return $this->getChildACL();
    }

    public function getChild($name)
    {
        $card = $this->carddavBackend->getCard($this->addressBookInfo['id'], $name);
        if (!$card) {
            throw new NotFound('Card not found');
        }

        return $this->wrap($card);
    }

    public function getChildren()
    {
        return array_map($this->wrap(...), $this->carddavBackend->getCards($this->addressBookInfo['id']));
    }

    public function getMultipleChildren(array $paths)
    {
        return array_map($this->wrap(...), $this->carddavBackend->getMultipleCards($this->addressBookInfo['id'], $paths));
    }

    private function wrap(array $card): SharedCard
    {
        return new SharedCard($this->carddavBackend, $this->addressBookInfo, $card, $this->getChildACL());
    }

    // Das Adressbuch selbst wird nur in der Verwaltung geaendert oder geloescht.
    public function delete()
    {
        throw new Forbidden('Gemeinsames Adressbuch kann hier nicht geloescht werden');
    }

    public function setName($name)
    {
        throw new Forbidden('Gemeinsames Adressbuch kann hier nicht umbenannt werden');
    }

    public function propPatch(PropPatch $propPatch)
    {
    }
}
