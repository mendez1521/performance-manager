<?php
require_once __DIR__.'/includes/boot.php';
require_login();
$id = (int)($_GET['id'] ?? my_employee_id());
require_scope($id === my_employee_id() || (can('empleados.ver') && can_manage_employee($id)));
$emp = Database::row('SELECT e.id,u.name FROM employees e LEFT JOIN users u ON u.id=e.user_id AND u.company_id=e.company_id WHERE e.id=? AND e.company_id=?',[$id,current_company_id()]);
require_scope((bool)$emp);
$editable = company_wide_scope() && can('empleados.editar');
$rows = assignment_display_rows($id);
$activeAssignment = $id === my_employee_id() ? active_employee_assignment() : null;
$accountRoleLabel = account_role_level() >= 5 ? 'Dirección ejecutiva' : 'Dirección';
$activeRoleLabel = $activeAssignment ? ((int)$activeAssignment['is_primary'] === 1 && account_role_level() >= 4 ? $accountRoleLabel : (['department_manager'=>'Responsable de departamento','project_leader'=>'Líder de proyecto','manager'=>'Manager'][contextual_role_name()] ?? 'Miembro del equipo')) : 'Sin contexto activo';
$activeAssignmentIds = array_map('intval', array_column(employee_assignments($id, true), 'id'));
if (!$editable && $id !== my_employee_id()) $rows = array_values(array_filter($rows,fn($a)=>can_manage_department($a['department_id'])));
$departments = $editable ? Database::query('SELECT id,name FROM departments WHERE company_id=? ORDER BY name',[current_company_id()]) : [];
$positions = $editable ? Database::query('SELECT id,name FROM positions WHERE company_id=? ORDER BY name',[current_company_id()]) : [];
$supervisors = $editable ? Database::query('SELECT e.id,u.name FROM employees e LEFT JOIN users u ON u.id=e.user_id AND u.company_id=e.company_id WHERE e.company_id=? AND e.id<>? ORDER BY u.name',[current_company_id(),$id]) : [];
$active_page=$id === my_employee_id() ? 'my_contexts' : 'employees'; $page_title='Asignaciones organizacionales';
require __DIR__.'/partials/head.php'; require __DIR__.'/partials/sidebar.php';
?>
<div class="page-header"><div><span class="profile-eyebrow">PERSONAS Y ORGANIZACIÓN</span><h1><?= $id === my_employee_id() ? 'Mis contextos' : 'Asignaciones organizacionales' ?></h1><p class="page-subtitle"><?= $id === my_employee_id() ? 'Tu puesto y tus permisos pueden ser distintos en cada departamento.' : e($emp['name']) ?></p></div><a class="btn btn-ghost" href="<?= $id === my_employee_id() ? 'my-department.php' : 'employees.php' ?>"><?= $id === my_employee_id() ? 'Mi departamento' : 'Empleados' ?></a></div>
<?php foreach (['success','error'] as $key): if ($message=flash($key)): ?><p role="status"><?= e($message) ?></p><?php endif; endforeach; ?>
<?php if ($id === my_employee_id()): ?>
<div class="card assignment-context-intro"><div><span class="profile-eyebrow">ENTORNO ACTIVO</span><h2><?= e($activeAssignment ? (Database::value('SELECT name FROM departments WHERE id=? AND company_id=?', [(int)$activeAssignment['department_id'],current_company_id()]) ?: 'Sin departamento') : 'Sin contexto activo') ?></h2><p>El panel usa los permisos de este entorno. Puedes entrar a otra área sin cambiar de cuenta.</p></div><strong><?= e($activeRoleLabel) ?></strong></div>
<section class="assignment-context-list" aria-label="Mis departamentos">
<?php if (!$rows): ?><div class="card"><h2>Sin contextos asignados</h2><p class="text-muted">Un administrador debe asignarte a un departamento para que puedas trabajar en él.</p></div><?php endif; ?>
<?php foreach ($rows as $a): $isCurrent=(int)($activeAssignment['id'] ?? 0)===(int)$a['id']; $isAvailable=in_array((int)$a['id'],$activeAssignmentIds,true); $roleLabel=(int)$a['is_primary'] === 1 && account_role_level() >= 4 ? $accountRoleLabel : (['department_manager'=>'Responsable de departamento','project_leader'=>'Líder de proyecto','manager'=>'Manager'][(int)$a['is_primary'] === 1 && $a['context_role'] === 'member' ? contextual_role_name() : $a['context_role']] ?? 'Miembro del equipo'); ?>
<article class="assignment-context-card <?= $isCurrent ? 'is-current' : '' ?>"><div class="assignment-context-card-top"><span class="assignment-context-icon"><i data-lucide="building-2" aria-hidden="true"></i></span><div><h3<?= pm_department_attrs($a['department_name'] ?? null) ?>><?= e($a['department_name'] ?: 'Sin departamento') ?></h3><p><?= e($a['position_name'] ?: 'Sin puesto asignado') ?></p></div><?php if ($a['is_primary']): ?><span class="assignment-context-primary">Principal</span><?php endif; ?></div><div class="assignment-context-card-details"><div><small>FUNCIÓN EN ESTA ÁREA</small><strong><?= e($roleLabel) ?></strong></div><div><small>SUPERVISOR</small><strong><?= e($a['supervisor_name'] ?: 'No asignado') ?></strong></div><div><small>DEDICACIÓN</small><strong><?= e($a['allocation_percent']) ?>%</strong></div></div><div class="assignment-context-card-footer"><span><?= $isAvailable ? 'Asignación vigente' : 'Asignación no disponible' ?></span><?php if ($isCurrent): ?><span class="assignment-context-active">Activo ahora</span><?php elseif ($isAvailable): ?><form method="post" action="actions/switch-assignment.php"><?= csrf_field() ?><input type="hidden" name="assignment_id" value="<?= (int)$a['id'] ?>"><button type="submit" class="btn btn-outline btn-small">Entrar a esta área <i data-lucide="arrow-right" aria-hidden="true"></i></button></form><?php endif; ?></div></article>
<?php endforeach; ?>
</section>
<?php else: ?>
<div class="card"><table class="data-table"><thead><tr><th>Departamento</th><th>Puesto</th><th>Supervisor</th><th>Rol en este contexto</th><th>Dedicación</th><th>Estado</th></tr></thead><tbody>
<?php foreach ($rows as $a): ?><tr><td<?= pm_department_attrs($a['department_name'] ?? null) ?>><?= $a['is_primary'] ? '★ ' : '' ?><?= e($a['department_name'] ?: 'Sin departamento') ?><?= $a['is_primary'] ? ' · Principal' : '' ?></td><td><?= e($a['position_name'] ?: '—') ?></td><td><?= e($a['supervisor_name'] ?: '—') ?></td><td><?= ['department_manager'=>'Responsable de departamento','project_leader'=>'Líder de proyecto'][$a['context_role']] ?? 'Miembro' ?></td><td><?= e($a['allocation_percent']) ?>%</td><td><?= badge($a['status']) ?></td></tr><?php endforeach; ?>
</tbody></table></div>
<?php endif; ?>
<?php if ($editable): ?>
<h2>Editar asignaciones</h2>
<p>Para cambiar la principal, marca otra asignación como principal. Las anteriores se conservan como secundarias.</p>
<?php $forms=$rows; $forms[]=['id'=>0,'department_id'=>null,'position_id'=>null,'supervisor_id'=>null,'context_role'=>'member','allocation_percent'=>0,'status'=>'active','start_date'=>null,'end_date'=>null,'is_primary'=>0]; foreach ($forms as $a): ?>
<details class="card" style="padding:16px;margin:12px 0"><summary><?= $a['id'] ? e(($a['is_primary'] ? '★ Principal: ' : '').($a['department_name'] ?: 'Sin departamento')) : '+ Agregar asignación adicional' ?></summary>
<form method="post" action="actions/employee-assignments.php" style="padding-top:16px">
<?= csrf_field() ?><input type="hidden" name="employee_id" value="<?= $id ?>"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
<div class="form-row">
<?php foreach (['department_id'=>['Departamento',$departments],'position_id'=>['Puesto',$positions],'supervisor_id'=>['Supervisor',$supervisors]] as $field=>$options): ?><label class="form-group"><?= $options[0] ?><select class="form-select" name="<?= $field ?>"><option value="0">Sin seleccionar</option><?php foreach ($options[1] as $opt): ?><option value="<?= (int)$opt['id'] ?>" <?= (int)$a[$field]===(int)$opt['id']?'selected':'' ?>><?= e($opt['name']) ?></option><?php endforeach; ?></select></label><?php endforeach; ?>
</div><div class="form-row"><label class="form-group">Rol en este contexto<select class="form-select" name="context_role"><option value="member" <?= $a['context_role']==='member'?'selected':'' ?>>Miembro</option><option value="department_manager" <?= $a['context_role']==='department_manager'?'selected':'' ?>>Responsable de departamento</option><option value="project_leader" <?= $a['context_role']==='project_leader'?'selected':'' ?>>Líder de proyecto</option></select></label><label class="form-group">Dedicación (%)<input class="form-input" type="number" min="0" max="100" step="0.01" name="allocation_percent" value="<?= e($a['allocation_percent']) ?>" required></label><label class="form-group">Estado<select class="form-select" name="status"><option value="active">Activa</option><option value="inactive" <?= $a['status']==='inactive'?'selected':'' ?>>Inactiva</option></select></label></div>
<div class="form-row"><label>Inicio<input class="form-input" type="date" name="start_date" value="<?= e($a['start_date']) ?>"></label><label>Fin<input class="form-input" type="date" name="end_date" value="<?= e($a['end_date']) ?>"></label></div>
<p><label><input type="checkbox" name="is_primary" value="1" <?= $a['is_primary']?'checked':'' ?>> Asignación principal</label></p><p><label><input type="checkbox" name="official_manager" value="1"> Establecer como responsable oficial del departamento</label></p>
<button class="btn btn-primary" type="submit">Guardar asignación</button></form></details>
<?php endforeach; endif; require __DIR__.'/partials/footer.php'; ?>
