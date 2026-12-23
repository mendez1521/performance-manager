<?php
/**
 * Elimina una noticia y sus comentarios (solo Super Admin / dueño).
 */
require_once __DIR__ . '/../includes/boot.php';
require_super_admin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('noticias-admin.php');
}
require_csrf();

$id = (int)($_POST['id'] ?? 0);
$row = Database::row('SELECT image FROM news WHERE id = ? AND author_id = ?', [$id, (int)current_user()['id']]);
Database::execute('DELETE FROM news WHERE id = ? AND author_id = ?', [$id, (int)current_user()['id']]);
if ($row && is_news_local_image($row['image'])) {
    @unlink(__DIR__ . '/../' . $row['image']);
}
audit('news.delete', '#' . $id);
set_flash('success', 'Noticia eliminada.');
redirect('noticias-admin.php');