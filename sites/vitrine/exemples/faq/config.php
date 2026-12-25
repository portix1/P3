<?php
declare(strict_types=1);

require_once __DIR__ . '/src/FaqRepository.php';

$faq = new \PortixModule\Faq\FaqRepository($database->connection());
$faqError = '';
$faqForm = ['id' => 0, 'question' => '', 'answer' => '', 'position' => 0];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        PortixSecurity::requirePostWithCsrf();
        $id = (int) ($_POST['id'] ?? 0);
        if (($_POST['faq_action'] ?? '') === 'delete') {
            PortixSecurity::requireRole($user, 'admin');
            $faq->delete($id);
            \Portix\Support\Flash::set($translator->text('faq_deleted'));
        } else {
            $faqForm = [
                'id' => $id,
                'question' => mb_substr(trim((string) ($_POST['question'] ?? '')), 0, 200),
                'answer' => mb_substr(trim((string) ($_POST['answer'] ?? '')), 0, 2000),
                'position' => max(0, min(999, (int) ($_POST['position'] ?? 0))),
            ];
            if ($faqForm['question'] === '' || $faqForm['answer'] === '') {
                throw new RuntimeException('faq_required');
            }
            $faq->save(...$faqForm);
            \Portix\Support\Flash::set($translator->text('faq_saved'));
        }
        header('Location: Admin-faq.html', true, 303);
        exit;
    } catch (RuntimeException $error) {
        $faqError = $translator->text($error->getMessage(), $error->getMessage());
    }
} elseif (isset($_GET['edit'])) {
    $faqForm = $faq->find((int) $_GET['edit']) ?? $faqForm;
}

foreach (['faq_admin', 'faq_help', 'faq_question', 'faq_answer', 'faq_position', 'faq_save', 'faq_edit', 'faq_delete', 'faq_confirm'] as $key) {
    $template->set($key, $translator->text($key));
}
$template->set('faq_error', $faqError);
foreach ($faqForm as $name => $value) {
    $template->set('faq_form_' . $name, (string) $value);
}
foreach ($faq->all() as $item) {
    $template->addRow('faqitem', ['id' => (string) $item['id'], 'question' => $item['question']]);
}
$template->setSlot('main', __DIR__ . '/templates/admin.tpl');
