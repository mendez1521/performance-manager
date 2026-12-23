<?php
/**
 * Reenvía el correo de verificación (POST desde verify.php).
 */
require_once __DIR__ . '/../includes/boot.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('verify.php');
}

require_csrf();

if (!rate_limit('resend_verify', 5, 1800)) {
    set_flash('error', 'Demasiados reenvíos de verificación. Espera unos minutos.');
    redirect('verify.php');
}

$email = trim($_POST['email'] ?? '');
if ($email === '') {
    set_flash('error', 'No se pudo determinar el correo a verificar.');
    redirect('verify.php');
}

$user = Database::row('SELECT id, name, email, email_verified_at FROM users WHERE email = ?', [$email]);
if (!$user) {
    set_flash('error', 'No encontramos ningún usuario con ese correo.');
    redirect('verify.php');
}
if ($user['email_verified_at']) {
    set_flash('success', 'Tu correo ya está verificado. Puedes iniciar sesión.');
    redirect('login.php');
}

// Generar token y eliminar tokens anteriores del usuario
$token = bin2hex(random_bytes(32));
Database::execute('DELETE FROM email_verifications WHERE user_id = ?', [(int)$user['id']]);
Database::execute(
    "INSERT INTO email_verifications (user_id, token, expires_at) VALUES (?,?, DATE_ADD(NOW(), INTERVAL 60 MINUTE))",
    [(int)$user['id'], $token]
);

$verifyUrl = base_url('verify-email.php?token=' . $token);
if (app_locale() === 'en') {
    $subject = 'Verify your email - ' . APP_NAME;
    $body = "Hello " . $user['name'] . ",\n\n"
          . "Verify your email address to activate your account.\n\n"
          . "Use this link:\n" . $verifyUrl . "\n\n"
          . "This link expires in 60 minutes. If you did not request verification, ignore this email.";
} elseif (app_locale() === 'fr') {
    $subject = 'Vérifiez votre adresse e-mail - ' . APP_NAME;
    $body = "Bonjour " . $user['name'] . ",\n\n"
          . "Vérifiez votre adresse e-mail pour activer votre compte.\n\n"
          . "Utilisez ce lien :\n" . $verifyUrl . "\n\n"
          . "Ce lien expire dans 60 minutes. Si vous n’avez pas demandé cette vérification, ignorez cet e-mail.";
} else {
    $subject = 'Verifica tu correo - ' . APP_NAME;
    $body = "Hola " . $user['name'] . ",\n\n"
          . "Verifica tu dirección de correo electrónico para activar tu cuenta.\n\n"
          . "Haz clic en el siguiente enlace:\n" . $verifyUrl . "\n\n"
          . "Este enlace expira en 60 minutos. Si no solicitaste esta verificación, ignora este correo.";
}

$sent = @mail($user['email'], $subject, $body, "From: no-reply@" . preg_replace('/^https?:\/\//', '', APP_URL) . "\r\nContent-Type: text/plain; charset=UTF-8");

if ($sent) {
    set_flash('success', 'Correo de verificación reenviado a ' . $user['email'] . '.');
} else {
    set_flash('error', 'No se pudo enviar el correo. Verifica la configuración de envío.');
}
redirect('verify.php?email=' . urlencode($user['email']));
