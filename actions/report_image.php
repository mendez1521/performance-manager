<?php
require_once __DIR__ . '/../includes/boot.php';
require_once __DIR__ . '/../includes/report_images.php';
require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit; }

$kind = ($_POST['kind'] ?? $_GET['kind'] ?? '') === 'company' ? 'company' : 'avatar';
$companyId = current_company_id();
$userId = (int)current_user()['id'];
$return = $kind === 'company' ? 'settings.php#empresa' : 'employee_profile.php?id=' . my_employee_id() . '#profile-photo';
$flashKey = $kind === 'company' ? 'company_image_feedback' : 'profile_image_feedback';
if (empty($_POST) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    set_flash($flashKey, ['type' => 'error', 'message' => 'La imagen es demasiado grande para la configuración de carga del servidor. Usa una imagen de menos de 2 MB.']);
    redirect($return);
}
if (!csrf_verify()) {
    set_flash($flashKey, ['type' => 'error', 'message' => 'La sesión de seguridad caducó. Actualiza la página e inténtalo de nuevo.']);
    redirect($return);
}
if ($kind === 'company') {
    require_scope(company_wide_scope() && $companyId > 0 && (int)(current_user()['company_id'] ?? 0) === $companyId);
    require_permission('configuracion.gestionar');
} else {
    require_scope(my_employee_id() > 0);
}

$path = null;
try {
    $path = save_report_image_upload('image', $kind);
    if ($kind === 'company') {
        $old = Database::value('SELECT logo FROM companies WHERE id = ?', [$companyId]);
        Database::execute('UPDATE companies SET logo = ? WHERE id = ?', [$path, $companyId]);
    } else {
        $old = Database::value('SELECT avatar FROM users WHERE id = ? AND company_id = ?', [$userId, $companyId]);
        Database::execute('UPDATE users SET avatar = ? WHERE id = ? AND company_id = ?', [$path, $userId, $companyId]);
    }
} catch (Throwable $error) {
    if ($path && is_file(__DIR__ . '/../' . $path)) @unlink(__DIR__ . '/../' . $path);
    error_log('Performance Manager image upload failed: ' . get_class($error) . ' ' . $error->getMessage());
    $missingColumn = $error instanceof PDOException && $error->getCode() === '42S22';
    $missingFileinfo = $error instanceof Error && str_contains($error->getMessage(), 'finfo');
    $message = $error instanceof RuntimeException ? $error->getMessage()
        : ($missingColumn ? 'Falta la columna de imagen en la base de datos. Aplica la actualización de fotos.'
        : ($missingFileinfo ? 'El servidor no tiene activa la extensión PHP Fileinfo, necesaria para validar la imagen.'
        : 'No se pudo guardar la imagen. Revisa el registro de errores del servidor.'));
    set_flash($flashKey, ['type' => 'error', 'message' => $message]);
    redirect($return);
}
if ($old && report_image_url($old, $kind)) @unlink(__DIR__ . '/../' . $old);
try { audit($kind === 'company' ? 'company.logo.update' : 'profile.avatar.update'); }
catch (Throwable $error) { error_log('Performance Manager image audit failed: ' . get_class($error) . ' ' . $error->getMessage()); }
set_flash($flashKey, ['type' => 'success', 'message' => $kind === 'company' ? 'Logo de la empresa actualizado.' : 'Foto de perfil actualizada.']);
redirect($return);
