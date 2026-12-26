<?php
declare(strict_types=1);

namespace PortixModule\Galerie;

use Portix\Domain\UserAccount;
use Portix\Support\Translator;

/** Écrans d'administration de la galerie. Tout texte est échappé ici. */
final class GalerieAdminView
{
    public function __construct(private readonly Translator $translator, private readonly string $csrf)
    {
    }

    private static function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function t(string $key): string
    {
        return self::e($this->translator->text($key));
    }

    private function hidden(array $fields): string
    {
        $html = '<input type="hidden" name="csrf_token" value="' . self::e($this->csrf) . '">';
        foreach ($fields as $name => $value) {
            $html .= '<input type="hidden" name="' . self::e($name) . '" value="' . self::e($value) . '">';
        }
        return $html;
    }

    private function button(string $url, array $fields, string $label, string $class = 'button button-quiet', string $confirm = ''): string
    {
        return '<form method="post" action="' . self::e($url) . '"' . ($confirm === '' ? '' : ' data-galerie-confirm="' . self::e($confirm) . '"') . '>'
            . $this->hidden($fields) . '<button type="submit" class="' . $class . '">' . $this->t($label) . '</button></form>';
    }

    private function message(string $message, bool $error): string
    {
        return $message === '' ? '' : '<p class="status-message' . ($error ? ' is-error" role="alert' : '" role="status') . '">' . self::e($message) . '</p>';
    }

    private function header(string $title, string $intro, string $actions = ''): string
    {
        return '<header class="galerie-head"><div><h1>' . $this->t($title) . '</h1><p>' . $this->t($intro) . '</p></div>' . $actions . '</header>';
    }

    public function listing(array $albums, array $covers, array $deleted, UserAccount $user, string $message, bool $error): string
    {
        $html = $this->header('galerie_albums', 'galerie_albums_intro',
            '<a class="button button-primary" href="Admin-galerie-new.html">' . $this->t('galerie_new') . '</a>') . $this->message($message, $error);
        if ($albums === []) {
            $html .= '<p class="galerie-empty">' . $this->t('galerie_empty') . '</p>';
        }
        $html .= '<ul class="galerie-albums">';
        foreach ($albums as $position => $album) {
            $id = (int) $album['id'];
            $can = GaleriePermissions::canEdit($user, $album);
            $html .= '<li class="galerie-card">'
                . (isset($covers[$id]) ? '<img src="' . self::e($covers[$id]) . '" alt="" loading="lazy">' : '<span class="galerie-nocover" aria-hidden="true"></span>')
                . '<div class="galerie-card-body"><h2>' . self::e($album['title']) . '</h2><p><span class="galerie-status is-' . self::e($album['status']) . '">'
                . $this->t('galerie_status_' . $album['status']) . '</span> · ' . self::e(sprintf($this->translator->text((int) $album['count'] === 1 ? 'galerie_count_one' : 'galerie_count_many'), (int) $album['count'])) . '</p>'
                . '<div class="galerie-actions">';
            if ($can) {
                $html .= '<a class="button button-quiet" href="Admin-galerie-edit-' . $id . '.html">' . $this->t('galerie_edit') . '</a>';
            }
            if ($album['status'] === 'published') {
                $html .= '<a class="button button-quiet" href="galerie-' . self::e($album['slug']) . '.html" target="_blank" rel="noopener">' . $this->t('galerie_view') . '</a>';
            }
            if ($user->isAdmin() && count($albums) > 1) {
                if ($position > 0) {
                    $html .= $this->button('Admin-galerie.html', ['galerie_action' => 'up', 'id' => $id], 'galerie_up');
                }
                if ($position < count($albums) - 1) {
                    $html .= $this->button('Admin-galerie.html', ['galerie_action' => 'down', 'id' => $id], 'galerie_down');
                }
            }
            if ($can) {
                $html .= $this->button('Admin-galerie.html', ['galerie_action' => 'delete', 'id' => $id], 'galerie_delete', 'button button-quiet button-danger');
            }
            $html .= '</div></div></li>';
        }
        $html .= '</ul>';
        if ($deleted !== []) {
            $html .= '<details class="galerie-deleted"><summary>' . $this->t('galerie_deleted_albums') . ' (' . count($deleted) . ')</summary><p>'
                . $this->t('galerie_deleted_help') . '</p><ul>';
            foreach ($deleted as $album) {
                $html .= '<li><span>' . self::e($album['title']) . '</span>'
                    . (GaleriePermissions::canEdit($user, $album) ? $this->button('Admin-galerie.html', ['galerie_action' => 'restore', 'id' => (int) $album['id']], 'galerie_restore') : '')
                    . '</li>';
            }
            $html .= '</ul></details>';
        }
        return $html;
    }

