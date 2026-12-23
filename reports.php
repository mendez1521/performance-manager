<?php
/**
 * Reportes - indicadores del rendimiento del equipo.
 * Conectada a la base de datos real.
 */
require_once __DIR__ . '/includes/boot.php';
require_login();
$ownReportId = my_employee_id();
$ownReport = $ownReportId > 0 && (int)($_GET['emp'] ?? 0) === $ownReportId
    && (($_GET['vista'] ?? 'individual') === 'individual' || !empty($_GET['export']));
require_scope(can('reportes.ver') || $ownReport || (!company_wide_scope() && $ownReportId > 0));
if (!empty($_GET['export'])) require_scope(can('reportes.exportar') || $ownReport);
if (!company_wide_scope() && !$ownReport && managed_department_id() > 0) {
    require __DIR__ . '/partials/context-report.php'; exit;
}
if (!company_wide_scope()) {
    $_GET['emp'] = $ownReportId;
    $_GET['vista'] = 'individual';
}
require_once __DIR__ . '/includes/xlsx.php';
require_once __DIR__ . '/includes/report_images.php';
require_once __DIR__ . '/includes/branding.php';
require_once __DIR__ . '/includes/report_export_i18n.php';

$user = $GLOBALS['current_user'];
$companyId = current_company_id();
$generalDateFilter = company_wide_scope() && ($_GET['vista'] ?? 'general') === 'general' && empty($_GET['emp']);
$validReportDate = static function ($value) {
    if (!is_string($value) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m)) return '';
    return checkdate((int)$m[2], (int)$m[3], (int)$m[1]) ? $value : '';
};
$reportDateFrom = $generalDateFilter ? $validReportDate($_GET['date_from'] ?? '') : '';
$reportDateTo = $generalDateFilter ? $validReportDate($_GET['date_to'] ?? '') : '';
if ($reportDateFrom && $reportDateTo && $reportDateFrom > $reportDateTo) {
    [$reportDateFrom, $reportDateTo] = [$reportDateTo, $reportDateFrom];
}
$reportDateLabel = ($reportDateFrom ?: 'inicio') . ' — ' . ($reportDateTo ?: 'hoy');
$reportCompany = Database::row('SELECT name, logo FROM companies WHERE id = ?', [$companyId]);
$reportLogo = report_image_url($reportCompany['logo'] ?? '', 'company');
$reportColor = company_brand_color($companyId);
$departments = company_wide_scope() ? Database::query('SELECT id, name FROM departments WHERE company_id = ? ORDER BY name', [$companyId]) : [];
$departmentId = company_wide_scope() ? (int)($_GET['department_id'] ?? 0) : 0;
$selectedDepartment = null;
if ($departmentId > 0) {
    foreach ($departments as $department) {
        if ((int)$department['id'] === $departmentId) { $selectedDepartment = $department; break; }
    }
    if (!$selectedDepartment) { http_response_code(404); exit('Departamento no encontrado.'); }
}

// Alcance personal: Employee/Manager ven solo sus propias métricas.
$myEmpId = my_employee_id();
$scope = '';
if (personal_scope()) {
    $scope = ' AND ev.employee_id = ' . $myEmpId;
    $scopeEmp = ' AND e.id = ' . $myEmpId;
    $scopeTsk = ' AND t.assignee_id = ' . $myEmpId;
    $scopeObj = ' AND (o.responsible_id = ' . $myEmpId . ' OR o.id IN (SELECT objective_id FROM deliverables WHERE employee_id = ' . $myEmpId . '))';
    $scopeDel = ' AND d.employee_id = ' . $myEmpId;
} else {
    $scopeEmp = '';
    $scopeTsk = '';
    $scopeObj = '';
    $scopeDel = '';
}
if ($selectedDepartment) {
    $deptId = (int)$selectedDepartment['id'];
    $scope .= " AND (ev.primary_assignment_id IN (SELECT id FROM employee_assignments WHERE company_id = $companyId AND department_id = $deptId) OR (ev.primary_assignment_id IS NULL AND ev.employee_id IN (SELECT id FROM employees WHERE company_id = $companyId AND department_id = $deptId)))";
    $scopeEmp .= " AND (e.department_id = $deptId OR e.id IN (SELECT employee_id FROM employee_assignments WHERE company_id = $companyId AND department_id = $deptId))";
    $scopeTsk .= " AND (t.assignment_id IN (SELECT id FROM employee_assignments WHERE company_id = $companyId AND department_id = $deptId) OR (t.assignment_id IS NULL AND t.assignee_id IN (SELECT id FROM employees WHERE company_id = $companyId AND department_id = $deptId)))";
    $scopeObj .= " AND (o.department_id = $deptId OR o.assignment_id IN (SELECT id FROM employee_assignments WHERE company_id = $companyId AND department_id = $deptId))";
    $scopeDel .= " AND (d.assignment_id IN (SELECT id FROM employee_assignments WHERE company_id = $companyId AND department_id = $deptId) OR (d.assignment_id IS NULL AND d.employee_id IN (SELECT id FROM employees WHERE company_id = $companyId AND department_id = $deptId)))";
}
if ($generalDateFilter) {
    foreach (['from' => $reportDateFrom, 'to' => $reportDateTo] as $direction => $date) {
        if ($date === '') continue;
        $operator = $direction === 'from' ? '>=' : '<=';
        $scope .= " AND DATE(ev.completed_at) $operator '$date'";
        $scopeTsk .= " AND t.due_date $operator '$date'";
        $scopeObj .= " AND o.due_date $operator '$date'";
        $scopeDel .= " AND d.due_date $operator '$date'";
    }
}

// ---- Promedio por departamento (desde evaluaciones) ----
$deptAvg = Database::query(
    "SELECT d.name AS dept, ROUND(AVG(ev.score),1) AS avg_score, COUNT(DISTINCT ev.employee_id) AS num_emp
FROM evaluations ev
     JOIN employees emp ON emp.id = ev.employee_id AND emp.company_id = ev.company_id
     LEFT JOIN employee_assignments ea ON ea.id = ev.primary_assignment_id AND ea.company_id = ev.company_id
     LEFT JOIN departments d ON d.id = COALESCE(ea.department_id, emp.department_id) AND d.company_id = ev.company_id
     WHERE ev.company_id = ? AND ev.status='completada' AND ev.score IS NOT NULL AND d.name IS NOT NULL$scope
     GROUP BY d.id, d.name
     ORDER BY avg_score DESC",
    [$companyId]
);
if ($selectedDepartment) {
    $deptAvg = Database::query("SELECT ? AS dept, ROUND(AVG(ev.score),1) AS avg_score, COUNT(DISTINCT ev.employee_id) AS num_emp FROM evaluations ev WHERE ev.company_id = ? AND ev.status='completada' AND ev.score IS NOT NULL$scope HAVING num_emp > 0", [$selectedDepartment['name'], $companyId]);
}
$avgMax = 100;
$reportPalette = company_palette($companyId);
$barColors = [$reportPalette['primary'], $reportPalette['accent'], '#16a34a', '#d97706', '#db2777', '#0891b2'];

