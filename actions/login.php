<?php
/**
 * Procesa el formulario de inicio de sesión (POST a login.php).
 */
require_once __DIR__ . '/../includes/boot.php';
require_once __DIR__ . '/../includes/auth_attempts.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (!rate_limit('login', 5, 300)) {
        $wait = rate_limit_cooldown('login', 5, 300);
        set_flash('error', 'Demasiados intentos. Espera ' . $wait . ' segundos e inténtalo de nuevo.');
        redirect('login.php');
    }

    if ($email === '' || $password === '') {
        set_flash('error', 'Completa todos los campos.');
        redirect('login.php');
    }

    pm_guard_attempt('login', $email);
    if (attempt_login($email, $password)) {
        try {
            pm_clear_login_attempts(Database::getInstance()->getPdo(), $email);
        } catch (PDOException $error) {
            error_log('Performance Manager: login counter reset deferred');
        }
        rate_limit_clear('login');
        audit('login', $email);
        $user = current_user();
        if ($user && (int)$user['is_super_admin'] === 1) {
            redirect('saas-admin.php');
        }
        redirect('dashboard.php');
    }

    // El acceso puede estar bloqueado por el estado de la empresa (no por la clave).
    $reason = login_blocked_reason();
    if ($reason !== '') {
        set_flash('error', $reason);
    } else {
        set_flash('error', 'Credenciales incorrectas. Verifica tu correo y contraseña.');
    }
    redirect('login.php');
}

redirect('login.php');
