<?php
declare(strict_types=1);

namespace PortixModule\Agenda;

/** Lit et contrôle le formulaire d'un événement. */
final class AgendaForm
{
    /** @return array<string, mixed> valeurs du formulaire, telles que saisies */
    public static function fromPost(array $post): array
    {
        $text = static fn (string $name, int $max): string => mb_substr(trim(is_string($post[$name] ?? null) ? $post[$name] : ''), 0, $max);
        $dates = [];
        foreach (is_array($post['dates'] ?? null) ? $post['dates'] : [] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $value = static fn (string $name, int $max): string => mb_substr(trim(is_string($row[$name] ?? null) ? $row[$name] : ''), 0, $max);
            $date = ['id' => (int) $value('id', 12), 'day' => $value('day', 10), 'time' => $value('time', 5), 'note' => $value('note', 200),
                'sold_out' => isset($row['sold_out']) ? 1 : 0, 'cancelled' => isset($row['cancelled']) ? 1 : 0, 'postponed_from' => $value('postponed_from', 10)];
            // Une ligne laissée vide est ignorée.
            if ($date['day'] . $date['time'] . $date['note'] . $date['postponed_from'] !== '' && count($dates) < 200) {
                $dates[] = $date;
            }
        }
        return [
            'title' => $text('title', 200),
            'category_id' => (int) $text('category_id', 12),
            'summary' => $text('summary', 300),
            'body' => is_string($post['body'] ?? null) ? $post['body'] : '',
            'image' => $text('image', 500),
            'image_alt' => $text('image_alt', 300),
            'mode' => ($post['mode'] ?? '') === 'period' ? 'period' : 'dates',
            'dates' => $dates,
            'period_start' => $text('period_start', 10),
            'period_end' => $text('period_end', 10),
            'hours' => $text('hours', 200),
            'place_id' => $text('place_id', 12),
            'place_name' => $text('place_name', 160),
            'place_address' => $text('place_address', 300),
            'place_map_url' => $text('place_map_url', 2000),
            'price_kind' => in_array($post['price_kind'] ?? '', ['free', 'open', 'single', 'presale'], true) ? $post['price_kind'] : 'free',
            'price' => $text('price', 20),
            'price_door' => $text('price_door', 20),
            'price_note' => $text('price_note', 200),
            'booking' => in_array($post['booking'] ?? '', ['none', 'contact', 'external'], true) ? $post['booking'] : 'none',
            'booking_url' => $text('booking_url', 2000),
            'practical' => $text('practical', 2000),
        ];
    }

    /** @return array<string, mixed> valeurs d'un événement enregistré, pour le formulaire */
    public static function fromEvent(?array $event): array
    {
        if ($event === null) {
            return self::fromPost([]);
        }
        return [
            'title' => (string) $event['title'], 'category_id' => (int) $event['category_id'], 'summary' => (string) $event['summary'],
            'body' => (string) $event['body'], 'image' => (string) $event['image'], 'image_alt' => (string) $event['image_alt'],
            'mode' => (string) $event['mode'],
            'dates' => array_map(static fn (array $d): array => ['id' => (int) $d['id'], 'day' => (string) $d['day'], 'time' => (string) $d['time'],
                'note' => (string) $d['note'], 'sold_out' => (int) $d['sold_out'], 'cancelled' => (int) $d['cancelled'],
                'postponed_from' => (string) $d['postponed_from']], $event['dates']),
            'period_start' => (string) $event['period_start'], 'period_end' => (string) $event['period_end'], 'hours' => (string) $event['hours'],
            'place_id' => (string) $event['place_id'], 'place_name' => '', 'place_address' => '', 'place_map_url' => '',
            'price_kind' => (string) $event['price_kind'],
            'price' => Agenda::priceInput($event['price_cents'] === null ? null : (int) $event['price_cents']),
            'price_door' => Agenda::priceInput($event['price_door_cents'] === null ? null : (int) $event['price_door_cents']),
            'price_note' => (string) $event['price_note'], 'booking' => (string) $event['booking'], 'booking_url' => (string) $event['booking_url'],
            'practical' => (string) $event['practical'],
        ];
    }

