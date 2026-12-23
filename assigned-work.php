<?php
/** One supervisor view for assigned tasks, objectives and deliverables. */
require_once __DIR__ . '/includes/boot.php';
require_login();

$available = [];
if (can('tareas.ver') && can('tareas.crear')) $available['tasks'] = ['label'=>'Tareas','page'=>'tasks.php'];
if (can('objetivos.ver') && can('objetivos.crear')) $available['objectives'] = ['label'=>'Objetivos','page'=>'objectives.php'];
if (can('entregables.ver') && (can('entregables.crear') || can('entregables.revisar'))) $available['deliverables'] = ['label'=>'Entregables','page'=>'deliverables.php'];
if (!$available) { set_flash('error','No tienes acceso al seguimiento de asignaciones.'); redirect('dashboard.php'); }
$type = (string)($_GET['type'] ?? array_key_first($available));
if (!isset($available[$type])) $type = array_key_first($available);
$company = current_company_id();
$search = trim((string)($_GET['q'] ?? ''));
$person = max(0,(int)($_GET['person'] ?? 0));
$status = trim((string)($_GET['status'] ?? ''));
$pageNumber = max(1,(int)($_GET['page'] ?? 1));
$statuses = match ($type) {
    'tasks' => ['pendiente'=>'Pendiente','en_progreso'=>'En progreso','en_revision'=>'En revisión','completada'=>'Completada'],
    'objectives' => ['pendiente'=>'Pendiente','en_curso'=>'En curso','en_riesgo'=>'En riesgo','completado'=>'Completado'],
    default => ['pendiente'=>'Pendiente','entregado'=>'Por revisar','rechazado'=>'Corrección solicitada','aprobado'=>'Aprobado','completada'=>'Completada'],
};
if (!isset($statuses[$status])) $status = '';
$params = [$company];
$items = [];
if ($type === 'tasks') {
    $where = 't.company_id=? AND '.resource_scope_sql('tasks','t');
    if (!company_wide_scope() && managed_department_id() <= 0) $where .= ' AND t.created_by='.(int)my_employee_id();
    if ($search !== '') { $where .= ' AND (t.title LIKE ? OR u.name LIKE ?)'; array_push($params,'%'.$search.'%','%'.$search.'%'); }
    if ($person) { $where .= ' AND t.assignee_id=?'; $params[]=$person; }
    if ($status !== '') { $where .= ' AND t.status=?'; $params[]=$status; }
    $from = ' FROM tasks t LEFT JOIN employees e ON e.id=t.assignee_id AND e.company_id=t.company_id LEFT JOIN users u ON u.id=e.user_id AND u.company_id=e.company_id';
    $select = "SELECT t.id,t.title,t.status,t.due_date,u.name AS person_name,t.assignee_id AS person_id,
      (SELECT d.status FROM deliverables d WHERE d.company_id=t.company_id AND d.task_id=t.id AND d.employee_id=t.assignee_id ORDER BY d.id DESC LIMIT 1) AS delivery_status";
} elseif ($type === 'objectives') {
    $where = 'o.company_id=? AND '.resource_scope_sql('objectives','o');
    if (!company_wide_scope() && managed_department_id() <= 0) $where .= ' AND 0=1';
    if ($search !== '') { $where .= ' AND (o.title LIKE ? OR u.name LIKE ?)'; array_push($params,'%'.$search.'%','%'.$search.'%'); }
    if ($person) { $where .= ' AND o.responsible_id=?'; $params[]=$person; }
    if ($status !== '') { $where .= ' AND o.status=?'; $params[]=$status; }
    $from = ' FROM objectives o LEFT JOIN employees e ON e.id=o.responsible_id AND e.company_id=o.company_id LEFT JOIN users u ON u.id=e.user_id AND u.company_id=e.company_id';
    $select = "SELECT o.id,o.title,o.status,o.due_date,u.name AS person_name,o.responsible_id AS person_id,
      (SELECT d.status FROM deliverables d WHERE d.company_id=o.company_id AND d.objective_id=o.id AND d.employee_id=o.responsible_id ORDER BY d.id DESC LIMIT 1) AS delivery_status";
} else {
    $where = 'd.company_id=? AND '.resource_scope_sql('deliverables','d');
    if (!company_wide_scope() && managed_department_id() <= 0) $where .= ' AND d.reviewer_id='.(int)my_employee_id();
    if ($search !== '') { $where .= ' AND (d.title LIKE ? OR u.name LIKE ?)'; array_push($params,'%'.$search.'%','%'.$search.'%'); }
    if ($person) { $where .= ' AND d.employee_id=?'; $params[]=$person; }
    if ($status !== '') { $where .= ' AND d.status=?'; $params[]=$status; }
    $from = ' FROM deliverables d LEFT JOIN employees e ON e.id=d.employee_id AND e.company_id=d.company_id LEFT JOIN users u ON u.id=e.user_id AND u.company_id=e.company_id';
    $select = 'SELECT d.id,d.title,d.status,d.due_date,u.name AS person_name,d.employee_id AS person_id,d.status AS delivery_status';
}
$total = (int)Database::value('SELECT COUNT(*)'.$from.' WHERE '.$where,$params);
$pageSize = 40;
$pages = max(1,(int)ceil($total/$pageSize));
$pageNumber = min($pageNumber,$pages);
$offset = ($pageNumber-1)*$pageSize;
$items = Database::query($select.$from.' WHERE '.$where.' ORDER BY '.($type==='tasks'?'t':($type==='objectives'?'o':'d')).".id DESC LIMIT $pageSize OFFSET $offset",$params) ?: [];
$people = Database::query('SELECT e.id,u.name FROM employees e JOIN users u ON u.id=e.user_id AND u.company_id=e.company_id WHERE e.company_id=? AND '.employee_scope_sql('e.id').' ORDER BY u.name',[$company]) ?: [];
$needsReview = count(array_filter($items,static fn($item)=>$item['delivery_status']==='entregado'));
$active_page = 'assigned_work';
$page_title = 'Seguimiento de asignaciones';
require_once __DIR__.'/partials/head.php';
require_once __DIR__.'/partials/sidebar.php';
?>
<div class="work-monitor"><div class="page-header"><div><h1 data-pm-key="ui.assignment_follow_up"><?= e(pm_text('ui.assignment_follow_up')) ?></h1><p class="page-subtitle">Todo el trabajo asignado y sus entregas en un solo lugar.</p></div><div class="page-actions"><a class="btn btn-outline btn-small" href="<?= e($available[$type]['page']) ?>">Ir a <?= e(mb_strtolower($available[$type]['label'])) ?></a></div></div>
<nav class="assigned-work-tabs" aria-label="Tipo de trabajo"><?php foreach($available as $key=>$section): ?><a class="<?= $type===$key?'active':'' ?>" href="assigned-work.php?type=<?= e($key) ?>"><i aria-hidden="true" data-lucide="<?= ['tasks'=>'list-checks','objectives'=>'target','deliverables'=>'package'][$key] ?>"></i><?= e($section['label']) ?></a><?php endforeach; ?></nav>
<form data-live-filter method="get" action="assigned-work.php" class="assigned-task-filters card">
  <input type="hidden" name="type" value="<?= e($type) ?>">
  <label><span data-pm-key="ui.search_by_title_or_person"><?= e(pm_text('ui.search_by_title_or_person')) ?></span><input type="search" class="form-input" name="q" value="<?= e($search) ?>" placeholder="Título o nombre"></label>
  <label><span data-pm-key="ui.responsible_person"><?= e(pm_text('ui.responsible_person')) ?></span><select class="form-select" name="person"><option value="0">Todas</option><?php foreach($people as $employee): ?><option translate="no" value="<?= (int)$employee['id'] ?>" <?= $person===(int)$employee['id']?'selected':'' ?>><?= e($employee['name']) ?></option><?php endforeach; ?></select></label>
  <label><span data-pm-key="ui.status"><?= e(pm_text('ui.status')) ?></span><select class="form-select" name="status"><option value="">Todos</option><?php foreach($statuses as $value=>$label): ?><option value="<?= e($value) ?>" <?= $status===$value?'selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
  <a class="btn btn-ghost btn-small" href="assigned-work.php?type=<?= e($type) ?>">Limpiar</a>
