-- Ejecutar después de desplegar el código compatible con hashes.
-- Conserva los enlaces existentes y puede ejecutarse más de una vez.
UPDATE password_resets
SET token = CONCAT('sha256:', SHA2(token, 256))
WHERE CHAR_LENGTH(token) = 64 AND token REGEXP '^[0-9a-f]{64}$';
