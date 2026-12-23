<?php
// The caller must first authorize the database record, never a path from the URL.
function pm_private_path(string $bucket, string $stored): ?string {
    if (!in_array($bucket, ['chat', 'deliverables'], true) || str_contains($stored, "\0")) return null;
    $name = basename($stored);
    if ($stored !== $bucket . '/' . $name || $name === '' || $name[0] === '.' || strpbrk($name, "\\:") !== false) return null;
    $dir = __DIR__ . '/../uploads/' . $bucket;
    $root = realpath($dir);
    if (!$root || is_link($dir) || is_link($dir . '/' . $name)) return null;
    $file = realpath($dir . '/' . $name);
    return $file && dirname($file) === $root && is_file($file) && is_readable($file) ? $file : null;
}

function pm_send_private_file(string $bucket, string $stored, string $name, bool $preview = false): void {
    header('Cache-Control: private, no-store');
    $file = pm_private_path($bucket, $stored);
    if (!$file) {
        http_response_code(404);
        exit(pm_system_label('Archivo no encontrado.'));
    }
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    $mime = upload_real_mime($file);
    $inline = $preview && $bucket === 'chat' && in_array($mime, ['image/png','image/jpeg','image/gif','image/webp'], true);
    $name = preg_replace('/[\x00-\x1f\x7f]/', '_', basename(str_replace('\\', '/', $name))) ?: basename($file);
    $fallback = preg_replace('/[^a-zA-Z0-9_. -]/', '_', $name);
    header('X-Content-Type-Options: nosniff');
    header('Content-Type: ' . ($inline ? $mime : 'application/octet-stream'));
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $fallback . '"; filename*=UTF-8' . "''" . rawurlencode($name));
    header('Content-Length: ' . filesize($file));
    readfile($file);
    exit;
}