</form>
<section class="card task-followup" aria-labelledby="assigned-work-title">
  <div class="task-followup-head"><div><span class="task-followup-kicker">SEGUIMIENTO</span><h2 id="assigned-work-title"><?= e($type === 'tasks' ? 'Tareas asignadas' : $available[$type]['label'].' asignados') ?></h2><p data-pm-key="ui.open_each_item_to_see_its_details_and_review_its_submis"><?= e(pm_text('ui.open_each_item_to_see_its_details_and_review_its_submis')) ?></p></div><div class="task-followup-counts"><span><strong><?= $total ?></strong> registros</span><span><strong><?= $needsReview ?></strong> entregas por revisar en esta página</span></div></div>
  <?php if (!$items): ?><p class="task-followup-empty">No hay resultados con estos filtros.</p><?php endif; ?>
  <div class="task-followup-list"><?php foreach($items as $item): ?>
    <?php
      $deliveryStatus=(string)($item['delivery_status']??'');
      $deliveryLabel=match($deliveryStatus){'entregado'=>'Entrega por revisar','aprobado','completada'=>'Entrega aprobada','rechazado'=>'Corrección solicitada',default=>'Sin entrega todavía'};
      $mainHref=match($type){'tasks'=>'tasks.php?task='.(int)$item['id'],'objectives'=>'objectives.php?objective='.(int)$item['id'],default=>'deliverables.php?item='.(int)$item['id']};
      $deliveryHref=$type==='deliverables'?$mainHref:('deliverables.php?'.($type==='tasks'?'task':'objective').'='.(int)$item['id']);
    ?>
    <article class="work-entry">
      <div class="work-info">
        <h3 data-work-text><?= e($item['title']) ?></h3>
        <div class="work-meta">
          <span><i data-lucide="user" aria-hidden="true"></i><?php if ($item['person_name']): ?><span translate="no"><?= e($item['person_name']) ?></span><?php else: ?>Sin responsable<?php endif; ?></span>
          <?php if ($item['due_date']): ?><span><i data-lucide="calendar" aria-hidden="true"></i><time data-localized-short-date="<?= e($item['due_date']) ?>"><?= e(fecha($item['due_date'],'d M Y')) ?></time></span><?php endif; ?>
        </div>
      </div>
      <div class="work-progress">
        <span class="task-followup-state task-followup-state-<?= e($item['status']) ?>"><?= e($statuses[$item['status']]??$item['status']) ?></span>
        <span class="work-delivery" data-status="<?= e($deliveryStatus) ?>"><i aria-hidden="true" data-lucide="<?= match($deliveryStatus){'entregado'=>'clipboard-list','aprobado','completada'=>'check-circle','rechazado'=>'rotate-ccw',default=>'clock'} ?>"></i><?= e($deliveryLabel) ?></span>
      </div>
      <div class="work-links">
        <a href="<?= e($mainHref) ?>">Ver detalle<i data-lucide="arrow-up-right" aria-hidden="true"></i></a>
        <?php if($type!=='deliverables'&&in_array($deliveryStatus,['entregado','aprobado','completada','rechazado'],true)&&can('entregables.ver')): ?>
        <a class="work-open" href="<?= e($deliveryHref) ?>"><i data-lucide="file-text" aria-hidden="true"></i>Ver entrega</a>
        <?php endif; ?>
      </div>
    </article>
  <?php endforeach; ?></div>
  <?php if($pages>1): ?><nav class="assigned-task-pages" aria-label="Páginas de asignaciones" data-pm-label="assignments.pages"><?php if($pageNumber>1): ?><a class="btn btn-ghost btn-small" href="assigned-work.php?<?= e(http_build_query(array_merge($_GET,['page'=>$pageNumber-1]))) ?>">Anterior</a><?php endif; ?><span data-pm-key="common.page" data-page="<?= (int)$pageNumber ?>" data-pages="<?= (int)$pages ?>">Página <?= $pageNumber ?> de <?= $pages ?></span><?php if($pageNumber<$pages): ?><a class="btn btn-ghost btn-small" href="assigned-work.php?<?= e(http_build_query(array_merge($_GET,['page'=>$pageNumber+1]))) ?>">Siguiente</a><?php endif; ?></nav><?php endif; ?>
</section>
</div>
<?php require_once __DIR__.'/partials/footer.php'; ?>
