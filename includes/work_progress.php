<?php
require_once __DIR__.'/deliverable_activities.php';
function save_personal_work_progress($type, $id, $value) {
    $map = ['task'=>['tasks','assignee_id'], 'objective'=>['objectives','responsible_id'], 'deliverable'=>['deliverables','employee_id']];
    if (!isset($map[$type]) || !my_employee_id() || !is_int($value) || $value < 0 || $value > 100) return false;
    [$table,$owner] = $map[$type];
    $c=current_company_id(); $me=my_employee_id();
    $row=Database::row("SELECT status FROM $table WHERE id=? AND company_id=? AND $owner=? FOR UPDATE",[$id,$c,$me]);
    if (!$row || in_array($row['status'],['completada','completado','aprobado'],true)) return false;
    if ($type==='deliverable' && deliverable_activity_progress($id)!==null) return false;
    if ($type==='objective') Database::execute('UPDATE objectives SET progress=? WHERE id=? AND company_id=? AND responsible_id=?',[$value,$id,$c,$me]);
    else Database::execute('INSERT INTO work_progress (company_id,employee_id,resource_type,resource_id,progress) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE progress=VALUES(progress)',[$c,$me,$type,$id,$value]);
    return true;
}
/** Personal progress is independent from delivery approval and final scores. */
function work_progress_field($type, $row, $owner, $returnTo) {
    static $cache = [];
    if (!isset($cache[$type])) {
        $cache[$type] = [];
        $tables = ['task'=>['tasks','assignee_id'], 'deliverable'=>['deliverables','employee_id']];
        if (isset($tables[$type]) && Database::tableExists('work_progress')) {
            [$table,$ownerKey] = $tables[$type];
            $scope = resource_scope_sql($table, 'w');
            foreach (Database::query("SELECT wp.resource_id,wp.progress FROM work_progress wp JOIN $table w ON w.id=wp.resource_id AND w.company_id=wp.company_id AND w.$ownerKey=wp.employee_id WHERE wp.resource_type=? AND $scope", [$type]) as $entry) {
                $cache[$type][$type.':'.$entry['resource_id']] = $entry['progress'];
            }
        }
    }
    personal_progress_field($type,$row,$cache[$type], my_employee_id()>0 && (int)$owner===my_employee_id(),$returnTo);
}
function personal_progress_field($type, $row, $values, $editable = true, $returnTo = 'mis-asignaciones.php') {
    $id = (int)$row['id'];
    $value = $type === 'objective' ? (int)($row['progress'] ?? 0) : (int)($values[$type . ':' . $id] ?? 0);
    $closed = in_array($row['status'], ['completada', 'completado', 'aprobado'], true);
    if ($closed) $value = 100;
    $value = max(0, min(100, $value));
    $aggregate = $type === 'deliverable' ? deliverable_activity_progress($id) : null;
    if ($aggregate !== null) { $value=$aggregate['percent']; $editable=false; $closed=false; }
    $inputId = 'progress-' . $type . '-' . $id;
    ?>
    <div class="personal-work-progress">
      <?php $progressKey = $editable ? 'work.my_progress' : 'ui.progress_2'; ?>
      <div class="personal-progress-heading"><span><span data-pm-key="<?= $progressKey ?>"><?= e(pm_text($progressKey)) ?></span> <strong><?= $value ?>%</strong></span>
        <?php if (!$closed && $editable): ?><button type="button" class="progress-edit-button" onclick="openModal('<?= $inputId ?>-modal')" aria-haspopup="dialog" aria-controls="<?= $inputId ?>-modal"><i data-lucide="pencil" aria-hidden="true"></i> Actualizar avance</button><?php elseif ($closed): ?><span class="badge badge-success">Finalizado</span><?php endif; ?>
      </div>
      <progress max="100" value="<?= $value ?>" aria-label="Avance de <?= e($row['title']) ?>"><?= $value ?>%</progress>
      <?php if ($aggregate !== null): ?><p class="text-muted" style="font-size:12px;margin-top:8px"><?= $aggregate['approved'] ?> de <?= $aggregate['total'] ?> actividades aprobadas · <a class="link-sm" href="deliverable-activities.php?id=<?= $id ?>">Ver actividades</a></p><?php endif; ?>
      <?php if (!$closed && $editable): ?>
      <div class="modal-overlay" id="<?= $inputId ?>-modal">
      <div class="modal progress-edit-modal" role="dialog" aria-modal="true" aria-labelledby="<?= $inputId ?>-heading">
      <div class="modal-header"><h2 id="<?= $inputId ?>-heading">Actualizar mi avance</h2><button type="button" class="modal-close" aria-label="Cerrar" onclick="closeModal('<?= $inputId ?>-modal')"><i data-lucide="x" aria-hidden="true"></i></button></div>
      <form class="modal-body" action="actions/work_progress.php" method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="return_to" value="<?= e($returnTo) ?>">
        <input type="hidden" name="resource_type" value="<?= $type ?>">
        <input type="hidden" name="resource_id" value="<?= $id ?>">
        <p class="progress-work-title"><?= e($row['title']) ?></p>
        <label for="<?= $inputId ?>">¿Cuánto has avanzado?</label>
        <div class="progress-value-input"><input class="form-input" type="number" id="<?= $inputId ?>" name="progress" min="0" max="100" step="1" value="<?= $value ?>" aria-describedby="<?= $inputId ?>-hint" required><span aria-hidden="true">%</span></div>
        <p class="progress-edit-hint" id="<?= $inputId ?>-hint">Indica un valor de 0 a 100. El avance no sustituye el envío de la evidencia.</p>
        <div class="modal-footer"><button type="button" class="btn btn-ghost btn-small" onclick="closeModal('<?= $inputId ?>-modal')">Cancelar</button><button type="submit" class="btn btn-primary btn-small">Guardar avance</button></div>
      </form>
      </div></div>
      <?php endif; ?>
    </div>
    <?php
}
