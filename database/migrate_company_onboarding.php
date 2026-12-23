<?php
/**
 * Migracion: altas de empresas hechas por nosotros (solicitudes + aprovisionamiento manual).
 *
 * Modelo de negocio: la empresa no se registra sola. Solicita informacion y
 * nosotros creamos la empresa y le damos su usuario administrador, que despues
 * reparte las cuentas de sus empleados.
 *
 * Es idempotente: se puede ejecutar tantas veces como se quiera sin duplicar
 * tablas, columnas ni filas, y NO modifica ni elimina datos existentes.
 *
 * Uso:
 *   php database/migrate_company_onboarding.php
 *   (o abrirlo en el navegador: muestra el mismo reporte)
 */
error_reporting(E_ALL);

require_once __DIR__ . '/../includes/boot.php';

$isCli = (PHP_SAPI === 'cli' || PHP_SAPI === 'cli-server');
$log   = [];
$errs  = [];

function _onb_say($msg)
{
    global $isCli, $log;
    $log[] = $msg;
    if ($isCli) echo $msg . "\n";
}

/** ¿Existe la columna en la base actual? */
function _onb_column($table, $column)
{
    $row = Database::row(
        "SELECT COUNT(*) AS c FROM information_schema.columns
         WHERE table_schema = ? AND table_name = ? AND column_name = ?",
        [DB_NAME, $table, $column]
    );
    return $row && (int)$row['c'] > 0;
}

if (!Database::tableExists('companies')) {
    _onb_say('[!] No existe la tabla `companies`: no se ejecuta la migracion.');
    exit($isCli ? 1 : 0);
}

