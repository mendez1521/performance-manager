<?php
/** Validación y almacenamiento de archivos subidos. */

/** Extensiones permitidas para subir archivos de entregas. */
function upload_allowed_exts() {
    return ['pdf','doc','docx','xls','xlsx','ppt','pptx','txt','csv','png','jpg','jpeg','gif','webp','zip'];
}

/** Tamaño máximo de subida (20 MB). */
function upload_max_bytes() {
    return 20 * 1024 * 1024;
}

/** Comprueba que el MIME real del archivo coincida con la extensión permitida. */
function upload_mime_allowed($ext, $mime) {
    $map = [
        'pdf'  => ['application/pdf'],
        'doc'  => ['application/msword'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
        'xls'  => ['application/vnd.ms-excel', 'application/vnd.ms-office'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        'ppt'  => ['application/vnd.ms-powerpoint'],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation'],
        'txt'  => ['text/plain'],
        'csv'  => ['text/plain', 'text/csv'],
        'png'  => ['image/png'],
        'jpg'  => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'gif'  => ['image/gif'],
        'webp' => ['image/webp'],
        'zip'  => ['application/zip', 'application/x-zip-compressed', 'application/octet-stream'],
    ];
    $mime = strtolower(trim((string)$mime));
    return in_array($mime, $map[strtolower($ext)] ?? [], true);
}

/** Devuelve el MIME real de un archivo temporal subido ('' si no se puede detectar). */
function upload_real_mime($tmpPath) {
    if (!function_exists('finfo_open')) return '';
    $fi = @finfo_open(FILEINFO_MIME_TYPE);
    if ($fi === false) return '';
    $mime = @finfo_file($fi, $tmpPath);
    @finfo_close($fi);
    return is_string($mime) ? strtolower(trim($mime)) : '';
}

/**
 * Guarda un archivo subido desde $_FILES[$field].
 * Devuelve ['ok'=>bool, 'error'=>string, 'path'=>ruta_relativa_en_uploads, 'name'=>nombre_original].
 */
function save_deliverable_upload($field) {
    if (empty($_FILES[$field]) || ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => false, 'error' => 'Selecciona un archivo para subir.'];
    }
    $file = $_FILES[$field];
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Error al subir el archivo (código ' . (int)$file['error'] . ').'];
    }
    if ($file['size'] > upload_max_bytes()) {
        return ['ok' => false, 'error' => 'El archivo supera el tamaño máximo de 20 MB.'];
    }
    $orig = basename($file['name']);
    $ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
    if (!in_array($ext, upload_allowed_exts(), true)) {
        return ['ok' => false, 'error' => 'Tipo de archivo no permitido. Usa PDF, DOC, XLS, imágenes, TXT/CSV o ZIP.'];
    }
    $realMime = upload_real_mime($file['tmp_name']);
    if ($realMime === '' || !upload_mime_allowed($ext, $realMime)) {
        return ['ok' => false, 'error' => 'El contenido del archivo no coincide con el formato ' . strtoupper($ext) . ' permitido.'];
    }
    $dir = __DIR__ . '/../uploads/deliverables';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $stored = 'delivery_' . bin2hex(random_bytes(6)) . '_' . time() . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $stored)) {
        return ['ok' => false, 'error' => 'No se pudo guardar el archivo en el servidor.'];
    }
    return ['ok' => true, 'path' => 'deliverables/' . $stored, 'name' => $orig];
}

/**
 * Guarda un adjunto de chat (imagen o documento) desde $_FILES[$field].
 * Devuelve ['ok'=>bool, 'error'=>string, 'type'=>'image'|'file', 'path'=>ruta_relativa_en_uploads, 'name'=>nombre_original].
 */
