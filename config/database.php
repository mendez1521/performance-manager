<?php
/**
 * Conexión a la base de datos (PDO) y helpers de consulta.
 */
require_once __DIR__ . '/config.php';

class Database {
    private static $instance = null;
    private $pdo;

    private function __construct() {
        $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4';
        try {
            $this->pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        } catch (PDOException $e) {
            self::unavailable('connection');
        }
    }

    public static function unavailable(string $operation) {
        error_log('Performance Manager: database unavailable (' . $operation . ')');
        if (PHP_SAPI === 'cli') {
            fwrite(STDERR, "Database unavailable.\n");
            exit(1);
        }
        http_response_code(503);
        header('Cache-Control: no-store');
        header('Retry-After: 60');
        header('Content-Type: text/plain; charset=UTF-8');
        // Reading a signed-in user's locale can itself require the database.
        exit(match ($_COOKIE['pm_language_v3'] ?? $_COOKIE['pm_locale'] ?? 'en') {
            'es' => 'Servicio temporalmente no disponible. Inténtalo en un minuto.',
            'fr' => 'Service temporairement indisponible. Réessayez dans une minute.',
            default => 'Service temporarily unavailable. Please try again in one minute.',
        });
    }

    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new Database();
        }
        return self::$instance;
    }

    public function getPdo() {
        return $this->pdo;
    }

    /** Ejecuta una consulta SELECT y devuelve todas las filas. */
    public static function query($sql, $params = []) {
        $pdo = self::getInstance()->getPdo();
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /** Ejecuta una consulta SELECT y devuelve una sola fila. */
    public static function row($sql, $params = []) {
        $rows = self::query($sql, $params);
        return $rows[0] ?? null;
    }

    /** Devuelve un solo valor (primer campo de la primera fila). */
    public static function value($sql, $params = []) {
        $row = self::row($sql, $params);
        return $row ? reset($row) : null;
    }

    /** Ejecuta INSERT/UPDATE/DELETE y devuelve el id insertado o filas afectadas. */
    public static function execute($sql, $params = []) {
        $pdo = self::getInstance()->getPdo();
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        // Devuelve el último id insertado si existe inserción
        try {
            return $pdo->lastInsertId();
        } catch (PDOException $e) {
            return $stmt->rowCount();
        }
    }

    /** Inicia una transaccion (agrupa operaciones relacionadas: revision + tarea). */
    public static function begin() {
        $pdo = self::getInstance()->getPdo();
        if (!$pdo->inTransaction()) $pdo->beginTransaction();
    }

    /** Confirma la transaccion en curso. */
    public static function commit() {
        $pdo = self::getInstance()->getPdo();
        if ($pdo->inTransaction()) $pdo->commit();
    }

    /** Revierte la transaccion en curso (deja todo como estaba). */
    public static function rollback() {
        $pdo = self::getInstance()->getPdo();
        if ($pdo->inTransaction()) $pdo->rollBack();
    }

    /** Escapa / devuelve si una tabla existe. */
    public static function tableExists($table) {
        $row = self::row(
            "SELECT COUNT(*) AS c FROM information_schema.tables WHERE table_schema = ? AND table_name = ?",
            [DB_NAME, $table]
        );
        return ($row && $row['c'] > 0);
    }
}
