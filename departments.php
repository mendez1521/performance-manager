<?php
/**
 * Departamentos - administra la estructura de la organización.
 * Conectada a la base de datos real.
 */
require_once __DIR__ . '/includes/boot.php';
require_login();
require_permission('departamentos.ver');

$user = $GLOBALS['current_user'];
$companyId = current_company_id();
require_scope(company_wide_scope() || managed_department_id() > 0);
$departmentScope = company_wide_scope() ? '' : ' AND d.id = '.managed_department_id();
$positionScope = company_wide_scope() ? '' : ' AND p.department_id = '.managed_department_id();
$showArchived = company_wide_scope() && ($_GET['view'] ?? '') === 'archived';
$statusScope = $showArchived ? ' AND d.is_active=0' : ' AND d.is_active=1';

// ---- Departamentos con su manager y count de empleados ----
$departments = Database::query(
    "SELECT d.id, d.name, d.description, d.manager_id, d.is_active,
            mu.name AS manager_name,
            (SELECT COUNT(DISTINCT a.employee_id) FROM employee_assignments a WHERE a.company_id=d.company_id AND a.department_id=d.id AND a.status='active' AND (a.start_date IS NULL OR a.start_date<=CURDATE()) AND (a.end_date IS NULL OR a.end_date>=CURDATE())) AS total_members
     FROM departments d
     LEFT JOIN employees me ON me.id = d.manager_id
     LEFT JOIN users mu ON mu.id = me.user_id
     WHERE d.company_id = $companyId$departmentScope$statusScope
     ORDER BY d.is_active DESC, d.name ASC"
);
$memberRows = company_wide_scope() ? Database::query("SELECT a.department_id, a.employee_id, a.is_primary FROM employee_assignments a WHERE a.company_id=? AND a.status='active' AND (a.start_date IS NULL OR a.start_date<=CURDATE()) AND (a.end_date IS NULL OR a.end_date>=CURDATE())", [$companyId]) : [];
$memberIdsByDepartment = [];
$primaryIdsByDepartment = [];
foreach ($memberRows as $memberRow) {
    $memberIdsByDepartment[(int)$memberRow['department_id']][] = (int)$memberRow['employee_id'];
    if ((int)$memberRow['is_primary'] === 1) $primaryIdsByDepartment[(int)$memberRow['department_id']][] = (int)$memberRow['employee_id'];
}

// ---- Empleados para el select de responsable (modal) ----
$managers = Database::query(
    "SELECT e.id, u.name
     FROM employees e
     JOIN users u ON u.id = e.user_id
     WHERE e.company_id = $companyId
     AND e.status='active' AND u.is_active=1 ORDER BY u.name"
);

$active_page = 'departments';
$page_title = 'Departamentos';
require_once __DIR__ . '/partials/head.php';
require_once __DIR__ . '/partials/sidebar.php';
?>
      <div class="page-header">
        <div>
          <h1>Departamentos</h1>
          <p class="page-subtitle">Administra la estructura de tu organización</p>
        </div>
