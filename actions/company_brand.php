<?php
require_once __DIR__ . '/../includes/boot.php';
require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit; }
require_csrf();
require_scope(company_wide_scope());
require_permission('configuracion.gestionar');

$companyId = current_company_id();
if (($_POST['action'] ?? '') === 'restore_stepsup') {
    set_setting('company_brand_color_' . $companyId, '#0a2f59');
    set_setting('company_palette_button_' . $companyId, '#b33b2d');
    set_setting('company_palette_accent_' . $companyId, '#b33b2d');
    set_setting('company_palette_panel_' . $companyId, '#ffffff');
    audit('company.palette.restore_stepsup', 'empresa #' . $companyId);
    set_flash('success', 'Se restauraron los colores StepsUP del panel.');
    redirect('settings.php#apariencia');
}

$colors = [];
foreach (['brand_color', 'button_color', 'accent_color'] as $field) {
    $colors[$field] = strtolower(trim((string)($_POST[$field] ?? '')));
    if (!preg_match('/^#[0-9a-f]{6}$/', $colors[$field])) {
        set_flash('error', 'Elige colores válidos para la paleta.');
        redirect('settings.php#apariencia');
    }
}
set_setting('company_brand_color_' . $companyId, $colors['brand_color']);
foreach (['button' => 'button_color', 'accent' => 'accent_color'] as $part => $field) {
    set_setting('company_palette_' . $part . '_' . $companyId, $colors[$field]);
}
audit('company.palette.update', json_encode($colors));
set_flash('success', 'Paleta de colores actualizada.');
redirect('settings.php#apariencia');
