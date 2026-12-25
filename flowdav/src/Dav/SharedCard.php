<?php
declare(strict_types=1);

namespace FlowDAV\Dav;

/**
 * Karte in einem gemeinsamen Adressbuch. SabreDAVs Card::get() laedt die Daten nach
 * und verliert dabei die mitgegebene ACL; deshalb liegt sie hier fest im Objekt.
 */
final class SharedCard extends \Sabre\CardDAV\Card
{
    public function __construct($carddavBackend, array $book, array $card, private readonly array $acl)
    {
        parent::__construct($carddavBackend, $book, $card);
    }

    public function getACL()
    {
        return $this->acl;
    }
}
