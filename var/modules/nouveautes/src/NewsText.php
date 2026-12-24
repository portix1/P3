<?php
declare(strict_types=1);

namespace PortixModule\Nouveautes;

use Portix\Support\Translator;

final class NewsText
{
    public static function row(array $item, Translator $translator, string $language): array
    {
        return [
            'kind' => $item['kind'], 'label' => $translator->text('nouveautes_kind_' . $item['kind']),
            'title' => $item['title'], 'text' => $item['text'], 'url' => $item['url'],
            'date' => self::date($item['date'], $translator, $language), 'iso' => $item['date'],
        ];
    }

    public static function date(string $iso, Translator $translator, string $language): string
    {
        [$year, $month, $day] = array_map('intval', explode('-', $iso));
        $months = explode(',', $translator->text('nouveautes_months'));
        $name = $months[$month - 1] ?? (string) $month;
        return $language === 'en' ? "$name $day, $year" : ($day === 1 ? '1er' : (string) $day) . " $name $year";
    }
}
