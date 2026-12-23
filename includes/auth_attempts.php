<?php
// Shared across sessions. Never store passwords, raw addresses or session IDs.
function pm_attempt_key(string $action, string $email = ''): string {
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    return hash('sha256', $action . "\0" . $ip . "\0" . strtolower(trim($email)));
}

function pm_attempt_wait(PDO $db, string $action, string $email): int {
    [$limit, $seconds, $networkLimit] = match ($action) {
        'login' => [5, 300, 60],
        'forgot' => [3, 900, 30],
    };
    // Always acquire the network row first. Only reserve a slot if both allow it.
    $network = pm_attempt_key($action);
    $person = pm_attempt_key($action, $email);
    $db->beginTransaction();
    try {
        $reserve = $db->prepare('INSERT INTO auth_attempt_windows (bucket, attempts, expires_at)
            VALUES (?, 1, UNIX_TIMESTAMP() + ?)
            ON DUPLICATE KEY UPDATE
              attempts = IF(expires_at <= UNIX_TIMESTAMP(), 1, attempts + 1),
              expires_at = IF(expires_at <= UNIX_TIMESTAMP(), UNIX_TIMESTAMP() + ?, expires_at)');
        $read = $db->prepare('SELECT attempts, CAST(expires_at AS SIGNED) - UNIX_TIMESTAMP() AS remaining
            FROM auth_attempt_windows WHERE bucket = ? FOR UPDATE');
        foreach ([$network => $networkLimit, $person => $limit] as $key => $max) {
            $reserve->execute([$key, $seconds, $seconds]);
            $read->execute([$key]);
            $row = $read->fetch(PDO::FETCH_ASSOC);
            $read->closeCursor();
            if ($row['attempts'] > $max) {
                $db->rollBack();
                return max(1, (int)$row['remaining']);
            }
        }
        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        throw $error;
    }
    if (random_int(1, 50) === 1) {
        try {
            $db->exec('DELETE FROM auth_attempt_windows WHERE expires_at <= UNIX_TIMESTAMP() LIMIT 200');
        } catch (PDOException $error) {
            error_log('Performance Manager: attempt cleanup deferred');
        }
    }
    return 0;
}

function pm_guard_attempt(string $action, string $email): void {
    try {
        $wait = pm_attempt_wait(Database::getInstance()->getPdo(), $action, $email);
    } catch (PDOException $error) {
        Database::unavailable('attempt counter');
    }
    if ($wait === 0) return;
    set_flash('error', match (app_locale()) {
        'es' => "Demasiadas solicitudes. Vuelve a intentarlo en $wait segundos.",
        'fr' => "Trop de demandes. Réessayez dans $wait secondes.",
        default => "Too many requests. Try again in $wait seconds.",
    });
    redirect($action === 'login' ? 'login.php' : 'forgot-password.php');
}

function pm_clear_login_attempts(PDO $db, string $email): void {
    // A successful login should not consume a shared office's quota.
    $db->beginTransaction();
    try {
        $db->prepare('UPDATE auth_attempt_windows SET attempts = attempts - 1 WHERE bucket = ? AND attempts > 0')
            ->execute([pm_attempt_key('login')]);
        $db->prepare('DELETE FROM auth_attempt_windows WHERE bucket = ?')
            ->execute([pm_attempt_key('login', $email)]);
        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        throw $error;
    }
}
