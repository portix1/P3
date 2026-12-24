<?php
declare(strict_types=1);

namespace PortixModule\Agenda;

use DateTimeImmutable;
use DateTimeZone;
use Portix\Support\SiteTime;

/** Fichier « Ajouter à mon agenda » (RFC 5545). Sans heure de fin connue, aucune n'est inventée. */
final class AgendaIcs
{
    /**
     * @param array{uid:string,title:string,day:string,end_day?:string,time?:?string,location:string,description:string,url:string,cancelled?:bool} $item
     */
    public static function build(array $item): string
    {
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Portix//P3 Agenda//FR', 'CALSCALE:GREGORIAN', 'BEGIN:VEVENT',
            'UID:' . self::text($item['uid']), 'DTSTAMP:' . gmdate('Ymd\THis\Z')];
        if (empty($item['time'])) {
            // Journée(s) entière(s) : la fin est exclue.
            $lines[] = 'DTSTART;VALUE=DATE:' . str_replace('-', '', $item['day']);
            $lines[] = 'DTEND;VALUE=DATE:' . (new DateTimeImmutable(($item['end_day'] ?? $item['day']) . ' 12:00'))->modify('+1 day')->format('Ymd');
        } else {
            $start = new DateTimeImmutable($item['day'] . ' ' . $item['time'], SiteTime::zone());
            $lines[] = 'DTSTART:' . $start->setTimezone(new DateTimeZone('UTC'))->format('Ymd\THis\Z');
        }
        $lines[] = 'SUMMARY:' . self::text($item['title']);
        if ($item['location'] !== '') {
            $lines[] = 'LOCATION:' . self::text($item['location']);
        }
        if ($item['description'] !== '') {
            $lines[] = 'DESCRIPTION:' . self::text($item['description']);
        }
        $lines[] = 'URL:' . preg_replace('/[\x00-\x20\x7F]/', '', $item['url']);
        if (!empty($item['cancelled'])) {
            $lines[] = 'STATUS:CANCELLED';
        }
        $lines[] = 'END:VEVENT';
        $lines[] = 'END:VCALENDAR';
        return implode("\r\n", array_map(self::fold(...), $lines)) . "\r\n";
    }

    private static function text(string $value): string
    {
        $value = str_replace(["\r\n", "\r"], "\n", $value);
        $value = preg_replace('/[\x00-\x09\x0B-\x1F\x7F]/', ' ', $value) ?? '';
        return str_replace(['\\', ';', ',', "\n"], ['\\\\', '\\;', '\\,', '\\n'], $value);
    }

    /** Lignes de 75 octets au plus, sans couper un caractère. */
    private static function fold(string $line): string
    {
        $out = '';
        $length = 0;
        foreach (preg_split('//u', $line, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $char) {
            if ($length + strlen($char) > 75) {
                $out .= "\r\n ";
                $length = 1;
            }
            $out .= $char;
            $length += strlen($char);
        }
        return $out;
    }
}
