<?php
declare(strict_types=1);

namespace PortixModule\Share;

use PDO;
use Portix\Seo\PageMetadata;
use Portix\Support\Translator;
use Portix\View\Template;

/**
 * Prépare les boutons de partage d'une page publique.
 *
 * Appelé par le noyau (PublicPageHook) une fois les métadonnées de la page définitives.
 * Le module ne s'affiche que sur la page d'un contenu publié, indexable et doté d'une URL
 * canonique : ni brouillon, ni aperçu, ni page d'erreur, ni liste.
 */
final class SharePage
{
    /** @param list<string> $argument */
    public static function contentType(string $route, array $argument): ?string
    {
        if ($route === 'articles' && ($argument[1] ?? '') === 'page') {
            return 'articles';
        }
        if ($route === 'news' && ($argument[1] ?? '') === 'slug') {
            return 'news';
        }
        return null;
    }

    /** @param list<string> $argument */
    public static function prepare(
        Template $template,
        PageMetadata $metadata,
        Translator $translator,
        PDO $pdo,
        string $route,
        array $argument,
        string $moduleDirectory,
        int $httpStatus
    ): void {
        // Contrôles sans accès à la base : la plupart des pages s'arrêtent ici.
        $type = self::contentType($route, $argument);
        if ($type === null || $httpStatus >= 400) {
            return;
        }
        if ((string) $template->get('content_preview', '0') === '1'
            || str_contains(strtolower($metadata->robots()), 'noindex')) {
            return;
        }
        $canonical = $metadata->canonicalUrl();
        if (!ShareLinks::isShareableUrl($canonical)) {
            return;
        }

        $settings = (new ShareSettings($pdo))->all();
        if (!in_array($type, $settings['types'], true)
            || (!$settings['place_title'] && !$settings['place_before'] && !$settings['place_after'])) {
            return;
        }

        $item = $metadata->breadcrumbItem();
        $title = $item !== null ? $item['name'] : $metadata->documentTitle();

        $labels = [];
        foreach (ShareSettings::NETWORKS as $network) {
            $labels[$network] = $translator->text('share_network_' . $network, $network);
        }

        $count = 0;
        foreach ($settings['networks'] as $network) {
            $isLink = in_array($network, ShareLinks::LINK_NETWORKS, true);
            $href = $isLink ? ShareLinks::href($network, $canonical, $title) : null;
            if ($isLink && $href === null) {
                continue;
            }
            $template->addRow('share_buttons', [
                'key' => $network,
                'label' => $labels[$network],
                'kind' => $isLink ? 'link' : $network,
                'href' => (string) $href,
                'external' => $network === 'email' ? '0' : '1',
                'icon' => ShareIcons::html($network),
            ]);
            $count++;
        }
        if ($count === 0) {
            return;
        }

        $template->set('share_style', $settings['style']);
        $template->set('share_colors', $settings['colors']);
        $template->set('share_size', $settings['size']);
        $template->set('share_menu', $settings['style'] === 'menu' ? '1' : '0');
        $template->set('share_url', $canonical);
        // Moyens qui passent par JavaScript : chacun reçoit son adresse marquée.
        foreach (ShareLinks::SCRIPT_NETWORKS as $network) {
            $template->set('share_url_' . $network, ShareLinks::taggedUrl($network, $canonical));
        }
        $template->set('share_title', $title);
        $template->set('share_menu_icon', ShareIcons::html('menu'));
        // La feuille de style et le script ne sont chargés qu'une fois, par le premier bloc affiché.
        $template->set('share_assets_in_before', $settings['place_title'] ? '0' : '1');
        $template->set('share_assets_in_after', $settings['place_title'] || $settings['place_before'] ? '0' : '1');
        $template->set('share_asset_version', trim((string) @file_get_contents($moduleDirectory . '/MODULE-VERSION')));

        foreach ([
            'share_menu_label', 'share_group_label', 'share_new_window', 'share_copy_ok', 'share_copy_fail',
            'share_copy_manual', 'share_share_fail', 'share_mastodon_label', 'share_mastodon_help',
            'share_mastodon_submit', 'share_mastodon_cancel', 'share_mastodon_invalid',
        ] as $key) {
            $template->set($key, $translator->text($key, $key));
        }

        if ($settings['place_title']) {
            $template->addSlot('heading_actions', $moduleDirectory . '/templates/title.tpl');
        }
        if ($settings['place_before']) {
            $template->addSlot('content_before', $moduleDirectory . '/templates/before.tpl');
        }
        if ($settings['place_after']) {
            $template->addSlot('content_after', $moduleDirectory . '/templates/after.tpl');
        }
    }
}
