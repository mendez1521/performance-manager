<?php
/**
 * Instalador de Performance Manager
 * 
 * 1. Crea la base de datos `performance_manager`.
 * 2. Crea las tablas a partir de database/schema.sql.
 * 3. Inserta una empresa de demostración + datos de ejemplo.
 * 
 * Ejecútar en el navegador una sola vez:  http://localhost:8000/install.php
 */

require_once __DIR__ . '/config/config.php';

// El instalador SOLO corre en desarrollo (APP_DEBUG = true).
// En producción se niega siempre; además está bloqueado en .htaccess.
if (!APP_DEBUG) {
    http_response_code(404);
    exit('No encontrado.');
}

$output = [];
$has_error = false;

// Conexión sin seleccionar BD (para crearla si falta)
try {
    $pdo = new PDO('mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';charset=utf8mb4', DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
} catch (PDOException $e) {
    die('<h2>Error al conectar con MySQL</h2><p>' . htmlspecialchars($e->getMessage()) . '</p><p>Asegúrate de que MySQL (XAMPP) está en marcha.</p>');
}

// ---- 1. Crear base de datos ----
$pdo->exec("CREATE DATABASE IF NOT EXISTS `" . DB_NAME . "` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$pdo->exec("USE `" . DB_NAME . "`");
$output[] = '✔ Base de datos <strong>' . DB_NAME . '</strong> lista.';

// ---- 2. Ejecutar schema (multi-sentencia vía PDO) ----
$schema = file_get_contents(__DIR__ . '/database/schema.sql');
if ($schema === false) {
    die('<h2>No se encuentra database/schema.sql</h2>');
}

// PDO MySQL soporta múltiples sentencias en exec() con el protocolo nativo.
try {
    // Asegurar multi-statement (lo habitual con PDO MySQL sin emular prepares)
    $pdo->exec($schema);
    require_once __DIR__ . '/database/assignment_context_schema.php';
    install_assignment_context_schema($pdo);
    $output[] = '✔ Tablas y datos base creados correctamente.';
} catch (PDOException $e) {
    $has_error = true;
    $output[] = '⚠ Error al ejecutar el schema: ' . htmlspecialchars($e->getMessage());
}

// ---- 3. Sembrar datos de demostración ----
try {
    // Empresa demo
    $stmt = $pdo->prepare("INSERT INTO companies (name, email, phone, country, plan_id, status) VALUES (?, ?, ?, ?, 
        (SELECT id FROM plans WHERE slug='business' LIMIT 1), 'active') ON DUPLICATE KEY UPDATE name=VALUES(name)");
    // Nota: name no es unique; usamos una comprobación previa.
    $exists = $pdo->query("SELECT id FROM companies WHERE name='Empresa Demo'")->fetch(PDO::FETCH_ASSOC);
    if (!$exists) {
        $pdo->exec("INSERT INTO companies (name, email, phone, country, plan_id, status) VALUES
            ('Empresa Demo', 'admin@empresa.com', '+52 55 1234 5678', 'México',
             (SELECT id FROM plans WHERE slug='business' LIMIT 1), 'active')");
        $companyId = (int)$pdo->lastInsertId();
        $output[] = '✔ Empresa de demostración creada (id=' . $companyId . ').';
    } else {
        $companyId = (int)$exists['id'];
        $output[] = '• La empresa de demostración ya existía (id=' . $companyId . ').';
    }

    // Usuario Super Admin de plataforma + Admin de empresa demo
    $pdo->exec("INSERT INTO users (company_id, role_id, name, email, password, is_super_admin, is_active, email_verified_at)
        VALUES (NULL,
            (SELECT id FROM roles WHERE name='super_admin'),
            'Super Admin', 'super@performance.com',
            '" . password_hash('password', PASSWORD_DEFAULT) . "',
            1, 1, NOW())
        ON DUPLICATE KEY UPDATE name=VALUES(name)");

    $pdo->exec("INSERT INTO users (company_id, role_id, name, email, password, is_active, email_verified_at)
        VALUES ($companyId,
            (SELECT id FROM roles WHERE name='executive'),
            'Admin', 'admin@empresa.com',
            '" . password_hash('password', PASSWORD_DEFAULT) . "',
            1, NOW())
        ON DUPLICATE KEY UPDATE name=VALUES(name)");

    $output[] = '✔ Usuarios creados (Super Admin: super@performance.com / Admin: admin@empresa.com — ambos con contraseña <code>password</code>).';

    // Departamentos
    $depts = [
        ['Desarrollo',  'Laura Pérez'], ['Ventas', 'Juan Díaz'], ['Marketing', 'Ana García'],
        ['Finanzas', 'María López'], ['Operaciones', 'Carlos Ruiz'],
    ];
    foreach ($depts as [$dname, $mgr]) {
        $pdo->prepare("INSERT INTO departments (company_id, name) VALUES (?, ?)")->execute([$companyId, $dname]);
    }
    $output[] = '✔ Departamentos creados.';

    // Puestos y empleados demo
    $demoEmployees = [
        ['Laura Pérez',      'laura@empresa.com',  'Desarrollo',   'Desarrolladora senior', 5, 96],
        ['Juan Díaz',        'juan@empresa.com',   'Ventas',       'Gerente de ventas',     5, 93],
        ['Ana García',       'ana@empresa.com',    'Marketing',    'Directora de marketing',5, 91],
        ['María López',      'maria@empresa.com',  'Finanzas',     'Analista financiera',   5, 88],
        ['Carlos Ruiz',      'carlos@empresa.com', 'Operaciones',  'Coord. de operaciones', 5, 85],
        ['Roberto Moreno',   'roberto@empresa.com','Desarrollo',   'Desarrollador junior',  5, 72],
    ];
    foreach ($demoEmployees as [$ename, $eemail, $dept, $pos, $level, $score]) {
        $pdo->prepare("INSERT INTO users (company_id, role_id, name, email, password, is_active, email_verified_at)
            VALUES ($companyId, (SELECT id FROM roles WHERE name='manager'), ?, ?, '" . password_hash('password', PASSWORD_DEFAULT) . "', 1, NOW())
            ON DUPLICATE KEY UPDATE name=VALUES(name)")
            ->execute([$ename, $eemail]);
        $uid = (int)$pdo->lastInsertId();
        $stmt = $pdo->prepare("SELECT id FROM departments WHERE company_id = ? AND name = ?");
        $stmt->execute([$companyId, $dept]);
        $did = (int)$stmt->fetchColumn();
        $pdo->prepare("INSERT INTO positions (company_id, department_id, name, level) VALUES (?,?,?,?)")->execute([$companyId, $did, $pos, $level]);
        $pid = (int)$pdo->lastInsertId();
        $pdo->prepare("INSERT INTO employees (company_id, user_id, department_id, position_id, hired_at, status)
            VALUES (?,?,?,?, CURDATE() - INTERVAL 400 DAY, 'active')")->execute([$companyId, $uid, $did, $pid]);
        $eid = (int)$pdo->lastInsertId();
        $pdo->prepare('INSERT INTO employee_assignments (company_id, employee_id, department_id, position_id, is_primary) VALUES (?,?,?,?,1)')->execute([$companyId, $eid, $did, $pid]);
    }
    $output[] = '✔ Empleados demo creados.';

    // Perfiles de puesto demo (una fila por puesto, según el nombre)
    $jobProfileSeed = [
        'Desarrolladora senior' => [
            'Desarrollar y mantener productos de software de alta calidad, apoyando la estrategia técnica del equipo.',
            "Diseñar e implementar soluciones de software\nDar mantenimiento y mejora continua a sistemas existentes\nColaborar en revisiones de código\nDocumentar las soluciones implementadas",
            "Código entregado y revisado\nDocumentación técnica\nNotas de release",
            "Pensamiento analítico\nAprendizaje continuo\nTrabajo en equipo\nComunicación técnica",
            "Mentoría a desarrolladores junior\nIniciativa técnica\nPropiedad sobre entregas",
            "Entregas a tiempo\nDefectos en revisión\nCumplimiento de objetivos",
        ],
        'Gerente de ventas' => [
            'Liderar la estrategia comercial y asegurar el crecimiento de la facturación.',
            "Definir y ejecutar el plan de ventas\nGestionar el equipo comercial\nNegociar con clientes clave\nReportar métricas comerciales",
            "Plan de ventas\nReporte de ventas mensual\nCierre de cuentas clave",
            "Negociación\nOrientación a resultados\nComunicación\nPensamiento estratégico",
            "Liderazgo de equipo\nToma de decisiones\nDesarrollo comercial",
            "Cumplimiento de cuota\nConversión de prospectos\nRetención de clientes",
        ],
        'Directora de marketing' => [
            'Liderar la estrategia de marketing y el posicionamiento de la marca.',
            "Definir la estrategia de marca\nDirigir campañas\nSupervisar presupuesto de marketing\nAnalizar resultados",
            "Plan de marketing anual\nCampañas ejecutadas\nReporte de resultados y ROI",
            "Creatividad\nPensamiento estratégico\nComunicación\nAnálisis de datos",
            "Liderazgo de equipo\nGestión de presupuesto\nToma de decisiones",
            "Alcance y engagement\nROI de campañas\nCrecimiento de marca",
        ],
        'Analista financiera' => [
            'Analizar la información financiera para soportar la toma de decisiones.',
            "Preparar reportes financieros\nAnalizar estados financieros\nApoyar el cierre contable\nControlar presupuestos",
            "Reportes financieros mensuales\nAnálisis de variaciones\nSoporte a auditoría",
            "Atención al detalle\nAnálisis numérico\nIntegridad\nOrganización",
            "Comunicación de resultados\nOrientación a resultados",
            "Precisión de reportes\nCumplimiento de cierres",
        ],
        'Coord. de operaciones' => [
            'Coordinar las operaciones del día a día para un flujo eficiente.',
            "Coordinar procesos operativos\nSupervisar recursos y logística\nGestionar proveedores\nMejorar procesos",
            "Plan operativo\nIndicadores de operación\nReportes de proceso",
            "Organización\nResolución de problemas\nTrabajo en equipo\nComunicación",
            "Coordinación de equipos\nToma de decisiones operativas",
            "Tiempo de ciclo\nCumplimiento operativo\nSatisfacción interna",
        ],
        'Desarrollador junior' => [
            'Apoyar el desarrollo de software bajo la guía de desarrolladores senior.',
            "Implementar tareas asignadas\nAplicar buenas prácticas\nParticipar en revisiones\nDocumentar el trabajo",
            "Tareas completadas\nCódigo entregado\nDocumentación de apoyo",
            "Aprendizaje continuo\nTrabajo en equipo\nComunicación\nProactividad",
            "Propiedad de tareas\nColaboración",
            "Entrega de tareas a tiempo\nCalidad del código",
        ],
    ];
    foreach ($jobProfileSeed as $posName => $sections) {
        $stmt = $pdo->prepare("SELECT id FROM positions WHERE company_id = ? AND name = ? ORDER BY id DESC LIMIT 1");
        $stmt->execute([$companyId, $posName]);
        $pid = (int)$stmt->fetchColumn();
        if ($pid < 1) continue;
        $pdo->prepare(
            "INSERT INTO job_profiles (company_id, position_id, status, general_purpose, key_responsibilities,
                 key_deliverables, core_competencies, leadership_competencies, performance_indicators)
             VALUES (?,?, 'active',?,?, ?,?, ?,?)
             ON DUPLICATE KEY UPDATE status = 'active'"
        )->execute([$companyId, $pid, $sections[0], $sections[1], $sections[2], $sections[3], $sections[4], $sections[5]]);
    }
    $output[] = '✔ Perfiles de puesto demo creados.';

    // Objetivos demo
    $objSeed = [
        ['Incrementar ventas Q2', 'Ventas',      78, '30 Sep 2026'],
        ['Mejorar presencia digital', 'Marketing',62, '31 Oct 2026'],
        ['Lanzar plataforma v2.0', 'Desarrollo', 45, '15 Nov 2026'],
        ['Reducir costos operativos', 'Finanzas',32, '30 Sep 2026'],
    ];
    foreach ($objSeed as [$otitle, $odept, $oprog, $odue]) {
        $stmt = $pdo->prepare("SELECT id FROM departments WHERE company_id = ? AND name = ?");
        $stmt->execute([$companyId, $odept]);
        $odid = (int)$stmt->fetchColumn();
        $pdo->prepare("INSERT INTO objectives (company_id, department_id, title, progress, due_date, status)
            VALUES (?,?,?,?, ?, IF(? >= 70,'en_curso', IF(? < 40,'en_riesgo','en_curso')))")
            ->execute([$companyId, $odid, $otitle, $oprog, $odue, $oprog, $oprog]);
    }
    $output[] = '✔ Objetivos demo creados.';

    // Evaluaciones demo
    $evalSeed = [
        ['Laura Pérez', 'Desempeño trimestral', 96, 'completada'],
        ['Juan Díaz',   'Desempeño trimestral', 93, 'completada'],
        ['María López', 'Evaluación 360°',      88, 'completada'],
        ['Carlos Ruiz', 'Revisión de competencias', 85, 'pendiente'],
        ['Ana García',  'Evaluación 360°',      null, 'programada'],
    ];
    foreach ($evalSeed as [$eename, $etype, $escore, $estatus]) {
        // Buscar el empleado por el nombre del usuario (join user->employee)
        $stmt = $pdo->prepare("SELECT e.id FROM employees e
            JOIN users u ON u.id = e.user_id
            WHERE e.company_id = ? AND u.name = ? LIMIT 1");
        $stmt->execute([$companyId, $eename]);
        $empId = (int)$stmt->fetchColumn();
        if ($empId < 1) continue; // no existe el empleado, se omite
        $stmt = $pdo->prepare("SELECT id FROM evaluation_types WHERE name = ?");
        $stmt->execute([$etype]);
        $etid = (int)$stmt->fetchColumn();
        $pdo->prepare("INSERT INTO evaluations (company_id, employee_id, type_id, period, score, status)
            VALUES (?,?,?, 'Q3 2026', ?, ?)")->execute([$companyId, $empId, $etid, $escore, $estatus]);
    }
    $output[] = '✔ Evaluaciones demo creadas.';

    // Competencias demo
    $compSeed = ['Liderazgo','Comunicación','Trabajo en equipo','Resolución de problemas','Adaptabilidad'];
    foreach ($compSeed as $cname) {
        $pdo->prepare("INSERT INTO competencies (company_id, name, type, evaluated_by) VALUES (?,?,'blanda','Supervisor + Pares')")->execute([$companyId, $cname]);
    }
    $output[] = '✔ Competencias demo creadas.';

    // Notificaciones demo
    $nUser = (int)$pdo->query("SELECT id FROM users WHERE email='admin@empresa.com'")->fetchColumn();
    $pdo->prepare("INSERT INTO notifications (user_id, title, body, icon) VALUES (?, 'Evaluaciones pendientes', 'Tienes evaluaciones por completar este mes', 'clock')")->execute([$nUser]);
    $pdo->prepare("INSERT INTO notifications (user_id, title, body, icon) VALUES (?, 'Nuevo entregable', 'María López envió el informe financiero mensual', 'package')")->execute([$nUser]);

    $pdo->exec("CREATE TABLE IF NOT EXISTS task_reminders (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        company_id INT UNSIGNED NOT NULL,
        task_id INT UNSIGNED NOT NULL,
        user_id INT UNSIGNED NOT NULL,
        kind VARCHAR(20) NOT NULL COMMENT 'reminder / overdue',
        sent_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uq_rem (task_id, user_id, kind)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
    $output[] = '✔ Notificaciones demo creadas.';

} catch (PDOException $e) {
    $has_error = true;
    $output[] = '⚠ Error al sembrar datos: ' . htmlspecialchars($e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Instalación | Performance Manager</title>
<link rel="stylesheet" href="css/style.css">
</head>
<body>
<main class="section" style="max-width:720px">
  <div class="feature-card" style="padding:32px">
    <div class="eyebrow">INSTALACIÓN</div>
    <h1 style="font-size:30px;letter-spacing:-1px">Performance Manager</h1>
    <p style="color:#64748b;margin:8px 0 24px">Resultado de la instalación de la base de datos</p>
    <ul style="list-style:none;line-height:2.1;font-size:14px">
        <?php foreach ($output as $line): ?>
            <li style="color:<?= strpos($line,'⚠')===0?'#d97706':(strpos($line,'•')===0?'#94a3b8':'#16a34a') ?>"><?= $line ?></li>
        <?php endforeach; ?>
    </ul>
    <div style="margin-top:24px;display:flex;gap:10px;flex-wrap:wrap">
        <a class="btn btn-primary" href="login.php">Ir a iniciar sesión →</a>
        <a class="btn btn-outline" href="install.php" style="width:auto">Reinstalar / sembrar de nuevo</a>
    </div>
    <p style="color:#94a3b8;font-size:12px;margin-top:16px">
        Credenciales demo: admin@empresa.com / password · Super Admin: super@performance.com / password
    </p>
  </div>
</main>
</body>
</html>
