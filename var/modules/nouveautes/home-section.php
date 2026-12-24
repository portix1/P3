<?php
declare(strict_types=1);

require_once __DIR__ . '/src/GithubNews.php';
require_once __DIR__ . '/src/NewsText.php';

return new class(new \PortixModule\Nouveautes\GithubNews(__DIR__), $translator, basename((string) ($__language ?? 'fr'))) implements \Portix\Module\HomeSection {
    public function __construct(
        private readonly \PortixModule\Nouveautes\GithubNews $news,
        private readonly \Portix\Support\Translator $translator,
        private readonly string $language
    ) {
    }

    public function label(): string
    {
        return $this->translator->text('nouveautes_title');
    }

    public function help(): string
    {
        return $this->translator->text('nouveautes_intro');
    }

    public function items(int $limit): array
    {
        return array_map(function (array $item): array {
            $row = \PortixModule\Nouveautes\NewsText::row($item, $this->translator, $this->language);
            return ['title' => $row['title'], 'url' => 'nouveautes.html', 'summary' => $row['text'], 'image' => '', 'meta' => $row['date'], 'badge' => $row['label']];
        }, $this->news->items($limit));
    }

    public function more(): ?array
    {
        return ['label' => $this->translator->text('nouveautes_all'), 'url' => 'nouveautes.html'];
    }
};