<div class="page-actions">
          <?php if (can('departamentos.gestionar') && company_wide_scope()): ?>
          <button class="btn btn-primary btn-small" onclick="resetDepartmentModal()"><i data-lucide="plus"></i> Nuevo departamento</button>
          <?php endif; ?>
        </div>
      </div>

      <?php if (company_wide_scope()): ?><nav class="department-view-switch" aria-label="Estado de departamentos"><a class="btn <?= $showArchived?'btn-ghost':'btn-outline' ?> btn-small" href="departments.php">Activos</a><a class="btn <?= $showArchived?'btn-outline':'btn-ghost' ?> btn-small" href="departments.php?view=archived">Eliminados del listado</a></nav><?php endif; ?>

      <?php if ($f = flash('success')): ?>
        <div class="modal-overlay" style="position:static;margin-bottom:16px;background:#dcfce7;color:#16a34a;border-radius:10px;padding:12px;display:block"><?= e($f) ?></div>
      <?php endif; ?>
      <?php if ($err = flash('error')): ?>
        <div class="modal-overlay" style="position:static;margin-bottom:16px;background:#fee2e2;color:#dc2626;border-radius:10px;padding:12px;display:block"><?= e($err) ?></div>
      <?php endif; ?>

      <div class="departments-clean-grid">
        <?php if (!$departments): ?>
          <div class="department-clean-card">
            <strong><?= $showArchived?'Sin departamentos eliminados':'Sin departamentos activos' ?></strong>
            <span class="text-muted"><?= $showArchived?'Los departamentos retirados aparecerán aquí.':'Agrega tu primer departamento.' ?></span>
          </div>
        <?php endif; ?>

        <?php foreach ($departments as $dept): ?>
          <article class="department-clean-card">
            <div class="department-clean-header">
              <span class="department-clean-icon"><i data-lucide="building-2" aria-hidden="true"></i></span>
              <span class="badge <?= (int)$dept['is_active'] ? 'badge-info' : 'badge-secondary' ?>"><?= (int)$dept['is_active'] ? 'Activo' : 'Inactivo' ?></span>
            </div>
            <h3<?= pm_department_attrs($dept['name'] ?? null) ?>><?= e($dept['name']) ?></h3>
            <p class="department-clean-description"><?= e($dept['description'] ?: 'Sin descripción') ?></p>
            <div class="department-clean-facts"><span><i data-lucide="users" aria-hidden="true"></i> <?= (int)$dept['total_members'] ?> integrante<?= (int)$dept['total_members'] === 1 ? '' : 's' ?></span><span><i data-lucide="user-round-check" aria-hidden="true"></i> <?= e($dept['manager_name'] ?: 'Sin responsable') ?></span></div>
            <div class="department-clean-actions">
