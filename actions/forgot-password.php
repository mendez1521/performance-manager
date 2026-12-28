<?php
/**
 * Procesa la solicitud de restablecimiento de contraseña (POST a forgot-password.php).
 * Genera un token, lo guarda en password_resets (expira en 60 min) y envía
 * el enlace de recuperación por correo.
 * Muestra siempre el mismo mensaje (seguridad: no revela si el email existe).
 */
require_once __DIR__ . '/../includes/boot.php';
require_once __DIR__ . '/../includes/auth_attempts.php';
require_once __DIR__ . '/../includes/password_resets.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    if (!rate_limit('forgot', 3, 900)) {
        $wait = rate_limit_cooldown('forgot', 3, 900);
        set_flash('error', 'Demasiadas solicitudes. Espera ' . $wait . ' segundos e inténtalo de nuevo.');
        redirect('forgot-password.php');
    }

    $email = trim($_POST['email'] ?? '');

    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        set_flash('error', 'Introduce un correo electrónico válido.');
        redirect('forgot-password.php');
    }

    pm_guard_attempt('forgot', $email);
    if (str_ends_with(strtolower($email), '.pm.local')) {
        set_flash('success', 'Ese usuario es interno de Performance Manager. Para cambiar su contraseña, contacta al administrador de tu empresa o al proveedor.');
        redirect('forgot-password.php');
    }

    $user = Database::row('SELECT id, name FROM users WHERE email = ?', [$email]);

    if ($user) {
        $token = bin2hex(random_bytes(32));

        // Invalidar tokens anteriores del mismo email
        Database::execute('DELETE FROM password_resets WHERE email = ?', [$email]);
        // La expiración se calcula en SQL con NOW() para mantener coherencia
        // con la validación (expires_at > NOW()) sin depender de la zona horaria de PHP.
        Database::execute(
            'INSERT INTO password_resets (email, token, expires_at) VALUES (?,?, DATE_ADD(NOW(), INTERVAL 60 MINUTE))',
            [$email, pm_reset_token_hash($token)]
        );

        $resetUrl = base_url('reset-password.php?token=' . urlencode($token));
        if (app_locale() === 'en') {
            $subject = 'Reset your password - ' . APP_NAME;
            $body = "Hello " . $user['name'] . ",\n\n"
                  . "We received a request to reset your account password.\n"
                  . "Use this link to create a new password (valid for 60 minutes):\n\n"
                  . $resetUrl . "\n\n"
                  . "If you did not request this change, ignore this email.\n\n"
                  . "— The " . APP_NAME . " team";
        } elseif (app_locale() === 'fr') {
            $subject = 'Réinitialisez votre mot de passe - ' . APP_NAME;
            $body = "Bonjour " . $user['name'] . ",\n\n"
                  . "Nous avons reçu une demande de réinitialisation du mot de passe de votre compte.\n"
                  . "Utilisez ce lien pour créer un nouveau mot de passe (valable 60 minutes) :\n\n"
                  . $resetUrl . "\n\n"
                  . "Si vous n’êtes pas à l’origine de cette demande, ignorez cet e-mail.\n\n"
                  . "— L’équipe " . APP_NAME;
        } else {
            $subject  = 'Restablece tu contraseña - ' . APP_NAME;
            $body     = "Hola " . $user['name'] . ",\n\n"
                      . "Recibimos una solicitud para restablecer la contraseña de tu cuenta.\n"
                      . "Haz clic en el siguiente enlace para crear una nueva contraseña (válido por 60 minutos):\n\n"
                      . $resetUrl . "\n\n"
                      . "Si no solicitaste este cambio, ignora este correo.\n\n"
                      . "— Equipo de " . APP_NAME;
        }

        $headers = "From: no-reply@" . parse_url(APP_URL, PHP_URL_HOST) . "\r\n"
                 . "Content-Type: text/plain; charset=UTF-8\r\n";

        @mail($email, $subject, $body, $headers);
    }

    set_flash('success', 'Si el correo existe, hemos enviado un enlace para restablecer tu contraseña. Revisa tu bandeja de entrada.');
    redirect('forgot-password.php');
}

redirect('forgot-password.php');
