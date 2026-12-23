<?php
/**
 * Referencias generales de puestos y revisión de perfiles escritos por empleados.
 */
require_once __DIR__ . '/includes/boot.php';
require_login();
require_permission('puestos.ver', 'dashboard.php');

$user      = $GLOBALS['current_user'];
$companyId = current_company_id();
$canManage = can('puestos.gestionar');
$canManageIndividuals = $canManage || can('empleados.ver') || can('tareas.asignar');
$individualProfilesReady = Database::tableExists('employee_job_profiles');
$reviewTable = Database::tableExists('employee_job_profile_reviews');
$reviewJoin = $reviewTable ? 'LEFT JOIN employee_job_profile_reviews rv ON rv.id=(
    SELECT MAX(rr.id) FROM employee_job_profile_reviews rr WHERE rr.company_id=a.company_id
    AND rr.assignment_id=a.id AND rr.profile_id=ip.id)' : '';
$reviewFields = $reviewTable ? 'rv.snapshot_json, rv.next_review_on' : 'NULL AS snapshot_json, NULL AS next_review_on';
$individualAssignments = $individualProfilesReady && $canManageIndividuals ? Database::query(
    "SELECT a.id AS assignment_id, a.company_id, a.department_id, ip.position_id, a.supervisor_id, supervisor.user_id AS supervisor_account, e.id AS employee_id, u.name AS employee_name,
            d.name AS department_name, p.name AS position_name,
            ip.id AS individual_profile_id, ip.general_purpose, ip.key_responsibilities,
            ip.key_deliverables, ip.core_competencies, ip.leadership_competencies, ip.performance_indicators, $reviewFields
     FROM employee_assignments a
     JOIN employees e ON e.id=a.employee_id AND e.company_id=a.company_id
     LEFT JOIN employees supervisor ON supervisor.id=a.supervisor_id AND supervisor.company_id=a.company_id
     JOIN users u ON u.id=e.user_id AND u.company_id=a.company_id
     LEFT JOIN departments d ON d.id=a.department_id AND d.company_id=a.company_id
     LEFT JOIN positions p ON p.id=a.position_id AND p.company_id=a.company_id
     LEFT JOIN employee_job_profiles ip ON ip.assignment_id=a.id AND ip.company_id=a.company_id AND ip.employee_id=a.employee_id
     $reviewJoin
     WHERE a.company_id=? AND a.status='active'
       AND (a.start_date IS NULL OR a.start_date<=CURDATE())
       AND (a.end_date IS NULL OR a.end_date>=CURDATE())
     AND ".first_profile_assignment_sql()." ORDER BY u.name,d.name,a.id",
    [$companyId]
) : [];
$jpText = static function($es,$en,$fr) {
    $label = ['es'=>$es,'en'=>$en,'fr'=>$fr][app_locale()] ?? $en;
    return '<span data-locale-text-es="'.e($es).'" data-locale-text-en="'.e($en).'" data-locale-text-fr="'.e($fr).'">'.e($label).'</span>';
};
foreach ($individualAssignments as $key => $row) {
    if (!can_review_employee_job_profile($row) && (int)$row['supervisor_account'] !== (int)$user['id']
        && (int)$row['department_id'] !== managed_department_id()) {
        unset($individualAssignments[$key]);
        continue;
    }
    $reviewer = $row['individual_profile_id'] ? job_profile_reviewer($row) : null;
    $mine = job_profile_can_decide($row,$reviewer);
    if (!$mine && !can_review_employee_job_profile($row)) {
        unset($individualAssignments[$key]);
        continue;
    }
    $state = !$row['individual_profile_id'] ? 'empty' : ($reviewTable ? 'pending' : 'missing');
    if ($row['snapshot_json'] && employee_job_profile_review_matches($row,$row)) {
        if (isset(json_decode($row['snapshot_json'],true)['_rejection'])) $state='rejected';
        elseif ($row['next_review_on'] > date('Y-m-d')) $state='approved';
    }
    $individualAssignments[$key]['reviewer_name']=$reviewer['name'] ?? '';
    $individualAssignments[$key]['review_state']=$state;
    $individualAssignments[$key]['decide']=$mine && $state==='pending';
}
unset($row);
$reviewLabels = [
    'empty'=>$jpText('Sin enviar','Not submitted','Non envoyé'),
    'pending'=>$jpText('Por revisar','Awaiting review','À examiner'),
    'missing'=>$jpText('Falta actualizar la base de datos','Database update required','Mise à jour requise'),
    'approved'=>$jpText('Aprobado','Approved','Approuvé'),
    'rejected'=>$jpText('Rechazado','Rejected','Refusé')
];

