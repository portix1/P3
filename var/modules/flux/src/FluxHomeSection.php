<?php
declare(strict_types=1);

namespace PortixModule\Flux;

use Portix\Module\HomeSection;
use Portix\Support\HumanDate;
use Portix\Support\Translator;

final class FluxHomeSection implements HomeSection
{
    public function __construct(private readonly FluxRepository $repository, private readonly Flux $flux, private readonly Translator $t)
    {
    }

    public function label(): string
    {
        return Flux::title($this->repository->sources(), $this->t);
    }

    public function help(): string
    {
        return $this->t->text('flux_home_help');
    }

    public function items(int $limit): array
    {
        $this->flux->refreshLater();
        return array_map(fn (array $item): array => [
            'title' => (string) $item['title'], 'url' => (string) $item['url'], 'summary' => (string) $item['summary'], 'image' => '',
            'meta' => implode(' · ', array_filter([(string) $item['source'], HumanDate::format((string) $item['published_at'], $this->t, false)])),
            'badge' => '',
        ], $this->repository->latest($limit));
    }

    public function more(): ?array
    {
        return ['label' => $this->t->text('flux_more'), 'url' => 'flux.html'];
    }
}