    /**
     * Contrôle la saisie et la traduit en colonnes. Un brouillon n'exige que le titre ;
     * la publication exige des dates, un lieu et une réservation utilisable.
     *
     * @return array{data:array<string,mixed>,dates:list<array<string,mixed>>,place:?array}
     * @throws \RuntimeException clé de traduction de l'erreur
     */
    public static function validate(array $form, bool $publish, bool $contactAvailable): array
    {
        $fail = static fn (string $key) => throw new \RuntimeException($key);
        if ($form['title'] === '') {
            $fail('agenda_error_title');
        }
        $dates = [];
        foreach ($form['dates'] as $date) {
            if (!Agenda::isDay($date['day']) || ($date['postponed_from'] !== '' && !Agenda::isDay($date['postponed_from']))) {
                $fail('agenda_error_day');
            }
            if ($date['time'] !== '' && !Agenda::isTime($date['time'])) {
                $fail('agenda_error_time');
            }
            $dates[] = ['time' => $date['time'] ?: null, 'note' => $date['note'] ?: null, 'postponed_from' => $date['postponed_from'] ?: null] + $date;
        }
        $period = $form['mode'] === 'period';
        foreach (['period_start', 'period_end'] as $bound) {
            if ($form[$bound] !== '' && !Agenda::isDay($form[$bound])) {
                $fail('agenda_error_day');
            }
        }
        if ($period && $form['period_start'] !== '' && $form['period_end'] !== '' && $form['period_end'] < $form['period_start']) {
            $fail('agenda_error_period');
        }
        if ($publish && $period && ($form['period_start'] === '' || $form['period_end'] === '')) {
            $fail('agenda_error_period');
        }
        if ($publish && !$period && $dates === []) {
            $fail('agenda_error_no_date');
        }
        $place = null;
        if ($form['place_id'] === 'new') {
            if ($form['place_name'] === '') {
                $fail('agenda_error_place_name');
            }
            $place = ['name' => $form['place_name'], 'address' => $form['place_address'], 'map_url' => $form['place_map_url']];
        } elseif ($publish && (int) $form['place_id'] === 0) {
            $fail('agenda_error_place');
        }
        $price = $door = null;
        if (in_array($form['price_kind'], ['single', 'presale'], true)) {
            $price = $form['price'] === '' ? null : Agenda::parsePrice($form['price']);
            $door = $form['price_kind'] !== 'presale' || $form['price_door'] === '' ? null : Agenda::parsePrice($form['price_door']);
            $bad = ($form['price'] !== '' && $price === null) || ($form['price_door'] !== '' && $form['price_kind'] === 'presale' && $door === null);
            if ($bad || ($publish && ($price === null || ($form['price_kind'] === 'presale' && $door === null)))) {
                $fail('agenda_error_price');
            }
        }
        if ($form['booking_url'] !== '' && !Agenda::isWebUrl($form['booking_url'])) {
            $fail('agenda_error_booking_url');
        }
        if ($publish && $form['booking'] === 'external' && $form['booking_url'] === '') {
            $fail('agenda_error_booking_url');
        }
        if ($publish && $form['booking'] === 'contact' && !$contactAvailable) {
            $fail('agenda_error_booking_contact');
        }
        return [
            'data' => [
                'title' => $form['title'], 'category_id' => $form['category_id'] ?: null,
                'place_id' => (int) $form['place_id'] ?: null, 'summary' => $form['summary'], 'image_alt' => $form['image_alt'],
                'mode' => $form['mode'], 'period_start' => $period ? ($form['period_start'] ?: null) : null,
                'period_end' => $period ? ($form['period_end'] ?: null) : null, 'hours' => $period ? $form['hours'] : '',
                'price_kind' => $form['price_kind'], 'price_cents' => $price, 'price_door_cents' => $door, 'price_note' => $form['price_note'],
                'booking' => $form['booking'], 'booking_url' => $form['booking_url'], 'practical' => $form['practical'],
            ],
            'dates' => $dates,
            'place' => $place,
        ];
    }
}
