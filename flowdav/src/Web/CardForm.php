<?php
declare(strict_types=1);

namespace FlowDAV\Web;

use Sabre\VObject;

/** Uebersetzt zwischen Kontaktformular und vCard; unbekannte Felder, Typen und Fotos bleiben erhalten. */
final class CardForm
{
    public static function read(?VObject\Component\VCard $card): array
    {
        $n = $card && isset($card->N) ? $card->N->getParts() : [];
        $adr = $card && isset($card->ADR) ? $card->ADR->getParts() : [];
        $values = static fn (string $p): array => $card ? array_map(static fn ($v) => (string) $v, $card->select($p)) : [];

        return [
            'given' => (string) ($n[1] ?? ''), 'family' => (string) ($n[0] ?? ''),
            'org' => $card && isset($card->ORG) ? (string) ($card->ORG->getParts()[0] ?? '') : '',
            'title' => (string) ($card?->TITLE ?? ''), 'note' => (string) ($card?->NOTE ?? ''),
            'street' => (string) ($adr[2] ?? ''), 'city' => (string) ($adr[3] ?? ''), 'zip' => (string) ($adr[5] ?? ''), 'country' => (string) ($adr[6] ?? ''),
            'birthday' => self::birthday($card),
            'emails' => array_values($values('EMAIL')), 'phones' => array_values($values('TEL')),
        ];
    }

    public static function write(?VObject\Component\VCard $card, array $in): string
    {
        foreach (['given', 'family', 'org', 'title', 'street', 'city', 'zip', 'country'] as $k) {
            if (mb_strlen($in[$k]) > 200) {
                throw new SaveError('Ein Feld ist zu lang.', 400);
            }
        }
        if (mb_strlen($in['note']) > 5000 || count($in['emails']) > 50 || count($in['phones']) > 50) {
            throw new SaveError('Ein Feld ist zu lang.', 400);
        }
        $name = trim($in['given'] . ' ' . $in['family']) ?: trim($in['org']) ?: trim((string) ($card?->FN ?? ''));
        if ($name === '') {
            throw new SaveError('Bitte Vorname, Nachname oder Firma angeben.', 400);
        }
        $old = self::read($card);
        $new = $card === null;
        $card ??= new VObject\Component\VCard(['VERSION' => '3.0', 'UID' => bin2hex(random_bytes(16))]);

        if ($new || $old['given'] !== $in['given'] || $old['family'] !== $in['family'] || ($name !== '' && !isset($card->FN))) {
            $parts = isset($card->N) ? $card->N->getParts() : [];
            $parts = array_pad($parts, 5, '');
            [$parts[0], $parts[1]] = [$in['family'], $in['given']];
            $card->N = $parts;
            $card->FN = $name;
        }
        if ($old['org'] !== $in['org']) {
            $parts = isset($card->ORG) ? $card->ORG->getParts() : [];
            $parts[0] = $in['org'];
            unset($card->ORG);
            if (array_filter($parts)) {
                $card->add('ORG', $parts);
            }
            if (trim($in['given'] . $in['family']) === '') {
                $card->FN = $name;
            }
        }
        foreach (['title' => 'TITLE', 'note' => 'NOTE'] as $key => $property) {
            if ($old[$key] !== str_replace("\r\n", "\n", $in[$key])) {
                unset($card->$property);
                if (trim($in[$key]) !== '') {
                    $card->add($property, str_replace("\r\n", "\n", $in[$key]));
                }
            }
        }
        if ([$old['street'], $old['city'], $old['zip'], $old['country']] !== [$in['street'], $in['city'], $in['zip'], $in['country']]) {
            $parts = array_pad(isset($card->ADR) ? $card->ADR->getParts() : [], 7, '');
            [$parts[2], $parts[3], $parts[5], $parts[6]] = [$in['street'], $in['city'], $in['zip'], $in['country']];
            if (!array_filter($parts)) {
                if (isset($card->ADR)) {
                    self::drop($card, $card->select('ADR')[array_key_first($card->select('ADR'))]);
                }
            } elseif (isset($card->ADR)) {
                $card->ADR->setParts($parts);
            } else {
                $card->add('ADR', $parts, ['TYPE' => 'WORK']);
            }
        }
        if (($in['birthday'] ?? '') !== $old['birthday']) {
            unset($card->BDAY);
            if ($in['birthday'] !== '') {
                if (!self::date($in['birthday'])) {
                    throw new SaveError('Das Geburtsdatum ist ungültig.', 400);
                }
                $card->add('BDAY', $in['birthday']);
            }
        }
        foreach (['emails' => 'EMAIL', 'phones' => 'TEL'] as $key => $property) {
            $existing = array_values($card->select($property));
            foreach ($in[$key] as $i => $value) {
                $value = trim($value);
                if (isset($existing[$i])) {
                    if ($value === '') {
                        self::drop($card, $existing[$i]);
                    } elseif ((string) $existing[$i] !== $value) {
                        $existing[$i]->setValue($value);
                    }
                } elseif ($value !== '') {
                    $card->add($property, $value);
                }
            }
        }

        return $card->serialize();
    }

    /** "JJJJ-MM-TT" fuers Formular; leer ohne Jahr oder unlesbar. */
    private static function birthday(?VObject\Component\VCard $card): string
    {
        $parts = self::birthdayParts($card);

        return $parts && $parts[0] ? sprintf('%04d-%02d-%02d', ...$parts) : '';
    }

    /** @return ?array{0: int, 1: int, 2: int} Jahr (0 = unbekannt), Monat, Tag */
    public static function birthdayParts(?VObject\Component\VCard $card): ?array
    {
        if (!$card || !isset($card->BDAY) || !preg_match('/^(\d{4}|--)-?(\d\d)-?(\d\d)/', (string) $card->BDAY, $m) || !checkdate((int) $m[2], (int) $m[3], 2000)) {
            return null;
        }
        // Apple schreibt 1604, wenn kein Jahr angegeben ist.
        $year = $m[1] === '--' || $m[1] === '1604' ? 0 : (int) $m[1];

        return [$year, (int) $m[2], (int) $m[3]];
    }

    private static function date(string $value): bool
    {
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $d && $d->format('Y-m-d') === $value && $d->format('Y') >= '1800' && $d <= new \DateTimeImmutable();
    }

    /** Entfernt eine Eigenschaft samt zugehoeriger Beschriftung (itemN.X-ABLabel). */
    private static function drop(VObject\Component\VCard $card, VObject\Property $property): void
    {
        if ($property->group) {
            foreach ($card->children() as $other) {
                if ($other !== $property && $other->group === $property->group) {
                    $card->remove($other);
                }
            }
        }
        $card->remove($property);
    }
}
