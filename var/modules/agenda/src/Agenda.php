<?php
declare(strict_types=1);

namespace PortixModule\Agenda;

use DateTimeImmutable;
use Portix\Support\SiteTime;
use Portix\Support\Translator;

/** Règles communes et mise en forme des dates, des prix et des adresses. */
final class Agenda
{
    public function __construct(private readonly Translator $t, private readonly string $language = 'fr')
    {
    }

    public static function today(): string
    {
        return (new DateTimeImmutable('now', SiteTime::zone()))->format('Y-m-d');
    }

    public static function isDay(string $value): bool
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    public static function isTime(string $value): bool
    {
        return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $value) === 1;
    }

    public static function isWebUrl(string $value, bool $httpsOnly = false): bool
    {
        return strlen($value) <= 2000
            && preg_match($httpsOnly ? '~^https://[^\s"<>\\\\]+$~Di' : '~^https?://[^\s"<>\\\\]+$~Di', $value) === 1
            && filter_var($value, FILTER_VALIDATE_URL) !== false;
    }

    /** Lien « Voir sur la carte », ou chaîne vide quand le lieu n'a ni adresse ni lien. */
    public static function mapUrl(array $event): string
    {
        $own = trim((string) ($event['place_map_url'] ?? ''));
        if ($own !== '') {
            return self::isWebUrl($own, true) ? $own : '';
        }
        $address = trim((string) ($event['place_address'] ?? ''));
        if ($address === '') {
            return '';
        }
        $query = trim((string) ($event['place_name'] ?? '')) . ', ' . $address;
        do {
            $url = 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode(trim($query, ', '));
            $query = mb_substr($query, 0, max(1, mb_strlen($query) - 50));
        } while (strlen($url) > 2048);
        return $url;
    }

    public static function parsePrice(string $value): ?int
    {
        $value = str_replace([' ', "\u{00A0}", "\u{202F}", '€'], '', trim($value));
        if (preg_match('/^(\d{1,6})(?:[.,](\d{1,2}))?$/D', $value, $m) !== 1) {
            return null;
        }
        return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '', 2, '0');
    }

    public function money(?int $cents): string
    {
        $cents = (int) $cents;
        $decimals = $cents % 100 === 0 ? 0 : 2;
        return $this->language === 'fr'
            ? number_format($cents / 100, $decimals, ',', "\u{202F}") . "\u{00A0}€"
            : '€' . number_format($cents / 100, $decimals, '.', ',');
    }

    public static function priceInput(?int $cents): string
    {
        return $cents === null ? '' : ($cents % 100 === 0 ? (string) intdiv($cents, 100) : number_format($cents / 100, 2, ',', ''));
    }

    public function price(array $event): string
    {
        $cents = $event['price_cents'] === null ? null : (int) $event['price_cents'];
        $door = $event['price_door_cents'] === null ? null : (int) $event['price_door_cents'];
        return match ((string) $event['price_kind']) {
            'open' => $this->t->text('agenda_price_open'),
            'single' => $this->money($cents),
            'presale' => sprintf($this->t->text('agenda_price_presale'), $this->money($cents), $this->money($door)),
            default => $this->t->text('agenda_price_free'),
        };
    }

    private function name(string $key, int $index): string
    {
        return explode(',', $this->t->text($key))[$index] ?? '';
    }

    private static function date(string $day): DateTimeImmutable
    {
        return new DateTimeImmutable($day . ' 12:00:00');
    }

    public function monthName(string $month): string
    {
        return $this->name('agenda_months', (int) substr($month, 5, 2) - 1) . ' ' . substr($month, 0, 4);
    }

    /** « samedi 9 janvier » ; l'année n'est ajoutée que si ce n'est pas l'année en cours. */
    public function day(string $day, bool $weekday = true, ?bool $year = null): string
    {
        $date = self::date($day);
        $year ??= $date->format('Y') !== substr(self::today(), 0, 4);
        $number = (int) $date->format('j');
        $text = ($number === 1 && $this->language === 'fr' ? '1er' : (string) $number) . "\u{00A0}"
            . $this->name('agenda_months', (int) $date->format('n') - 1) . ($year ? "\u{00A0}" . $date->format('Y') : '');
        return $weekday ? $this->name('agenda_weekdays', (int) $date->format('N') - 1) . ' ' . $text : $text;
    }

    public function time(?string $time): string
    {
        if ($time === null || !self::isTime($time)) {
            return '';
        }
        if ($this->language !== 'fr') {
            return $time;
        }
        $minutes = substr($time, 3, 2);
        return (int) substr($time, 0, 2) . "\u{00A0}h" . ($minutes === '00' ? '' : "\u{00A0}" . $minutes);
    }

    public function dayTime(string $day, ?string $time): string
    {
        $hour = $this->time($time);
        return $this->day($day) . ($hour === '' ? '' : ' ' . $this->t->text('agenda_at') . ' ' . $hour);
    }

    public function range(string $start, string $end): string
    {
        if ($start === $end) {
            return $this->day($start);
        }
        $from = substr($start, 0, 7) === substr($end, 0, 7)
            ? ((int) substr($start, 8) === 1 && $this->language === 'fr' ? '1er' : (string) (int) substr($start, 8))
            : $this->day($start, false, substr($start, 0, 4) !== substr($end, 0, 4) ? true : false);
        return sprintf($this->t->text('agenda_range'), $from, $this->day($end, false));
    }

    /** Résumé des dates d'un événement (liste d'administration, accueil, fiche). */
    public function span(array $event): string
    {
        if ($event['mode'] === 'period') {
            return $event['period_start'] && $event['period_end'] ? $this->range($event['period_start'], $event['period_end']) : '';
        }
        $dates = $event['dates'] ?? [];
        if ($dates === []) {
            return '';
        }
        if (count($dates) === 1) {
            return $this->dayTime($dates[0]['day'], $dates[0]['time']);
        }
        return sprintf($this->t->text('agenda_span_many'), count($dates), $this->range($dates[0]['day'], $dates[count($dates) - 1]['day']));
    }

    /**
     * Regroupe les séances à venir : par mois, et par semaine dès 8 dates dans le mois.
     *
     * @param list<array<string, mixed>> $rows lignes avec « day », déjà triées
     * @return list<array{title:string,rows:list<array<string,mixed>>}>
     */
    public function group(array $rows): array
    {
        $months = [];
        foreach ($rows as $row) {
            $months[substr((string) $row['day'], 0, 7)][] = $row;
        }
        $groups = [];
        foreach ($months as $month => $items) {
            if (count($items) < 8) {
                $groups[] = ['title' => ucfirst($this->monthName((string) $month)), 'rows' => $items];
                continue;
            }
            $weeks = [];
            foreach ($items as $item) {
                $weeks[self::date($item['day'])->modify('monday this week')->format('Y-m-d')][] = $item;
            }
            foreach ($weeks as $monday => $weekRows) {
                $start = max((string) $monday, $month . '-01');
                $end = min(self::date((string) $monday)->modify('+6 days')->format('Y-m-d'), self::date($month . '-01')->format('Y-m-t'));
                $groups[] = ['title' => sprintf($this->t->text('agenda_week'), $this->range($start, $end)), 'rows' => $weekRows];
            }
        }
        return $groups;
    }
}