function save_chat_upload($field) {
    if (empty($_FILES[$field]) || ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => false, 'error' => 'Selecciona un archivo para enviar.'];
    }
    $file = $_FILES[$field];
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Error al subir el archivo (código ' . (int)$file['error'] . ').'];
    }
    if ($file['size'] > upload_max_bytes()) {
        return ['ok' => false, 'error' => 'El archivo supera el tamaño máximo de 20 MB.'];
    }
    $orig = basename($file['name']);
    $ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
    if (!in_array($ext, upload_allowed_exts(), true)) {
        return ['ok' => false, 'error' => 'Tipo de archivo no permitido.'];
    }
    $realMime = upload_real_mime($file['tmp_name']);
    if ($realMime === '' || !upload_mime_allowed($ext, $realMime)) {
        return ['ok' => false, 'error' => 'El contenido del archivo no coincide con el formato ' . strtoupper($ext) . ' permitido.'];
    }
    $type = in_array($ext, ['png','jpg','jpeg','gif','webp'], true) ? 'image' : 'file';
    $dir = __DIR__ . '/../uploads/chat';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $stored = 'chat_' . bin2hex(random_bytes(6)) . '_' . time() . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $stored)) {
        return ['ok' => false, 'error' => 'No se pudo guardar el archivo en el servidor.'];
    }
    return ['ok' => true, 'type' => $type, 'path' => 'chat/' . $stored, 'name' => $orig];
}

/**
 * Sube una imagen local para una noticia desde $_FILES[$field].
 * Devuelve ['ok'=>bool, 'error'=>string|null, 'path'=>ruta_relativa (uploads/news/...)].
 * error es null cuando no se envió archivo (sin problema).
 */
function save_news_image_upload($field) {
    if (empty($_FILES[$field]) || ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => false, 'error' => null];
    }
    $file = $_FILES[$field];
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Error al subir la imagen (código ' . (int)$file['error'] . ').'];
    }
    if ($file['size'] > upload_max_bytes()) {
        return ['ok' => false, 'error' => 'La imagen supera el tamaño máximo de 20 MB.'];
    }
    $orig = basename($file['name']);
    $ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
    if (!in_array($ext, ['png', 'jpg', 'jpeg', 'gif', 'webp'], true)) {
        return ['ok' => false, 'error' => 'Formato de imagen no permitido. Usa PNG, JPG, GIF o WEBP.'];
    }
    $realMime = upload_real_mime($file['tmp_name']);
    if ($realMime === '' || !upload_mime_allowed($ext, $realMime)) {
        return ['ok' => false, 'error' => 'El contenido del archivo no es una imagen ' . strtoupper($ext) . ' válida.'];
    }
    $dir = __DIR__ . '/../uploads/news';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $stored = 'news_' . bin2hex(random_bytes(6)) . '_' . time() . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $stored)) {
        return ['ok' => false, 'error' => 'No se pudo guardar la imagen en el servidor.'];
    }
    return ['ok' => true, 'error' => null, 'path' => 'uploads/news/' . $stored, 'name' => $orig];
}

/** Devuelve true si la ruta de imagen es una subida local de noticia (uploads/news/...). */
function is_news_local_image($path) {
    return is_string($path) && preg_match('#^uploads/news/[a-z0-9_]+\.(png|jpe?g|gif|webp)$#i', $path) === 1;
}

/**
 * Sube una foto de un miembro del equipo desde $_FILES[$field].
 * Devuelve ['ok'=>bool, 'error'=>string|null, 'path'=>ruta_relativa_en_uploads].
 */
function save_team_photo_upload($field)
{
    $allowed = ['png', 'jpg', 'jpeg', 'gif', 'webp'];
    if (empty($_FILES[$field]) || ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => false, 'error' => null]; // no se subió archivo
    }
    $file = $_FILES[$field];
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Error al subir la foto (código ' . (int)$file['error'] . ').'];
    }
    if ($file['size'] > upload_max_bytes()) {
        return ['ok' => false, 'error' => 'La foto supera el tamaño máximo de 20 MB.'];
    }
    $ext = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $allowed, true)) {
        return ['ok' => false, 'error' => 'Formato no permitido. Usa JPG, PNG, GIF o WEBP.'];
    }
    $realMime = upload_real_mime($file['tmp_name']);
    if ($realMime === '' || !upload_mime_allowed($ext, $realMime)) {
        return ['ok' => false, 'error' => 'El contenido del archivo no es una imagen ' . strtoupper($ext) . ' válida.'];
    }
    $dir = __DIR__ . '/../uploads/team';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $stored = 'team_' . bin2hex(random_bytes(6)) . '_' . time() . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $stored)) {
        return ['ok' => false, 'error' => 'No se pudo guardar la foto en el servidor.'];
    }
    return ['ok' => true, 'error' => null, 'path' => 'uploads/team/' . $stored];
}
