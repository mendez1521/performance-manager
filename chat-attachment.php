<?php
require_once __DIR__ . '/includes/boot.php';
require_once __DIR__ . '/includes/private_files.php';
require_login();
require_permission('conversaciones.ver');
header('Cache-Control: private, no-store');
$id = filter_var($_GET['id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$company = (int)current_company_id();
$userId = (int)current_user()['id'];
$attachment = $id && $company > 0 && $userId > 0 ? Database::row(
    'SELECT m.attachment_type, m.attachment_path, m.attachment_name
       FROM messages m
       JOIN conversations c ON c.id = m.conversation_id
       JOIN conversation_participants cp ON cp.conversation_id = c.id
      WHERE m.id = ? AND c.company_id = ? AND cp.user_id = ?',
    [$id, $company, $userId]
) : null;
if (empty($attachment['attachment_path'])) {
    http_response_code(404);
    exit(pm_system_label('Archivo no encontrado.'));
}
pm_send_private_file('chat', $attachment['attachment_path'], (string)$attachment['attachment_name'], $attachment['attachment_type'] === 'image');
