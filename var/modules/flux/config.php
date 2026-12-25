<?php
declare(strict_types=1);

require_once __DIR__ . '/src/autoload.php';
require_once __DIR__ . '/src/FluxAdminView.php';

use Portix\Support\Flash;
use PortixModule\Flux\Flux;
use PortixModule\Flux\FluxAdminView;
use PortixModule\Flux\FluxException;
use PortixModule\Flux\FluxRepository;

PortixSecurity::requireRole($user, 'admin');

$fluxRepository = new FluxRepository($database->connection());
$flux = new Flux($fluxRepository);
$fluxView = new FluxAdminView($translator, PortixSecurity::csrfToken());
$fluxMessage = '';
$fluxAddress = '';
$fluxFound = null;

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $fluxField = static fn (string $name): string => is_string($_POST[$name] ?? null) ? trim($_POST[$name]) : '';
    $fluxDone = static function (string $message, ?array $undo = null): never {
        Flash::set($message, $undo);
        header('Location: Admin-flux.html', true, 303);
        exit;
    };
    try {
        PortixSecurity::requirePostWithCsrf();
        $fluxAddress = $fluxField('address');
        $fluxSource = $fluxRepository->find((int) $fluxField('id'));
        switch ($fluxField('flux_action')) {
            case 'look':
                if ($fluxAddress === '') {
                    throw new FluxException('flux_error_address');
                }
                $fluxFound = $flux->look($fluxAddress);
                break;
            case 'add':
                $flux->add($fluxAddress, $fluxField('name'));
                $fluxDone($translator->text('flux_added'));
            case 'rename':
                if ($fluxSource !== null) {
                    $fluxRepository->rename((int) $fluxSource['id'], $fluxField('name'));
                }
                $fluxDone($translator->text('flux_renamed'));
            case 'refresh':
                if ($fluxSource !== null && !$flux->refresh($fluxSource)) {
                    throw new FluxException((string) $fluxRepository->find((int) $fluxSource['id'])['last_error']);
                }
                $fluxDone($translator->text('flux_refreshed'));
            case 'remove':
                if ($fluxSource !== null) {
                    $fluxRepository->remove((int) $fluxSource['id']);
                    $fluxDone(sprintf($translator->text('flux_removed'), $fluxSource['name']), [
                        'url' => 'Admin-flux.html',
                        'fields' => ['flux_action' => 'add', 'address' => (string) $fluxSource['feed_url'], 'name' => (string) $fluxSource['name']],
                        'label' => $translator->text('flux_undo'),
                    ]);
                }
                $fluxDone($translator->text('flux_refreshed'));
        }
    } catch (FluxException $error) {
        $fluxMessage = $translator->text($error->getMessage());
    } catch (RuntimeException $error) {
        $fluxMessage = $translator->exception($error);
    }
}

$template->set('flux_asset_version', trim((string) file_get_contents(__DIR__ . '/MODULE-VERSION')));
$template->set('flux_html', \Portix\View\Html::trusted($fluxView->page($fluxRepository->sources(), $fluxAddress, $fluxFound, $fluxMessage)));
$template->setSlot('main', 'var/modules/flux/templates/admin.tpl');
