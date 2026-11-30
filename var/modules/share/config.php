<?php
declare(strict_types=1);

require_once __DIR__ . '/src/ShareSettings.php';

use PortixModule\Share\ShareSettings;

PortixSecurity::requireRole($user, 'admin');

$shareSettingsStore = new ShareSettings($database->connection());
$shareMessage = '';
$shareMessageIsError = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string) ($_POST['share_action'] ?? '') === 'save') {
    try {
        PortixSecurity::requirePostWithCsrf();
        $shareSettingsStore->save(ShareSettings::fromForm($_POST));
        $shareMessage = $translator->text('share_saved');
    } catch (Throwable $error) {
        $shareMessage = $translator->exception($error);
        $shareMessageIsError = true;
    }
}

$shareSettings = $shareSettingsStore->all();
$checked = static fn (bool $on): string => $on ? 'checked' : '';

$template->setSlot('main', __DIR__ . '/templates/admin.tpl');
$template->set('share_message', $shareMessage);
$template->set('share_message_class', $shareMessageIsError ? 'error' : '');
foreach ([
    'share_admin_eyebrow', 'share_admin_title', 'share_admin_help', 'share_section_types', 'share_section_types_help',
    'share_section_places', 'share_place_title', 'share_place_before', 'share_place_after', 'share_section_look', 'share_style_label',
    'share_style_icons', 'share_style_labels', 'share_style_menu', 'share_colors_label', 'share_colors_theme',
    'share_colors_mono', 'share_colors_official', 'share_size_label', 'share_size_small', 'share_size_medium',
    'share_size_large', 'share_section_networks', 'share_section_networks_help', 'share_col_enabled',
    'share_col_network', 'share_col_order', 'share_save',
] as $shareKey) {
    $template->set($shareKey, $translator->text($shareKey, $shareKey));
}

foreach (ShareSettings::TYPES as $type) {
    $template->addRow('share_admin_types', [
        'key' => $type,
        'label' => $translator->text('share_type_' . $type, $type),
        'checked' => $checked(in_array($type, $shareSettings['types'], true)),
    ]);
}
$template->set('share_place_title_checked', $checked($shareSettings['place_title']));
$template->set('share_place_before_checked', $checked($shareSettings['place_before']));
$template->set('share_place_after_checked', $checked($shareSettings['place_after']));
foreach (['style' => ShareSettings::STYLES, 'colors' => ShareSettings::COLORS, 'size' => ShareSettings::SIZES] as $group => $choices) {
    foreach ($choices as $choice) {
        $template->set('share_' . $group . '_' . $choice . '_checked', $checked($shareSettings[$group] === $choice));
    }
}

// Les moyens actifs apparaissent d'abord dans leur ordre ; les autres suivent dans l'ordre par défaut.
$orderedNetworks = array_merge(
    $shareSettings['networks'],
    array_values(array_diff(ShareSettings::NETWORKS, $shareSettings['networks']))
);
foreach ($orderedNetworks as $network) {
    $position = array_search($network, $shareSettings['networks'], true);
    $note = match ($network) {
        'mastodon' => $translator->text('share_note_mastodon'),
        'copy', 'native' => $translator->text('share_note_script'),
        default => '',
    };
    $template->addRow('share_admin_networks', [
        'key' => $network,
        'label' => $translator->text('share_network_' . $network, $network),
        'checked' => $checked($position !== false),
        'position' => (string) ($position !== false ? $position + 1 : (int) array_search($network, ShareSettings::NETWORKS, true) + 1),
        'note' => $note,
    ]);
}
