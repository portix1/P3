<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Cet outil doit être exécuté en ligne de commande.\n");
}

$root = dirname(__DIR__);
$version = trim((string) file_get_contents($root . '/VERSION'));
$httpUrl = null;
foreach (array_slice($argv, 1) as $argument) {
    if (str_starts_with($argument, '--http=')) {
        $httpUrl = trim(substr($argument, strlen('--http=')));
        continue;
    }
    fwrite(STDERR, 'Option inconnue : ' . $argument . PHP_EOL);
    exit(2);
}

echo 'Validation Portix 3 ' . $version . ' — PHP ' . PHP_VERSION . PHP_EOL;
if (PHP_VERSION_ID < 80200) {
    fwrite(STDERR, "PHP 8.2 ou plus récent est requis.\n");
    exit(1);
}
$requiredExtensions = [
    'pdo', 'pdo_sqlite', 'session', 'dom', 'gd', 'iconv',
    'fileinfo', 'mbstring', 'zip',
];
$missingExtensions = array_values(array_filter(
    $requiredExtensions,
    static fn (string $extension): bool => !extension_loaded($extension)
));
if ($missingExtensions !== []) {
    fwrite(STDERR, 'Extensions PHP manquantes : ' . implode(', ', $missingExtensions) . PHP_EOL);
    exit(1);
}
if (!function_exists('imagewebp')) {
    fwrite(STDERR, "Le support WebP de PHP GD (imagewebp) est requis.\n");
    exit(1);
}
echo "Environnement PHP : OK\n";

$tests = [
    '../var/modules/insights/tests/smoke_test_daily_audience.php',
    '../var/modules/insights/tests/smoke_test_sources_and_robots.php',
    '../var/modules/insights/tests/smoke_test_automated_traffic.php',
    '../var/modules/insights/tests/smoke_test_distributed_traffic.php',
    '../var/modules/articles/tests/smoke_test_byline.php',
    '../var/modules/articles/tests/smoke_test_share_media.php',
    '../var/modules/articles/tests/smoke_test_category_share_image.php',
    'smoke_test_indexnow.php',
    'smoke_test_image_fields.php',
    'smoke_test_news_image.php',
    'smoke_test_admin_home.php',
    'smoke_test_first_use_144.php',
    'smoke_test_backoffice_154.php',
    'smoke_test_profile_password.php',
    'smoke_test_assistant_walk.php',
    'smoke_test_default_content_refresh.php',
    'smoke_test_human_date.php',
    'smoke_test_image_zoom.php',
    'check_php_syntax.php',
    'smoke_test_database.php',
    'smoke_test_routing_menu.php',
    'smoke_test_admin_navigation.php',
    'smoke_test_unread_messages.php',
    'smoke_test_module_extensions.php',
    'smoke_test_core_modules.php',
    'smoke_test_module_update.php',
    'smoke_test_catalogue_update.php',
    'smoke_test_module_contract.php',
    'smoke_test_module_conformity.php',
    'smoke_test_module_lifecycle.php',
    'smoke_test_module_manager_http.php',
    'smoke_test_module_disabled_http.php',
    'smoke_test_html_sanitizer.php',
    'smoke_test_public_css.php',
    'smoke_test_template.php',
    'smoke_test_theme_contract.php',
    'smoke_test_theme_manifest.php',
    'smoke_test_theme_packages.php',
    'smoke_test_theme_admin.php',
    'smoke_test_theme_editor.php',
    'smoke_test_article_permissions.php',
    'smoke_test_user_roles.php',
    'smoke_test_invitations.php',
    'smoke_test_login_email.php',
    'smoke_test_invitation_flow.php',
    'smoke_test_confirmation.php',
    'smoke_test_pending_settings.php',
    'smoke_test_config_wizard.php',
    'smoke_test_settings_catalog.php',
    'smoke_test_settings_form.php',
    'smoke_test_module_settings_declaration.php',
    'smoke_test_article_review.php',
    'smoke_test_article_autosave.php',
    'smoke_test_article_form_ux.php',
    'smoke_test_affiliation_article_section.php',
    'smoke_test_article_list_context.php',
    'smoke_test_static_cache.php',
    'smoke_test_accessibility.php',
    'smoke_test_security.php',
    'smoke_test_content_safety.php',
    'smoke_test_rollback.php',
    'smoke_test_rate_limiter.php',
    'smoke_test_password_reset.php',
    'smoke_test_mail_configuration.php',
    'smoke_test_documentation.php',
    'smoke_test_localization.php',
    'smoke_test_module_schema.php',
    'smoke_test_extension_integrity.php',
    'smoke_test_module_packages.php',
    'smoke_test_portix3_services.php',
    'smoke_test_breadcrumb.php',
    'smoke_test_editor_workflow.php',
    'smoke_test_sitemap.php',
    'smoke_test_seo.php',
    'smoke_test_social_tags.php',
    'smoke_test_page_fold.php',
    'smoke_test_galerie.php',
    'smoke_test_image_storage.php',
    'smoke_test_production_update.php',
    'smoke_test_core_updater.php',
    'smoke_test_release_signature.php',
    'smoke_test_ziparchive.php',
    'smoke_test_installer.php',
    'smoke_test_site_installer.php',
    'smoke_test_install_routes.php',
];

if (is_file($root . '/var/modules/media/src/MediaManager.php')) { $tests[] = 'smoke_test_media.php'; }
$tests[] = 'smoke_test_responsive_images.php';
$tests[] = 'smoke_test_mobile_theme_assets.php';

// The isolated Home HTTP/browser fixture is tested once in the dedicated
// home-browser CI job. Repeating its full web server lifecycle in all four
// PHP matrix jobs is redundant and intermittently exhausts runner resources.
if (is_file($root . '/var/modules/home/desc.xml')) { $tests[] = 'smoke_test_home.php'; }

foreach ($tests as $test) {
    releaseRunPhp($root, $test);
}
if ($httpUrl !== null && $httpUrl !== '') {
    releaseRunPhp($root, 'smoke_test_http.php', [$httpUrl]);
} else {
    echo "Validation HTTP non demandée ; utilisez --http=http://localhost/P3 après installation.\n";
}

echo 'Validation automatisée de Portix 3 ' . $version . " : OK\n";

/** @param list<string> $arguments */
function releaseRunPhp(string $root, string $script, array $arguments = []): void
{
    $relative = 'tools' . DIRECTORY_SEPARATOR . $script;
    $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root . DIRECTORY_SEPARATOR . $relative);
    foreach ($arguments as $argument) {
        $command .= ' ' . escapeshellarg($argument);
    }
    echo PHP_EOL . '== ' . $relative . ' ==' . PHP_EOL;
    passthru($command, $exitCode);
    if ($exitCode !== 0) {
        fwrite(STDERR, $relative . ' a échoué avec le code ' . $exitCode . '.' . PHP_EOL);
        exit($exitCode > 0 ? $exitCode : 1);
    }
}
