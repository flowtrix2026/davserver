<?php
declare(strict_types=1);

namespace FlowDAV\Dav;

use FlowDAV\Rights;
use Sabre\DAVACL;

/**
 * Waehrend einer Frei/Belegt-Abfrage darf ein Mitglied die Kalender-Verweise der Kollegen lesen, sonst findet
 * das Schedule-Plugin deren Kalender nicht. Gaeste nie; ausserhalb der Abfrage bleibt alles wie bisher.
 */
final class Principals extends DAVACL\PrincipalCollection
{
    public function __construct($backend, private readonly Rights $rights, private readonly \Closure $current)
    {
        parent::__construct($backend);
    }

    public function getChildForPrincipal(array $principal)
    {
        $me = (string) ($this->current)();
        $member = $me !== '' && !$this->rights->isGuest($me) && $this->rights->user(basename($me)) !== null;

        return new class($this->principalBackend, $principal, $member ? $me : null) extends DAVACL\Principal {
            public function __construct($backend, array $properties, private readonly ?string $reader)
            {
                parent::__construct($backend, $properties);
            }

            public function getACL()
            {
                $acl = parent::getACL();
                if ($this->reader !== null) {
                    $acl[] = ['privilege' => '{DAV:}read', 'principal' => $this->reader, 'protected' => true];
                }

                return $acl;
            }
        };
    }
}