// ---- Nivel -> etiqueta ----
$levelMap = [
    5 => 'Ejecutivo',
    4 => 'Director',
    3 => 'Jefe de departamento',
    2 => 'Líder de proyecto',
    1 => 'Supervisor',
    0 => 'Colaborador',
];

// ---- Puestos con su perfil (si existe) ----
$positions = Database::query(
    "SELECT p.id, p.name, p.level, d.name AS dept_name,
            jp.status AS prof_status
     FROM positions p
     LEFT JOIN departments d ON d.id = p.department_id
     LEFT JOIN job_profiles jp ON jp.position_id = p.id AND jp.company_id = ?
     WHERE p.company_id = ?
     ORDER BY p.level DESC, p.name ASC",
    [$companyId, $companyId]
);

// ---- Contenido completo de los perfiles (para el modal de edición) ----
$profilesRows = Database::query(
    "SELECT * FROM job_profiles WHERE company_id = ? ORDER BY position_id",
    [$companyId]
);
$profilesById = [];
foreach ($profilesRows as $p) {
    $profilesById[(int)$p['position_id']] = $p;
}

// ---- Estadísticas y cobertura por puesto ----
$sectionKeys = ['general_purpose', 'key_responsibilities', 'key_deliverables', 'core_competencies', 'leadership_competencies', 'performance_indicators'];
$totalPos   = count($positions);
$defined    = 0;
$inReview   = 0;
$completenessById = [];
foreach ($positions as $p) {
    $pid  = (int)$p['id'];
    $prof = $profilesById[$pid] ?? null;
    if ($prof) {
        $filled = 0;
        foreach ($sectionKeys as $k) {
            if (trim((string)($prof[$k] ?? '')) !== '') $filled++;
        }
        $completenessById[$pid] = (int)round($filled / count($sectionKeys) * 100);
        $defined++;
    } else {
        $completenessById[$pid] = 0;
    }
    if (($p['prof_status'] ?? null) === 'en_revision') $inReview++;
}

// ---- Solicitudes de actualización ----
$requestScope = company_wide_scope() ? '' : " AND EXISTS (SELECT 1 FROM employee_assignments ax WHERE ax.company_id = r.company_id AND ax.employee_id = r.employee_id AND ax.department_id = ? AND ax.status = 'active' AND (ax.start_date IS NULL OR ax.start_date <= CURDATE()) AND (ax.end_date IS NULL OR ax.end_date >= CURDATE()))";
$requests = Database::query(
    "SELECT r.*, u.name AS employee_name, u.avatar AS employee_avatar, p.name AS position_name, ru.name AS reviewer_name
     FROM job_profile_updates r
     LEFT JOIN employees e ON e.id = r.employee_id
     LEFT JOIN users u ON u.id = e.user_id
     LEFT JOIN positions p ON p.id = r.position_id
     LEFT JOIN users ru ON ru.id = r.reviewed_by
     WHERE r.company_id = ?$requestScope
     ORDER BY FIELD(r.status,'pendiente','aprobado','rechazado'), r.id DESC",
    company_wide_scope() ? [$companyId] : [$companyId, managed_department_id()]
);
$pendingCount = count(array_filter($requests, fn($r) => $r['status'] === 'pendiente'));
$profileVersions = Database::query(
    'SELECT v.*, p.name AS position_name, u.name AS editor_name FROM job_profile_versions v JOIN positions p ON p.id = v.position_id AND p.company_id = v.company_id LEFT JOIN users u ON u.id = v.changed_by WHERE v.company_id = ? ORDER BY v.changed_at DESC, v.id DESC LIMIT 100',
    [$companyId]
);

