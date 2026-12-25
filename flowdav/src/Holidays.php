<?php
declare(strict_types=1);

namespace FlowDAV;

use DateTimeImmutable;

/** Gesetzliche Feiertage in Deutschland je Bundesland (landesweit geltende). */
final class Holidays
{
    public const STATES = ['' => 'keine', 'BW' => 'Baden-Württemberg', 'BY' => 'Bayern', 'BE' => 'Berlin', 'BB' => 'Brandenburg', 'HB' => 'Bremen', 'HH' => 'Hamburg',
        'HE' => 'Hessen', 'MV' => 'Mecklenburg-Vorpommern', 'NI' => 'Niedersachsen', 'NW' => 'Nordrhein-Westfalen', 'RP' => 'Rheinland-Pfalz', 'SL' => 'Saarland',
        'SN' => 'Sachsen', 'ST' => 'Sachsen-Anhalt', 'SH' => 'Schleswig-Holstein', 'TH' => 'Thüringen'];

    /** Feiertage dieses und des naechsten Jahres als Liste von 'Y-m-d'. @return list<string> */
    public static function closed(\PDO $pdo, string $username): array
    {
        $q = $pdo->prepare("SELECT value FROM fd_pref WHERE username = ? AND name = 'holidays'");
        $q->execute([$username]);
        $state = (string) $q->fetchColumn();
        $year = (int) date('Y');

        return [...array_keys(self::year($year, $state)), ...array_keys(self::year($year + 1, $state))];
    }

    /** @return array<string, string> 'Y-m-d' => Name */
    public static function year(int $year, string $state): array
    {
        if ($state === '' || !isset(self::STATES[$state])) {
            return [];
        }
        // Ostersonntag nach Gauss.
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $h = (19 * $a + $b - intdiv($b, 4) - intdiv($b - intdiv($b + 8, 25) + 1, 3) + 15) % 30;
        $l = (32 + 2 * ($b % 4) + 2 * intdiv($c, 4) - $h - $c % 4) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $easter = new DateTimeImmutable(sprintf('%04d-%02d-%02d', $year, intdiv($h + $l - 7 * $m + 114, 31), ($h + $l - 7 * $m + 114) % 31 + 1));
        $rel = static fn (int $days): string => $easter->modify(sprintf('%+d days', $days))->format('Y-m-d');
        $fix = static fn (string $md): string => "$year-$md";
        $in = static fn (string ...$states): bool => in_array($state, $states, true);
        $out = [$fix('01-01') => 'Neujahr', $rel(-2) => 'Karfreitag', $rel(1) => 'Ostermontag', $fix('05-01') => 'Tag der Arbeit',
            $rel(39) => 'Christi Himmelfahrt', $rel(50) => 'Pfingstmontag', $fix('10-03') => 'Tag der Deutschen Einheit', $fix('12-25') => '1. Weihnachtstag', $fix('12-26') => '2. Weihnachtstag'];
        if ($in('BW', 'BY', 'ST')) {
            $out[$fix('01-06')] = 'Heilige Drei Könige';
        }
        if ($in('BE', 'MV')) {
            $out[$fix('03-08')] = 'Internationaler Frauentag';
        }
        if ($in('BB')) {
            $out += [$rel(0) => 'Ostersonntag', $rel(49) => 'Pfingstsonntag'];
        }
        if ($in('BW', 'BY', 'HE', 'NW', 'RP', 'SL')) {
            $out[$rel(60)] = 'Fronleichnam';
        }
        if ($in('SL')) {
            $out[$fix('08-15')] = 'Mariä Himmelfahrt';
        }
        if ($in('TH')) {
            $out[$fix('09-20')] = 'Weltkindertag';
        }
        if ($in('BB', 'HB', 'HH', 'MV', 'NI', 'SN', 'ST', 'SH', 'TH')) {
            $out[$fix('10-31')] = 'Reformationstag';
        }
        if ($in('BW', 'BY', 'NW', 'RP', 'SL')) {
            $out[$fix('11-01')] = 'Allerheiligen';
        }
        if ($in('SN')) {
            // Mittwoch vor dem 23. November.
            $out[(new DateTimeImmutable("$year-11-23"))->modify('last wednesday')->format('Y-m-d')] = 'Buß- und Bettag';
        }
        ksort($out);

        return $out;
    }
}
