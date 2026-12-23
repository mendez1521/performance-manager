<?php
require_scope(managed_department_id() > 0);
$dept=managed_department_id(); $c=current_company_id();
if (!empty($_GET['department_id'])) require_scope((int)$_GET['department_id']===$dept);
if (!empty($_GET['emp'])) require_scope(can_manage_employee((int)$_GET['emp']));
$team=Database::query('SELECT e.id,u.name FROM employees e LEFT JOIN users u ON u.id=e.user_id AND u.company_id=e.company_id WHERE '.employee_scope_sql('e.id',false).' ORDER BY u.name');
$taskScope=resource_scope_sql('tasks','t',false); $objectiveScope=resource_scope_sql('objectives','o',false); $deliveryScope=resource_scope_sql('deliverables','d',false);
$name=Database::value('SELECT name FROM departments WHERE id=? AND company_id=?',[$dept,$c]);
$stats=['Empleados únicos'=>count($team),'Tareas'=>Database::value("SELECT COUNT(*) FROM tasks t WHERE $taskScope"),'Objetivos'=>Database::value("SELECT COUNT(*) FROM objectives o WHERE $objectiveScope"),'Entregas'=>Database::value("SELECT COUNT(*) FROM deliverables d WHERE $deliveryScope")];
$taskByEmployee=[]; foreach (Database::query("SELECT t.assignee_id AS employee_id,COUNT(*) AS total FROM tasks t WHERE $taskScope AND t.assignee_id IS NOT NULL GROUP BY t.assignee_id") as $row) $taskByEmployee[(int)$row['employee_id']] = (int)$row['total'];
$objectiveByEmployee=[]; foreach (Database::query("SELECT o.responsible_id AS employee_id,COUNT(*) AS total FROM objectives o WHERE $objectiveScope AND o.responsible_id IS NOT NULL GROUP BY o.responsible_id") as $row) $objectiveByEmployee[(int)$row['employee_id']] = (int)$row['total'];
$deliveryByEmployee=[]; foreach (Database::query("SELECT d.employee_id,COUNT(*) AS total,ROUND(AVG(d.final_score),1) AS score FROM deliverables d WHERE $deliveryScope AND d.employee_id IS NOT NULL GROUP BY d.employee_id") as $row) $deliveryByEmployee[(int)$row['employee_id']] = $row;
$table=[];
foreach($team as $employee) {
 $eid=(int)$employee['id'];
 $table[]=['Empleado'=>$employee['name'],'Tareas'=>$taskByEmployee[$eid] ?? 0,'Objetivos'=>$objectiveByEmployee[$eid] ?? 0,'Entregas'=>(int)($deliveryByEmployee[$eid]['total'] ?? 0),'Nota de entregas'=>$deliveryByEmployee[$eid]['score'] ?? null];
}
if (($_GET['export'] ?? '') === 'csv') {
 header('Content-Type: text/csv; charset=UTF-8'); header('Content-Disposition: attachment; filename="'.(['es'=>'reporte-contexto','fr'=>'rapport-contexte','en'=>'context-report'][app_locale()]).'.csv"');
 $out=fopen('php://output','w'); fputcsv($out,array_map('pm_system_label',['Empleado','Tareas','Objetivos','Entregas','Nota de entregas']));
 foreach($table as $row) { $row['Empleado']=preg_match('/^[=+@-]/',(string)$row['Empleado']) ? "'".$row['Empleado'] : $row['Empleado']; fputcsv($out,array_values($row)); } fclose($out); return;
}
$active_page='reports'; $page_title='Reportes del equipo'; require __DIR__.'/head.php'; require __DIR__.'/sidebar.php';
?>
<div class="page-header report-page-heading"><div><span class="report-eyebrow">ANÁLISIS DE DESEMPEÑO</span><h1>Reportes del equipo</h1><p class="page-subtitle"><?= e($name) ?> · Contexto actual</p></div><?php if (can('reportes.exportar')): ?><a class="btn btn-outline btn-small" href="reports.php?export=csv"><i data-lucide="download"></i> Exportar CSV</a><?php endif; ?></div>
<div class="report-scope-line"><div><strong><?= e($name) ?></strong><span>Resultados de las personas de tu departamento activo</span></div><span class="report-context-tag"><i data-lucide="shield-check"></i> Acceso por departamento</span></div>
<div class="report-summary-grid"><?php foreach($stats as $label=>$value): ?><div class="report-summary-card"><span class="report-summary-icon blue"><i data-lucide="<?= $label==='Empleados únicos' ? 'users' : ($label==='Tareas' ? 'list-checks' : ($label==='Objetivos' ? 'target' : 'package')) ?>"></i></span><span><?= e($label) ?></span><strong><?= (int)$value ?></strong></div><?php endforeach; ?></div>
<section class="card report-team-table"><div class="card-header"><div><h2>Actividad por persona</h2><p class="text-muted">Tareas, objetivos y entregas del equipo en este departamento.</p></div></div><div class="table-responsive"><table class="data-table"><thead><tr><th>Empleado</th><th>Tareas</th><th>Objetivos</th><th>Entregas</th><th>Nota de entregas</th></tr></thead><tbody><?php if (!$table): ?><tr><td colspan="5" class="text-muted">No hay personas con actividad registrada en este departamento.</td></tr><?php endif; ?><?php foreach($table as $row): ?><tr><?php foreach($row as $value): ?><td><?= e($value ?? '—') ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody></table></div></section>
<?php require __DIR__.'/footer.php'; ?>