$active_page = 'job_profiles';
$page_title = 'Perfiles de puesto';
require_once __DIR__ . '/partials/head.php';
require_once __DIR__ . '/partials/sidebar.php';
?>
      <?php if ($f = flash('success')): ?>
        <div class="jp-note jp-note-success" style="margin:0 0 16px"><i data-lucide="check-circle-2"></i><span><?= e($f) ?></span></div>
      <?php endif; ?>
      <?php if ($err = flash('error')): ?>
        <div class="jp-note jp-note-error" style="margin:0 0 16px"><i data-lucide="alert-triangle"></i><span><?= e($err) ?></span></div>
      <?php endif; ?>

      <!-- ================= HERO ================= -->
      <div class="jp-admin-hero">
        <div>
          <h1 class="jp-admin-title"><span class="ic"><i data-lucide="briefcase-business"></i></span> Perfiles de puesto</h1>
          <p class="jp-admin-sub">Cada empleado describe sus funciones reales en su perfil individual. Aquí puedes consultar esos perfiles y gestionar las referencias generales del catálogo.</p>
        </div>
        <div class="jp-admin-stats">
          <div class="jp-admin-stat"><span class="ic"><i data-lucide="briefcase"></i></span><span><b><?= $totalPos ?></b><span class="d">Puestos</span></span></div>
          <div class="jp-admin-stat"><span class="ic"><i data-lucide="circle-check-big"></i></span><span><b><?= $defined ?></b><span class="d">Referencias de puesto</span></span></div>
          <div class="jp-admin-stat"><span class="ic"><i data-lucide="clock"></i></span><span><b><?= $inReview ?></b><span class="d">En revisión</span></span></div>
          <div class="jp-admin-stat"><span class="ic"><i data-lucide="inbox"></i></span><span><b><?= $pendingCount ?></b><span class="d">Pendientes</span></span></div>
        </div>
      </div>

      <div class="card jp-individual-entry"><div><span class="profile-eyebrow">PERFILES REALES</span><h2 data-pm-key="ui.individual_profile_per_employee"><?= e(pm_text('ui.individual_profile_per_employee')) ?></h2><p data-locale-text-es="Cada empleado completa un solo perfil, aunque tenga varios cargos o departamentos." data-locale-text-en="Each employee completes one profile, even with multiple positions or departments." data-locale-text-fr="Chaque employé remplit un seul profil, même avec plusieurs postes ou services.">Cada empleado completa un solo perfil, aunque tenga varios cargos o departamentos.</p></div><a class="btn btn-primary btn-small" href="my-department.php"><i data-lucide="users"></i> Ver mi equipo</a></div>

      <?php if ($canManageIndividuals && $individualProfilesReady): ?>
      <section class="card job-profile-assignment-list">
        <div class="card-header"><div><h3 data-pm-key="ui.team_individual_profiles"><?= e(pm_text('ui.team_individual_profiles')) ?></h3><small class="text-muted">Consulta el perfil que cada persona escribió para su contexto de trabajo. Solo el empleado puede editarlo.</small></div></div>
        <div class="table-responsive"><table class="data-table"><thead><tr><th data-pm-key="ui.employee_2"><?= e(pm_text('ui.employee_2')) ?></th><th data-pm-key="ui.department"><?= e(pm_text('ui.department')) ?></th><th data-pm-key="ui.position"><?= e(pm_text('ui.position')) ?></th><th data-pm-key="ui.individual_profile"><?= e(pm_text('ui.individual_profile')) ?></th><th data-pm-key="ui.action"><?= e(pm_text('ui.action')) ?></th></tr></thead><tbody>
        <?php foreach ($individualAssignments as $person): ?>
          <tr>
            <td><strong translate="no"><?= e($person['employee_name']) ?></strong></td>
            <td<?= function_exists('pm_department_attrs') ? pm_department_attrs($person['department_name']) : '' ?>><?= e($person['department_name'] ?: '—') ?></td>
            <td><?= e($person['position_name'] ?: 'Sin puesto') ?></td>
            <td>
              <span class="badge <?= $person['review_state']==='approved'?'badge-success':'badge-secondary' ?>"><?= $reviewLabels[$person['review_state']] ?></span>
              <?php if ($person['review_state']==='pending'): ?>
                <small style="display:block;margin-top:6px"><?= $person['reviewer_name'] ? $jpText('Revisa','Reviewer','Responsable').' · '.e($person['reviewer_name']) : $jpText('Sin responsable','No reviewer assigned','Aucun responsable') ?></small>
              <?php endif; ?>
            </td>
            <td style="white-space:normal">
              <a class="btn btn-small <?= $person['decide']?'btn-primary':'btn-outline' ?>" href="job-profile.php?emp=<?= (int)$person['employee_id'] ?><?= $person['decide']?'#profile-decision':'' ?>">
                <?= $person['decide'] ? $jpText('Aprobar o rechazar','Approve or reject','Approuver ou refuser') : $jpText('Ver perfil','View profile','Voir le profil') ?>
              </a>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$individualAssignments): ?><tr><td colspan="5" class="text-muted">No hay empleados con asignaciones activas.</td></tr><?php endif; ?>
        </tbody></table></div>
      </section>
      <?php endif; ?>

      <!-- ================= TABS ================= -->
      <div class="jp-tabs">
        <button class="jp-tab active" data-tab="profiles"><i data-lucide="briefcase"></i> Referencias por puesto <span class="count"><?= $totalPos ?></span></button>
        <button class="jp-tab" data-tab="requests"><i data-lucide="inbox"></i> Solicitudes <span class="count<?= $pendingCount > 0 ? ' is-pending' : '' ?>"><?= count($requests) ?></span></button>
        <button class="jp-tab" data-tab="history"><i data-lucide="history"></i> Historial <span class="count"><?= count($profileVersions) ?></span></button>
      </div>

      <div class="tab-content" id="tab-history">
        <div class="card" style="padding:20px">
          <h3 data-pm-key="ui.job_profile_versions"><?= e(pm_text('ui.job_profile_versions')) ?></h3>
          <p class="text-muted">Cada cambio guarda una copia para consultar lo que estaba vigente antes.</p>
          <?php if (!$profileVersions): ?><p class="text-muted" style="margin-top:16px">Aún no hay versiones registradas.</p><?php endif; ?>
          <?php foreach ($profileVersions as $version): $snapshot = json_decode((string)$version['snapshot_json'], true) ?: []; ?>
            <details class="profile-version-item">
              <summary><strong><?= e($version['position_name']) ?></strong> · versión <?= (int)$version['version_number'] ?> · <?= e(fecha($version['changed_at'], 'd/m/Y H:i')) ?> · <?= e($version['editor_name'] ?: 'Sistema') ?></summary>
              <?php foreach ($sectionKeys as $field): if (trim((string)($snapshot[$field] ?? '')) === '') continue; ?>
                <div><strong><?= e(ucfirst(str_replace('_', ' ', $field))) ?></strong><p><?= nl2br(e($snapshot[$field])) ?></p></div>
              <?php endforeach; ?>
            </details>
          <?php endforeach; ?>
        </div>
      </div>

      <!-- ============ PERFILES ============ -->
      <div class="tab-content active" id="tab-profiles">
        <div class="card">
          <div class="card-header">
            <div>
              <h3 data-pm-key="ui.general_references_by_position"><?= e(pm_text('ui.general_references_by_position')) ?></h3>
              <small class="text-muted"><?= $totalPos ?> puestos registrados · <?= $defined ?> con descripción general. Estas referencias no se copian a los empleados.</small>
            </div>
          </div>
          <div class="table-responsive">
            <table class="data-table">
              <thead>
                <tr>
                  <th data-pm-key="ui.position"><?= e(pm_text('ui.position')) ?></th>
                  <th data-pm-key="ui.level"><?= e(pm_text('ui.level')) ?></th>
                  <th data-pm-key="ui.department"><?= e(pm_text('ui.department')) ?></th>
                  <th data-pm-key="ui.profile_status"><?= e(pm_text('ui.profile_status')) ?></th>
                  <th data-pm-key="ui.coverage"><?= e(pm_text('ui.coverage')) ?></th>
                  <?php if ($canManage): ?><th></th><?php endif; ?>
                </tr>
              </thead>
              <tbody>
                <?php if (!$positions): ?>
                  <tr><td colspan="<?= $canManage ? 6 : 5 ?>" class="text-muted">No hay puestos definidos.</td></tr>
                <?php endif; ?>
                <?php foreach ($positions as $p): ?>
                  <?php
                    $label = $levelMap[(int)$p['level']] ?? ('Nivel ' . (int)$p['level']);
                    $hasProf = !empty($profilesById[(int)$p['id']]);
                    $pstatus = $p['prof_status'] ?? null;
                    $pct = $completenessById[(int)$p['id']] ?? 0;
                  ?>
                  <tr>
                    <td>
                      <div class="cell-user">
                        <span class="avatar avatar-sm"><?= e(initials($p['name'])) ?></span>
                        <strong><?= e($p['name']) ?></strong>
                      </div>
                    </td>
                    <td><span class="badge badge-info"><?= e($label) ?></span></td>
                    <td<?= pm_department_attrs($p['dept_name'] ?? null) ?>><?= e($p['dept_name'] ?: '—') ?></td>
                    <td>
                      <?php if (!$hasProf): ?>
                        <span class="badge badge-secondary">Sin definir</span>
                      <?php elseif ($pstatus === 'en_revision'): ?>
                        <span class="badge badge-warning">En revisión</span>
                      <?php else: ?>
                        <span class="badge badge-success">Definido</span>
                      <?php endif; ?>
                    </td>
                    <td>
                      <span class="jp-mini">
                        <span class="jp-mini-bar"><span class="jp-mini-fill" style="width:<?= $pct ?>%"></span></span>
                        <span class="jp-mini-val"><?= $pct ?>%</span>
                      </span>
                    </td>
                    <?php if ($canManage): ?>
                    <td>
                      <?php if ($hasProf): ?>
                        <button class="btn btn-ghost btn-small js-edit-profile" data-position="<?= (int)$p['id'] ?>" style="width:auto">Editar perfil</button>
                      <?php else: ?>
                        <button class="btn btn-primary btn-small js-edit-profile" data-position="<?= (int)$p['id'] ?>" style="width:auto">Definir perfil</button>
                      <?php endif; ?>
                    </td>
                    <?php endif; ?>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>

      <!-- ============ SOLICITUDES ============ -->
      <div class="tab-content" id="tab-requests">
        <?php if (!$requests): ?>
          <div class="card">
            <div class="card-header">
              <h3 data-pm-key="ui.update_requests"><?= e(pm_text('ui.update_requests')) ?></h3>
              <small class="text-muted">Los colaboradores solicitan cambios en su perfil; aquí los revisas.</small>
            </div>
            <p class="text-muted" style="padding:4px 24px 24px;margin:0">No hay solicitudes registradas.</p>
          </div>
        <?php else: ?>
          <div class="jp-reqs">
            <?php foreach ($requests as $r):
              $cls = $r['status'] === 'aprobado' ? ' ok' : ($r['status'] === 'rechazado' ? ' no' : '');
            ?>
              <div class="jp-req<?= $cls ?>">
                <div style="flex:1;min-width:0">
                  <div class="jp-req-head">
                    <?= person_avatar_html($r['employee_name'] ?: '?', $r['employee_avatar'] ?? '', 'avatar avatar-sm') ?>
                    <strong style="font-size:14px" translate="no"><?= e($r['employee_name'] ?: '—') ?></strong>
                    <?= badge($r['status']) ?>
                    <?php if ($r['position_name']): ?><span class="badge badge-info"><?= e($r['position_name']) ?></span><?php endif; ?>
                    <span class="jp-req-date" style="margin-left:auto"><?= fecha($r['created_at'], 'd M Y H:i') ?></span>
                  </div>
                  <p class="jp-req-text"><?= e($r['description']) ?></p>
                  <?php if ($r['review_note']): ?>
                    <div class="jp-req-note"><i data-lucide="message-square-text"></i><span><b>Nota:</b> <?= e($r['review_note']) ?></span></div>
                  <?php endif; ?>
                  <?php if ($r['reviewer_name']): ?>
                    <small class="text-muted" style="display:block;margin-top:8px">Revisada por <?= e($r['reviewer_name']) ?></small>
                  <?php endif; ?>
                </div>
                <?php if ($canManage && $r['status'] === 'pendiente'): ?>
                  <div style="display:flex;flex-direction:column;gap:6px;justify-content:center">
                    <form method="post" action="actions/job_profile_updates.php" style="display:inline">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="review">
                      <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                      <input type="hidden" name="status" value="aprobado">
                      <button type="submit" class="btn btn-primary btn-small" style="width:100%"><i data-lucide="check"></i> Aprobar</button>
                    </form>
                    <button type="button" class="btn btn-danger btn-small js-open-reject"
                        data-id="<?= (int)$r['id'] ?>" data-name="<?= e($r['employee_name'] ?: 'el colaborador') ?>"><i data-lucide="x"></i> Rechazar</button>
                  </div>
                <?php elseif (!$canManage): ?>
                  <span class="text-muted" style="font-size:12px;align-self:center">La administración revisa; el responsable puede editar el perfil individual</span>
                <?php endif; ?>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

      <!-- ============ MODAL: EDITAR PERFIL ============ -->
      <div class="modal-overlay" id="profileEditModal">
        <div class="modal modal-lg">
          <div class="modal-header">
            <h2 id="profileModalTitle">Editar perfil de puesto</h2>
            <button class="modal-close" onclick="closeModal('profileEditModal')"><i data-lucide="x"></i></button>
          </div>
          <form class="modal-body" method="post" action="actions/job_profiles.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="position_id" id="profPositionId" value="">
            <div class="form-group">
              <label data-pm-key="ui.general_purpose_of_the_role"><?= e(pm_text('ui.general_purpose_of_the_role')) ?></label>
              <textarea class="form-input" rows="3" name="general_purpose" placeholder="Propósito general del puesto..."></textarea>
            </div>
            <div class="form-group">
              <label data-pm-key="ui.key_responsibilities"><?= e(pm_text('ui.key_responsibilities')) ?></label>
              <textarea class="form-input" rows="4" name="key_responsibilities" placeholder="Una responsabilidad por línea..."></textarea>
            </div>
            <div class="form-group">
              <label data-pm-key="ui.key_deliverables"><?= e(pm_text('ui.key_deliverables')) ?></label>
              <textarea class="form-input" rows="3" name="key_deliverables" placeholder="Entregables clave del puesto..."></textarea>
            </div>
            <div class="form-row">
              <div class="form-group">
                <label data-pm-key="ui.core_competencies"><?= e(pm_text('ui.core_competencies')) ?></label>
                <textarea class="form-input" rows="4" name="core_competencies" placeholder="Competencias básicas..."></textarea>
              </div>
              <div class="form-group">
                <label data-pm-key="ui.leadership_competencies"><?= e(pm_text('ui.leadership_competencies')) ?></label>
                <textarea class="form-input" rows="4" name="leadership_competencies" placeholder="Competencias de liderazgo..."></textarea>
              </div>
            </div>
            <div class="form-group">
              <label data-pm-key="ui.performance_indicators"><?= e(pm_text('ui.performance_indicators')) ?></label>
              <textarea class="form-input" rows="3" name="performance_indicators" placeholder="Indicadores de desempeño..."></textarea>
            </div>
            <div class="modal-footer">
              <button type="button" class="btn btn-ghost btn-small" onclick="closeModal('profileEditModal')">Cancelar</button>
              <button type="submit" class="btn btn-primary btn-small"><i data-lucide="save"></i> Guardar perfil</button>
            </div>
          </form>
        </div>
      </div>

      <!-- ============ MODAL: RECHAZAR SOLICITUD ============ -->
      <div class="modal-overlay" id="rejectModal">
        <div class="modal">
          <div class="modal-header">
            <h2 data-pm-key="ui.reject_request"><?= e(pm_text('ui.reject_request')) ?></h2>
            <button class="modal-close" onclick="closeModal('rejectModal')"><i data-lucide="x"></i></button>
          </div>
          <form class="modal-body" method="post" action="actions/job_profile_updates.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="review">
            <input type="hidden" name="id" id="rejectId" value="">
            <input type="hidden" name="status" value="rechazado">
            <p class="text-muted" style="margin-top:0">Indica el motivo del rechazo para <strong id="rejectName">el colaborador</strong>:</p>
            <div class="form-group">
              <label data-pm-key="ui.note_optional"><?= e(pm_text('ui.note_optional')) ?></label>
              <textarea class="form-input" rows="3" name="review_note" placeholder="Ej: La responsabilidad propuesta se incorporará en la próxima revisión del puesto..."></textarea>
            </div>
            <div class="modal-footer">
              <button type="button" class="btn btn-ghost btn-small" onclick="closeModal('rejectModal')">Cancelar</button>
              <button type="submit" class="btn btn-danger btn-small">Rechazar solicitud</button>
            </div>
          </form>
        </div>
      </div>

      <script>
      (function () {
        var PROFILES = <?= json_encode($profilesById, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        var EDIT_FIELDS = ['general_purpose','key_responsibilities','key_deliverables','core_competencies','leadership_competencies','performance_indicators'];

        document.querySelectorAll('.js-edit-profile').forEach(function (btn) {
          btn.addEventListener('click', function () {
            var pid = btn.getAttribute('data-position');
            document.getElementById('profPositionId').value = pid;
            var prof = PROFILES[pid] || {};
            EDIT_FIELDS.forEach(function (f) {
              var el = document.querySelector('#profileEditModal textarea[name="' + f + '"]');
              if (el) el.value = prof[f] || '';
            });
            var title = document.getElementById('profileModalTitle');
            if (title) {
              var cell = btn.closest('tr');
              var name = cell ? cell.querySelector('td strong') : null;
              title.textContent = (prof && prof.id ? 'Editar perfil' : 'Definir perfil') + (name ? ' · ' + name.textContent : '');
            }
            openModal('profileEditModal');
          });
        });

        document.querySelectorAll('.js-open-reject').forEach(function (btn) {
          btn.addEventListener('click', function () {
            document.getElementById('rejectId').value = btn.getAttribute('data-id');
            document.getElementById('rejectName').textContent = btn.getAttribute('data-name') || 'el colaborador';
            openModal('rejectModal');
          });
        });

        document.querySelectorAll('.jp-tabs .jp-tab').forEach(function (t) {
          t.addEventListener('click', function () {
            document.querySelectorAll('.jp-tabs .jp-tab').forEach(function (x) { x.classList.remove('active'); });
            document.querySelectorAll('.tab-content').forEach(function (x) { x.classList.remove('active'); });
            t.classList.add('active');
            var target = document.getElementById('tab-' + t.getAttribute('data-tab'));
            if (target) target.classList.add('active');
          });
        });

        if (window.lucide) { try { lucide.createIcons(); } catch (e) {} }
      })();
      </script>
<?php require_once __DIR__ . '/partials/footer.php'; ?>
