<?php
declare(strict_types=1);

namespace Portix\Support;

use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * Dates lisibles dans l'administration (« 11 décembre 2026 à 11:43 »).
 *
 * Les dates enregistrées sans fuseau sont des heures UTC (gmdate). Elles sont
 * affichées à l'heure du site (voir SiteTime).
 */
final class HumanDate
{
    public static function format(string $value, Translator $translator, bool $withTime = true): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        try {
            $date = new DateTimeImmutable($value, new DateTimeZone('UTC'));
        } catch (Throwable) {
            return $value;
        }
        $date = $date->setTimezone(SiteTime::zone());

        $months = array_map('trim', explode(',', $translator->text(
            'ui_months',
            'janvier,février,mars,avril,mai,juin,juillet,août,septembre,octobre,novembre,décembre'
        )));
        $month = $months[(int) $date->format('n') - 1] ?? $date->format('m');
        $pattern = $withTime
            ? $translator->text('ui_date_time_format', '%1$d %2$s %3$d à %4$s')
            : $translator->text('ui_date_format', '%1$d %2$s %3$d');

        return sprintf($pattern, (int) $date->format('j'), $month, (int) $date->format('Y'), $date->format('H:i'));
    }
}
