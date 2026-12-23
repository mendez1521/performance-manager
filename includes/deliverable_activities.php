<?php
/** Parent deliverables aggregate approved activities; evidence deliveries remain separate. */
function deliverable_activity_rows($parentId) {
    $c = current_company_id();
    return Database::query("SELECT a.id,a.resource_type,a.resource_id,
        COALESCE(t.title,o.title) AS title,
        (SELECT d.status FROM deliverables d
         WHERE d.company_id=a.company_id AND d.id<>a.deliverable_id
         AND ((a.resource_type='task' AND d.task_id=t.id AND d.employee_id=t.assignee_id)
           OR (a.resource_type='objective' AND d.objective_id=o.id AND d.task_id IS NULL AND d.employee_id=o.responsible_id))
         ORDER BY d.id DESC LIMIT 1) AS delivery_status
        FROM deliverable_activities a
        LEFT JOIN tasks t ON a.resource_type='task' AND t.id=a.resource_id AND t.company_id=a.company_id
        LEFT JOIN objectives o ON a.resource_type='objective' AND o.id=a.resource_id AND o.company_id=a.company_id
        WHERE a.company_id=? AND a.deliverable_id=? AND (t.id IS NOT NULL OR o.id IS NOT NULL)
        ORDER BY a.id", [$c,(int)$parentId]);
}
function deliverable_activity_progress($parentId) {
    $parent=Database::row('SELECT task_id,objective_id FROM deliverables WHERE id=? AND company_id=?',[(int)$parentId,current_company_id()]);
    if (!$parent || $parent['task_id'] || $parent['objective_id']) return null;
    $rows=deliverable_activity_rows($parentId);
    $approved=count(array_filter($rows,fn($r)=>in_array($r['delivery_status'],['aprobado','completada'],true)));
    return ['total'=>count($rows),'approved'=>$approved,'percent'=>$rows ? round(100*$approved/count($rows),2) : 0];
}
function link_deliverable_activity($parentId,$type,$resourceId) {
    if (!can('entregables.crear')) throw new DomainException('No tienes permiso para organizar entregables.');
    $parent=scoped_resource('deliverables',$parentId,true);
    $table=['task'=>'tasks','objective'=>'objectives'][$type]??null;
    if (!$parent || $parent['task_id'] || $parent['objective_id'] || !$table) throw new DomainException('Selecciona un entregable principal y una actividad válida.');
    if (in_array($parent['status'],['entregado','aprobado','completada'],true)) throw new DomainException('No se puede cambiar el alcance de una entrega enviada o aprobada.');
    $child=scoped_resource($table,$resourceId,true);
    if (!$child) throw new DomainException('La actividad no pertenece a tu alcance.');
    $c=current_company_id();
    // Never count both an objective and one of its tasks in the same parent.
    if ($type==='task' && !empty($child['objective_id'])) {
        $duplicate=Database::value("SELECT id FROM deliverable_activities WHERE company_id=? AND deliverable_id=? AND resource_type='objective' AND resource_id=?",[$c,$parentId,$child['objective_id']]);
    } elseif ($type==='objective') {
        $duplicate=Database::value("SELECT a.id FROM deliverable_activities a JOIN tasks t ON t.id=a.resource_id AND t.company_id=a.company_id WHERE a.company_id=? AND a.deliverable_id=? AND a.resource_type='task' AND t.objective_id=?",[$c,$parentId,$resourceId]);
    }
    if (!empty($duplicate)) throw new DomainException('Este objetivo y sus tareas no pueden contarse dos veces. Vincula el objetivo o sus tareas.');
    Database::execute('INSERT INTO deliverable_activities (company_id,deliverable_id,resource_type,resource_id) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE resource_id=VALUES(resource_id)',[$c,$parentId,$type,$resourceId]);
}
