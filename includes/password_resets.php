<?php
/** Los enlaces nuevos guardan solo el hash. Se aceptan tokens antiguos hasta su vencimiento. */
function pm_reset_token_hash(string $token): string {
    return 'sha256:' . hash('sha256', $token);
}

function pm_find_password_reset(string $token, bool $lock = false): ?array {
    if (!preg_match('/\A[a-f0-9]{64}\z/D', $token)) return null;
    $sql = 'SELECT * FROM password_resets WHERE token IN (?, ?)
            AND used_at IS NULL AND expires_at > NOW() LIMIT 1';
    if ($lock) $sql .= ' FOR UPDATE';
    return Database::row($sql, [pm_reset_token_hash($token), $token]);
}
