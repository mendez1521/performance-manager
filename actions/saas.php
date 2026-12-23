<?php
/**
 * Acciones del panel de Super Admin de plataforma.
 *
 * Modelo de negocio: las empresas las creamos nosotros. No hay autoservicio ni
 * cobro en linea; el super admin aprovisiona la empresa con su usuario
 * administrador, y ese administrador reparte las cuentas de sus empleados.
 *
 * Acciones: sync, create_company, convert_request, request_status, cancel,
 * activate, suspend, resume, contact.
 */
require_once __DIR__ . '/../includes/boot.php';
require_once __DIR__ . '/../includes/company_profile.php';
require_super_admin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('saas-admin.php');
}
require_csrf('saas-admin.php');

onboarding_ensure_schema();

$action    = $_POST['action'] ?? '';
$companyId = (int)($_POST['company_id'] ?? 0);
$requestId = (int)($_POST['request_id'] ?? 0);

function provision_company_with_logo(array $data): array {
    $logo = null;
    if (isset($_FILES['company_logo']) && (int)$_FILES['company_logo']['error'] !== UPLOAD_ERR_NO_FILE) {
        try { $logo = save_report_image_upload('company_logo', 'company'); }
        catch (Throwable $error) { return ['ok' => false, 'message' => $error->getMessage()]; }
    }
    $result = provision_company($data);
    if (!$result['ok']) {
        if ($logo) @unlink(__DIR__ . '/../' . $logo);
        return $result;
    }
    if ($logo) {
        try {
            Database::execute('UPDATE companies SET logo=? WHERE id=?', [$logo, (int)$result['company_id']]);
        } catch (Throwable $error) {
            @unlink(__DIR__ . '/../' . $logo);
            error_log('Company logo save failed: ' . $error->getMessage());
            $result['logo_error'] = true;
        }
    }
    return $result;
}

