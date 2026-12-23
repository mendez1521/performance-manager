<?php
/**
 * Migracion de la calificacion de entregas (nota por criterios + historial).
 *
 * Es idempotente: se puede ejecutar tantas veces como se quiera sin duplicar
 * tablas, columnas ni registros, y NO modifica ni elimina datos existentes.
 * Las aprobaciones anteriores sin calificacion se conservan tal cual
 * (final_score = NULL) y mantienen su aporte completo al desempeno.
 *
 * Uso:
 *   php database/migrate_deliverable_reviews.php
 *   (o abrirlo en el navegador: muestra el mismo reporte)
 */
error_reporting(E_ALL);

require_once __DIR__ . '/../includes/boot.php';

$isCli = (PHP_SAPI === 'cli' || PHP_SAPI === 'cli-server');
$log   = [];
$errs  = [];

function _mig_say($msg)
{
    global $isCli, $log;
    $log[] = $msg;
    if ($isCli) echo $msg . "\n";
}

/** ¿Existe la columna en la base actual? */
function _mig_column($table, $column)
{
    $row = Database::row(
        "SELECT COUNT(*) AS c FROM information_schema.columns
         WHERE table_schema = ? AND table_name = ? AND column_name = ?",
        [DB_NAME, $table, $column]
    );
    return $row && (int)$row['c'] > 0;
}

if (!Database::tableExists('deliverables')) {
    _mig_say('[!] No existe la tabla `deliverables`: no se ejecuta la migracion.');
    exit($isCli ? 1 : 0);
}

// ---- 1) Historial de revisiones ----
if (Database::tableExists('deliverable_reviews')) {
    _mig_say('[ok] Tabla `deliverable_reviews` ya existe (no se toca).');
} else {
    try {
        Database::execute(
            "CREATE TABLE IF NOT EXISTS deliverable_reviews (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                company_id INT UNSIGNED NOT NULL,
                deliverable_id INT UNSIGNED NOT NULL,
                reviewer_employee_id INT UNSIGNED,
                reviewer_user_id INT UNSIGNED,
                decision ENUM('aprobar','devolver') NOT NULL DEFAULT 'aprobar',
                attempt INT UNSIGNED NOT NULL DEFAULT 1,
                score_quality DECIMAL(5,2) NULL,
                score_compliance DECIMAL(5,2) NULL,
                score_punctuality DECIMAL(5,2) NULL,
                final_score DECIMAL(5,2) NULL,
                classification VARCHAR(20) NULL,
                feedback TEXT,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY dr_deliverable (deliverable_id),
                KEY dr_company (company_id),
                KEY dr_reviewer (reviewer_user_id),
                CONSTRAINT fk_dr_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
                CONSTRAINT fk_dr_deliverable FOREIGN KEY (deliverable_id) REFERENCES deliverables(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
        _mig_say('[ok] Tabla `deliverable_reviews` creada.');
    } catch (Exception $e) {
        $errs[] = 'No se pudo crear `deliverable_reviews`: ' . $e->getMessage();
    }
}

// ---- 2) Estado 'completada' (migracion historica del sistema) ----
if (_mig_column('deliverables', 'status')) {
    $col = Database::row("SHOW COLUMNS FROM deliverables LIKE 'status'");
    if ($col && isset($col['Type']) && stripos($col['Type'], "'completada'") === false) {
        try {
            Database::execute(
                "ALTER TABLE deliverables MODIFY COLUMN status ENUM('pendiente','entregado','aprobado','rechazado','completada') NOT NULL DEFAULT 'pendiente'"
            );
            _mig_say('[ok] Estado `completada` agregado al ENUM de deliverables.');
        } catch (Exception $e) {
            $errs[] = 'No se pudo actualizar el ENUM de status: ' . $e->getMessage();
        }
    } else {
        _mig_say('[ok] ENUM de `deliverables.status` ya incluye `completada`.');
    }
}

// ---- 3) Columnas de calificacion en deliverables ----
$cols = [
    'score_quality'     => "ALTER TABLE deliverables ADD COLUMN score_quality DECIMAL(5,2) NULL AFTER feedback",
    'score_compliance'  => "ALTER TABLE deliverables ADD COLUMN score_compliance DECIMAL(5,2) NULL AFTER score_quality",
    'score_punctuality' => "ALTER TABLE deliverables ADD COLUMN score_punctuality DECIMAL(5,2) NULL AFTER score_compliance",
    'final_score'       => "ALTER TABLE deliverables ADD COLUMN final_score DECIMAL(5,2) NULL AFTER score_punctuality",
    'classification'    => "ALTER TABLE deliverables ADD COLUMN classification VARCHAR(20) NULL AFTER final_score",
    'review_round'      => "ALTER TABLE deliverables ADD COLUMN review_round INT UNSIGNED NOT NULL DEFAULT 0 AFTER reviewed_at",
    'reviewer_user_id'  => "ALTER TABLE deliverables ADD COLUMN reviewer_user_id INT UNSIGNED NULL AFTER review_round",
];
foreach ($cols as $name => $sql) {
    if (_mig_column('deliverables', $name)) {
        _mig_say("[ok] Columna `deliverables.$name` ya existe.");
        continue;
    }
    try {
        Database::execute($sql);
        _mig_say("[ok] Columna `deliverables.$name` agregada.");
    } catch (Exception $e) {
        $errs[] = "No se pudo agregar `$name`: " . $e->getMessage();
    }
}

// ---- 4) Resumen (no modifica datos) ----
$approved       = (int)Database::value("SELECT COUNT(*) FROM deliverables WHERE status IN ('aprobado','completada')");
$approvedLegacy = (int)Database::value("SELECT COUNT(*) FROM deliverables WHERE status IN ('aprobado','completada') AND final_score IS NULL");
$pendingRev     = (int)Database::value("SELECT COUNT(*) FROM deliverables WHERE status = 'entregado'");
$reviews        = Database::tableExists('deliverable_reviews')
    ? (int)Database::value('SELECT COUNT(*) FROM deliverable_reviews')
    : 0;

_mig_say('');
_mig_say('--- Resumen (solo lectura) ---');
_mig_say("Entregas aprobadas: $approved");
_mig_say("  de ellas, aprobaciones anteriores sin calificacion: $approvedLegacy (mantienen su aporte completo)");
_mig_say("Entregas pendientes de revision: $pendingRev");
_mig_say("Revisiones registradas en el historial: $reviews");

if ($errs) {
    _mig_say('');
    foreach ($errs as $err) _mig_say('[ERROR] ' . $err);
    exit($isCli ? 1 : 0);
}

_mig_say('');
_mig_say('Migracion aplicada correctamente. No se modifico ni elimino ninguna aprobacion previa.');

if (!$isCli) {
    echo '<!doctype html><html lang="es"><meta charset="utf-8"><title>Migracion</title>';
    echo '<body style="font-family:system-ui;background:#f8fafc;padding:32px">';
    echo '<h1 style="font-size:20px">Migracion de calificacion de entregas</h1><pre style="background:#fff;padding:16px;border-radius:12px;border:1px solid #e2e8f0">';
    echo e(implode("\n", $log));
    echo '</pre></body></html>';
}