<?php
declare(strict_types=1);

require_once __DIR__ . '/src/GithubNews.php';
require_once __DIR__ . '/src/NewsText.php';

$githubNews = new \PortixModule\Nouveautes\GithubNews($moduleDirectory);
$template->set('p3_latest_version', $githubNews->latestVersion());
if (($route ?? '') !== 'nouveautes') {
    foreach ($githubNews->highlights() as $item) {
        $template->addRow('p3news', \PortixModule\Nouveautes\NewsText::row($item, $translator, basename((string) ($CONFIG['lang'] ?? 'fr'))));
    }
}
$githubNews->refreshLater();
