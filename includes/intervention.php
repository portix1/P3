<?php
// Intervention mode (P3 1.4.0): the password is asked again before risky actions, for 15 minutes.
PortixSecurity::requireRole($user, 'admin');
$interventionLogger = new \Portix\Observability\EventLogger($database->connection());
$interventionReturn = PortixSecurity::safeInterventionReturn((string) ($_POST['retour'] ?? $_GET['retour'] ?? ''));
$interventionError = '';
$interventionScope = 'intervention:' . $user->pseudo();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    try {
        PortixSecurity::requirePostWithCsrf();
        $interventionAction = (string) ($_POST['intervention_action'] ?? '');
        if ($interventionAction === 'close') {
            PortixSecurity::closeIntervention();
            $interventionLogger->audit($user->pseudo(), 'intervention.close', 'session', [], $requestId);
            header('Location: Admin.html', true, 303);
            exit;
        }
        if ($interventionAction === 'open') {
            $wait = PortixSecurity::reserveLoginAttempt($interventionScope);
            if ($wait > 0) {
                throw new RuntimeException(
                    $translator->text('login_wait_prefix') . $wait . $translator->text('login_wait_suffix')
                );
            }
            $account = $repositories->users()->find($user->pseudo());
            if ($account === null || !$account->verifyPassword((string) ($_POST['pass'] ?? ''))) {
                PortixSecurity::recordLoginFailure($interventionScope);
                $interventionLogger->audit($user->pseudo(), 'intervention.failed', 'session', [], $requestId);
                throw new RuntimeException($translator->text('intervention_bad_password'));
            }
            PortixSecurity::clearLoginFailures($interventionScope);
            PortixSecurity::openIntervention($account);
            $interventionLogger->audit($user->pseudo(), 'intervention.open', 'session', [], $requestId);
            header('Location: ' . $interventionReturn, true, 303);
            exit;
        }
    } catch (RuntimeException $error) {
        $interventionError = $translator->exception($error);
    }
}

$interventionLeft = PortixSecurity::interventionRemaining($user);
$template->set('intervention_is_open', $interventionLeft > 0 ? '1' : '0');
$template->set('intervention_minutes', (string) (int) ceil($interventionLeft / 60));
$template->set('intervention_return', $interventionReturn);
$template->set('intervention_is_needed', isset($_GET['retour']) && $interventionReturn !== 'Admin.html' ? '1' : '0');
$template->set('intervention_error', $interventionError);
foreach (['title', 'intro', 'needed', 'password', 'open', 'active', 'remaining', 'close', 'back'] as $label) {
    $template->set('intervention_' . $label, $translator->text('intervention_' . $label));
}
$template->setSlot('main', './var/admin/templates/intervention.tpl');