    /** @param array<string,mixed> $payload valeurs de l'éditeur (album, images et contexte) */
    public function editor(?array $album, array $payload, array $usedOn, string $message, bool $error, bool $admin, bool $contact): string
    {
        $values = $payload['album'];
        $radios = function (string $name) use ($values): string {
            $html = '<fieldset class="galerie-choice"><legend>' . $this->t('galerie_' . $name) . '</legend>';
            foreach (GalerieRepository::CHOICES[$name] as $choice) {
                $html .= '<label><input type="radio" name="' . $name . '" value="' . $choice . '"' . ($values[$name] === $choice ? ' checked' : '') . '> '
                    . $this->t('galerie_' . $name . '_' . $choice) . '</label>';
            }
            return $html . '</fieldset>';
        };
        $check = fn (string $name): string => '<label class="galerie-check"><input type="checkbox" name="' . $name . '" value="1"' . (empty($values[$name]) ? '' : ' checked') . '> '
            . $this->t('galerie_' . $name) . '</label><small>' . $this->t('galerie_' . $name . '_help') . '</small>';
        $published = $album !== null && $album['status'] === 'published';
        $html = '<p><a href="Admin-galerie.html">← ' . $this->t('galerie_back') . '</a></p>'
            . '<h1>' . ($album === null ? $this->t('galerie_new') : self::e($album['title'])) . '</h1>' . $this->message($message, $error);
        if ($published && $admin) {
            $html .= '<p><a class="button button-quiet" href="Admin-menu.html?add=galerie-' . self::e($album['slug']) . '.html&amp;label=' . rawurlencode((string) $album['title']) . '">'
                . $this->t('galerie_add_menu') . '</a> <a href="galerie-' . self::e($album['slug']) . '.html" target="_blank" rel="noopener">' . $this->t('galerie_view') . '</a></p>';
        }
        $url = $album === null ? 'Admin-galerie-new.html' : 'Admin-galerie-edit-' . (int) $album['id'] . '.html';
        $html .= '<form method="post" action="' . $url . '" class="galerie-editor" data-galerie-editor>' . $this->hidden(['updated_at' => (string) ($album['updated_at'] ?? '')])
            . '<textarea name="album_json" hidden data-galerie-json>' . self::e(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . '</textarea>'
            . '<label for="galerie-title">' . $this->t('galerie_title_field') . '</label><input id="galerie-title" name="title" type="text" maxlength="150" value="' . self::e($values['title']) . '">'
            . '<label for="galerie-intro">' . $this->t('galerie_intro_field') . '</label><textarea id="galerie-intro" name="intro" rows="3" maxlength="2000">' . self::e($values['intro']) . '</textarea>'
            . '<label for="galerie-day">' . $this->t('galerie_day') . '</label><input id="galerie-day" name="day" type="date" value="' . self::e($values['day']) . '">'
            . '<h2>' . $this->t('galerie_images_section') . '</h2>'
            . '<div class="galerie-drop" data-galerie-drop><p>' . $this->t('galerie_drop') . '</p>'
            . '<label class="button button-quiet">' . $this->t('galerie_add_files') . '<input type="file" accept="image/jpeg,image/png,image/webp" multiple data-galerie-files hidden></label> '
            . '<button type="button" class="button button-quiet" data-galerie-pick>' . $this->t('galerie_add_library') . '</button></div>'
            . '<p class="galerie-progress" data-galerie-progress role="status"></p><ul class="galerie-failures" data-galerie-failures></ul>'
            . '<ol class="galerie-items" data-galerie-items></ol>'
            . '<noscript><p class="status-message is-error">' . $this->t('galerie_need_script') . '</p></noscript>'
            . '<h2>' . $this->t('galerie_display') . '</h2><p class="galerie-presets">' . $this->t('galerie_presets') . ' '
            . '<button type="button" class="button button-quiet" data-galerie-preset="square,medium,zoom">' . $this->t('galerie_preset_mosaic') . '</button> '
            . '<button type="button" class="button button-quiet" data-galerie-preset="whole,large,below">' . $this->t('galerie_preset_whole') . '</button> '
            . '<button type="button" class="button button-quiet" data-galerie-preset="portrait,medium,below">' . $this->t('galerie_preset_cards') . '</button></p>'
            . '<div class="galerie-choices">' . $radios('crop') . $radios('size') . $radios('captions') . $radios('sort') . '</div>'
            . '<div class="galerie-preview"><p>' . $this->t('galerie_preview') . ' '
            . '<button type="button" class="button button-quiet" data-galerie-device="desktop" aria-pressed="true">' . $this->t('galerie_desktop') . '</button> '
            . '<button type="button" class="button button-quiet" data-galerie-device="phone" aria-pressed="false">' . $this->t('galerie_phone') . '</button></p>'
            . '<div class="galerie-preview-frame" data-galerie-preview></div></div>'
            . '<h2>' . $this->t('galerie_where') . '</h2>' . $check('in_gallery') . '<p>' . $this->t('galerie_where_pages') . '</p>';
        if ($usedOn !== []) {
            $html .= '<p>' . self::e(sprintf($this->translator->text('galerie_used_on'), implode(', ', $usedOn))) . '</p>';
        }
        $html .= '<h2>' . $this->t('galerie_privacy') . '</h2>' . $check('people') . ($contact ? '' : '<p class="status-message">' . $this->t('galerie_no_contact') . '</p>')
            . $check('hidden') . '<p class="galerie-rights" data-galerie-rights' . (empty($values['people']) ? ' hidden' : '') . '>' . $this->t('galerie_rights_reminder') . '</p>'
            . '<div class="galerie-actions">'
            . ($published
                ? '<button type="submit" class="button button-primary" name="galerie_action" value="save">' . $this->t('galerie_save') . '</button>'
                    . '<button type="submit" class="button button-quiet" name="galerie_action" value="unpublish">' . $this->t('galerie_unpublish') . '</button>'
                : '<button type="submit" class="button button-primary" name="galerie_action" value="publish">' . $this->t('galerie_publish') . '</button>'
                    . '<button type="submit" class="button button-quiet" name="galerie_action" value="draft">' . $this->t('galerie_save_draft') . '</button>')
            . '</div></form>'
            . '<dialog class="galerie-picker" data-galerie-picker aria-labelledby="galerie-picker-title"><h2 id="galerie-picker-title">' . $this->t('galerie_add_library') . '</h2>'
            . '<input type="search" data-galerie-picker-search aria-label="' . $this->t('galerie_search') . '" placeholder="' . $this->t('galerie_search') . '">'
            . '<ul class="galerie-picker-list" data-galerie-picker-list></ul><p><button type="button" class="button button-quiet" data-galerie-picker-more hidden>' . $this->t('galerie_more') . '</button></p>'
            . '<div class="galerie-actions"><button type="button" class="button button-primary" data-galerie-picker-add>' . $this->t('galerie_picker_add') . '</button>'
            . '<button type="button" class="button button-quiet" data-galerie-picker-close>' . $this->t('galerie_close') . '</button></div></dialog>';
        return $html;
    }

    public function library(array $result, array $uses, array $albums, array $deleted, int $orphans, array $missing, string $search, string $filter, UserAccount $user, string $message, bool $error): string
    {
        $html = $this->header('galerie_library', 'galerie_library_intro') . $this->message($message, $error);
        $html .= '<div class="galerie-drop" data-galerie-drop data-galerie-library><p>' . $this->t('galerie_drop') . '</p><label class="button button-primary">'
            . $this->t('galerie_add_files') . '<input type="file" accept="image/jpeg,image/png,image/webp" multiple data-galerie-files hidden></label></div>'
            . '<p class="galerie-progress" data-galerie-progress role="status"></p><ul class="galerie-failures" data-galerie-failures></ul>';
        if ($orphans > 0 && $user->isAdmin()) {
            $html .= '<div class="status-message">' . self::e(sprintf($this->translator->text('galerie_orphans'), $orphans))
                . $this->button('Admin-galerie-phototheque.html', ['galerie_action' => 'recover'], 'galerie_orphans_recover') . '</div>';
        }
        $html .= '<form method="get" action="Admin-galerie-phototheque.html" class="galerie-filters"><input type="search" name="q" value="' . self::e($search) . '" aria-label="'
            . $this->t('galerie_search') . '" placeholder="' . $this->t('galerie_search') . '"><select name="album" aria-label="' . $this->t('galerie_filter_album') . '">'
            . '<option value="">' . $this->t('galerie_all_images') . '</option><option value="none"' . ($filter === 'none' ? ' selected' : '') . '>' . $this->t('galerie_no_album') . '</option>';
        foreach ($albums as $album) {
            $html .= '<option value="' . (int) $album['id'] . '"' . ($filter === (string) $album['id'] ? ' selected' : '') . '>' . self::e($album['title']) . '</option>';
        }
        $html .= '</select><button type="submit" class="button button-quiet">' . $this->t('galerie_filter') . '</button></form><ul class="galerie-library">';
        foreach ($result['images'] as $image) {
            $id = (int) $image['id'];
            $used = $uses[$id] ?? [];
            $edit = GaleriePermissions::canEdit($user, $image);
            $html .= '<li class="galerie-card">' . (isset($missing[$id]) ? '<p class="status-message is-error">' . $this->t('galerie_error_missing_file') . '</p>'
                : '<img src="' . self::e(GalerieFiles::url((string) $image['file'], 480)) . '" alt="" loading="lazy">')
                . '<div class="galerie-card-body"><p class="galerie-meta">' . self::e($image['original_name']) . '<br>'
                . ($used === [] ? $this->t('galerie_no_album') : self::e(implode(', ', array_column($used, 'title')))) . '</p>';
            if ($edit) {
                $html .= '<details><summary>' . $this->t('galerie_caption') . '</summary><form method="post" action="Admin-galerie-phototheque.html">'
                    . $this->hidden(['galerie_action' => 'caption', 'id' => $id])
                    . '<label>' . $this->t('galerie_caption_title') . '<input type="text" name="title" maxlength="150" value="' . self::e($image['title']) . '"></label>'
                    . '<label>' . $this->t('galerie_caption_text') . '<textarea name="text" rows="3" maxlength="2000">' . self::e($image['text']) . '</textarea></label>'
                    . '<label>' . $this->t('galerie_alt') . '<input type="text" name="alt" maxlength="150" value="' . self::e($image['alt']) . '"></label>'
                    . '<small>' . $this->t('galerie_alt_help') . '</small><button type="submit" class="button button-quiet">' . $this->t('galerie_save') . '</button></form></details>';
            }
            if (GaleriePermissions::canDeleteImage($user, $image, count($used))) {
                $confirm = $used === [] ? '' : sprintf($this->translator->text('galerie_confirm_image'), implode(', ', array_column($used, 'title')));
                $html .= $this->button('Admin-galerie-phototheque.html', ['galerie_action' => 'delete', 'id' => $id], 'galerie_delete', 'button button-quiet button-danger', $confirm);
            }
            $html .= '</div></li>';
        }
        $html .= '</ul>';
        if ($result['total'] === 0) {
            $html .= '<p class="galerie-empty">' . $this->t('galerie_library_empty') . '</p>';
        }
        if ($result['pages'] > 1) {
            $html .= '<nav class="galerie-pagination">';
            for ($page = 1; $page <= $result['pages']; $page++) {
                $html .= '<a href="Admin-galerie-phototheque.html?' . self::e(http_build_query(['q' => $search, 'album' => $filter, 'p' => $page])) . '"'
                    . ($page === $result['page'] ? ' aria-current="page"' : '') . '>' . $page . '</a>';
            }
            $html .= '</nav>';
        }
        if ($deleted !== []) {
            $html .= '<details class="galerie-deleted"><summary>' . $this->t('galerie_deleted_images') . ' (' . count($deleted) . ')</summary><p>'
                . $this->t('galerie_deleted_help') . '</p><ul>';
            foreach ($deleted as $image) {
                $html .= '<li><span>' . self::e($image['title'] !== '' ? $image['title'] : $image['original_name']) . '</span>'
                    . (GaleriePermissions::canEdit($user, $image) ? $this->button('Admin-galerie-phototheque.html', ['galerie_action' => 'restore', 'id' => (int) $image['id']], 'galerie_restore') : '')
                    . '</li>';
            }
            $html .= '</ul></details>';
        }
        return $html;
    }

    public function settings(array $values, string $message, bool $error): string
    {
        return '<h1>' . $this->t('galerie_settings') . '</h1>' . $this->message($message, $error)
            . '<form method="post" action="Admin-galerie-settings.html">' . $this->hidden(['galerie_action' => 'settings'])
            . '<label for="galerie-name">' . $this->t('setting_galerie_name_label') . '</label><input id="galerie-name" name="name" type="text" maxlength="60" value="'
            . self::e($values['name']) . '"><small>' . $this->t('setting_galerie_name_help') . '</small>'
            . '<div class="galerie-actions"><button type="submit" class="button button-primary">' . $this->t('galerie_save') . '</button></div></form>';
    }
}
