<?php
/** Imágenes locales aprobadas para perfiles y reportes. */
function report_image_url($path, $kind)
{
    $kind = $kind === 'company' ? 'company' : 'avatar';
    $path = (string)$path;
    return preg_match('#^uploads/report-images/' . $kind . '/[a-f0-9]{32}\.(?:jpg|png|webp)$#', $path)
        && is_file(__DIR__ . '/../' . $path) ? $path : '';
}

/** Avatar compartido por las vistas del panel; conserva iniciales si no hay foto. */
function person_avatar_html($name, $path = '', $classes = 'avatar')
{
    $url = report_image_url($path, 'avatar');
    $content = $url
        ? '<img src="' . e($url) . '" alt="" loading="lazy">'
        : e(initials((string)$name));
    return '<span class="' . e($classes) . '" aria-hidden="true">' . $content . '</span>';
}

function save_report_image_upload($field, $kind)
{
    $file = $_FILES[$field] ?? null;
    if (!$file || (int)$file['error'] === UPLOAD_ERR_NO_FILE) {
        throw new RuntimeException('Selecciona una imagen.');
    }
    if (in_array((int)$file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
        || (int)$file['size'] > 2 * 1024 * 1024) {
        throw new RuntimeException('La imagen supera 2 MB. Reduce su tamaño e inténtalo de nuevo.');
    }
    if (in_array((int)$file['error'], [UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE], true)) {
        throw new RuntimeException('El servidor no pudo escribir la imagen. Revisa los permisos de uploads/report-images.');
    }
    if ((int)$file['error'] !== UPLOAD_ERR_OK || (int)$file['size'] <= 0 || !is_uploaded_file($file['tmp_name'])) {
        throw new RuntimeException('La imagen no llegó completa al servidor. Inténtalo de nuevo.');
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $info = @getimagesize($file['tmp_name']);
    if (!isset($extensions[$mime]) || !$info || $info['mime'] !== $mime
        || $info[0] > 4000 || $info[1] > 4000) {
        throw new RuntimeException('Usa una imagen JPG, PNG o WebP de hasta 4000 píxeles por lado.');
    }
    $kind = $kind === 'company' ? 'company' : 'avatar';
    $dir = __DIR__ . '/../uploads/report-images/' . $kind;
    if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
        throw new RuntimeException('No se pudo crear uploads/report-images/' . $kind . '. Revisa los permisos de la carpeta uploads.');
    }
    if (!is_writable($dir)) {
        throw new RuntimeException('La carpeta uploads/report-images/' . $kind . ' no permite guardar archivos.');
    }
    $relative = 'uploads/report-images/' . $kind . '/' . bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
    if (!move_uploaded_file($file['tmp_name'], __DIR__ . '/../' . $relative)) {
        throw new RuntimeException('No se pudo guardar la imagen.');
    }
    return $relative;
}
