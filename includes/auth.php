<?php
/**
 * AutenticaciÃ³n y estado de sesiÃ³n.
 */
require_once __DIR__ . '/functions.php';

/** Devuelve el usuario logueado (array) o null. */
function current_user() {
    if (empty($_SESSION['user_id'])) return null;
    return Database::row('SELECT * FROM users WHERE id = ?', [$_SESSION['user_id']]);
}

/** Bloquea el acceso si no hay sesiÃ³n; redirige a login. */
function require_login() {
    if (empty($_SESSION['user_id'])) {
        redirect('login.php');
        return;
    }
    // Si la empresa fue suspendida o cancelada despues de iniciar sesion, se corta.
    // El super admin de plataforma opera fuera de cualquier empresa: no se le corta.
    $user = current_user();
    if (!$user || empty($user['is_active'])) { unset($_SESSION['user_id'], $_SESSION['active_assignment_id']); redirect('login.php'); }
    if (isset($_SESSION['auth_password_hash']) && !hash_equals((string)$_SESSION['auth_password_hash'], (string)$user['password'])) {
        logout();
        session_start();
        set_flash('error', 'Tu contraseña cambió. Inicia sesión con la nueva contraseña.');
        redirect('login.php');
    }
    $_SESSION['auth_password_hash'] = (string)$user['password'];
    // Renew the eight-hour cookie while the user is active. This avoids an
    // unexpected sign-out during long reviews or file submissions.
    if (PHP_SAPI !== 'cli' && !headers_sent() && time() - (int)($_SESSION['cookie_last_refresh'] ?? 0) >= 300) {
        $cookie = session_get_cookie_params();
        setcookie(session_name(), session_id(), [
            'expires' => time() + 28800,
            'path' => $cookie['path'], 'domain' => $cookie['domain'],
            'secure' => $cookie['secure'], 'httponly' => $cookie['httponly'],
            'samesite' => $cookie['samesite'] ?? 'Lax',
        ]);
        $_SESSION['cookie_last_refresh'] = time();
    }
    active_employee_assignment();
    try { access_activity_touch(); } catch (Throwable $error) { error_log('Access activity touch failed: ' . $error->getMessage()); }
    if ($user && empty($user['is_super_admin']) && !empty($user['company_id'])) {
        $access = company_access_status((int)$user['company_id']);
        if ($access['blocked']) {
            unset($_SESSION['user_id']);
            session_regenerate_id(true);
            $_SESSION['login_blocked'] = $access['status'];
            redirect('login.php');
        }
    }
}

/** Bloquea el acceso si el usuario no es Super Admin. */
function require_super_admin() {
    require_login();
    $user = current_user();
    if (!$user || (int)$user['is_super_admin'] !== 1) {
        redirect('dashboard.php');
    }
}

/** Intenta iniciar sesiÃ³n. Devuelve true si OK, false si falla. */
function attempt_login($email, $password) {
    $user = Database::row('SELECT * FROM users WHERE email = ?', [$email]);
    if (!$user) return false;
    if (!password_verify($password, $user['password'])) return false;
    if ((int)$user['is_active'] !== 1) return false;

    // Las empresas las creamos nosotros: el estado de la empresa gobierna el acceso.
    // 'suspended' e 'inactive' no pueden entrar; 'pending' y 'trial' si.
    // El super admin de plataforma no depende del estado de ninguna empresa.
    if (empty($user['is_super_admin']) && !empty($user['company_id'])) {
        $access = company_access_status((int)$user['company_id']);
        if ($access['blocked']) {
            $_SESSION['login_blocked'] = $access['status'];
            return false;
        }
        unset($_SESSION['login_blocked']);
    }

    $_SESSION['user_id'] = (int)$user['id'];
    $_SESSION['auth_password_hash'] = (string)$user['password'];
    unset($_SESSION['active_assignment_id']);
    session_regenerate_id(true);
    $_SESSION['pm_intro_token'] = bin2hex(random_bytes(8));

    // Si nunca habÃ­a iniciado sesiÃ³n, mostrar el tour de bienvenida tras el primer login.
    $isFirstLogin = ($user['last_login_at'] === null);
    $_SESSION['pm_password_check'] = true;
    if (!$isFirstLogin || array_key_exists('must_change_password', $user)) Database::execute('UPDATE users SET last_login_at = NOW() WHERE id = ?', [$user['id']]);
    try { access_activity_start($user); } catch (Throwable $error) { error_log('Access activity start failed: ' . $error->getMessage()); }
    if ($isFirstLogin) { $_SESSION['show_tour'] = true; }
    return true;
}

/** Motivo por el que se rechazÃ³ el Ãºltimo inicio de sesiÃ³n, si aplica. */
function login_blocked_reason() {
    $status = $_SESSION['login_blocked'] ?? null;
    if (!$status) return '';
    unset($_SESSION['login_blocked']);
    if ($status === 'suspended') {
        return 'Tu empresa esta suspendida temporalmente. Contacta a tu administrador para reactivarla.';
    }
    return 'El acceso de tu empresa fue dado de baja. Contacta a tu administrador.';
}

/** Cierra la sesiÃ³n. */
function logout() {
    try { access_activity_end(); } catch (Throwable $error) { error_log('Access activity end failed: ' . $error->getMessage()); }
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
}
