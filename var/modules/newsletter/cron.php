<?php
declare(strict_types=1);

// Tâche planifiée : php var/modules/newsletter/cron.php. Jamais par une adresse du web.
if (isset($_SERVER['REQUEST_METHOD']) || isset($_SERVER['REMOTE_ADDR'])) {
    http_response_code(403);
    exit(1);
}
$root = dirname(__DIR__, 3);
chdir($root);
require $root . '/bootstrap/autoload.php';
require $root . '/includes/class/html_sanitizer.class.php';
require __DIR__ . '/src/autoload.php';
require __DIR__ . '/boot.php';

try {
    $configuration = \Portix\Configuration\SiteConfiguration::load($root);
    $config = $configuration->all();
    $database = new \Portix\Infrastructure\Database($root . '/' . $configuration->databasePath());
    $module = (new \Portix\Repository\ModuleRepository($database->connection()))->findByPrefix('newsletter');
    if (empty($module['enabled'])) {
        echo "Newsletter désactivée.\n";
        exit(0);
    }
    $sender = newsletterSender($root, $config, newsletterTranslator($root, $config));
    echo 'OK, ' . $sender->run(50, 100000, 'cron') . " e-mails\n";
} catch (\Throwable $error) {
    error_log('P3 newsletter cron: ' . $error->getMessage());
    fwrite(STDERR, "Échec de l'envoi.\n");
    exit(1);
}
