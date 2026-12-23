<?php
/** Equipo del departamento activo y asignación de trabajo a sus integrantes. */
require_once __DIR__ . '/includes/boot.php';
require_login();
$context = active_employee_assignment();
require_scope(company_wide_scope() || !empty($context['department_id']));
$canAssign = company_wide_scope() || managed_department_id() > 0;
$isProjectTeam = ($context['context_role'] ?? '') === 'project_leader';
$workspaceName = $isProjectTeam ? 'Mi equipo de proyecto' : 'Mi departamento';
$companyId = current_company_id();
$hasCompanyScope = company_wide_scope();
$departmentId = (int)($context['department_id'] ?? 0);
$departments = [];
if ($hasCompanyScope) {
    $departments = Database::query('SELECT id, name FROM departments WHERE company_id = ? ORDER BY name', [$companyId]);
    $departmentId = (int)($_GET['department'] ?? ($departmentId ?: ($departments[0]['id'] ?? 0)));
}
if ($departmentId && $canAssign) require_scope(can_manage_department($departmentId));
$showPersonalSupervisor = !$hasCompanyScope || $departmentId === (int)($context['department_id'] ?? 0);
$supervisor = $showPersonalSupervisor && !empty($context['supervisor_id']) ? Database::row('SELECT u.name, u.avatar, p.name AS position_name FROM employees e JOIN users u ON u.id=e.user_id AND u.company_id=e.company_id LEFT JOIN positions p ON p.id=e.position_id AND p.company_id=e.company_id WHERE e.id=? AND e.company_id=?', [(int)$context['supervisor_id'], $companyId]) : null;
$department = $departmentId ? Database::row('SELECT id, name FROM departments WHERE id = ? AND company_id = ?', [$departmentId, $companyId]) : null;
$members = [];
if ($department) {
    $rows = Database::query("SELECT a.id AS assignment_id, a.employee_id, a.is_primary, a.context_role,
        u.name, u.avatar, p.name AS position_name
        FROM employee_assignments a
        JOIN employees e ON e.id = a.employee_id AND e.company_id = a.company_id
        JOIN users u ON u.id = e.user_id AND u.company_id = e.company_id
        LEFT JOIN positions p ON p.id = a.position_id AND p.company_id = a.company_id
        WHERE a.company_id = ? AND a.department_id = ? AND a.status = 'active' AND e.status = 'active' AND u.is_active = 1
        AND (a.start_date IS NULL OR a.start_date <= CURDATE())
        AND (a.end_date IS NULL OR a.end_date >= CURDATE())
        ORDER BY u.name, a.is_primary DESC, a.id", [$companyId, $departmentId]);
    foreach ($rows as $row) {
        if (!isset($members[(int)$row['employee_id']])) $members[(int)$row['employee_id']] = $row;
    }
}
$selectedId = (int)($_GET['employee'] ?? 0);
if ($selectedId) require_scope($canAssign && isset($members[$selectedId]));
$selected = $members[$selectedId] ?? null;
$leaders = array_filter($members, fn($member) => in_array($member['context_role'], ['department_manager', 'project_leader'], true));
$roleLabels = ['department_manager' => 'Responsable de departamento', 'project_leader' => 'Líder de proyecto'];
$contextRole = $hasCompanyScope ? (account_role_level() >= 5 ? 'Dirección ejecutiva' : 'Dirección') : ($roleLabels[$context['context_role'] ?? ''] ?? 'Miembro del equipo');
$firstName = explode(' ', trim($GLOBALS['current_user']['name'] ?? ($context['employee_name'] ?? 'equipo')))[0];
$departmentName = (string)($department['name'] ?? '');
$departmentLabel = 'pm_department_label';
$departmentAttributes = static function (string $name) use ($departmentLabel): string {
    $attrs = '';
    foreach (['es','en','fr'] as $lang) {
        $attrs .= ' data-locale-text-' . $lang . '="' . e($departmentLabel($name, $lang)) . '"';
    }
    return $attrs;
};
$welcomeMessages = [
    'en' => 'Welcome, ' . $firstName . '. ' . ($hasCompanyScope ? 'Select a department to review its team and assign work.' : 'See your team and the work in ' . ($departmentLabel($departmentName, 'en') ?: 'your department') . '.'),
    'fr' => 'Bienvenue, ' . $firstName . '. ' . ($hasCompanyScope ? 'Choisissez un service pour consulter son équipe et attribuer du travail.' : 'Consultez votre équipe et le travail de ' . ($departmentLabel($departmentName, 'fr') ?: 'votre service') . '.'),
    'es' => 'Bienvenido, ' . $firstName . '. ' . ($hasCompanyScope ? 'Selecciona un departamento para revisar su equipo y asignar trabajo.' : 'Consulta a tu equipo y el trabajo de ' . ($departmentLabel($departmentName, 'es') ?: 'tu departamento') . '.'),
];
$welcomeMessage = $welcomeMessages[app_locale()] ?? $welcomeMessages['en'];
$stats = ['objectives' => 0, 'tasks' => 0, 'deliverables' => 0, 'completed' => 0, 'cycles' => 0];
if ($department) {
    $stats['objectives'] = (int)(Database::row('SELECT COUNT(*) AS total FROM objectives WHERE company_id=? AND department_id=?', [$companyId, $departmentId])['total'] ?? 0);
    $taskStats = Database::row("SELECT COUNT(*) AS total, COALESCE(SUM(t.status='completada'),0) AS completed FROM tasks t JOIN employee_assignments a ON a.id=t.assignment_id AND a.company_id=t.company_id WHERE t.company_id=? AND a.department_id=?", [$companyId, $departmentId]);
    $stats['tasks'] = (int)($taskStats['total'] ?? 0);
    $stats['completed'] = (int)($taskStats['completed'] ?? 0);
    $stats['deliverables'] = (int)(Database::row('SELECT COUNT(*) AS total FROM deliverables d JOIN employee_assignments a ON a.id=d.assignment_id AND a.company_id=d.company_id WHERE d.company_id=? AND a.department_id=?', [$companyId, $departmentId])['total'] ?? 0);
    $stats['cycles'] = (int)(Database::row("SELECT COUNT(*) AS total FROM performance_cycles WHERE company_id=? AND status='activo'", [$companyId])['total'] ?? 0);
}
$active_page = 'my_department';
$page_title = $workspaceName;
require_once __DIR__ . '/partials/head.php';
require_once __DIR__ . '/partials/sidebar.php';
?>
<div class="department-workspace">
  <header class="dept-home-hero"><div><span class="dept-home-kicker"><?= $hasCompanyScope ? 'VISIÓN DE LA EMPRESA' : 'MI CONTEXTO ACTIVO' ?></span><h1><?= e($workspaceName) ?></h1><p data-locale-text-en="<?= e($welcomeMessages['en']) ?>" data-locale-text-es="<?= e($welcomeMessages['es']) ?>" data-locale-text-fr="<?= e($welcomeMessages['fr']) ?>"><?= e($welcomeMessage) ?></p><div class="dept-home-badges"><span<?= $departmentAttributes($department['name'] ?? 'Sin departamento') ?>><?= e($departmentLabel($department['name'] ?? 'Sin departamento', app_locale())) ?></span><span><?= e($contextRole) ?></span><span><?= count($members) ?> persona<?= count($members) === 1 ? '' : 's' ?></span></div></div><div class="dept-home-quick"><?php if ($canAssign && can('objetivos.crear')): ?><a href="objectives.php" class="btn btn-primary btn-small"><i data-lucide="target"></i> Crear objetivo</a><?php endif; ?><?php if ($canAssign && can('tareas.crear')): ?><a href="tasks.php" class="btn btn-outline btn-small"><i data-lucide="list-checks"></i> Crear tarea</a><?php endif; ?></div></header>
  <?php if ($departments): ?>
    <section class="dept-home-departments" aria-label="Explorar departamentos"><div><span class="profile-eyebrow">ALCANCE DE DIRECCIÓN</span><h2>Explorar departamentos</h2><p>Elige un área para ver sus miembros, buscar personas y asignar tareas u objetivos.</p></div><form method="get" class="department-picker" data-department-filter><label for="department-picker">Departamento</label><select id="department-picker" class="form-select" name="department"><?php foreach ($departments as $option): ?><option value="<?= (int)$option['id'] ?>" <?= (int)$option['id'] === $departmentId ? 'selected' : '' ?><?= $departmentAttributes($option['name']) ?>><?= e($departmentLabel($option['name'], app_locale())) ?></option><?php endforeach; ?></select><button class="btn btn-ghost btn-small" type="submit">Ver equipo</button></form><div class="dept-home-department-links"><?php foreach ($departments as $option): ?><a data-department-link href="my-department.php?department=<?= (int)$option['id'] ?>#team" <?= (int)$option['id'] === $departmentId ? 'aria-current="true"' : '' ?><?= $departmentAttributes($option['name']) ?>><?= e($departmentLabel($option['name'], app_locale())) ?></a><?php endforeach; ?></div></section>
  <?php endif; ?>
  <nav class="dept-home-tabs" aria-label="Trabajo del departamento"><a class="is-active" href="#team" aria-current="page">Mi equipo</a><a href="deliverables.php">Entregables</a><a href="objectives.php">Objetivos</a><a href="tasks.php">Tareas</a></nav>
  <?php if ($isProjectTeam && count($members) <= 1): ?><div class="card department-team-empty"><strong>Tu espacio de proyecto está listo.</strong><p class="text-muted">Ya puedes preparar objetivos y tareas. Para asignarlos a otras personas, un administrador debe añadirlas a este contexto desde sus asignaciones organizacionales.</p></div><?php endif; ?>
  <?php if (!$members): ?><div class="card"><h3>Aún no hay personas para mostrar</h3><p class="text-muted">El administrador debe registrar las asignaciones del equipo a este departamento.</p></div><?php endif; ?>
  <div class="dept-home-layout" id="team"><main class="dept-home-main"><section class="department-structure" aria-label="Estructura del equipo">
    <div class="department-structure-heading"><div><span class="profile-eyebrow">MI CONTEXTO ACTIVO</span><h2>Cómo se organiza mi equipo</h2><p>Consulta tu línea de supervisión y las personas responsables de este departamento.</p></div></div>
    <div class="department-structure-grid">
      <article class="department-structure-card department-supervisor-card">
        <div class="department-structure-card-head"><span class="department-structure-icon"><i data-lucide="corner-up-right" aria-hidden="true"></i></span><div><span class="profile-eyebrow"><?= $showPersonalSupervisor ? 'A QUIÉN REPORTO' : 'ÁREA SELECCIONADA' ?></span><h3><?= $showPersonalSupervisor ? 'Supervisor directo' : 'Línea de supervisión' ?></h3></div></div>
        <?php if ($supervisor): ?>
          <div class="department-structure-person"><?= person_avatar_html($supervisor['name'], $supervisor['avatar'] ?? '', 'avatar department-person-avatar') ?><div><strong><?= e($supervisor['name']) ?></strong> <span><?= e($supervisor['position_name'] ?: 'Responsable de seguimiento') ?></span></div></div>
        <?php else: ?>
          <p class="department-structure-empty"><?= $showPersonalSupervisor ? 'Aún no tienes un supervisor directo asignado en este contexto.' : 'Consulta a los responsables del departamento en la tarjeta contigua.' ?></p>
        <?php endif; ?>
      </article>
      <article class="department-structure-card department-leaders-card">
        <div class="department-structure-card-head"><span class="department-structure-icon"><i data-lucide="users-round" aria-hidden="true"></i></span><div><span class="profile-eyebrow">REFERENTES DEL ÁREA</span><h3>Responsables del equipo</h3></div></div>
        <?php if ($leaders): ?>
          <div class="department-leader-list"><?php foreach ($leaders as $leader): ?><div class="department-structure-person"><?= person_avatar_html($leader['name'], $leader['avatar'] ?? '', 'avatar department-person-avatar') ?><div><strong><?= e($leader['name']) ?></strong> <span><?= $leader['context_role'] === 'project_leader' ? 'Líder de proyecto' : 'Responsable de departamento' ?></span></div></div><?php endforeach; ?></div>
        <?php else: ?>
          <p class="department-structure-empty">Este departamento todavía no tiene un responsable asignado.</p>
        <?php endif; ?>
      </article>
    </div>
  </section>
  <div class="department-members-heading"><div><span class="profile-eyebrow">PERSONAS DEL DEPARTAMENTO</span><h2>Compañeros de equipo <span><?= count($members) ?></span></h2></div><p><?= $canAssign ? 'Selecciona una persona para asignarle trabajo.' : 'Personas con asignación vigente en este contexto.' ?></p></div>
  <label class="dept-home-search"><i data-lucide="search" aria-hidden="true"></i><span class="sr-only">Buscar persona del departamento</span><input type="search" id="dept-member-search" placeholder="Buscar por nombre, puesto o función" autocomplete="off"></label>
  <p id="dept-search-empty" class="dept-home-search-empty" hidden>No hay personas que coincidan con la búsqueda.</p>
  <div class="department-members" id="dept-member-list">
  <?php foreach ($members as $member): ?>
    <<?= $canAssign ? 'a' : 'article' ?> class="department-person <?= $selectedId === (int)$member['employee_id'] ? 'is-selected' : '' ?>" data-member-search="<?= e(mb_strtolower($member['name'].' '.($member['position_name'] ?? '').' '.($roleLabels[$member['context_role']] ?? 'Miembro del equipo'), 'UTF-8')) ?>" <?php if ($canAssign): ?>href="my-department.php?department=<?= $departmentId ?>&amp;employee=<?= (int)$member['employee_id'] ?>#assign-work"<?php endif; ?> <?= $selectedId === (int)$member['employee_id'] ? 'aria-current="true"' : '' ?>>
      <?= person_avatar_html($member['name'], $member['avatar'] ?? '', 'avatar department-person-avatar') ?><div><h3><?= e($member['name']) ?><?php if ((int)$member['employee_id'] === my_employee_id()): ?> <span class="department-person-self">Tú</span><?php endif; ?></h3><p><?= e($member['position_name'] ?: 'Sin puesto asignado') ?></p><span class="department-person-role"><?= ['department_manager'=>'Responsable de departamento','project_leader'=>'Líder de proyecto'][$member['context_role']] ?? 'Miembro del equipo' ?></span></div><?php if ($canAssign): ?><span class="department-person-cta">Seleccionar <span aria-hidden="true">→</span></span><?php endif; ?>
    </<?= $canAssign ? 'a' : 'article' ?>>
  <?php endforeach; ?>
  </div>
  </main><aside class="dept-home-side"><section class="dept-home-side-card"><span class="profile-eyebrow">DEPARTAMENTO</span><h2<?= $departmentAttributes($department['name'] ?? 'Sin departamento') ?>><?= e($departmentLabel($department['name'] ?? 'Sin departamento', app_locale())) ?></h2><p><?= count($members) ?> persona<?= count($members) === 1 ? '' : 's' ?> con asignación vigente.</p></section><section class="dept-home-side-card"><span class="profile-eyebrow">ACCESOS RÁPIDOS</span><h2>Trabajo del equipo</h2><a href="deliverables.php">Ver entregables <i data-lucide="arrow-up-right"></i></a><a href="objectives.php">Ver objetivos <i data-lucide="arrow-up-right"></i></a><a href="tasks.php">Ver tareas <i data-lucide="arrow-up-right"></i></a><?php if (company_wide_scope()): ?><a href="settings.php">Configuración <i data-lucide="arrow-up-right"></i></a><?php endif; ?></section></aside></div>
  <section class="dept-home-metrics" aria-label="Resumen del departamento"><div><strong><?= count($members) ?></strong><span>Integrantes</span></div><div><strong><?= $stats['objectives'] ?></strong><span>Objetivos</span></div><div><strong><?= $stats['tasks'] ?></strong><span>Tareas</span></div><div><strong><?= $stats['deliverables'] ?></strong><span>Entregables</span></div><div><strong><?= $stats['completed'] ?></strong><span>Tareas completadas</span></div><div><strong><?= $stats['cycles'] ?></strong><span>Ciclos activos de la empresa</span></div></section>
  <?php if ($selected): ?>
  <section class="card department-work" id="assign-work" aria-labelledby="assign-work-title">
    <div class="card-header"><div><span class="profile-eyebrow">GESTIONAR PERSONA</span><h2 id="assign-work-title"><?= e($selected['name']) ?></h2><p class="text-muted"><span<?= $departmentAttributes($departmentName) ?>><?= e($departmentLabel($departmentName, app_locale())) ?></span> · <?= e($selected['position_name'] ?: 'Sin puesto asignado') ?></p></div><div class="department-work-links"><a class="btn btn-outline btn-small" href="job-profile.php?emp=<?= $selectedId ?>&amp;assignment=<?= (int)$selected['assignment_id'] ?>"><i data-lucide="file-user"></i> Perfil real del puesto</a><a class="link-sm" href="my-department.php?department=<?= $departmentId ?>">Cerrar selección</a></div></div>
    <p class="department-work-help">El responsable y el departamento ya están seleccionados. Elige qué deseas asignar.</p>
    <div class="department-work-options">
    <?php foreach (['task' => ['tareas.crear', 'Asignar tarea', 'list-checks', 'tasks.php', 'assignee_id'], 'objective' => ['objetivos.crear', 'Asignar objetivo', 'target', 'objectives.php', 'responsible_id']] as $kind => $form): ?>
      <?php if (!can($form[0])) continue; ?>
      <details class="department-work-form">
        <summary><i data-lucide="<?= $form[2] ?>" aria-hidden="true"></i><?= $form[1] ?><span aria-hidden="true">+</span></summary>
        <form method="post" action="actions/<?= $form[3] ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="create">
          <input type="hidden" name="<?= $form[4] ?>" value="<?= $selectedId ?>">
          <input type="hidden" name="assignment_id" value="<?= (int)$selected['assignment_id'] ?>">
          <input type="hidden" name="department_id" value="<?= $departmentId ?>">
          <input type="hidden" name="status" value="pendiente">
          <div class="form-group"><label for="<?= $kind ?>-title">Título <?= $kind === 'task' ? 'de la tarea' : 'del objetivo' ?></label><input id="<?= $kind ?>-title" class="form-input" name="title" required maxlength="255"></div>
          <div class="form-group"><label for="<?= $kind ?>-description">Descripción</label><textarea id="<?= $kind ?>-description" class="form-input" name="description" rows="3"></textarea></div>
          <div class="form-group"><label for="<?= $kind ?>-due">Fecha límite</label><input id="<?= $kind ?>-due" class="form-input" type="date" name="due_date"></div>
          <?php if ($kind === 'task'): ?>
          <div class="form-group"><label for="task-priority">Prioridad</label><select id="task-priority" class="form-select" name="priority"><option value="alta">Alta</option><option value="media" selected>Media</option><option value="baja">Baja</option></select></div>
          <div class="form-group"><label for="task-acceptance">Criterios de aceptación</label><textarea id="task-acceptance" class="form-input" name="acceptance_criteria" rows="2" placeholder="¿Qué debe cumplir el trabajo para aprobarlo?"></textarea></div>
          <div class="form-group"><label for="task-evidence">Evidencia esperada</label><textarea id="task-evidence" class="form-input" name="evidence_notes" rows="2" placeholder="Archivos o documentación que debe entregar."></textarea></div>
          <?php endif; ?>
          <button class="btn btn-primary btn-small" type="submit"><?= $form[1] ?></button>
        </form>
      </details>
    <?php endforeach; ?>
    </div>
    <?php if (!can('tareas.crear') && !can('objetivos.crear')): ?><p class="text-muted">Tu cuenta puede consultar el equipo, pero no tiene permisos para asignar tareas u objetivos.</p><?php endif; ?>
  </section>
  <?php endif; ?>
</div>
<script>
(function(){
  if (window.__departmentLiveFilterReady) return;
  window.__departmentLiveFilterReady = true;
  let request;
  function workspace(){return document.querySelector('.department-workspace')}
  async function selectDepartment(id){
    const root=workspace();
    if(!root || !/^\d+$/.test(String(id))) return;
    const picker=root.querySelector('[data-department-filter] select');
    const previous=picker?.querySelector('option[selected]')?.value || new URLSearchParams(location.search).get('department');
    if(request) request.abort();
    request=new AbortController();
    root.setAttribute('aria-busy','true');
    try {
      const url='my-department.php?department='+encodeURIComponent(id);
      const response=await fetch(url+'&ajax=1',{signal:request.signal,headers:{'X-Requested-With':'XMLHttpRequest'}});
      if(!response.ok) throw new Error('HTTP '+response.status);
      const data=await response.json();
      const parsed=new DOMParser().parseFromString(data.html,'text/html');
      const next=parsed.querySelector('.department-workspace');
      if(!next) throw new Error('Vista incompleta');
      if(request.signal.aborted) return;
      root.replaceWith(next);
      history.pushState({spa:true,url,preserveScroll:true},'',url);
      if(window.lucide?.createIcons) window.lucide.createIcons();
    } catch(error) {
      if(error.name==='AbortError') return;
      console.error('Filtro de departamento:',error);
      if(picker && previous) picker.value=previous;
      let notice=root.querySelector('.filter-update-error');
      if(!notice){notice=document.createElement('p');notice.className='filter-update-error';notice.setAttribute('role','alert');root.querySelector('.dept-home-departments')?.appendChild(notice)}
      if(notice) notice.textContent='No se pudo cambiar de departamento. Vuelve a intentarlo.';
    } finally {root.removeAttribute('aria-busy')}
  }
  document.addEventListener('change',function(event){const select=event.target.closest('[data-department-filter] select');if(select && workspace()){event.stopPropagation();selectDepartment(select.value)}},true);
  document.addEventListener('submit',function(event){const form=event.target.closest('[data-department-filter]');if(form && workspace()){event.preventDefault();event.stopPropagation();selectDepartment(form.querySelector('select')?.value)}},true);
  document.addEventListener('click',function(event){const link=event.target.closest('[data-department-link]');if(!link || !workspace() || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button!==0)return;event.preventDefault();event.stopPropagation();selectDepartment(new URL(link.href).searchParams.get('department'))},true);
  document.addEventListener('input',function(event){const input=event.target.closest('#dept-member-search');if(!input || !workspace())return;const term=input.value.trim().toLocaleLowerCase();let visible=0;document.querySelectorAll('#dept-member-list [data-member-search]').forEach(item=>{const show=item.dataset.memberSearch.includes(term);item.hidden=!show;if(show)visible++});const empty=document.getElementById('dept-search-empty');if(empty)empty.hidden=visible!==0});
})();
</script>
<?php require_once __DIR__ . '/partials/footer.php'; ?>
