<?php
/**
 * Crea o actualiza una noticia (solo Super Admin / dueño).
 */
require_once __DIR__ . '/../includes/boot.php';
require_super_admin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('noticias-admin.php');
}
require_csrf();

$id       = (int)($_POST['id'] ?? 0);
$title    = trim(strip_tags((string)($_POST['title'] ?? '')));
$category = trim(strip_tags((string)($_POST['category'] ?? '')));
$content  = trim((string)($_POST['content'] ?? ''));
$excerpt  = trim(strip_tags((string)($_POST['excerpt'] ?? '')));
$image    = trim(strip_tags((string)($_POST['image'] ?? '')));
$external = trim(strip_tags((string)($_POST['external_url'] ?? '')));
$status   = in_array($_POST['status'] ?? '', ['published', 'draft', 'hidden'], true) ? $_POST['status'] : 'published';

if ($title === '' || $content === '') {
    set_flash('error', 'El título y el contenido son obligatorios.');
    redirect('noticias-admin.php' . ($id > 0 ? '?edit=' . $id : ''));
}
if ($excerpt === '') {
    $excerpt = news_excerpt($content, 180);
}

// Imagen local subida (tiene prioridad sobre la URL)
$upload = save_news_image_upload('image_file');
if ($upload['error'] !== null) {
    set_flash('error', $upload['error']);
    redirect('noticias-admin.php' . ($id > 0 ? '?edit=' . $id : ''));
}
if ($upload['ok']) {
    $image = $upload['path'];
}

if ($image !== '' && !preg_match('#^https?://|^/|^\.\.?/|^uploads/[a-zA-Z0-9_\-./]+\.(png|jpe?g|gif|webp|svg)$#i', $image)) {
    set_flash('error', 'La imagen debe ser una URL válida, una ruta local de imagen o subirse desde tu equipo.');
    redirect('noticias-admin.php' . ($id > 0 ? '?edit=' . $id : ''));
}

// Enlace externo opcional (para anuncios / publicidad hacia otra página)
if ($external !== '' && (!preg_match('#^https?://#i', $external) || !filter_var($external, FILTER_VALIDATE_URL))) {
    set_flash('error', 'El enlace externo debe ser una URL válida que empiece por http:// o https://');
    redirect('noticias-admin.php' . ($id > 0 ? '?edit=' . $id : ''));
}

$rawSlug = trim(strip_tags((string)($_POST['slug'] ?? '')));
$slug    = $rawSlug === '' ? slugify($title) : slugify($rawSlug);
$slug     = unique_news_slug($slug, $id);

$publishedAt = trim((string)($_POST['published_at'] ?? ''));
if ($publishedAt === '') {
    $publishedAt = $id > 0 ? null : date('Y-m-d H:i:s');
}

$user = current_user();
if ($id > 0) {
    $old = Database::row('SELECT image, external_url FROM news WHERE id = ? AND author_id = ?', [$id, (int)$user['id']]);
    $oldImage = $old['image'] ?? null;
    Database::execute(
        'UPDATE news SET title=?, slug=?, category=?, excerpt=?, content=?, image=?, external_url=?, status=?, published_at=? WHERE id=? AND author_id=?',
        [$title, $slug, $category !== '' ? $category : 'COMUNICADO', $excerpt, $content, $image !== '' ? $image : null, $external !== '' ? $external : null, $status, $publishedAt, $id, (int)$user['id']]
    );
    if ($oldImage && is_news_local_image($oldImage) && $oldImage !== $image) {
        @unlink(__DIR__ . '/../' . $oldImage);
    }
    audit('news.update', '#' . $id . ' ' . $title . ' [' . $status . ']');
    set_flash('success', 'Noticia actualizada.');
} else {
    Database::execute(
        'INSERT INTO news (title, slug, category, excerpt, content, image, external_url, author_id, published_at, status) VALUES (?,?,?,?,?,?,?,?,?,?)',
        [$title, $slug, $category !== '' ? $category : 'COMUNICADO', $excerpt, $content, $image !== '' ? $image : null, $external !== '' ? $external : null, (int)$user['id'], $publishedAt, $status]
    );
    $newId = Database::getInstance()->getPdo()->lastInsertId();
    audit('news.create', '#' . $newId . ' ' . $title . ' [' . $status . ']');
    set_flash('success', 'Noticia publicada.');
}

redirect('noticias-admin.php');