<?php
/**
 * Moderación de comentarios (solo Super Admin / dueño).
 * Acciones: approve | hide | delete (borrado lógico con status deleted).
 */
require_once __DIR__ . '/../includes/boot.php';
require_super_admin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('noticias-admin.php');
}
require_csrf();

$id     = (int)($_POST['id'] ?? 0);
$action = $_POST['action'] ?? '';
$map    = ['approve' => 'approved', 'hide' => 'hidden', 'delete' => 'deleted'];
if (!isset($map[$action])) {
    set_flash('error', 'Acción de moderación inválida.');
    redirect('noticias-admin.php');
}

Database::execute(
    "UPDATE comments SET status = ? WHERE id = ?",
    [$map[$action], $id]
);
audit('comment.moderate', '#' . $id . ' ' . $action);
set_flash('success', 'Comentario actualizado.');
redirect('noticias-admin.php#moderacion');