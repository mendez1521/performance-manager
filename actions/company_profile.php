<?php
require_once __DIR__ . '/../includes/boot.php';
require_once __DIR__ . '/../includes/company_profile.php';
require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit; }
require_csrf();
require_scope(company_wide_scope() && can('configuracion.gestionar'));
$companyId = (int)(current_user()['company_id'] ?? 0);
require_scope($companyId > 0 && $companyId === current_company_id());
try {
    save_company_profile($companyId, $_POST);
    set_flash('success', 'Datos de la empresa actualizados.');
} catch (DomainException $e) {
    set_flash('error', $e->getMessage());
} catch (Throwable $e) {
    set_flash('error', 'No se pudieron guardar los datos de la empresa.');
}
redirect('settings.php#empresa');
