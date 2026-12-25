<?php
declare(strict_types=1);

namespace PortixModule\Agenda;

use Portix\Support\Translator;

/** Fabrique le HTML des pages publiques. Toute valeur est échappée ici. */
final class AgendaPublic
{
    public function __construct(
        private readonly Agenda $agenda,
        private readonly Translator $t,
        private readonly bool $contactEnabled,
        private readonly string $bookingEmail,
    ) {
    }

    public static function e(?string $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function x(string $key): string
    {
        return self::e($this->t->text($key));
    }

    private function image(array $event, string $class, string $alt, bool $lazy = true): string
    {
        if (trim((string) $event['image']) === '') {
            return '';
        }
        return '<img class="' . $class . '" src="' . self::e($event['image']) . '" alt="' . self::e($alt) . '"'
            . ($lazy ? ' loading="lazy"' : '') . ' decoding="async">';
    }

    private function flags(array $date): string
    {
        $html = '';
        if (!empty($date['cancelled'])) {
            $html .= '<span class="agenda-tag agenda-tag-cancelled">' . $this->x('agenda_cancelled') . '</span>';
        } elseif (!empty($date['sold_out'])) {
            $html .= '<span class="agenda-tag agenda-tag-full">' . $this->x('agenda_sold_out') . '</span>';
        }
        if (!empty($date['postponed_from'])) {
            $html .= '<span class="agenda-tag agenda-tag-postponed">' . $this->x('agenda_postponed') . '</span>';
        }
        return $html;
    }

    private function row(array $event, string $when, string $flags = ''): string
    {
        $meta = array_filter([(string) $event['category_name'], (string) $event['place_name'], $this->agenda->price($event)]);
        return '<li class="agenda-row"><a href="agenda-' . self::e($event['slug']) . '.html">'
            . $this->image($event, 'agenda-thumb', '')
            . '<span class="agenda-row-copy"><span class="agenda-when">' . self::e($when) . '</span>'
            . '<strong>' . self::e($event['title']) . '</strong>'
            . '<span class="agenda-meta">' . self::e(implode(' · ', $meta)) . '</span>' . $flags . '</span></a></li>';
    }

    private function categoryNav(array $categories, string $page, string $current, string $extra = ''): string
    {
        if ($categories === []) {
            return '';
        }
        $html = '<nav class="agenda-filters" aria-label="' . $this->x('agenda_categories') . '">';
        foreach (array_merge([['slug' => '', 'name' => $this->t->text('agenda_all_categories')]], $categories) as $category) {
            $query = http_build_query(array_filter(['categorie' => $category['slug'], 'q' => $extra], static fn ($v) => $v !== ''));
            $html .= '<a href="' . self::e($page . ($query === '' ? '' : '?' . $query)) . '"'
                . ($category['slug'] === $current ? ' aria-current="true"' : '') . '>' . self::e($category['name']) . '</a>';
        }
        return $html . '</nav>';
    }

    /** @param array{dates:list<array>,periods:list<array>} $upcoming */
    public function listing(array $upcoming, array $categories, string $current, string $today): string
    {
        $html = '<div class="agenda"><header class="content-heading"><h1>' . $this->x('agenda_title') . '</h1><p>' . $this->x('agenda_intro')
            . '</p><p><a href="agenda-archives.html">' . $this->x('agenda_archives') . '</a></p></header>'
            . $this->categoryNav($categories, 'agenda.html', $current);
        $rows = [];
        $now = [];
        foreach ($upcoming['periods'] as $event) {
            if ($event['period_start'] <= $today) {
                $now[] = $event;
            } else {
                $rows[] = $event + ['day' => $event['period_start'], 'time' => null, 'period_row' => true];
            }
        }
        $rows = array_merge($upcoming['dates'], $rows);
        usort($rows, static fn (array $a, array $b): int => [$a['day'], (string) $a['time'], $a['title']] <=> [$b['day'], (string) $b['time'], $b['title']]);
        if ($now !== []) {
            $html .= '<section><h2>' . $this->x('agenda_now') . '</h2><ul class="agenda-list">';
            foreach ($now as $event) {
                $html .= $this->row($event, $this->agenda->range($event['period_start'], $event['period_end']));
            }
            $html .= '</ul></section>';
        }
        foreach ($this->agenda->group($this->collapse($rows)) as $group) {
            $html .= '<section><h2>' . self::e($group['title']) . '</h2><ul class="agenda-list">';
            foreach ($group['rows'] as $row) {
                $when = !empty($row['period_row'])
                    ? $this->agenda->range($row['period_start'], $row['period_end'])
                    : $this->agenda->dayTime($row['day'], $row['time']);
                $more = (int) ($row['more'] ?? 0);
                if ($more > 0) {
                    $when .= ' ' . ($more === 1 ? $this->t->text('agenda_and_more_one') : sprintf($this->t->text('agenda_and_more'), $more));
                }
                $html .= $this->row($row, $when, empty($row['period_row']) ? $this->flags($row) : '');
            }
            $html .= '</ul></section>';
        }
        if ($rows === [] && $now === []) {
            $html .= '<p role="status">' . $this->x('agenda_none') . '</p>';
        }
        return $html . '</div>';
    }

    /**
     * 1.1.0 : un rendez-vous qui a quatre séances à venir ou plus n'occupe qu'une ligne par mois.
     * Une séance annulée, reportée ou complète garde la sienne.
     *
     * @param list<array> $rows triées par date
     * @return list<array>
     */
    private function collapse(array $rows): array
    {
        $plain = static fn (array $row): bool => empty($row['period_row']) && empty($row['cancelled']) && empty($row['sold_out']) && empty($row['postponed_from']);
        $key = static fn (array $row): string => $row['id'] . '|' . substr((string) $row['day'], 0, 7);
        $counts = [];
        $totals = [];
        foreach (array_filter($rows, $plain) as $row) {
            $counts[$key($row)] = ($counts[$key($row)] ?? 0) + 1;
            $totals[$row['id']] = ($totals[$row['id']] ?? 0) + 1;
        }
        $shown = [];
        $kept = [];
        foreach ($rows as $row) {
            if ($plain($row) && $totals[$row['id']] >= 4 && $counts[$key($row)] > 1) {
                if (isset($shown[$key($row)])) {
                    continue;
                }
                $shown[$key($row)] = true;
                $row['more'] = $counts[$key($row)] - 1;
            }
            $kept[] = $row;
        }
        return $kept;
    }

    /** @param array<string,int> $months */
    public function archives(array $months, string $month, array $events, array $categories, string $current, string $search): string
    {
        $page = $month === '' ? 'agenda-archives.html' : 'agenda-archives-' . $month . '.html';
        $html = '<div class="agenda"><header class="content-heading"><h1>' . $this->x('agenda_archives')
            . ($month === '' ? '' : ' : ' . self::e($this->agenda->monthName($month))) . '</h1><p>' . $this->x('agenda_archives_intro')
            . '</p><p><a href="agenda.html">' . $this->x('agenda_back') . '</a></p></header>'
            . '<form class="agenda-search" method="get" action="' . $page . '"><label>' . $this->x('agenda_search')
            . ' <input type="search" name="q" value="' . self::e($search) . '" maxlength="80"></label>'
            . ($current === '' ? '' : '<input type="hidden" name="categorie" value="' . self::e($current) . '">')
            . ' <button type="submit">' . $this->x('agenda_search_button') . '</button></form>'
            . $this->categoryNav($categories, $page, $current, $search);
        if ($months !== []) {
            $html .= '<nav class="agenda-months" aria-label="' . $this->x('agenda_months_list') . '">';
            foreach ($months as $key => $count) {
                $html .= '<a href="agenda-archives-' . self::e($key) . '.html"' . ($key === $month ? ' aria-current="page"' : '') . '>'
                    . self::e(ucfirst($this->agenda->monthName($key))) . ' (' . $count . ')</a>';
            }
            $html .= '</nav>';
        }
        if ($events !== []) {
            $html .= '<ul class="agenda-list">';
            foreach ($events as $event) {
                $when = $event['mode'] === 'period'
                    ? $this->agenda->range($event['period_start'], $event['period_end'])
                    : $this->agenda->day($event['last_day']);
                $html .= $this->row($event, $when);
            }
            $html .= '</ul>';
        } else {
            $html .= '<p role="status">' . $this->x('agenda_none_past') . '</p>';
        }
        return $html . '</div>';
    }

    /** Lien et libellé de réservation pour une date, ou null. */
    private function booking(array $event, string $when): ?array
    {
        if ($event['booking'] === 'external' && Agenda::isWebUrl((string) $event['booking_url'])) {
            return [$event['booking_url'], 'agenda_book_ticket', ' rel="noopener noreferrer"'];
        }
        if ($event['booking'] !== 'contact') {
            return null;
        }
        $subject = mb_substr(sprintf($this->t->text('agenda_book_subject'), $event['title'], $when), 0, 200);
        $message = mb_substr(sprintf($this->t->text('agenda_book_message'), $event['title'], $when), 0, 1000);
        if ($this->contactEnabled) {
            return ['contact.html?' . http_build_query(['sujet' => $subject, 'message' => $message], '', '&', PHP_QUERY_RFC3986), 'agenda_book_contact', ''];
        }
        if ($this->bookingEmail !== '' && filter_var($this->bookingEmail, FILTER_VALIDATE_EMAIL)) {
            return ['mailto:' . $this->bookingEmail . '?' . http_build_query(['subject' => $subject, 'body' => $message], '', '&', PHP_QUERY_RFC3986), 'agenda_book_contact', ''];
        }
        return null;
    }

    private function button(?array $booking): string
    {
        return $booking === null ? '' : '<a class="button agenda-book" href="' . self::e($booking[0]) . '"' . $booking[2] . '>' . $this->x($booking[1]) . '</a>';
    }

    /** $bodyHtml est déjà nettoyé. */
    public function sheet(array $event, string $bodyHtml, string $practical, string $today, bool $preview = false): string
    {
        $period = $event['mode'] === 'period';
        $dates = $event['dates'];
        $last = $period ? (string) $event['period_end'] : (string) ($dates === [] ? '' : $dates[count($dates) - 1]['day']);
        $past = $last !== '' && $last < $today;
        $html = '<div class="agenda agenda-sheet">';
        if ($preview) {
            $html .= '<p class="agenda-notice" role="status">' . $this->x('agenda_preview_notice') . '</p>';
        }
        $html .= '<p><a href="agenda.html">' . $this->x('agenda_back') . '</a></p><header class="agenda-hero">'
            . $this->image($event, 'agenda-cover', (string) $event['image_alt'], false) . '<div>';
        if ($event['category_name']) {
            $html .= '<p class="agenda-category">' . self::e($event['category_name']) . '</p>';
        }
        $html .= '<h1>' . self::e($event['title']) . '</h1><p class="agenda-span">' . self::e($this->agenda->span($event)) . '</p>';
        if ($period && $event['hours']) {
            $html .= '<p>' . self::e($event['hours']) . '</p>';
        }
        $html .= '<p>' . self::e($this->agenda->price($event)) . ($event['price_note'] ? '<br>' . self::e($event['price_note']) : '') . '</p></div></header>';
        if ($past) {
            $html .= '<p class="agenda-notice">' . $this->x('agenda_past_notice') . '</p>';
        }
        if ($dates !== []) {
            $html .= '<section><h2>' . $this->x($period ? 'agenda_meetings' : (count($dates) > 1 ? 'agenda_dates_title' : 'agenda_date_title')) . '</h2><ul class="agenda-dates">';
            $done = $past ? 0 : count(array_filter($dates, static fn (array $d): bool => $d['day'] < $today));
            $folded = '';
            foreach ($dates as $date) {
                $when = $this->agenda->dayTime($date['day'], $date['time']);
                $over = $date['day'] < $today;
                $start = strlen($html);
                $html .= '<li' . ($date['cancelled'] ? ' class="is-cancelled"' : '') . '><div><strong>' . self::e($when) . '</strong>';
                if ($date['note']) {
                    $html .= '<span>' . self::e($date['note']) . '</span>';
                }
                if ($date['postponed_from']) {
                    $html .= '<span>' . self::e(sprintf($this->t->text('agenda_postponed_from'), $this->agenda->day($date['postponed_from']))) . '</span>';
                }
                if (!$over && !$date['cancelled'] && !$preview && isset($date['id'])) {
                    $html .= '<a href="agenda-calendrier-' . (int) $date['id'] . '.html" rel="nofollow">' . $this->x('agenda_add_calendar') . '</a>';
                }
                $html .= '</div><div>' . $this->flags($date);
                if (!$period && !$over && !$date['cancelled'] && !$date['sold_out']) {
                    $html .= $this->button($this->booking($event, $when));
                }
                $html .= '</div></li>';
                if ($over && $done > 3) {
                    $folded .= substr($html, $start);
                    $html = substr($html, 0, $start);
                }
            }
            $html .= '</ul>' . ($folded === '' ? '' : '<details class="agenda-done"><summary>' . self::e(sprintf($this->t->text('agenda_done_dates'), $done))
                . '</summary><ul class="agenda-dates">' . $folded . '</ul></details>') . '</section>';
        }
        if ($period && !$past) {
            if (!$preview && !empty($event['id'])) {
                $html .= '<p><a href="agenda-calendrier-periode-' . (int) $event['id'] . '.html" rel="nofollow">' . $this->x('agenda_add_calendar') . '</a></p>';
            }
            $html .= '<p>' . $this->button($this->booking($event, $this->agenda->range($event['period_start'], $event['period_end']))) . '</p>';
        }
        if (!$past && $event['booking'] === 'none') {
            $html .= '<p>' . $this->x('agenda_free_entry') . '</p>';
        }
        if (trim($bodyHtml) !== '') {
            $html .= '<section><h2>' . $this->x('agenda_about') . '</h2><div class="agenda-body">' . $bodyHtml . '</div></section>';
        }
        if ($event['place_name']) {
            $html .= '<section><h2>' . $this->x('agenda_place') . '</h2>';
            if (empty($event['place_is_default'])) {
                $html .= '<span class="agenda-tag">' . $this->x('agenda_away') . '</span>';
            }
            $html .= '<p><strong>' . self::e($event['place_name']) . '</strong>' . ($event['place_address'] ? '<br>' . self::e($event['place_address']) : '') . '</p>';
            $map = Agenda::mapUrl($event);
            if ($map !== '') {
                $html .= '<p><a href="' . self::e($map) . '" target="_blank" rel="noopener noreferrer">' . $this->x('agenda_map') . '</a></p>';
            }
            $html .= '</section>';
        }
        if (trim($practical) !== '') {
            $html .= '<section><h2>' . $this->x('agenda_practical') . '</h2><p>' . nl2br(self::e(trim($practical))) . '</p></section>';
        }
        return $html . '</div>';
    }

    /**
     * Données schema.org « Event », une par séance à venir.
     *
     * @return list<array<string,mixed>>
     */
    public function structuredData(array $event, string $url, string $imageUrl, string $description, string $today): array
    {
        $place = ['@type' => 'Place', 'name' => (string) $event['place_name']];
        if ($event['place_address']) {
            $place['address'] = (string) $event['place_address'];
        }
        $base = ['@type' => 'Event', 'name' => (string) $event['title'], 'url' => $url, 'location' => $place, 'description' => $description,
            'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode'];
        if ($imageUrl !== '') {
            $base['image'] = [$imageUrl];
        }
        $price = match ((string) $event['price_kind']) {
            'free' => 0,
            'single' => (int) $event['price_cents'],
            'presale' => (int) $event['price_cents'],
            default => null,
        };
        $offer = static function (bool $soldOut) use ($event, $price, $url): ?array {
            if ($price === null) {
                return null;
            }
            return ['@type' => 'Offer', 'price' => number_format($price / 100, 2, '.', ''), 'priceCurrency' => 'EUR',
                'url' => $event['booking'] === 'external' && Agenda::isWebUrl((string) $event['booking_url']) ? $event['booking_url'] : $url,
                'availability' => 'https://schema.org/' . ($soldOut ? 'SoldOut' : 'InStock')];
        };
        $nodes = [];
        if ($event['mode'] === 'period') {
            if ($event['period_end'] >= $today) {
                $nodes[] = $base + ['startDate' => $event['period_start'], 'endDate' => $event['period_end'],
                    'eventStatus' => 'https://schema.org/EventScheduled'] + (($o = $offer(false)) ? ['offers' => $o] : []);
            }
            return $nodes;
        }
        foreach ($event['dates'] as $date) {
            if ($date['day'] < $today || count($nodes) >= 30) {
                continue;
            }
            $start = $date['time']
                ? (new \DateTimeImmutable($date['day'] . ' ' . $date['time'], \Portix\Support\SiteTime::zone()))->format('c')
                : $date['day'];
            $node = $base + ['startDate' => $start, 'eventStatus' => 'https://schema.org/' . ($date['cancelled'] ? 'EventCancelled' : ($date['postponed_from'] ? 'EventRescheduled' : 'EventScheduled'))];
            if ($date['postponed_from']) {
                $node['previousStartDate'] = $date['postponed_from'];
            }
            $o = $offer((bool) $date['sold_out']);
            if ($o) {
                $node['offers'] = $o;
            }
            $nodes[] = $node;
        }
        return $nodes;
    }
}
