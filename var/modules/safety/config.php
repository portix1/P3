<?php
declare(strict_types=1);

use Portix\Maintenance\UpdateSafety;
use Portix\Observability\EventLogger;

PortixSecurity::requireRole($user, 'admin');
$safety=$repositories->contentSafety();
$view=(string)($argument[2] ?? 'trash');
$method=(string)($_SERVER['REQUEST_METHOD'] ?? 'GET');
// 1.5.9 : la corbeille est dans Rédaction, les versions dans chaque article ; les anciennes adresses y mènent.
if ($method==='GET' && ($view==='trash' || $view==='' || $view==='revisions')) {
    header('Location: '.($view==='revisions' ? 'Admin-articles.html' : 'Admin-trash.html'), true, 303);
    exit;
}
$message='';
$safetyPage=fn()=>\Portix\Configuration\SettingsPage::open('safety_trash',$user->pseudo(),dirname(__DIR__,3),$modules,$configuration,$database->connection(),$repositories->modules(),$CONFIG,$_LANG ?? []);
$logger=new EventLogger($database->connection());
if (isset($_POST['safety_action'])) {
    try {
        PortixSecurity::requirePostWithCsrf();
        $action=(string)$_POST['safety_action'];
        // Le mot de passe est exigé par le moteur pour tout envoi vers cette page (1.5.0).
        if ($action==='settings') {
            // 1.5.0 : le réglage est mis en attente ; il s'applique à la validation (récapitulatif et mot de passe).
            if ($safetyPage()->record($_POST)!==[]) throw new RuntimeException('safety_invalid_settings');
            $message=$translator->text('config_pending_saved');
        } elseif ($action==='restore_trash') {
            // Tâche restée en file depuis une version précédente : elle reste protégée et rejouable.
            PortixSecurity::requireConfirmation($user,'safety.restore_trash');
            $safety->usingParticipants(\Portix\Module\ArticleEditorSections::trashParticipants(dirname(__DIR__,3),$modules,$database->connection(),(string)($CONFIG['lang'] ?? 'fr'),$_LANG ?? []))->restoreTrash(max(1,(int)($_POST['id'] ?? 0))); $message=$translator->text('safety_restored');
        } elseif ($action==='delete_trash') {
            PortixSecurity::requireConfirmation($user,'safety.delete_trash');
            $safety->deleteTrashPermanently(max(1,(int)($_POST['id'] ?? 0))); $message=$translator->text('safety_deleted');
        } elseif ($action==='restore_revision') {
            PortixSecurity::requireConfirmation($user,'safety.restore_revision');
            $safety->restoreRevision(max(1,(int)($_POST['id'] ?? 0)),$user->pseudo()); $message=$translator->text('safety_revision_restored');
        } elseif ($action==='create_point') {
            UpdateSafety::createRollbackPoint(dirname(__DIR__,3)); $message=$translator->text('safety_point_created');
        } elseif ($action==='restore_point') {
            UpdateSafety::restoreRollbackPoint(dirname(__DIR__,3),(string)($_POST['name'] ?? '')); $message=$translator->text('safety_point_restored');
        } elseif ($action==='delete_point') {
            if (($_POST['confirm_delete_point'] ?? '') !== 'yes') { throw new RuntimeException('safety_confirm_delete_point'); }
            UpdateSafety::deleteRollbackPoint(dirname(__DIR__,3),(string)($_POST['name'] ?? '')); $message=$translator->text('safety_point_deleted');
        }
        if ($action!=='settings') $logger->audit($user->pseudo(),'safety.'.$action,'safety',
            in_array($action,['create_point','restore_point','delete_point'],true) ? ['point'=>(string)($_POST['name'] ?? '')] : [],$requestId);
    } catch (Throwable $error) { $message=$translator->exception($error); }
}
foreach(['rollback','settings'] as $tab) $template->set('safety_'.$tab.'_current',$view===$tab ? 'is-current':'');
$template->set('safety_message',$message);
if ($view==='settings') {
    $set=$safetyPage()->overlay($safety->settings()); $template->setSlot('main','var/modules/safety/templates/settings.tpl'); $template->set('safety_trash_days_value',(string)$set['trash_retention_days']); $template->set('safety_trash_never_checked',$set['trash_never_auto']?'checked':''); $template->set('safety_revision_limit_value',(string)$set['revision_limit']); return;
}
$template->setSlot('main','var/modules/safety/templates/rollback.tpl'); $rows=UpdateSafety::listRollbackPoints(dirname(__DIR__,3)); $template->set('safety_has_points',$rows?'1':'0');
// 1.7.4 : les images de la galerie ne sont pas copiées dans les points de retour.
$template->set('safety_gallery_note', is_dir(dirname(__DIR__,3).'/var/uploads/galerie') ? $translator->text('safety_gallery_note') : '');
foreach($rows as $r) {
    $date=\Portix\Support\HumanDate::format((string)$r['date'],$translator);
    $template->addRow('rollbackrow',['name'=>$r['name'],'label'=>sprintf($translator->text('safety_point_label'),$date,(string)$r['version'])]);
}
