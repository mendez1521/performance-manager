<?php
/**
 * Procesa el formulario de nueva contraseña (POST a reset-password.php).
 * Valida el token, actualiza la contraseña del usuario y marca el token como usado.
 */
require_once __DIR__ . '/../includes/boot.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $token    = trim($_POST['token'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['password_confirmation'] ?? '';

    if ($token === '') {
        set_flash('error', 'El enlace de recuperación no es válido.');
        redirect('forgot-password.php');
    }

    $reset = Database::row(
        'SELECT * FROM password_resets
         WHERE token = ? AND used_at IS NULL AND expires_at > NOW()',
        [$token]
    );
    if (!$reset) {
        set_flash('error', 'El enlace de recuperación es inválido o ha expirado.');
        redirect('forgot-password.php');
    }

    if (strlen($password) < 8) {
        set_flash('error', 'La contraseña debe tener al menos 8 caracteres.');
        redirect('reset-password.php?token=' . urlencode($token));
    }
    if ($password !== $confirm) {
        set_flash('error', 'Las contraseñas no coinciden.');
        redirect('reset-password.php?token=' . urlencode($token));
    }

    try {
        $oldHash = Database::value('SELECT password FROM users WHERE email=?', [$reset['email']]);
        if ($oldHash && password_verify($password, $oldHash)) {
            set_flash('error', 'Elige una contraseña diferente de la actual.');
            redirect('reset-password.php?token=' . urlencode($token));
        }
        Database::execute(
            'UPDATE users SET password = ?, must_change_password=0 WHERE email = ?',
            [password_hash($password, PASSWORD_DEFAULT), $reset['email']]
        );
        // Marcar el token como usado
        Database::execute('UPDATE password_resets SET used_at = NOW() WHERE id = ?', [$reset['id']]);
        audit('password.reset', $reset['email']);

        set_flash('success', 'Tu contraseña fue actualizada. Ya puedes iniciar sesión.');
        redirect('login.php');
    } catch (Exception $e) {
        set_flash('error', 'No se pudo actualizar la contraseña.');
        redirect('reset-password.php?token=' . urlencode($token));
    }
}

redirect('forgot-password.php');
