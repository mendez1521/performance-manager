<?php
require_once __DIR__.'/includes/boot.php';
require_once __DIR__.'/includes/deliverable_activities.php';
require_login();
require_permission('entregables.ver');
$id=(int)($_GET['id']??0);
$parent=scoped_resource('deliverables',$id);
require_scope($parent && !$parent['task_id'] && !$parent['objective_id']);
$rows=deliverable_activity_rows($id);
$progress=deliverable_activity_progress($id);
$editable=can('entregables.crear') && scoped_resource('deliverables',$id,true) && !in_array($parent['status'],['entregado','aprobado','completada'],true);
$options=[];
if ($editable) foreach (['task'=>'tasks','objective'=>'objectives'] as $type=>$table) {
    $scope=resource_scope_sql($table,'r',false);
    foreach (Database::query("SELECT r.id,r.title FROM $table r WHERE $scope ORDER BY r.title") as $r) $options[]=['value'=>$type.':'.$r['id'],'label'=>($type==='task'?'Tarea: ':'Objetivo: ').$r['title']];
}
$active_page='deliverables'; $page_title='Actividades del entregable';
require_once __DIR__.'/partials/head.php'; require_once __DIR__.'/partials/sidebar.php';
?>
<div class="page-header"><div><span class="profile-eyebrow">ENTREGABLE PRINCIPAL</span><h1 data-work-text><?= e($parent['title']) ?></h1><p class="page-subtitle">Cada tarea u objetivo vinculado aporta la misma parte del avance.</p></div><a class="btn btn-ghost btn-small" href="deliverables.php?view=all">Volver a entregables</a></div>
<?php foreach (['success','error'] as $kind): if($message=flash($kind)): ?><p role="status"><?= e($message) ?></p><?php endif; endforeach; ?>
<div class="card" style="margin-bottom:20px"><h2><?= $progress['percent'] ?>% de avance</h2><p><?= $progress['approved'] ?> de <?= $progress['total'] ?> actividades aprobadas.</p><progress max="100" value="<?= $progress['percent'] ?>" style="width:100%" aria-label="Avance del entregable"></progress><p class="text-muted">El envío pendiente de revisión no suma. Agregar o quitar actividades cambia el porcentaje; llegar al 100% no sustituye la revisión final del entregable.</p></div>
<?php if ($editable): ?>
<form method="post" action="actions/deliverable_activities.php" class="card" style="margin-bottom:20px">
<?= csrf_field() ?><input type="hidden" name="deliverable_id" value="<?= $id ?>"><input type="hidden" name="action" value="add">
<div class="form-group"><label for="activity-choice">Vincular una tarea u objetivo</label><select class="form-select" id="activity-choice" name="activity" required><option value="">Seleccionar actividad…</option><?php foreach ($options as $option): ?><option value="<?= e($option['value']) ?>"><?= e($option['label']) ?></option><?php endforeach; ?></select></div>
<button class="btn btn-primary btn-small" type="submit">Agregar actividad</button>
<p class="text-muted" style="margin-top:12px">Puedes crear más actividades en Tareas u Objetivos y vincularlas aquí cuando estén listas.</p>
</form>
<?php endif; ?>
<div class="card"><h3>Actividades vinculadas</h3>
<?php if (!$rows): ?><p class="text-muted">Todavía no hay actividades. El avance comienza en 0%.</p><?php endif; ?>
<?php foreach($rows as $row): ?><div class="card-header" style="border-bottom:1px solid #e2e8f0;padding:16px 0;margin:0"><div><small><?= $row['resource_type']==='task'?'Tarea':'Objetivo' ?></small><h4 data-work-text><?= e($row['title']) ?></h4><span><?= in_array($row['delivery_status'],['aprobado','completada'],true)?'Aprobada':($row['delivery_status']==='entregado'?'En revisión':($row['delivery_status']==='rechazado'?'Por corregir':'Pendiente de entrega')) ?></span> · <?= round(100/count($rows),2) ?>% del total</div>
<?php if($editable): ?><form method="post" action="actions/deliverable_activities.php"><?= csrf_field() ?><input type="hidden" name="action" value="remove"><input type="hidden" name="deliverable_id" value="<?= $id ?>"><input type="hidden" name="activity_id" value="<?= (int)$row['id'] ?>"><button class="btn btn-ghost btn-small" type="submit">Desvincular</button></form><?php endif; ?></div><?php endforeach; ?>
</div>
<?php require_once __DIR__.'/partials/footer.php'; ?>
