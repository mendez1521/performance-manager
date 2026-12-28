<?php
/**
 * Procesa el formulario de nueva contraseña (POST a reset-password.php).
 * Valida el token, actualiza la contraseña del usuario y marca el token como usado.
 */
require_once __DIR__ . '/../includes/boot.php';
require_once __DIR__ . '/../includes/password_resets.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $token    = is_string($_POST['token'] ?? null) ? trim($_POST['token']) : '';
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $confirm  = is_string($_POST['password_confirmation'] ?? null) ? $_POST['password_confirmation'] : '';

    if ($token === '') {
        set_flash('error', 'El enlace de recuperación no es válido.');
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
        Database::begin();
        // El bloqueo impide consumir el mismo enlace en dos solicitudes simultáneas.
        $reset = pm_find_password_reset($token, true);
        if (!$reset) {
            Database::rollback();
            set_flash('error', 'El enlace de recuperación es inválido o ha expirado.');
            redirect('forgot-password.php');
        }
        $user = Database::row('SELECT id, password FROM users WHERE email = ? FOR UPDATE', [$reset['email']]);
        if (!$user) {
            Database::rollback();
            set_flash('error', 'El enlace de recuperación es inválido o ha expirado.');
            redirect('forgot-password.php');
        }
        if (password_verify($password, $user['password'])) {
            Database::rollback();
            set_flash('error', 'Elige una contraseña diferente de la actual.');
            redirect('reset-password.php?token=' . urlencode($token));
        }
        Database::execute(
            'UPDATE users SET password = ?, must_change_password=0 WHERE id = ?',
            [password_hash($password, PASSWORD_DEFAULT), $user['id']]
        );
        Database::execute('UPDATE password_resets SET used_at = NOW() WHERE id = ?', [$reset['id']]);
        Database::commit();
    } catch (Throwable $e) {
        Database::rollback();
        error_log('Performance Manager: password reset failed');
        set_flash('error', 'No se pudo actualizar la contraseña.');
        redirect('reset-password.php?token=' . urlencode($token));
    }
    audit('password.reset', $reset['email']);
    set_flash('success', 'Tu contraseña fue actualizada. Ya puedes iniciar sesión.');
    redirect('login.php');
}

redirect('forgot-password.php');
