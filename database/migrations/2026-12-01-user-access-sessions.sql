-- Ejecutar una vez en la base de datos existente; no borra usuarios ni sesiones anteriores.
CREATE TABLE IF NOT EXISTS user_access_sessions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    session_token CHAR(48) NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    company_id INT UNSIGNED NULL,
    started_at DATETIME NOT NULL,
    last_seen_at DATETIME NOT NULL,
    ended_at DATETIME NULL,
    UNIQUE KEY uq_access_session_token (session_token),
    KEY idx_access_company_started (company_id, started_at),
    KEY idx_access_user_started (user_id, started_at),
    KEY idx_access_live (company_id, ended_at, last_seen_at),
    CONSTRAINT fk_access_session_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