// ---- 1) Solicitudes de informacion de empresas ----
if (Database::tableExists('company_requests')) {
    _onb_say('[ok] Tabla `company_requests` ya existe (no se toca).');
} else {
    try {
        Database::execute(
            "CREATE TABLE IF NOT EXISTS company_requests (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                company_name VARCHAR(120) NOT NULL,
                contact_name VARCHAR(120) NOT NULL,
                email VARCHAR(150) NOT NULL,
                phone VARCHAR(30) NULL,
                country VARCHAR(60) NULL,
                sector VARCHAR(80) NULL,
                employees_estimate INT UNSIGNED NULL,
                interest VARCHAR(30) NULL,
                message TEXT NULL,
                status ENUM('new','in_review','converted','discarded') NOT NULL DEFAULT 'new',
                notes TEXT NULL,
                company_id INT UNSIGNED NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                KEY cr_status (status),
                KEY cr_email (email),
                KEY cr_created (created_at),
                CONSTRAINT fk_cr_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
        _onb_say('[ok] Tabla `company_requests` creada.');
    } catch (Exception $e) {
        $errs[] = 'No se pudo crear `company_requests`: ' . $e->getMessage();
    }
}

// ---- 2) Marca de empresa demo (cuenta de muestra para prospectos) ----
if (_onb_column('companies', 'is_demo')) {
    _onb_say('[ok] Columna `companies.is_demo` ya existe.');
} else {
    try {
        Database::execute("ALTER TABLE companies ADD COLUMN is_demo TINYINT(1) NOT NULL DEFAULT 0 AFTER status");
        _onb_say('[ok] Columna `companies.is_demo` agregada.');
    } catch (Exception $e) {
        $errs[] = 'No se pudo agregar `companies.is_demo`: ' . $e->getMessage();
    }
}

// ---- 2b) Sector de la empresa en las solicitudes (tablas creadas antes de ese campo) ----
if (Database::tableExists('company_requests')) {
    if (_onb_column('company_requests', 'sector')) {
        _onb_say('[ok] Columna `company_requests.sector` ya existe.');
    } else {
        try {
            Database::execute("ALTER TABLE company_requests ADD COLUMN sector VARCHAR(80) NULL AFTER country");
            _onb_say('[ok] Columna `company_requests.sector` agregada.');
        } catch (Exception $e) {
            $errs[] = 'No se pudo agregar `company_requests.sector`: ' . $e->getMessage();
        }
    }
}

// ---- 2c) Interés principal declarado en el formulario publico ----
if (Database::tableExists('company_requests')) {
    if (_onb_column('company_requests', 'interest')) {
        _onb_say('[ok] Columna `company_requests.interest` ya existe.');
    } else {
        try {
            Database::execute("ALTER TABLE company_requests ADD COLUMN interest VARCHAR(30) NULL AFTER employees_estimate");
            _onb_say('[ok] Columna `company_requests.interest` agregada.');
        } catch (Exception $e) {
            $errs[] = 'No se pudo agregar `company_requests.interest`: ' . $e->getMessage();
        }
    }
}

// ---- 3) Estado 'pending': empresa creada por nosotros, aun sin activar ----
$col = Database::row("SHOW COLUMNS FROM companies LIKE 'status'");
if ($col && isset($col['Type']) && stripos($col['Type'], "'pending'") === false) {
    try {
        Database::execute(
            "ALTER TABLE companies MODIFY COLUMN status
             ENUM('pending','trial','active','suspended','inactive') NOT NULL DEFAULT 'pending'"
        );
        _onb_say("[ok] Estado 'pending' agregado al ENUM de companies.status.");
    } catch (Exception $e) {
        $errs[] = 'No se pudo actualizar el ENUM de companies.status: ' . $e->getMessage();
    }
} else {
    _onb_say("[ok] ENUM de `companies.status` ya incluye 'pending'.");
}

// ---- 4) Quien aprovisiono la empresa y cuando se entrego el acceso ----
$extraCols = [
    'provisioned_by' => 'ALTER TABLE companies ADD COLUMN provisioned_by INT UNSIGNED NULL AFTER is_demo',
    'activated_at'   => 'ALTER TABLE companies ADD COLUMN activated_at DATETIME NULL AFTER provisioned_by',
];
foreach ($extraCols as $name => $sql) {
    if (_onb_column('companies', $name)) {
        _onb_say("[ok] Columna `companies.$name` ya existe.");
        continue;
    }
    try {
        Database::execute($sql);
        _onb_say("[ok] Columna `companies.$name` agregada.");
    } catch (Exception $e) {
        $errs[] = "No se pudo agregar `$name`: " . $e->getMessage();
    }
}

// ---- 5) Resumen (solo lectura) ----
$requests  = Database::tableExists('company_requests')
    ? (int)Database::value("SELECT COUNT(*) FROM company_requests WHERE status = 'new'")
    : 0;
$totalReq  = Database::tableExists('company_requests')
    ? (int)Database::value('SELECT COUNT(*) FROM company_requests')
    : 0;
$companies = (int)Database::value('SELECT COUNT(*) FROM companies');
$demos     = _onb_column('companies', 'is_demo')
    ? (int)Database::value('SELECT COUNT(*) FROM companies WHERE is_demo = 1')
    : 0;

_onb_say('');
_onb_say('--- Resumen (solo lectura) ---');
_onb_say("Empresas registradas: $companies (de ellas, cuentas demo: $demos)");
_onb_say("Solicitudes de informacion: $totalReq (pendientes: $requests)");

if ($errs) {
    _onb_say('');
    foreach ($errs as $err) _onb_say('[ERROR] ' . $err);
    exit($isCli ? 1 : 0);
}

_onb_say('');
_onb_say('Migracion aplicada correctamente. No se modifico ni elimino ninguna empresa previa.');

if (!$isCli) {
    echo '<!doctype html><html lang="es"><meta charset="utf-8"><title>Migracion</title>';
    echo '<body style="font-family:system-ui;background:#f8fafc;padding:32px">';
    echo '<h1 style="font-size:20px">Migracion de onboarding por nosotros</h1><pre style="background:#fff;padding:16px;border-radius:12px;border:1px solid #e2e8f0">';
    echo e(implode("\n", $log));
    echo '</pre></body></html>';
}