// ---- Distribución de calificaciones ----
$dist = Database::row(
    "SELECT
        SUM(score >= 90) AS s90,
        SUM(score >= 80 AND score < 90) AS s80,
        SUM(score >= 70 AND score < 80) AS s70,
        SUM(score < 70) AS s60
     FROM evaluations ev WHERE ev.company_id = ? AND ev.status='completada' AND ev.score IS NOT NULL$scope",
    [$companyId]
);
$dist = $dist ?: ['s90'=>0,'s80'=>0,'s70'=>0,'s60'=>0];

// ---- Tareas por estado ----
$taskCounts = Database::row("SELECT COUNT(*) AS total,
    COALESCE(SUM(t.status='pendiente'),0) AS pending,
    COALESCE(SUM(t.status='en_progreso'),0) AS progress,
    COALESCE(SUM(t.status='completada'),0) AS done
    FROM tasks t WHERE t.company_id = ?$scopeTsk", [$companyId]) ?: [];
$taskTotal = (int)($taskCounts['total'] ?? 0);
$taskPending = (int)($taskCounts['pending'] ?? 0);
$taskProgress = (int)($taskCounts['progress'] ?? 0);
$taskDone = (int)($taskCounts['done'] ?? 0);

// ---- Cumplimiento de objetivos ----
$objectiveCounts = Database::row("SELECT COUNT(*) AS total,
    COALESCE(SUM(o.status='completado' OR o.progress >= 100),0) AS done,
    COALESCE(SUM(o.status='en_riesgo' AND o.status<>'completado' AND (o.progress IS NULL OR o.progress < 100)),0) AS risk
    FROM objectives o WHERE o.company_id = ?$scopeObj", [$companyId]) ?: [];
$objTotal = (int)($objectiveCounts['total'] ?? 0);
$objDone = (int)($objectiveCounts['done'] ?? 0);
$objRisk = (int)($objectiveCounts['risk'] ?? 0);
$objPending = max(0, $objTotal - $objDone - $objRisk);
$objPct = $objTotal > 0 ? round($objDone / $objTotal * 100) : 0;
$objRiskPct = $objTotal > 0 ? round($objRisk / $objTotal * 100) : 0;
$objPendingPct = $objTotal > 0 ? round($objPending / $objTotal * 100) : 0;

// response_days stores days relative to the due date (negative = delivered early),
// not elapsed response time. Report late days as zero for on-time deliveries.
$avgResp = Database::value("SELECT ROUND(AVG(GREATEST(response_days,0)),1) FROM deliverables d WHERE d.company_id = ? AND d.response_days IS NOT NULL$scopeDel", [$companyId]);
$avgResp = $avgResp !== null ? (float)$avgResp : null;

// ---- Top performers ----
$top = Database::query(
    "SELECT u.name AS employee_name, u.avatar AS employee_avatar, d.name AS department_name, ROUND(AVG(ev.score),1) AS score
FROM evaluations ev
     JOIN employees emp ON emp.id = ev.employee_id AND emp.company_id = ev.company_id
     JOIN users u ON u.id = emp.user_id
     LEFT JOIN departments d ON d.id = emp.department_id
     WHERE ev.company_id = ? AND ev.status='completada' AND ev.score IS NOT NULL$scope
     GROUP BY emp.id,u.name,u.avatar,d.name
     ORDER BY score DESC
     LIMIT 3",
    [$companyId]
);
if ($selectedDepartment) {
    foreach ($top as &$performer) $performer['department_name'] = $selectedDepartment['name'];
    unset($performer);
}
$avatarColors = ['#fce7f3','var(--primary-soft)','#dcfce7','var(--accent-soft)','#fef3c7'];

// ---- Exportación (CSV / PDF) ----
$export = $_GET['export'] ?? '';

// ---- Reporte individual de mejora ----
$reportEmployees = Database::query(
    "SELECT e.id, u.name AS name, d.name AS dept
     FROM employees e
     JOIN users u ON u.id = e.user_id
     LEFT JOIN departments d ON d.id = e.department_id
     WHERE e.company_id = $companyId$scopeEmp
     ORDER BY u.name"
);

$selEmpId = (int)($_GET['emp'] ?? 0);
if (personal_scope()) {
    $selEmpId = $myEmpId;
}
$imp = null;
if ($selEmpId > 0) {
    $imp = employee_improvement_report($selEmpId, $companyId);
}

// ---- Tipo de reporte individual (todo / tareas / objetivos / entregables) ----
$reportType = $_GET['tipo'] ?? 'todo';
$reportType = in_array($reportType, ['todo', 'tareas', 'objetivos', 'entregables'], true) ? $reportType : 'todo';

// ---- Vista de reportes (general / individual) y modo general (todo / por departamento) ----
$vista = $_GET['vista'] ?? 'general';
$vista = in_array($vista, ['general', 'individual'], true) ? $vista : 'general';
$modoDepto = ($_GET['modo'] ?? '') === 'departamento';

// Datos por tipo del empleado seleccionado
$empTasks = [];
$empObjectives = [];
$empDeliverables = [];
$empEvals = [];
$empComps = [];
$empScore = null;
if ($selEmpId > 0) {
    $empTasks = Database::query(
        "SELECT id, title, status, priority, due_date, created_at
         FROM tasks WHERE company_id = ? AND assignee_id = ? ORDER BY due_date ASC",
        [$companyId, $selEmpId]
    );
    $empObjectives = Database::query(
        "SELECT id, title, status, progress, due_date, created_at
         FROM objectives WHERE company_id = ? AND (responsible_id = ? OR id IN (SELECT objective_id FROM deliverables WHERE employee_id = ?))
         ORDER BY due_date ASC",
        [$companyId, $selEmpId, $selEmpId]
    );
    $empDeliverables = Database::query(
        "SELECT id, title, status, due_date, delivered_at, response_days
         FROM deliverables WHERE company_id = ? AND employee_id = ? ORDER BY due_date ASC",
        [$companyId, $selEmpId]
    );
    $empEvals = Database::query(
        "SELECT ev.period, ev.score, ev.status, et.name AS type_name
         FROM evaluations ev LEFT JOIN evaluation_types et ON et.id = ev.type_id
         WHERE ev.company_id = ? AND ev.employee_id = ? AND ev.status='completada' AND ev.score IS NOT NULL ORDER BY ev.period DESC",
        [$companyId, $selEmpId]
    );
    $empComps = Database::query(
        "SELECT c.name, cs.score FROM competency_scores cs JOIN competencies c ON c.id = cs.competency_id
         JOIN employees e ON e.id = cs.employee_id
         WHERE cs.employee_id = ? AND e.company_id = ? ORDER BY cs.score DESC",
        [$selEmpId, $companyId]
    );
    if ((int)(scoring_config($companyId)['enabled'] ?? 1)) {
        $empScore = employee_score($companyId, $selEmpId, null, null);
    }
    $impEmp = Database::row(
        "SELECT u.name AS name, u.email, u.avatar, e.id, e.hired_at, d.name AS dept, p.name AS position
         FROM employees e JOIN users u ON u.id = e.user_id
         LEFT JOIN departments d ON d.id = e.department_id
         LEFT JOIN positions p ON p.id = e.position_id
         WHERE e.id = $selEmpId AND e.company_id = $companyId"
    );
    if ($impEmp) {
        $imp['employee'] = ['name' => $impEmp['name'], 'email' => $impEmp['email'],
            'hired_at' => $impEmp['hired_at'], 'avatar' => report_image_url($impEmp['avatar'], 'avatar'),
            'dept' => $impEmp['dept'], 'position' => $impEmp['position']];
    }
}

// Filtra sugerencias/fuerzas según el tipo elegido
if ($imp && $reportType !== 'todo') {
    $imp['suggestions'] = array_filter($imp['suggestions'], fn($s) => $s['area'] === $reportType || $s['area'] === 'general');
    $imp['suggestions'] = array_values($imp['suggestions']);
}

// ---- Exportación del reporte individual de mejora ----
if (in_array($export, ['csv', 'xlsx', 'pdf'], true) && $selEmpId > 0 && $imp) {
    $ename = $imp['employee']['name'] ?: ('Empleado #' . $selEmpId);
    if ($export === 'csv') {
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="reporte_' . $reportType . '_' . date('Y-m-d') . '.csv"');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF");
        report_export_csv_row($out, ['Reporte individual: ' . $ename . ' — ' . date('Y-m-d')]);
        $et = ['todo' => 'Todo', 'tareas' => 'Solo tareas', 'objetivos' => 'Solo objetivos', 'entregables' => 'Solo entregables'];
        report_export_csv_row($out, ['Tipo de reporte', $et[$reportType]]);
        report_export_csv_row($out, []);
        report_export_csv_row($out, ['MÉTRICAS']);
        $m = $imp['metrics'];
        report_export_csv_row($out, ['Promedio evaluaciones', $m['eval_avg'] !== null ? $m['eval_avg'] : 'Sin datos']);
        report_export_csv_row($out, ['Promedio competencias', $m['competency_avg'] !== null ? $m['competency_avg'] : 'Sin datos']);
        if ($empScore) {
            report_export_csv_row($out, ['Puntaje', $empScore['total'] . ' / ' . $empScore['max_score']]);
        }
        if (!empty($m['deliverables'])) report_export_csv_row($out, ['Entregables totales', $m['deliverables']['total']]);
        if (!empty($m['deliverables'])) report_export_csv_row($out, ['Entregables rechazados', $m['deliverables']['rechazados']]);
        if (!empty($m['deliverables'])) report_export_csv_row($out, ['Entregas con retraso', $m['deliverables']['retrasos']]);
        report_export_csv_row($out, []);
        if ($reportType === 'todo' || $reportType === 'tareas') {
            report_export_csv_row($out, ['TAREAS']);
            report_export_csv_row($out, ['Título', 'Estado', 'Prioridad', 'Límite']);
            foreach ($empTasks as $t) report_export_csv_row($out, [report_raw_cell($t['title']), $t['status'], $t['priority'], $t['due_date']]);
            report_export_csv_row($out, []);
        }
        if ($reportType === 'todo' || $reportType === 'objetivos') {
            report_export_csv_row($out, ['OBJETIVOS']);
            report_export_csv_row($out, ['Título', 'Estado', 'Progreso %', 'Límite']);
            foreach ($empObjectives as $o) report_export_csv_row($out, [report_raw_cell($o['title']), $o['status'], (float)$o['progress'], $o['due_date']]);
            report_export_csv_row($out, []);
        }
        if ($reportType === 'todo' || $reportType === 'entregables') {
            report_export_csv_row($out, ['ENTREGABLES']);
            report_export_csv_row($out, ['Título', 'Estado', 'Límite', 'Entrega', 'Retraso']);
            foreach ($empDeliverables as $d) report_export_csv_row($out, [report_raw_cell($d['title']), $d['status'], $d['due_date'], $d['delivered_at'], $d['response_days']]);
            report_export_csv_row($out, []);
        }
        report_export_csv_row($out, ['ÁREAS DE MEJORA']);
        report_export_csv_row($out, ['Prioridad', 'Área', 'Sugerencia', 'Detalle']);
        foreach ($imp['suggestions'] as $s) {
            report_export_csv_row($out, [$s['priority'], $s['area'], $s['text'], $s['detail']]);
        }
        report_export_csv_row($out, []);
        report_export_csv_row($out, ['FORTALEZAS']);
        foreach ($imp['strengths'] as $st) report_export_csv_row($out, [$st]);
        fclose($out);
        exit;
    }
    if ($export === 'xlsx') {
        $companyName = Database::value("SELECT name FROM companies WHERE id = ?", [$companyId]) ?: 'Mi empresa';
        $et = ['todo' => 'Todo', 'tareas' => 'Solo tareas', 'objetivos' => 'Solo objetivos', 'entregables' => 'Solo entregables'];
        $SEC = ['b' => true, 'bg' => ltrim($reportColor, '#'), 'fg' => ltrim(brand_on_color($reportColor), '#')];
        $HDR = ['b' => true, 'bg' => 'DBEAFE'];
        $m = $imp['metrics'];
        $rows = [];
        $rows[] = [['v' => 'Reporte individual: ' . $ename, 'span' => 5] + $SEC];
        $rows[] = [['v' => 'Empresa', 'b' => true], report_raw_cell($companyName), ['v' => 'Fecha', 'b' => true], date('d/m/Y')];
        $rows[] = [['v' => 'Departamento', 'b' => true], report_department_cell($imp['employee']['dept'] ?? '—'), ['v' => 'Puesto', 'b' => true], report_raw_cell($imp['employee']['position'] ?? '—')];
        $rows[] = [['v' => 'Tipo de reporte', 'b' => true], $et[$reportType]];
        $rows[] = [];
        $rows[] = [['v' => 'MÉTRICAS', 'span' => 5] + $SEC];
        $rows[] = [['v' => 'Métrica'] + $HDR, ['v' => 'Valor'] + $HDR];
        $rows[] = ['Promedio evaluaciones', $m['eval_avg'] !== null ? $m['eval_avg'] : 'Sin datos'];
        $rows[] = ['Promedio competencias', $m['competency_avg'] !== null ? $m['competency_avg'] : 'Sin datos'];
        if ($empScore) $rows[] = ['Puntaje', $empScore['total'] . ' / ' . $empScore['max_score']];
        if (!empty($m['deliverables'])) {
            $rows[] = ['Entregables totales', $m['deliverables']['total']];
            $rows[] = ['Entregables rechazados', $m['deliverables']['rechazados']];
            $rows[] = ['Entregas con retraso', $m['deliverables']['retrasos']];
        }
        $rows[] = [];
        if ($reportType === 'todo' || $reportType === 'tareas') {
            $rows[] = [['v' => 'TAREAS', 'span' => 5] + $SEC];
            $rows[] = [['v' => 'Título'] + $HDR, ['v' => 'Estado'] + $HDR, ['v' => 'Prioridad'] + $HDR, ['v' => 'Límite'] + $HDR];
            foreach ($empTasks as $t) $rows[] = [report_raw_cell($t['title']), $t['status'], $t['priority'], $t['due_date']];
            $rows[] = [];
        }
        if ($reportType === 'todo' || $reportType === 'objetivos') {
            $rows[] = [['v' => 'OBJETIVOS', 'span' => 5] + $SEC];
            $rows[] = [['v' => 'Título'] + $HDR, ['v' => 'Estado'] + $HDR, ['v' => 'Progreso %'] + $HDR, ['v' => 'Límite'] + $HDR];
            foreach ($empObjectives as $o) $rows[] = [report_raw_cell($o['title']), $o['status'], (float)$o['progress'], $o['due_date']];
            $rows[] = [];
        }
        if ($reportType === 'todo' || $reportType === 'entregables') {
            $rows[] = [['v' => 'ENTREGABLES', 'span' => 5] + $SEC];
            $rows[] = [['v' => 'Título'] + $HDR, ['v' => 'Estado'] + $HDR, ['v' => 'Límite'] + $HDR, ['v' => 'Entrega'] + $HDR, ['v' => 'Retraso'] + $HDR];
            foreach ($empDeliverables as $d) $rows[] = [report_raw_cell($d['title']), $d['status'], $d['due_date'], $d['delivered_at'], $d['response_days']];
            $rows[] = [];
        }
        $rows[] = [['v' => 'ÁREAS DE MEJORA', 'span' => 5] + $SEC];
        $rows[] = [['v' => 'Prioridad'] + $HDR, ['v' => 'Área'] + $HDR, ['v' => 'Sugerencia'] + $HDR, ['v' => 'Detalle'] + $HDR];
        foreach ($imp['suggestions'] as $s) $rows[] = [$s['priority'], $s['area'], $s['text'], $s['detail']];
        $rows[] = [];
        $rows[] = [['v' => 'FORTALEZAS', 'span' => 5] + $SEC];
        foreach ($imp['strengths'] as $st) $rows[] = [$st];
        xlsx_download('reporte_' . $reportType . '_' . date('Y-m-d') . '.xlsx', [[
            'name'   => pm_text('report.sheet'),
            'cols'   => [30, 18, 16, 16, 16],
            'rows'   => report_export_sheet_rows($rows),
        ]]);
    }
    // PDF (vista imprimible)
    $eImp = $imp;
    $eImpEmployeeName = $ename;
    $eReportType = $reportType;
    $eEmpTasks = $empTasks;
    $eEmpObjectives = $empObjectives;
    $eEmpDeliverables = $empDeliverables;
    $eEmpEvals = $empEvals;
    $eEmpComps = $empComps;
    $eEmpScore = $empScore;
    $eCompanyName = $reportCompany['name'] ?? 'Mi empresa';
    $eCompanyLogo = $reportLogo;
    $eReportColor = $reportColor;
    $eBackUrl = 'reports.php?vista=individual&emp=' . $selEmpId . '&tipo=' . rawurlencode($reportType);
    require_once __DIR__ . '/partials/report_improvement_pdf.php';
    exit;
}

if ($export === 'csv') {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="reporte_' . ($departmentId ? 'departamento_' . $departmentId . '_' : '') . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // BOM para Excel
    $title = 'Reporte de rendimiento - ' . date('Y-m-d');
    report_export_csv_row($out, [$title]);
    report_export_csv_row($out, ['Departamento', isset($selectedDepartment['name']) ? report_department_cell($selectedDepartment['name']) : 'Todos']);
    if ($reportDateFrom || $reportDateTo) report_export_csv_row($out, ['Rango', $reportDateLabel]);
    report_export_csv_row($out, []);
    report_export_csv_row($out, ['RENDIMIENTO POR DEPARTAMENTO']);
    report_export_csv_row($out, ['Departamento', 'Promedio']);
    foreach ($deptAvg as $d) report_export_csv_row($out, [report_department_cell($d['dept']), $d['avg_score']]);
    report_export_csv_row($out, []);
    report_export_csv_row($out, ['TAREAS POR ESTADO']);
    report_export_csv_row($out, ['Estado', 'Cantidad']);
    report_export_csv_row($out, ['Completadas', $taskDone]);
    report_export_csv_row($out, ['Pendientes', $taskPending]);
    report_export_csv_row($out, ['En progreso', $taskProgress]);
    report_export_csv_row($out, []);
    report_export_csv_row($out, ['OBJETIVOS']);
    report_export_csv_row($out, ['Total', $objTotal]);
    report_export_csv_row($out, ['Completados', $objDone]);
    report_export_csv_row($out, ['En riesgo', $objRisk]);
    report_export_csv_row($out, ['Pendientes', $objPending]);
    report_export_csv_row($out, ['% Cumplimiento', $objPct . '%']);
    report_export_csv_row($out, []);
    report_export_csv_row($out, ['Retraso promedio (días)', $avgResp ?? 'Sin datos']);
    report_export_csv_row($out, []);
    report_export_csv_row($out, ['TOP PERFORMERS']);
    report_export_csv_row($out, ['#', 'Empleado', 'Departamento', 'Puntaje']);
    foreach ($top as $i => $t) report_export_csv_row($out, [$i + 1, report_raw_cell($t['employee_name']), report_department_cell($t['department_name']), $t['score']]);
    fclose($out);
    exit;
}

if ($export === 'xlsx') {
    $companyName = Database::value("SELECT name FROM companies WHERE id = ?", [$companyId]) ?: 'Mi empresa';
    $SEC = ['b' => true, 'bg' => ltrim($reportColor, '#'), 'fg' => ltrim(brand_on_color($reportColor), '#')];
    $HDR = ['b' => true, 'bg' => ltrim(brand_mix($reportColor, '#ffffff', .85), '#')];
    $rows = [];
    $rows[] = [['v' => $companyName, 'raw' => true, 'span' => 4] + $SEC];
    $rows[] = [['v' => 'Reporte de rendimiento', 'b' => true]];
    $rows[] = ['Generado', date('d/m/Y H:i')];
    $rows[] = ['Departamento', isset($selectedDepartment['name']) ? report_department_cell($selectedDepartment['name']) : 'Todos'];
    if ($reportDateFrom || $reportDateTo) $rows[] = ['Rango', $reportDateLabel];
    $rows[] = [];
    $rows[] = [['v' => 'RENDIMIENTO POR DEPARTAMENTO', 'span' => 4] + $SEC];
    $rows[] = [['v' => 'Departamento'] + $HDR, ['v' => 'Empleados evaluados'] + $HDR, ['v' => 'Promedio'] + $HDR];
    foreach ($deptAvg as $d) $rows[] = [report_department_cell($d['dept']), (int)$d['num_emp'], (float)$d['avg_score']];
    $rows[] = [];
    $rows[] = [['v' => 'TAREAS POR ESTADO', 'span' => 4] + $SEC];
    $rows[] = [['v' => 'Estado'] + $HDR, ['v' => 'Cantidad'] + $HDR];
    $rows[] = ['Completadas', $taskDone];
    $rows[] = ['Pendientes', $taskPending];
    $rows[] = ['En progreso', $taskProgress];
    $rows[] = [];
    $rows[] = [['v' => 'OBJETIVOS', 'span' => 4] + $SEC];
    $rows[] = [['v' => 'Indicador'] + $HDR, ['v' => 'Valor'] + $HDR];
    $rows[] = ['Total', $objTotal];
    $rows[] = ['Completados', $objDone];
    $rows[] = ['En riesgo', $objRisk];
    $rows[] = ['Pendientes', $objPending];
    $rows[] = ['% Cumplimiento', $objPct . '%'];
    $rows[] = [];
    $rows[] = [['v' => 'RETRASO DE ENTREGAS', 'span' => 4] + $SEC];
    $rows[] = ['Retraso promedio (días)', $avgResp ?? 'Sin datos'];
    $rows[] = [];
    $rows[] = [['v' => 'TOP PERFORMERS', 'span' => 4] + $SEC];
    $rows[] = [['v' => '#'] + $HDR, ['v' => 'Empleado'] + $HDR, ['v' => 'Departamento'] + $HDR, ['v' => 'Puntaje'] + $HDR];
    foreach ($top as $i => $t) $rows[] = [$i + 1, report_raw_cell($t['employee_name']), report_department_cell($t['department_name'] ?: '—'), (float)$t['score']];
    xlsx_download('reporte_' . ($departmentId ? 'departamento_' . $departmentId . '_' : '') . date('Y-m-d') . '.xlsx', [[
        'name' => pm_text('report.summary'),
        'cols' => [26, 20, 18, 14],
        'rows' => report_export_sheet_rows($rows),
    ]]);
}

if ($export === 'pdf') {
    $companyName = $reportCompany['name'] ?? 'Mi empresa';
    $eTop = $top;
    $eDeptAvg = $deptAvg;
    $eDist = $dist;
    $eTaskTotal = $taskTotal; $eTaskDone = $taskDone; $eTaskPending = $taskPending; $eTaskProgress = $taskProgress;
    $eObjTotal = $objTotal; $eObjDone = $objDone; $eObjRisk = $objRisk; $eObjPending = $objPending; $eObjPct = $objPct;
    $eAvgResp = $avgResp;
    $eCompanyName = $companyName;
    $eCompanyLogo = $reportLogo;
    $eReportColor = $reportColor;
    $eDepartmentName = $selectedDepartment['name'] ?? null;
    $eBackUrl = 'reports.php?' . http_build_query(array_filter(['vista' => 'general', 'modo' => ($modoDepto || $departmentId) ? 'departamento' : '', 'department_id' => $departmentId ?: '', 'date_from' => $reportDateFrom, 'date_to' => $reportDateTo], fn($v) => $v !== ''));
    $eDateRange = ($reportDateFrom || $reportDateTo) ? $reportDateLabel : '';
    require_once __DIR__ . '/partials/report_pdf.php';
    exit;
}

$active_page = 'reports';
$page_title = 'Reportes';
require_once __DIR__ . '/partials/head.php';
require_once __DIR__ . '/partials/sidebar.php';
?>
      <div class="page-header report-page-heading">
        <div>
          <span class="report-eyebrow">ANÁLISIS DE DESEMPEÑO</span>
          <h1 data-pm-key="reports.title"><?= e(pm_text('reports.title')) ?></h1>
          <p class="page-subtitle">Explora resultados del equipo, revisa a cada persona y exporta los datos.</p>
        </div>
        <div class="page-actions report-export-actions" aria-label="Descargar reporte general">
          <?php if (company_wide_scope()): ?>
          <a class="btn btn-outline btn-small" style="width:auto;text-decoration:none" href="reports.php?<?= e(http_build_query(array_filter(['export' => 'pdf', 'department_id' => $departmentId ?: '', 'date_from' => $reportDateFrom, 'date_to' => $reportDateTo], fn($v) => $v !== ''))) ?>"><i data-lucide="file-text"></i> Exportar PDF</a>
          <a class="btn btn-outline btn-small" style="width:auto;text-decoration:none" href="reports.php?<?= e(http_build_query(array_filter(['export' => 'xlsx', 'department_id' => $departmentId ?: '', 'date_from' => $reportDateFrom, 'date_to' => $reportDateTo], fn($v) => $v !== ''))) ?>"><i data-lucide="file-spreadsheet"></i> Exportar Excel</a>
          <?php endif; ?>
        </div>
      </div>

      <nav class="report-view-tabs" aria-label="Vista de reportes">
        <?php if (company_wide_scope()): ?><a class="<?= $vista === 'general' ? 'is-active' : '' ?>" href="reports.php?vista=general"><i data-lucide="layout-grid"></i> Vista general</a><?php endif; ?>
        <a class="<?= $vista === 'individual' ? 'is-active' : '' ?>" href="reports.php?vista=individual"><i data-lucide="user-round"></i> Reporte individual</a>
      </nav>

      <?php if ($vista === 'general' && company_wide_scope()): ?>
      <form class="report-department-filter report-filter-panel" action="reports.php" method="get" data-live-filter>
        <input type="hidden" name="vista" value="general">
        <input type="hidden" name="modo" value="<?= $modoDepto ? 'departamento' : 'resumen' ?>">
        <div class="report-filter-heading"><i data-lucide="sliders-horizontal"></i><div><strong data-pm-key="ui.what_would_you_like_to_analyze"><?= e(pm_text('ui.what_would_you_like_to_analyze')) ?></strong><small data-pm-key="ui.choose_a_department_and_date_range_results_update_when_"><?= e(pm_text('ui.choose_a_department_and_date_range_results_update_when_')) ?></small></div></div>
        <div class="report-filter-field"><label for="report-department">Departamento</label><select id="report-department" name="department_id" class="form-input">
          <option value="0">Todos los departamentos</option>
          <?php foreach ($departments as $department): ?>
          <option<?= pm_department_attrs($department['name'] ?? null) ?> value="<?= (int)$department['id'] ?>" <?= $departmentId === (int)$department['id'] ? 'selected' : '' ?>><?= e($department['name']) ?></option>
          <?php endforeach; ?>
        </select></div>
        <div class="report-filter-field"><label for="report-date-from">Desde</label><input id="report-date-from" type="date" name="date_from" class="form-input" value="<?= e($reportDateFrom) ?>"></div>
        <div class="report-filter-field"><label for="report-date-to">Hasta</label><input id="report-date-to" type="date" name="date_to" class="form-input" value="<?= e($reportDateTo) ?>"></div>
        <div class="report-filter-footer"><small class="report-range-note">Tareas, objetivos y entregas: fecha límite. Evaluaciones: fecha de cierre.</small><?php if ($departmentId || $reportDateFrom || $reportDateTo): ?><a class="report-clear-filters" href="reports.php?vista=general<?= $modoDepto ? '&amp;modo=departamento' : '' ?>">Limpiar filtros</a><?php endif; ?></div>
      </form>
      <?php endif; ?>

      <?php if ($vista === 'general'): ?><div class="report-scope-line"><div><span class="report-scope-kicker">RESULTADOS DE</span><strong<?= pm_department_attrs($selectedDepartment['name'] ?? null) ?>><?= e($selectedDepartment['name'] ?? 'Toda la empresa') ?></strong><span><?= $reportDateFrom || $reportDateTo ? e($reportDateLabel) : 'Todos los períodos' ?></span></div><div class="report-mode-switch" aria-label="Nivel de detalle"><a class="<?= !$modoDepto ? 'is-active' : '' ?>" href="reports.php?<?= e(http_build_query(array_filter(['vista'=>'general','department_id'=>$departmentId ?: null,'date_from'=>$reportDateFrom,'date_to'=>$reportDateTo], fn($v)=>$v!==null && $v!==''))) ?>">Resumen</a><a class="<?= $modoDepto ? 'is-active' : '' ?>" href="reports.php?<?= e(http_build_query(array_filter(['vista'=>'general','modo'=>'departamento','department_id'=>$departmentId ?: null,'date_from'=>$reportDateFrom,'date_to'=>$reportDateTo], fn($v)=>$v!==null && $v!==''))) ?>">Detalle por departamento</a></div></div>
      <div class="report-summary-grid">
        <div class="report-summary-card"><span class="report-summary-icon blue"><i data-lucide="list-checks"></i></span><span data-pm-key="ui.recorded_tasks"><?= e(pm_text('ui.recorded_tasks')) ?></span><strong><?= $taskTotal ?></strong><small><?= $taskDone ?> completadas</small><span class="report-mini-meter" aria-hidden="true"><i style="width:<?= $taskTotal ? round($taskDone / $taskTotal * 100) : 0 ?>%"></i></span></div>
        <div class="report-summary-card"><span class="report-summary-icon red"><i data-lucide="target"></i></span><span data-pm-key="objectives.title"><?= e(pm_text('objectives.title')) ?></span><strong><?= $objTotal ?></strong><small><?= $objDone ?> completados</small><span class="report-mini-meter" aria-hidden="true"><i style="width:<?= $objPct ?>%"></i></span></div>
        <div class="report-summary-card"><span class="report-summary-icon blue"><i data-lucide="chart-no-axes-combined"></i></span><span data-pm-key="ui.objective_progress"><?= e(pm_text('ui.objective_progress')) ?></span><strong><?= $objTotal ? $objPct.'%' : '—' ?></strong><small><?= $objTotal ? $objRisk.' en riesgo' : 'Sin objetivos registrados' ?></small><span class="report-mini-meter" aria-hidden="true"><i style="width:<?= $objPct ?>%"></i></span></div>
        <div class="report-summary-card"><span class="report-summary-icon red"><i data-lucide="timer"></i></span><span data-pm-key="ui.average_delay"><?= e(pm_text('ui.average_delay')) ?></span><strong><?= $avgResp !== null ? number_format($avgResp,1).' d' : '—' ?></strong><small data-pm-key="ui.days_after_the_due_date"><?= e(pm_text('ui.days_after_the_due_date')) ?></small></div>
      </div><?php endif; ?>

      <?php if ($vista === 'individual'): ?>
      <div class="card report-individual-panel">
        <div class="card-header">
          <div>
            <h3 data-pm-key="ui.individual_improvement_report_2"><?= e(pm_text('ui.individual_improvement_report_2')) ?></h3>
            <small class="text-muted">Selecciona una persona y el contenido que quieres revisar.</small>
          </div>
        </div>
        <div class="card-body" style="padding:20px 24px">
          <form data-live-filter method="get" action="reports.php" class="form-row report-person-filter">
            <input type="hidden" name="vista" value="individual">
            <div class="form-group" style="margin:0">
              <label data-pm-key="ui.employee_2"><?= e(pm_text('ui.employee_2')) ?></label>
              <select name="emp" class="form-select" style="min-width:260px" required>
                <option value="">Seleccionar empleado...</option>
                <?php foreach ($reportEmployees as $re): ?>
                  <option value="<?= (int)$re['id'] ?>" <?= $selEmpId === (int)$re['id'] ? 'selected' : '' ?>><?= e($re['name']) ?><?= $re['dept'] ? ' — ' . e($re['dept']) : '' ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="form-group" style="margin:0">
              <label data-pm-key="ui.report_type"><?= e(pm_text('ui.report_type')) ?></label>
              <select name="tipo" class="form-select" style="min-width:180px">
                <option value="todo" <?= $reportType === 'todo' ? 'selected' : '' ?>>Todo</option>
                <option value="tareas" <?= $reportType === 'tareas' ? 'selected' : '' ?>>Solo tareas</option>
                <option value="objetivos" <?= $reportType === 'objetivos' ? 'selected' : '' ?>>Solo objetivos</option>
                <option value="entregables" <?= $reportType === 'entregables' ? 'selected' : '' ?>>Solo entregables</option>
              </select>
            </div>
            <span class="report-person-hint">El informe se actualiza al seleccionar.</span>
          </form>
        </div>

        <?php if ($imp): ?>
          <div class="report-person-results">
            <div class="report-card-header report-person-heading">
              <?php if (!empty($imp['employee']['avatar'])): ?><img src="<?= e($imp['employee']['avatar']) ?>" alt="" class="report-person-photo"><?php else: ?><span class="report-icon" style="background:var(--accent-soft);color:var(--purple)"><i data-lucide="user-check"></i></span><?php endif; ?>
              <div>
                <h3><?= e($imp['employee']['name']) ?></h3>
                <p><?= e($imp['employee']['position'] ?? '—') ?><?= $imp['employee']['dept'] ? ' · ' . e($imp['employee']['dept']) : '' ?><?= !empty($imp['employee']['email']) ? ' · ' . e($imp['employee']['email']) : '' ?></p>
              </div>
            </div>

            <div class="kpi-row report-person-kpis">
              <?php if ($empScore): ?>
              <div class="kpi-item">
                <span class="kpi-value"><?= number_format($empScore['total'], 1) ?></span>
                <span class="kpi-label">Puntaje / <?= $empScore['max_score'] ?></span>
              </div>
              <?php endif; ?>
              <div class="kpi-item">
                <span class="kpi-value"><?= $imp['metrics']['eval_avg'] !== null ? $imp['metrics']['eval_avg'] : '—' ?></span>
                <span class="kpi-label">Promedio evaluaciones</span>
              </div>
              <div class="kpi-item">
                <span class="kpi-value"><?= $imp['metrics']['competency_avg'] !== null ? $imp['metrics']['competency_avg'] : '—' ?></span>
                <span class="kpi-label">Promedio competencias</span>
              </div>
              <?php if ($reportType === 'todo' || $reportType === 'entregables'): ?>
              <div class="kpi-item">
                <span class="kpi-value"><?= !empty($imp['metrics']['deliverables']) ? $imp['metrics']['deliverables']['rechazados'] : '—' ?></span>
                <span class="kpi-label">Entregables rechazados</span>
              </div>
              <div class="kpi-item">
                <span class="kpi-value"><?= !empty($imp['metrics']['deliverables']) ? $imp['metrics']['deliverables']['retrasos'] : '—' ?></span>
                <span class="kpi-label">Entregas con retraso</span>
              </div>
              <?php endif; ?>
            </div>

            <?php if ($reportType === 'todo' || $reportType === 'tareas'): ?>
              <h4 style="margin:14px 0 8px">Tareas (<?= count($empTasks) ?>)</h4>
              <div class="table-responsive"><table class="data-table">
                <thead><tr><th data-pm-key="ui.title"><?= e(pm_text('ui.title')) ?></th><th data-pm-key="ui.status"><?= e(pm_text('ui.status')) ?></th><th data-pm-key="ui.priority"><?= e(pm_text('ui.priority')) ?></th><th data-pm-key="ui.deadline"><?= e(pm_text('ui.deadline')) ?></th></tr></thead>
                <tbody>
                  <?php if (!$empTasks): ?><tr><td colspan="4" class="text-muted">Sin tareas asignadas.</td></tr><?php endif; ?>
                  <?php foreach ($empTasks as $t): ?>
                    <tr><td><strong data-work-text><?= e($t['title']) ?></strong></td><td><?= badge($t['status']) ?></td><td><?= ucfirst($t['priority']) ?></td><td><?= $t['due_date'] ? fecha($t['due_date']) : '—' ?></td></tr>
                  <?php endforeach; ?>
                </tbody>
              </table></div>
            <?php endif; ?>

            <?php if ($reportType === 'todo' || $reportType === 'objetivos'): ?>
              <h4 style="margin:18px 0 8px">Objetivos (<?= count($empObjectives) ?>)</h4>
              <div class="table-responsive"><table class="data-table">
                <thead><tr><th data-pm-key="ui.title"><?= e(pm_text('ui.title')) ?></th><th data-pm-key="ui.status"><?= e(pm_text('ui.status')) ?></th><th data-pm-key="ui.progress"><?= e(pm_text('ui.progress')) ?></th><th data-pm-key="ui.deadline"><?= e(pm_text('ui.deadline')) ?></th></tr></thead>
                <tbody>
                  <?php if (!$empObjectives): ?><tr><td colspan="4" class="text-muted">Sin objetivos asignados.</td></tr><?php endif; ?>
                  <?php foreach ($empObjectives as $o): ?>
                    <tr><td><strong data-work-text><?= e($o['title']) ?></strong></td><td><?= badge($o['status']) ?></td><td><?= (float)$o['progress'] ?>%</td><td><?= $o['due_date'] ? fecha($o['due_date']) : '—' ?></td></tr>
                  <?php endforeach; ?>
                </tbody>
              </table></div>
            <?php endif; ?>

            <?php if ($reportType === 'todo' || $reportType === 'entregables'): ?>
              <h4 style="margin:18px 0 8px">Entregables (<?= count($empDeliverables) ?>)</h4>
              <div class="table-responsive"><table class="data-table">
                <thead><tr><th data-pm-key="ui.title"><?= e(pm_text('ui.title')) ?></th><th data-pm-key="ui.status"><?= e(pm_text('ui.status')) ?></th><th data-pm-key="ui.deadline"><?= e(pm_text('ui.deadline')) ?></th><th data-pm-key="ui.submission"><?= e(pm_text('ui.submission')) ?></th><th data-pm-key="ui.delay"><?= e(pm_text('ui.delay')) ?></th></tr></thead>
                <tbody>
                  <?php if (!$empDeliverables): ?><tr><td colspan="5" class="text-muted">Sin entregables asignados.</td></tr><?php endif; ?>
                  <?php foreach ($empDeliverables as $d): ?>
                    <tr><td><strong data-work-text><?= e($d['title']) ?></strong></td><td><?= badge($d['status']) ?></td><td><?= $d['due_date'] ? fecha($d['due_date']) : '—' ?></td><td><?= $d['delivered_at'] ? fecha($d['delivered_at']) : '—' ?></td><td><?= $d['response_days'] !== null ? (float)$d['response_days'] . ' d' : '—' ?></td></tr>
                  <?php endforeach; ?>
                </tbody>
              </table></div>
            <?php endif; ?>

            <h4 style="margin:14px 0 8px">Áreas de mejora</h4>
            <?php $areaLabels = [
                'competencias' => ['Reforzar competencia', 'var(--primary-soft)'],
                'evaluaciones' => ['Evaluación', '#fce7f3'],
                'entregables'  => ['Entregable', '#dcfce7'],
                'objetivos'    => ['Objetivo', '#fef3c7'],
                'general'      => ['General', 'var(--accent-soft)'],
            ]; ?>
            <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:12px">
              <?php foreach ($imp['suggestions'] as $s): ?>
                <?php $al = $areaLabels[$s['area']] ?? ['' , '#f1f5f9']; ?>
                <div class="card" style="border-left:4px solid <?= $al[1] ?>">
                  <div class="card-header" style="align-items:flex-start;gap:10px">
                    <span class="badge badge-info"><?= (int)$s['priority'] ?></span>
                    <div>
                      <strong><?= e($s['text']) ?></strong>
                      <small class="text-muted" style="display:block;margin-top:4px;white-space:pre-line"><?= e($s['detail']) ?></small>
                    </div>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>

            <?php if ($imp['strengths']): ?>
              <h4 style="margin:20px 0 8px">Fortalezas detectadas</h4>
              <ul style="padding-left:18px;color:#0f172a">
                <?php foreach ($imp['strengths'] as $st): ?>
                  <li style="margin-bottom:4px"><?= e($st) ?></li>
                <?php endforeach; ?>
              </ul>
            <?php endif; ?>

            <div style="display:flex;gap:10px;margin-top:22px">
              <a class="btn btn-outline btn-small" style="width:auto;text-decoration:none" href="reports.php?vista=individual&emp=<?= (int)$selEmpId ?>&tipo=<?= e($reportType) ?>&export=pdf"><i data-lucide="file-text"></i> Exportar PDF</a>
              <a class="btn btn-outline btn-small" style="width:auto;text-decoration:none" href="reports.php?vista=individual&emp=<?= (int)$selEmpId ?>&tipo=<?= e($reportType) ?>&export=xlsx"><i data-lucide="file-spreadsheet"></i> Exportar Excel</a>
            </div>
          </div>
        <?php else: ?>
          <div class="report-empty-state"><span><i data-lucide="user-round-search"></i></span><h3 data-pm-key="ui.select_a_person"><?= e(pm_text('ui.select_a_person')) ?></h3><p data-pm-key="ui.their_tasks_objectives_submissions_and_areas_for_improv"><?= e(pm_text('ui.their_tasks_objectives_submissions_and_areas_for_improv')) ?></p></div>
        <?php endif; ?>
      </div>
      <?php endif; ?>

      <?php if ($vista === 'general'): ?>
      <div class="report-grid">
        <div class="card report-card">
          <div class="report-card-header">
            <span class="report-icon" style="background:var(--primary-soft);color:var(--primary)"><i data-lucide="bar-chart-3"></i></span>
            <div>
              <h3 data-pm-key="ui.performance_by_department"><?= e(pm_text('ui.performance_by_department')) ?></h3>
              <p data-pm-key="ui.comparison_of_average_scores_across_departments"><?= e(pm_text('ui.comparison_of_average_scores_across_departments')) ?></p>
            </div>
          </div>
          <div class="report-chart">
            <div class="bar-chart">
              <?php if (!$deptAvg): ?>
                <p class="text-muted">Sin datos de evaluación por departamento.</p>
              <?php endif; ?>
              <?php foreach ($deptAvg as $i => $d): ?>
                <div class="bar-item"><span class="bar-label"><?= e($d['dept']) ?></span><div class="bar-track"><div class="bar-fill" style="width:<?= round(((float)$d['avg_score'] / $avgMax) * 100) ?>%;background:<?= $barColors[$i % count($barColors)] ?>"></div></div><span class="bar-value"><?= (float)$d['avg_score'] ?></span></div>
              <?php endforeach; ?>
            </div>
          </div>
          <?php if ($modoDepto && $deptAvg): ?>
          <div style="padding:0 24px 18px">
            <table class="data-table">
              <thead>
                <tr><th data-pm-key="ui.department"><?= e(pm_text('ui.department')) ?></th><th data-pm-key="ui.evaluated_employees"><?= e(pm_text('ui.evaluated_employees')) ?></th><th data-pm-key="ui.average"><?= e(pm_text('ui.average')) ?></th></tr>
              </thead>
              <tbody>
                <?php foreach ($deptAvg as $d): ?>
                <tr>
                  <td><strong><?= e($d['dept']) ?></strong></td>
                  <td><?= (int)$d['num_emp'] ?></td>
                  <td><?= (float)$d['avg_score'] ?></td>
                </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <?php endif; ?>
        </div>

        <?php if (!$modoDepto || $selectedDepartment): ?>
        <div class="card report-card">
          <div class="report-card-header">
            <span class="report-icon" style="background:#dcfce7;color:#16a34a"><i data-lucide="target"></i></span>
            <div>
              <h3 data-pm-key="ui.objective_completion"><?= e(pm_text('ui.objective_completion')) ?></h3>
              <p data-pm-key="ui.completed_vs_planned_objectives"><?= e(pm_text('ui.completed_vs_planned_objectives')) ?></p>
            </div>
          </div>
<div class="report-chart">
            <div class="donut-chart">
              <div class="donut-wrap">
                <?php
                // Donut correctamente segmentado: 3 arcos concatenados que suman el 100%.
                $donutC = M_PI * 2 * 50;                       // circunferencia exacta (r=50)
                $donutOffset = -$donutC / 4;                   // inicia en las 12 en punto
                $d_segs = [
                    ['color' => '#16a34a', 'pct' => $objPct],
                    ['color' => '#f59e0b', 'pct' => $objRiskPct],
                    ['color' => '#e2e8f0', 'pct' => $objPendingPct],
                ];
                ?>
                <svg viewBox="0 0 120 120" class="donut">
                  <circle cx="60" cy="60" r="50" fill="none" stroke="#f1f5f9" stroke-width="12"/>
                  <?php foreach ($d_segs as $dseg): $dsLen = $dseg['pct'] / 100 * $donutC; ?>
                    <?php if ($dsLen > 0.05): ?>
                    <circle cx="60" cy="60" r="50" fill="none" stroke="<?= $dseg['color'] ?>" stroke-width="12" stroke-dasharray="<?= number_format($dsLen, 2, '.', '') . ' '.number_format($donutC, 2, '.', '') ?>" stroke-dashoffset="<?= number_format($donutOffset, 2, '.', '') ?>"/>
                    <?php endif; ?>
                  <?php $donutOffset -= $dsLen; endforeach; ?>
                </svg>
                <div class="donut-center">
                  <strong><?= $objPct ?>%</strong>
                  <small data-pm-key="ui.completed_4"><?= e(pm_text('ui.completed_4')) ?></small>
                </div>
              </div>
            </div>
            <div class="donut-legend">
              <span><span class="legend-dot" style="background:#16a34a"></span><span data-pm-key="ui.completed_4"><?= e(pm_text('ui.completed_4')) ?></span> (<?= $objPct ?>%)</span>
              <span><span class="legend-dot" style="background:#f59e0b"></span><span data-pm-key="ui.at_risk"><?= e(pm_text('ui.at_risk')) ?></span> (<?= $objRiskPct ?>%)</span>
              <span><span class="legend-dot" style="background:#e2e8f0"></span><span data-pm-key="ui.pending_2"><?= e(pm_text('ui.pending_2')) ?></span> (<?= $objPendingPct ?>%)</span>
            </div>
          </div>
          <div class="report-footer">
            <span class="text-muted"><span data-pm-key="ui.total_objectives_4"><?= e(pm_text('ui.total_objectives_4')) ?></span>: <?= $objTotal ?></span>
            <a href="objectives.php" class="link-sm">Ver objetivos →</a>
          </div>
        </div>

        <div class="card report-card">
          <div class="report-card-header">
            <span class="report-icon" style="background:#fef3c7;color:#d97706"><i data-lucide="timer"></i></span>
            <div>
              <h3 data-pm-key="ui.tasks_and_submissions"><?= e(pm_text('ui.tasks_and_submissions')) ?></h3>
              <p data-pm-key="ui.delivery_delays_and_task_distribution"><?= e(pm_text('ui.delivery_delays_and_task_distribution')) ?></p>
            </div>
          </div>
          <div class="report-chart">
            <div class="kpi-row">
              <div class="kpi-item">
                <span class="kpi-value"><?= $avgResp !== null ? number_format($avgResp,1) : '—' ?></span>
                <span class="kpi-label">días promedio de retraso</span>
              </div>
              <div class="kpi-item">
                <span class="kpi-value"><?= $taskProgress ?></span>
                <span class="kpi-label">tareas en progreso</span>
              </div>
              <div class="kpi-item">
                <span class="kpi-value"><?= $taskPending ?></span>
                <span class="kpi-label">tareas pendientes</span>
              </div>
            </div>
            <div class="donut-legend" style="margin-top:12px">
              <span><span class="legend-dot" style="background:#16a34a"></span><span data-pm-key="ui.completed_2"><?= e(pm_text('ui.completed_2')) ?></span> (<?= $taskDone ?>)</span>
              <span><span class="legend-dot" style="background:#94a3b8"></span><span data-pm-key="ui.pending_2"><?= e(pm_text('ui.pending_2')) ?></span> (<?= $taskPending ?>)</span>
              <span><span class="legend-dot" style="background:#f59e0b"></span><span data-pm-key="ui.in_progress"><?= e(pm_text('ui.in_progress')) ?></span> (<?= $taskProgress ?>)</span>
            </div>
          </div>
          <div class="report-footer">
            <span class="text-muted"><span data-pm-key="ui.total_tasks_2"><?= e(pm_text('ui.total_tasks_2')) ?></span>: <?= $taskTotal ?></span>
            <a href="tasks.php" class="link-sm">Ver tareas →</a>
          </div>
        </div>

        <div class="card report-card">
          <div class="report-card-header">
            <span class="report-icon" style="background:#fce7f3;color:#db2777"><i data-lucide="award"></i></span>
            <div>
              <h3>Top performers</h3>
              <p data-pm-key="ui.average_completed_evaluation_score_per_person"><?= e(pm_text('ui.average_completed_evaluation_score_per_person')) ?></p>
            </div>
          </div>
          <div class="ranking-list">
            <?php if (!$top): ?>
              <p class="text-muted">Sin evaluaciones completadas todavía.</p>
            <?php endif; ?>
            <?php foreach ($top as $i => $t): ?>
              <div class="ranking-item">
                <span class="ranking-pos"><?= $i + 1 ?></span>
                <?= person_avatar_html($t['employee_name'], $t['employee_avatar'] ?? '', 'avatar avatar-sm') ?>
                <div class="ranking-info"><strong translate="no"><?= e($t['employee_name']) ?></strong><small<?= pm_department_attrs($t['department_name'] ?? null) ?>><?= e($t['department_name'] ?: '—') ?></small></div>
                <span class="ranking-score"><?= (float)$t['score'] ?></span>
              </div>
            <?php endforeach; ?>
          </div>
          <div class="report-footer">
            <span class="text-muted">Según evaluaciones completadas</span>
            <a href="evaluations.php" class="link-sm">Ver evaluaciones →</a>
          </div>
        </div>
        <?php endif; ?>
      </div>
      <?php endif; ?>
<?php require_once __DIR__ . '/partials/footer.php'; ?>

