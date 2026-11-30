<?php
declare(strict_types=1);

PortixSecurity::requireRole($user, 'admin');

$pdo = $database->connection();
$status = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        PortixSecurity::requirePostWithCsrf();
        $message = mb_substr(trim((string) ($_POST['message'] ?? '')), 0, 200);
        $pdo->prepare('INSERT INTO example_notes (note_key, note_value) VALUES (:key, :value) '
            . 'ON CONFLICT(note_key) DO UPDATE SET note_value = excluded.note_value')
            ->execute(['key' => 'message', 'value' => $message]);
        $status = $translator->text('example_saved');
    } catch (Throwable $error) {
        $status = $translator->exception($error);
    }
}
$statement = $pdo->prepare('SELECT note_value FROM example_notes WHERE note_key = :key');
$statement->execute(['key' => 'message']);
$current = $statement->fetchColumn();

$template->setSlot('main', __DIR__ . '/templates/admin.tpl');
$template->set('example_status', $status);
$template->set('example_message', is_string($current) ? $current : '');
foreach (['example_title', 'example_help', 'example_message_label', 'example_save'] as $key) {
    $template->set($key, $translator->text($key, $key));
}