switch ($action) {

    case 'update_profile':
        try {
            save_company_profile($companyId, $_POST);
            set_flash('success', 'Datos de la empresa actualizados.');
        } catch (DomainException $e) {
            set_flash('error', $e->getMessage());
        } catch (Throwable $e) {
            set_flash('error', 'No se pudieron guardar los datos de la empresa.');
        }
        redirect('company-overview.php?id=' . $companyId);

    case 'update_location':
        $company = $companyId > 0 ? Database::row('SELECT id, country FROM companies WHERE id = ?', [$companyId]) : null;
        if (!$company) {
            set_flash('error', 'Empresa no encontrada.');
            redirect('saas-admin.php?tab=empresas');
        }
        $country = trim((string)($_POST['country'] ?? ''));
        $sector = trim((string)($_POST['sector'] ?? ''));
        $countries = request_country_options();
        if ($company['country'] && !in_array($company['country'], $countries, true)) {
            $countries[] = $company['country'];
        }
        if (!in_array($country, $countries, true) || mb_strlen($sector) > 80) {
            set_flash('error', 'Selecciona un país válido y escribe un sector de hasta 80 caracteres.');
            redirect('company-overview.php?id=' . $companyId);
        }
        Database::execute('UPDATE companies SET country = ?, sector = ? WHERE id = ?', [$country, $sector ?: null, $companyId]);
        audit('company.update_location', 'empresa #' . $companyId . ': país y sector actualizados');
        set_flash('success', 'País y sector de la empresa actualizados.');
        redirect('company-overview.php?id=' . $companyId);

    // ---- Verificar pruebas gratuitas que se agotaron ----
    case 'sync':
        $res = sync_company_subscriptions();
        audit('saas.sync_subscriptions', $res['updated'] . ' actualizadas, ' . $res['next_due'] . ' vencidas');
        set_flash('success', 'Pruebas verificadas: ' . $res['updated'] . ' actualizada(s), ' . $res['next_due'] . ' por vencer.');
        break;

    // ---- Crear empresa + usuario administrador ----
    case 'create_company':
        $trialDays = 0;
        $res = provision_company_with_logo([
            'name'           => $_POST['name'] ?? '',
            'admin_name'     => $_POST['admin_name'] ?? '',
            'admin_email'    => $_POST['admin_email'] ?? '',
            'contact_email'  => '',
            'password'       => $_POST['password'] ?? '',
            'phone'          => $_POST['phone'] ?? '',
            'country'        => $_POST['country'] ?? '',
            'sector'         => $_POST['sector'] ?? '',
            'manual_agreement' => true,
            'trial_days'     => $trialDays,
            'is_demo'        => !empty($_POST['is_demo']),
            'provisioned_by' => (int)($GLOBALS['current_user']['id'] ?? 0),
        ]);
        if (!$res['ok']) {
            set_flash('error', $res['message']);
            if (!empty($_POST['company_form'])) {
                $_SESSION['company_form_old'] = array_intersect_key($_POST, array_flip(['name', 'sector', 'country', 'phone', 'admin_name', 'admin_email', 'is_demo']));
                redirect('company-create.php' . ($action === 'convert_request' ? '?request_id=' . $requestId : ''));
            }
            break;
        }
        audit('company.provision', 'empresa #' . $res['company_id'] . ' / ' . ($_POST['admin_email'] ?? ''));
        set_flash('success', 'Empresa creada con su usuario administrador' . ($trialDays > 0 ? ' y ' . $trialDays . ' días de prueba' : '') . (!empty($res['logo_error']) ? '. El logo no se pudo guardar; súbelo desde Empresa.' : '.'));
        redirect('company-overview.php?id=' . (int)$res['company_id']);

    // ---- Convertir una solicitud en empresa ----
    case 'convert_request':
        if ($requestId <= 0) {
            set_flash('error', 'Solicitud no válida.');
            break;
        }
        $req = Database::row('SELECT * FROM company_requests WHERE id = ?', [$requestId]);
        if (!$req) {
            set_flash('error', 'Solicitud no encontrada.');
            break;
        }
        if ($req['status'] === 'converted') {
            set_flash('error', 'Esa solicitud ya fue convertida en empresa.');
            break;
        }
        $trialDays = 0;
        $res = provision_company_with_logo([
            // Lo capturado en la solicitud manda; el admin puede corregirlo antes de enviar.
            'name'           => $_POST['name'] ?? $req['company_name'],
            'admin_name'     => $_POST['admin_name'] ?? $req['contact_name'],
            'admin_email'    => $_POST['admin_email'] ?? $req['email'],
            'contact_email'  => $req['email'],
            'password'       => $_POST['password'] ?? '',
            'phone'          => $_POST['phone'] ?? $req['phone'] ?? '',
            'country'        => $_POST['country'] ?? $req['country'] ?? '',
            'sector'         => $_POST['sector'] ?? $req['sector'] ?? '',
            'manual_agreement' => true,
            'trial_days'     => $trialDays,
            'is_demo'        => !empty($_POST['is_demo']),
            'provisioned_by' => (int)($GLOBALS['current_user']['id'] ?? 0),
        ]);
        if (!$res['ok']) {
            set_flash('error', $res['message']);
            if (!empty($_POST['company_form'])) {
                $_SESSION['company_form_old'] = array_intersect_key($_POST, array_flip(['name', 'sector', 'country', 'phone', 'admin_name', 'admin_email', 'is_demo']));
                redirect('company-create.php' . ($action === 'convert_request' ? '?request_id=' . $requestId : ''));
            }
            break;
        }
        Database::execute(
            "UPDATE company_requests SET status = 'converted', company_id = ?, updated_at = NOW() WHERE id = ?",
            [$res['company_id'], $requestId]
        );
        audit('company.request_converted', 'solicitud #' . $requestId . ' -> empresa #' . $res['company_id']);
        set_flash('success', 'Solicitud convertida. Empresa #' . $res['company_id'] . ' creada con su administrador.');
        redirect('company-overview.php?id=' . (int)$res['company_id']);

    // ---- Mover una solicitud por el flujo (nueva / en revisión / descartada) ----
    case 'request_status':
        if ($requestId <= 0) {
            set_flash('error', 'Solicitud no válida.');
            break;
        }
        $newStatus = $_POST['status'] ?? 'new';
        if (!in_array($newStatus, ['new', 'in_review', 'discarded'], true)) {
            set_flash('error', 'Estado de solicitud no válido.');
            break;
        }
        // Las notas solo se sobrescriben si el formulario las envia; de lo
        // contrario se conserva el seguimiento ya anotado por el proveedor.
        $sets    = 'status = ?, updated_at = NOW()';
        $params  = [$newStatus];
        if (array_key_exists('notes', $_POST)) {
            $sets   .= ', notes = ?';
            $params[] = trim((string)($_POST['notes'] ?? ''));
        }
        $params[] = $requestId;
        Database::execute("UPDATE company_requests SET $sets WHERE id = ?", $params);
        audit('company.request_status', 'solicitud #' . $requestId . ' -> ' . $newStatus);
        set_flash('success', 'Solicitud actualizada.');
        break;

    // ---- Suspender acceso (la empresa no puede entrar) ----
    case 'suspend':
        if ($companyId <= 0 || !Database::row('SELECT id FROM companies WHERE id = ?', [$companyId])) {
            set_flash('error', 'Empresa no encontrada.');
            break;
        }
        Database::execute("UPDATE companies SET status = 'suspended' WHERE id = ?", [$companyId]);
        audit('company.suspend', 'Suspensión por falta de pago: empresa #' . $companyId);
        set_flash('success', 'Acceso suspendido por falta de pago. Los datos de la empresa se conservan.');
        break;

    // ---- Reanudar acceso ----
    case 'resume':
        if ($companyId <= 0 || !Database::row('SELECT id FROM companies WHERE id = ?', [$companyId])) {
            set_flash('error', 'Empresa no encontrada.');
            break;
        }
        Database::execute("UPDATE companies SET status = 'active', activated_at = NOW() WHERE id = ?", [$companyId]);
        audit('company.resume', 'empresa #' . $companyId);
        set_flash('success', 'Acceso reactivado.');
        break;

    // ---- Cancelar / dar de baja ----
    case 'cancel':
        if ($companyId <= 0) {
            set_flash('error', 'Empresa no válida.');
            break;
        }
        $subId = (int)Database::value(
            "SELECT MAX(id) FROM subscriptions WHERE company_id = ? AND status IN ('trial','active','past_due')",
            [$companyId]
        );
        if ($subId > 0) {
            Database::execute("UPDATE subscriptions SET status = 'cancelled' WHERE id = ?", [$subId]);
        }
        Database::execute("UPDATE companies SET status = 'inactive' WHERE id = ?", [$companyId]);
        audit('company.cancel', 'empresa #' . $companyId);
        set_flash('success', 'Empresa dada de baja. Sus usuarios ya no pueden entrar.');
        break;

    // ---- Activar empresa ya aprovisionada (sin generar pagos ficticios) ----
    case 'activate':
        if ($companyId <= 0) {
            set_flash('error', 'Empresa no válida.');
            break;
        }
        $company = Database::row("SELECT * FROM companies WHERE id = ?", [$companyId]);
        if (!$company) {
            set_flash('error', 'Empresa no encontrada.');
            break;
        }
        Database::execute("UPDATE companies SET status = 'active', activated_at = NOW() WHERE id = ?", [$companyId]);
        audit('company.activate', 'empresa #' . $companyId);
        set_flash('success', 'Empresa activada. El administrador ya puede operar con normalidad.');
        break;

    // ---- Datos de contacto públicos ----
    case 'contact':
        set_setting('contact_email', trim((string)($_POST['contact_email'] ?? '')));
        set_setting('contact_phone', trim((string)($_POST['contact_phone'] ?? '')));
        set_setting('contact_address', trim((string)($_POST['contact_address'] ?? '')));
        audit('saas.contact', 'datos de contacto actualizados');
        set_flash('success', 'Datos de contacto guardados.');
        break;

    default:
        set_flash('error', 'Acción no reconocida.');
        break;
}

redirect('saas-admin.php');
