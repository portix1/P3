<?php
declare(strict_types=1);
// Outils de test (P3 1.5.0) : includes/config.php enregistre désormais en attente ; ces fonctions fournissent la base
// et le compte attendus par la page, puis valident le brouillon comme le fait « Admin-config-pending ».

/** Base migrée et compte administrateur factice pour les tests qui incluent includes/config.php. */
function p3PendingHarness(string $directory): array
{
    $directory = sys_get_temp_dir() . '/p3-harness-' . bin2hex(random_bytes(6));
    mkdir($directory, 0770, true);
    register_shutdown_function(static function () use ($directory): void {
        foreach (glob($directory . '/*') ?: [] as $file) { @unlink($file); }
        @rmdir($directory);
    });
    $database = new Portix\Infrastructure\Database($directory . '/pending-harness.sqlite');
    (new Portix\Infrastructure\Migrator($database))->migrate();
    $user = new class {
        public function isAdmin(): bool { return true; }
        public function pseudo(): string { return 'fixture-admin'; }
        public function authVersion(): int { return 1; }
    };
    return [$database, $user];
}

/** Valide tout le brouillon du compte factice ; retourne le nombre de réglages appliqués. */
function p3FlushPending(Portix\Infrastructure\Database $database, Portix\Configuration\SiteConfiguration $configuration, string $root, string $account = 'fixture-admin'): int
{
    $_LANG = [];
    require $root . '/var/lang/fr.php';
    $texts = array_merge($_LANG, Portix\Configuration\SettingsForm::texts($root, 'fr'));
    $languages = [];
    foreach (glob($root . '/var/lang/*.php') ?: [] as $file) { $languages[] = ['value' => basename($file, '.php'), 'label' => basename($file, '.php')]; }
    $themes = [];
    foreach (glob($root . '/var/templates/*', GLOB_ONLYDIR) ?: [] as $directory) {
        if (is_file($directory . '/index.tpl')) { $themes[] = ['value' => basename($directory), 'label' => basename($directory)]; }
    }
    $form = new Portix\Configuration\SettingsForm($texts, ['languages' => $languages, 'theme' => $themes]);
    $store = new Portix\Configuration\SettingsStore($configuration, $root, $database->connection());
    $pending = new Portix\Configuration\PendingSettings($database->connection());
    $plan = $pending->plan($account, Portix\Configuration\SettingsCatalog::engine(), $form, static fn ($panel): array => $store->read($panel, $texts));
    if ($plan['errors'] !== []) { throw new RuntimeException('Brouillon invalide : ' . json_encode(array_keys($plan['errors']))); }
    $pending->apply($account, $plan['changes'], $store);
    return count($plan['changes']);
}
