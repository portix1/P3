<?php
declare(strict_types=1);

namespace PortixModule\Agenda;

use Portix\Module\HomeSection;
use Portix\Support\Translator;

/** « Prochains événements » : un événement compte une fois, à sa prochaine date non annulée. */
final class AgendaHomeSection implements HomeSection
{
    public function __construct(
        private readonly AgendaRepository $repository,
        private readonly Agenda $agenda,
        private readonly Translator $t,
        private readonly ?string $today = null,
    ) {
    }

    public function label(): string
    {
        return $this->t->text('agenda_home_label');
    }

    public function help(): string
    {
        return $this->t->text('agenda_home_help');
    }

    public function items(int $limit): array
    {
        $upcoming = $this->repository->upcoming($this->today ?? Agenda::today());
        $events = [];
        foreach ($upcoming['dates'] as $row) {
            if (!empty($row['cancelled'])) {
                continue;
            }
            $events[$row['id']] ??= ['row' => $row, 'count' => 0];
            $events[$row['id']]['count']++;
        }
        $list = array_values($events);
        foreach ($upcoming['periods'] as $row) {
            $list[] = ['row' => $row, 'count' => 1];
        }
        return array_map(function (array $entry): array {
            $row = $entry['row'];
            $when = $row['mode'] === 'period'
                ? $this->agenda->range($row['period_start'], $row['period_end'])
                : $this->agenda->dayTime($row['day'], $row['time']);
            $more = $entry['count'] - 1;
            if ($more > 0) {
                $when .= ' ' . ($more === 1 ? $this->t->text('agenda_and_more_one') : sprintf($this->t->text('agenda_and_more'), $more));
            }
            return [
                'title' => (string) $row['title'],
                'url' => 'agenda-' . $row['slug'] . '.html',
                'summary' => (string) ($row['summary'] ?: trim(html_entity_decode(strip_tags((string) preg_replace('~</(p|h[1-6]|li)>|<br\s*/?>~i', ' ', (string) $row['body'])), ENT_QUOTES | ENT_HTML5, 'UTF-8'))),
                'image' => (string) $row['image'],
                'meta' => implode(' · ', array_filter([$when, (string) $row['place_name']])),
                'badge' => !empty($row['sold_out']) ? $this->t->text('agenda_sold_out')
                    : (!empty($row['postponed_from']) ? $this->t->text('agenda_postponed') : ''),
            ];
        }, array_slice($list, 0, max(0, $limit)));
    }

    public function more(): ?array
    {
        return ['label' => $this->t->text('agenda_home_more'), 'url' => 'agenda.html'];
    }
}
