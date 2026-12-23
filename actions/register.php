<?php
/**
 * Procesa la solicitud de informacion de una empresa (POST a register.php).
 *
 * Modelo de negocio: la empresa NO se registra sola. Solo deja sus datos de
 * contacto en `company_requests`; no se crea ninguna empresa, ni usuario, ni
 * suscripcion. El super admin revisa la solicitud y aprovisiona el acceso.
 */
require_once __DIR__ . '/../includes/boot.php';

onboarding_ensure_schema();

/**
 * Normaliza los valores recibidos para volver a pintarlos tras un error,
 * sin permitir que escapen del conjunto permitido.
 */
function request_keep_values(array $post): array
{
    $interest = (string)($post['interest'] ?? '');
    $employees = (int)($post['employees_estimate'] ?? 0);
    $country   = (string)($post['country'] ?? '');

    return [
        'company_name'       => trim((string)($post['company_name'] ?? '')),
        'contact_name'       => trim((string)($post['contact_name'] ?? $post['name'] ?? '')),
        'email'              => trim((string)($post['email'] ?? '')),
        'phone'              => trim((string)($post['phone'] ?? '')),
        'country'            => in_array($country, request_country_options(), true) ? $country : '',
        'sector'             => trim((string)($post['sector'] ?? '')),
        'employees_estimate' => array_key_exists($employees, request_employee_range_options()) ? $employees : '',
        'interest'           => array_key_exists($interest, request_interest_options()) ? $interest : '',
        'message'            => trim((string)($post['message'] ?? '')),
    ];
}

/** Guarda los valores para repintarlos y devuelve a la pagina de origen. */
function request_fail(string $back, array $post, string $message): void
{
    set_flash('error', $message);
    set_flash('request_values', request_keep_values($post));
    redirect($back);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // `origin` indica desde que pagina publica se envio el formulario. El
    // ancla #formulario es obligatoria: el aviso de exito o de error se pinta
    // junto al formulario, asi que sin ella quien envia caeria al inicio de la
    // pagina y no veria la confirmacion.
    $origins = [
        'solicitar' => 'solicitar-informacion.php#formulario',
        'demo'      => 'solicitar-informacion.php?interes=demostracion#formulario',
    ];
    $origin = (string)($_POST['origin'] ?? '');
    $back   = $origins[$origin] ?? 'solicitar-informacion.php#formulario';

    require_csrf($back);
    if (!rate_limit('register', 5, 1800)) {
        request_fail($back, $_POST, 'Demasiados intentos desde tu conexión. Espera unos minutos.');
    }

    // Trampa para bots: los navegadores reales nunca rellenan este campo oculto.
    if (trim((string)($_POST['website'] ?? '')) !== '') {
        set_flash('success', 'Recibimos tu solicitud. Te contactaremos para darte el acceso.');
        redirect($back);
    }

    $values    = request_keep_values($_POST);
    $companyName = $values['company_name'];
    $email       = $values['email'];
    $name        = $values['contact_name'];
    $phone       = $values['phone'];
    $country     = $values['country'];
    $sector      = $values['sector'];
    $message     = $values['message'];
    $employees   = (int)($values['employees_estimate'] ?: 0);
    $interest    = $values['interest'];

    if ($companyName === '' || $email === '' || $name === '') {
        request_fail($back, $_POST, 'Completa el nombre de la empresa, tu nombre y tu correo.');
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        request_fail($back, $_POST, 'Escribe un correo válido para poder contactarte.');
    }
    if (mb_strlen($companyName) > 120 || mb_strlen($name) > 120 || mb_strlen($message) > 2000) {
        request_fail($back, $_POST, 'Revisa la longitud de los campos enviados.');
    }

    // Una solicitud abierta por el mismo correo se reutiliza en vez de duplicarse.
    try {
        $existing = Database::row(
            "SELECT id FROM company_requests WHERE email = ? AND status IN ('new','in_review') ORDER BY id DESC LIMIT 1",
            [$email]
        );
        if ($existing) {
            Database::execute(
                "UPDATE company_requests
                    SET company_name = ?, contact_name = ?, phone = ?, country = ?, sector = ?,
                        employees_estimate = ?, interest = ?, message = ?, updated_at = NOW()
                  WHERE id = ?",
                [$companyName, $name, $phone ?: null, $country ?: null, $sector ?: null,
                 $employees ?: null, $interest ?: null, $message ?: null, (int)$existing['id']]
            );
            $requestId = (int)$existing['id'];
        } else {
            $requestId = (int)Database::execute(
                "INSERT INTO company_requests
                    (company_name, contact_name, email, phone, country, sector, employees_estimate, interest, message, status)
                 VALUES (?,?,?,?,?,?,?,?,?, 'new')",
                [$companyName, $name, $email, $phone ?: null, $country ?: null, $sector ?: null,
                 $employees ?: null, $interest ?: null, $message ?: null]
            );
        }

        audit('company.request', $companyName . ' / ' . $email);
        // No se limpia el contador de rate limit a proposito: una persona
        // legitima tambien puede reenviar su solicitud y el limite debe contar
        // esos intentos. Las filas duplicadas las evita reutilizar la
        // solicitud abierta del mismo correo (arriba).
        set_flash('success', 'Recibimos tu solicitud. Te contactaremos para darte el acceso.');
        redirect($back);
    } catch (Exception $e) {
        set_flash('error', 'No se pudo enviar tu solicitud. Inténtalo de nuevo.');
        set_flash('request_values', $values);
        redirect($back);
    }
}

redirect('solicitar-informacion.php');
