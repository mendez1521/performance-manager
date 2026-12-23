<?php
/** Registro de sesiones para administradores; nunca guarda contraseñas ni contenido visitado. */
function access_activity_ready(): bool {
    static $ready = null;
    if ($ready === null) $ready = Database::tableExists('user_access_sessions');
    return $ready;
}

function access_activity_start(array $user): void {
    if (!access_activity_ready()) return;
    $token = bin2hex(random_bytes(24));
    Database::execute('INSERT INTO user_access_sessions (session_token,user_id,company_id,started_at,last_seen_at) VALUES (?,?,?,NOW(),NOW())',
        [$token, (int)$user['id'], !empty($user['company_id']) ? (int)$user['company_id'] : null]);
    $_SESSION['activity_session_token'] = $token;
    $_SESSION['activity_last_touch'] = time();
}

function access_activity_touch(): void {
    if (empty($_SESSION['activity_session_token']) || !access_activity_ready()) return;
    if (time() - (int)($_SESSION['activity_last_touch'] ?? 0) < 60) return;
    Database::execute('UPDATE user_access_sessions SET last_seen_at=NOW() WHERE session_token=? AND user_id=? AND ended_at IS NULL',
        [$_SESSION['activity_session_token'], (int)($_SESSION['user_id'] ?? 0)]);
    $_SESSION['activity_last_touch'] = time();
}

function access_activity_end(): void {
    if (empty($_SESSION['activity_session_token']) || !access_activity_ready()) return;
    Database::execute('UPDATE user_access_sessions SET last_seen_at=NOW(), ended_at=NOW() WHERE session_token=? AND user_id=? AND ended_at IS NULL',
        [$_SESSION['activity_session_token'], (int)($_SESSION['user_id'] ?? 0)]);
}