<button class="btn btn-ghost btn-small" type="button" data-edit="deptModal" data-view="true" data-id="<?= (int)$dept['id'] ?>" data-name="<?= e($dept['name']) ?>" data-manager_id="<?= (int)($dept['manager_id'] ?? 0) ?>" data-description="<?= e($dept['description'] ?? '') ?>" data-members="<?= e(implode(',', $memberIdsByDepartment[(int)$dept['id']] ?? [])) ?>" data-primary="<?= e(implode(',', $primaryIdsByDepartment[(int)$dept['id']] ?? [])) ?>"><i data-lucide="eye"></i> Ver</button>
              <?php if (can('departamentos.gestionar')): ?>
              <button class="btn btn-outline btn-small" type="button" data-edit="deptModal" data-id="<?= (int)$dept['id'] ?>" data-name="<?= e($dept['name']) ?>" data-manager_id="<?= (int)($dept['manager_id'] ?? 0) ?>" data-description="<?= e($dept['description'] ?? '') ?>" data-members="<?= e(implode(',', $memberIdsByDepartment[(int)$dept['id']] ?? [])) ?>" data-primary="<?= e(implode(',', $primaryIdsByDepartment[(int)$dept['id']] ?? [])) ?>"><i data-lucide="pencil"></i> Editar equipo</button>
              <?php if ((int)$dept['is_active'] && company_wide_scope()): ?>
                <button class="btn-icon" title="Eliminar del listado" aria-label="Eliminar del listado <?= e($dept['name']) ?>" data-delete="actions/departments.php" data-id="<?= (int)$dept['id'] ?>" data-msg="<?= e('¿Eliminar "' . $dept['name'] . '" del listado? Su historial se conservará y podrás restaurarlo.') ?>"><i data-lucide="trash-2"></i></button>
              <?php elseif (company_wide_scope()): ?>
                <form method="post" action="actions/departments.php" style="display:inline"><?= csrf_field() ?><input type="hidden" name="action" value="activate"><input type="hidden" name="id" value="<?= (int)$dept['id'] ?>"><button class="btn-icon" title="Reactivar" type="submit"><i data-lucide="rotate-ccw"></i></button></form>
              <?php endif; ?>
              <?php endif; ?>
            </div>
          </article>
        <?php endforeach; ?>

        <?php if (can('departamentos.gestionar') && company_wide_scope()): ?>
        <div class="objective-card objective-card-new" onclick="resetDepartmentModal()" style="cursor:pointer">
          <span class="objective-new-icon"><i data-lucide="plus"></i></span>
          <strong>Nuevo departamento</strong>
          <span>Agrega un departamento a tu organización</span>
        <?php else: ?>
        <div class="objective-card objective-card-new" style="cursor:default;opacity:.55">
          <span class="objective-new-icon"><i data-lucide="plus"></i></span>
          <strong>Sin acceso</strong>
          <span>Solo la administración puede crear departamentos</span>
        <?php endif; ?>
        </div>
      </div>

  <div class="modal-overlay" id="deptModal">
    <div class="modal department-clean-modal">
      <div class="modal-header">
        <h2>Nuevo departamento</h2>
        <button class="modal-close" onclick="closeModal('deptModal')"><i data-lucide="x"></i></button>
      </div>
      <form class="modal-body" method="post" action="actions/departments.php">
        <?= csrf_field() ?>
        <input type="hidden" name="id" value="">
        <input type="hidden" name="action" value="create">
        <?php if (company_wide_scope()): ?><input type="hidden" name="manage_members" value="1"><?php endif; ?>
        <div class="form-group">
          <label>Nombre</label>
          <input type="text" class="form-input" name="name" placeholder="Ej: Recursos Humanos">
        </div>
        <div class="form-group">
          <label>Responsable</label>
          <select class="form-select" name="manager_id">
            <option value="0">Seleccionar...</option>
            <?php foreach ($managers as $m): ?>
              <option value="<?= (int)$m['id'] ?>"><?= e($m['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label>Descripción</label>
          <textarea class="form-input" rows="3" name="description" placeholder="Describe el propósito del departamento"></textarea>
        </div>
        <?php if (company_wide_scope()): ?><div class="department-member-picker"><div><strong>Integrantes del departamento</strong><p>Selecciona quienes trabajarán en esta área. Sus asignaciones principales se conservan.</p></div><input type="search" id="department-member-search" class="form-input" placeholder="Buscar empleado" aria-label="Buscar empleado"><div class="department-member-list"><?php foreach ($managers as $m): ?><label class="department-member-option" data-member-name="<?= e(mb_strtolower($m['name'],'UTF-8')) ?>"><input type="checkbox" name="member_ids[]" value="<?= (int)$m['id'] ?>"><span><?= e($m['name']) ?></span></label><?php endforeach; ?></div><small id="department-member-count">0 integrantes seleccionados</small></div><?php endif; ?>
        <div class="modal-footer">
          <button type="button" class="btn btn-ghost btn-small" onclick="closeModal('deptModal')">Cancelar</button>
          <button type="submit" class="btn btn-primary btn-small">Guardar departamento</button>
        </div>
      </form>
    </div>
  </div>
<script>(function(){
  window.resetDepartmentModal=function(){const modal=document.getElementById('deptModal');if(!modal)return;modal.querySelector('form').reset();modal.querySelector('input[name=action]').value='create';modal.querySelector('input[name=id]').value='';modal.querySelector('.modal-header h2').textContent='Nuevo departamento';window.openModal('deptModal');modal.querySelectorAll('.department-member-option').forEach(row=>{row.hidden=false;row.querySelector('input').disabled=false});updateDepartmentMemberCount()};
  function updateDepartmentMemberCount(){const modal=document.getElementById('deptModal'),count=modal?.querySelectorAll('input[name="member_ids[]"]:checked').length||0,label=modal?.querySelector('#department-member-count');if(label)label.textContent=count+' integrante'+(count===1?'':'s')+' seleccionado'+(count===1?'':'s')}
  if(!window.__departmentMemberPickerReady){
    window.__departmentMemberPickerReady=true;
    document.addEventListener('click',function(event){const button=event.target.closest('[data-edit="deptModal"]');if(!button)return;const ids=new Set((button.dataset.members||'').split(',').filter(Boolean)),primary=new Set((button.dataset.primary||'').split(',').filter(Boolean));queueMicrotask(()=>{document.querySelectorAll('#deptModal input[name="member_ids[]"]').forEach(input=>{input.checked=ids.has(input.value);input.disabled=primary.has(input.value)||button.dataset.view==='true'});updateDepartmentMemberCount()})},true);
    document.addEventListener('input',function(event){if(event.target.id==='department-member-search'){const term=event.target.value.trim().toLocaleLowerCase();document.querySelectorAll('#deptModal .department-member-option').forEach(row=>row.hidden=!row.dataset.memberName.includes(term))}},true);
    document.addEventListener('change',function(event){if(event.target.matches('#deptModal input[name="member_ids[]"]'))updateDepartmentMemberCount()},true);
  }
})();</script>
<?php require_once __DIR__ . '/partials/footer.php'; ?>

