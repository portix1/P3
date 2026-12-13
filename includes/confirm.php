<?php
// P3 1.5.0 : confirmation du mot de passe en arrière-plan pour une action sensible.
// Reçoit le mot de passe et le nom de l'action, répond en JSON ; en cas de succès, un jeton à usage unique
// (valable deux minutes, lié au compte et à l'action) que le formulaire renvoie ensuite dans p3_confirm.
PortixSecurity::requireRole($user, 'admin');
$confirmLogger = new \Portix\Observability\EventLogger($database->connection());
$confirmStatus = 200;
$confirmBody = ['ok' => false, 'message' => ''];
try {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        $confirmStatus = 405;
        throw new RuntimeException('Cette action exige une requête POST.');
    }
    PortixSecurity::requirePostWithCsrf();
    $confirmAction = (string) ($_POST['confirm_action'] ?? '');
    if (preg_match('/^[a-z0-9_]+(?:\.[a-z0-9_]+)*$/', $confirmAction) !== 1) {
        $confirmStatus = 400;
        throw new RuntimeException('confirmation_required');
    }
    try {
        PortixSecurity::checkPasswordLimited($user, (string) ($_POST['pass'] ?? ''));
    } catch (RuntimeException $confirmError) {
        $confirmStatus = str_starts_with($confirmError->getMessage(), 'confirmation_wait:') ? 429 : 403;
        if ($confirmError->getMessage() === 'confirmation_bad_password') {
            $confirmLogger->audit($user->pseudo(), 'confirm.failed', 'session', ['action' => $confirmAction], $requestId);
        }
        throw $confirmError;
    }
    $confirmBody = ['ok' => true, 'token' => PortixSecurity::issueConfirmation($user, $confirmAction), 'message' => ''];
    $confirmLogger->audit($user->pseudo(), 'confirm.ok', 'session', ['action' => $confirmAction], $requestId);
} catch (RuntimeException $confirmError) {
    $confirmStatus = $confirmStatus === 200 ? 400 : $confirmStatus;
    $confirmBody['message'] = $translator->exception($confirmError);
}
http_response_code($confirmStatus);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
echo json_encode($confirmBody, JSON_UNESCAPED_UNICODE);
exit;
