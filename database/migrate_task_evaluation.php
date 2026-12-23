<?php
/**
 * Migracion de la evaluacion de tareas (criterios verificables + rubrica + historial).
 *
 * Es idempotente: puede ejecutarse tantas veces como se quiera sin duplicar
 * tablas, columnas ni registros, y NO modifica ni elimina datos existentes.
 * Las aprobaciones anteriores sin calificacion se conservan tal cual
 * (final_score = NULL) y mantienen su aporte completo al desempeno.
 *
 * Uso:
 *   php database/migrate_task_evaluation.php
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

function _mig_column($table, $column)
{
    $row = Database::row(
        "SELECT COUNT(*) AS c FROM information_schema.columns
         WHERE table_schema = ? AND table_name = ? AND column_name = ?",
        [DB_NAME, $table, $column]
    );
    return $row && (int)$row['c'] > 0;
}

function _mig_table($table)
{
    return Database::tableExists($table);
}

if (!_mig_table('tasks') || !_mig_table('deliverables')) {
    _mig_say('[!] Faltan las tablas base `tasks`/`deliverables`: no se ejecuta la migracion.');
    exit($isCli ? 1 : 0);
}

// ---- 1) Requisitos / criterios de aceptacion por tarea ----
if (_mig_table('task_requirements')) {
    _mig_say('[ok] Tabla `task_requirements` ya existe (no se toca).');
} else {
    try {
        Database::execute(
            "CREATE TABLE IF NOT EXISTS task_requirements (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                company_id INT UNSIGNED NOT NULL,
                task_id INT UNSIGNED NOT NULL,
                label VARCHAR(200) NOT NULL,
                description VARCHAR(500) NULL,
                is_required TINYINT(1) NOT NULL DEFAULT 0,
                evidence_expected VARCHAR(300) NULL,
                sort_order INT NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY tr_task (task_id),
                KEY tr_company (company_id),
                CONSTRAINT fk_tr_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
                CONSTRAINT fk_tr_task FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
        _mig_say('[ok] Tabla `task_requirements` creada.');
    } catch (Exception $e) {
        $errs[] = 'No se pudo crear `task_requirements`: ' . $e->getMessage();
    }
}

// ---- 2) Historial de cambios de alcance / fecha ----
if (_mig_table('task_scope_changes')) {
    _mig_say('[ok] Tabla `task_scope_changes` ya existe (no se toca).');
} else {
    try {
        Database::execute(
            "CREATE TABLE IF NOT EXISTS task_scope_changes (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                company_id INT UNSIGNED NOT NULL,
                task_id INT UNSIGNED NOT NULL,
                field_name VARCHAR(40) NOT NULL,
                old_value TEXT NULL,
                new_value TEXT NULL,
                reason VARCHAR(300) NULL,
                changed_by_user_id INT UNSIGNED NULL,
                authorized_by_user_id INT UNSIGNED NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY tsc_task (task_id),
                KEY tsc_company (company_id),
                CONSTRAINT fk_tsc_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
                CONSTRAINT fk_tsc_task FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
        _mig_say('[ok] Tabla `task_scope_changes` creada.');
    } catch (Exception $e) {
        $errs[] = 'No se pudo crear `task_scope_changes`: ' . $e->getMessage();
    }
}

// ---- 3) Verificacion de requisitos por revision ----
if (_mig_table('deliverable_review_requirements')) {
    _mig_say('[ok] Tabla `deliverable_review_requirements` ya existe (no se toca).');
} else {
    try {
        Database::execute(
            "CREATE TABLE IF NOT EXISTS deliverable_review_requirements (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                company_id INT UNSIGNED NOT NULL,
                review_id INT UNSIGNED NOT NULL,
                requirement_id INT UNSIGNED NULL,
                label VARCHAR(200) NULL,
                is_required TINYINT(1) NOT NULL DEFAULT 0,
                status ENUM('cumple','parcial','no_cumple') NOT NULL DEFAULT 'cumple',
                note VARCHAR(300) NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY drr_review (review_id),
                KEY drr_company (company_id),
                CONSTRAINT fk_drr_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
                CONSTRAINT fk_drr_review FOREIGN KEY (review_id) REFERENCES deliverable_reviews(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
        _mig_say('[ok] Tabla `deliverable_review_requirements` creada.');
    } catch (Exception $e) {
        $errs[] = 'No se pudo crear `deliverable_review_requirements`: ' . $e->getMessage();
    }
}

// ---- 4) Columnas de definicion de la tarea ----
$taskCols = [
    'acceptance_criteria' => "ALTER TABLE tasks ADD COLUMN acceptance_criteria TEXT NULL AFTER description",
    'evidence_notes'      => "ALTER TABLE tasks ADD COLUMN evidence_notes TEXT NULL AFTER acceptance_criteria",
];
foreach ($taskCols as $name => $sql) {
    if (_mig_column('tasks', $name)) {
        _mig_say("[ok] Columna `tasks.$name` ya existe.");
        continue;
    }
    try {
        Database::execute($sql);
        _mig_say("[ok] Columna `tasks.$name` agregada.");
    } catch (Exception $e) {
        $errs[] = "No se pudo agregar `tasks.$name`: " . $e->getMessage();
    }
}

// ---- 5) Columnas de plazos / tipo de evaluacion en deliverables ----
$delCols = [
    'original_due_date'   => "ALTER TABLE deliverables ADD COLUMN original_due_date DATE NULL AFTER due_date",
    'correction_due_date' => "ALTER TABLE deliverables ADD COLUMN correction_due_date DATE NULL AFTER original_due_date",
    'evaluation_kind'     => "ALTER TABLE deliverables ADD COLUMN evaluation_kind VARCHAR(20) NULL AFTER classification",
    'methodology'         => "ALTER TABLE deliverables ADD COLUMN methodology TEXT NULL AFTER evaluation_kind",
];
foreach ($delCols as $name => $sql) {
    if (_mig_column('deliverables', $name)) {
        _mig_say("[ok] Columna `deliverables.$name` ya existe.");
        continue;
    }
    try {
        Database::execute($sql);
        _mig_say("[ok] Columna `deliverables.$name` agregada.");
    } catch (Exception $e) {
        $errs[] = "No se pudo agregar `deliverables.$name`: " . $e->getMessage();
    }
}

// ---- 6) Columnas nuevas del historial de revisiones ----
if (_mig_table('deliverable_reviews')) {
    $revCols = [
        'evidence_score'         => "ALTER TABLE deliverable_reviews ADD COLUMN evidence_score DECIMAL(5,2) NULL AFTER score_punctuality",
        'level_compliance'       => "ALTER TABLE deliverable_reviews ADD COLUMN level_compliance VARCHAR(20) NULL AFTER evidence_score",
        'level_quality'          => "ALTER TABLE deliverable_reviews ADD COLUMN level_quality VARCHAR(20) NULL AFTER level_compliance",
        'level_evidence'         => "ALTER TABLE deliverable_reviews ADD COLUMN level_evidence VARCHAR(20) NULL AFTER level_quality",
        'methodology'            => "ALTER TABLE deliverable_reviews ADD COLUMN methodology TEXT NULL AFTER classification",
        'punctuality_applicable' => "ALTER TABLE deliverable_reviews ADD COLUMN punctuality_applicable TINYINT(1) NOT NULL DEFAULT 1 AFTER methodology",
        'punctuality_basis'      => "ALTER TABLE deliverable_reviews ADD COLUMN punctuality_basis VARCHAR(40) NULL AFTER punctuality_applicable",
        'late_days'              => "ALTER TABLE deliverable_reviews ADD COLUMN late_days DECIMAL(6,2) NULL AFTER punctuality_basis",
        'review_wait_days'       => "ALTER TABLE deliverable_reviews ADD COLUMN review_wait_days DECIMAL(6,2) NULL AFTER late_days",
        'due_date_snapshot'      => "ALTER TABLE deliverable_reviews ADD COLUMN due_date_snapshot DATE NULL AFTER review_wait_days",
        'correction_due_date'    => "ALTER TABLE deliverable_reviews ADD COLUMN correction_due_date DATE NULL AFTER due_date_snapshot",
        'provisional'            => "ALTER TABLE deliverable_reviews ADD COLUMN provisional TINYINT(1) NOT NULL DEFAULT 0 AFTER correction_due_date",
        'requirements_ok'        => "ALTER TABLE deliverable_reviews ADD COLUMN requirements_ok TINYINT(1) NOT NULL DEFAULT 1 AFTER provisional",
        'requirements_pending'   => "ALTER TABLE deliverable_reviews ADD COLUMN requirements_pending TEXT NULL AFTER requirements_ok",
        'redistribution_note'    => "ALTER TABLE deliverable_reviews ADD COLUMN redistribution_note VARCHAR(255) NULL AFTER requirements_pending",
    ];
    foreach ($revCols as $name => $sql) {
        if (_mig_column('deliverable_reviews', $name)) {
            _mig_say("[ok] Columna `deliverable_reviews.$name` ya existe.");
            continue;
        }
        try {
            Database::execute($sql);
            _mig_say("[ok] Columna `deliverable_reviews.$name` agregada.");
        } catch (Exception $e) {
            $errs[] = "No se pudo agregar `deliverable_reviews.$name`: " . $e->getMessage();
        }
    }
} else {
    _mig_say('[!] No existe `deliverable_reviews`: se omite (se crea al calificar una entrega).');
}

// ---- 7) Politica de puntualidad configurable ----
if (_mig_table('scoring_config')) {
    $scoreCols = [
        'punctuality_policy'      => "ALTER TABLE scoring_config ADD COLUMN punctuality_policy VARCHAR(30) NOT NULL DEFAULT 'sin_penalizacion'",
        'punctuality_grace_days'  => "ALTER TABLE scoring_config ADD COLUMN punctuality_grace_days INT NOT NULL DEFAULT 0",
        'punctuality_step_points' => "ALTER TABLE scoring_config ADD COLUMN punctuality_step_points DECIMAL(5,2) NOT NULL DEFAULT 10.00",
        'punctuality_min'         => "ALTER TABLE scoring_config ADD COLUMN punctuality_min DECIMAL(5,2) NOT NULL DEFAULT 0.00",
    ];
    foreach ($scoreCols as $name => $sql) {
        if (_mig_column('scoring_config', $name)) {
            _mig_say("[ok] Columna `scoring_config.$name` ya existe.");
            continue;
        }
        try {
            Database::execute($sql);
            _mig_say("[ok] Columna `scoring_config.$name` agregada.");
        } catch (Exception $e) {
            $errs[] = "No se pudo agregar `scoring_config.$name`: " . $e->getMessage();
        }
    }
} else {
    _mig_say('[!] No existe `scoring_config`: se omite (se crea al abrir la metodologia).');
}

// ---- 8) Resumen (no modifica datos) ----
$tasksWithReq = _mig_table('task_requirements') ? (int)Database::value('SELECT COUNT(DISTINCT task_id) FROM task_requirements') : 0;
$scopeChanges = _mig_table('task_scope_changes') ? (int)Database::value('SELECT COUNT(*) FROM task_scope_changes') : 0;
$approvedLegacy = _mig_column('deliverables', 'final_score')
    ? (int)Database::value("SELECT COUNT(*) FROM deliverables WHERE status IN ('aprobado','completada') AND final_score IS NULL")
    : 0;

_mig_say('');
_mig_say('--- Resumen (solo lectura) ---');
_mig_say("Tareas con requisitos definidos: $tasksWithReq");
_mig_say("Cambios de alcance/fecha registrados: $scopeChanges");
_mig_say("Aprobaciones anteriores sin calificacion: $approvedLegacy (mantienen su aporte completo)");

if ($errs) {
    _mig_say('');
    foreach ($errs as $err) _mig_say('[ERROR] ' . $err);
    exit($isCli ? 1 : 0);
}

_mig_say('');
_mig_say('Migracion aplicada correctamente. No se modifico ni elimino ningun dato previo.');

if (!$isCli) {
    echo '<!doctype html><html lang="es"><meta charset="utf-8"><title>Migracion</title>';
    echo '<body style="font-family:system-ui;background:#f8fafc;padding:32px">';
    echo '<h1 style="font-size:20px">Migracion de evaluacion de tareas</h1><pre style="background:#fff;padding:16px;border-radius:12px;border:1px solid #e2e8f0">';
    echo e(implode("\n", $log));
    echo '</pre></body></html>';
}
