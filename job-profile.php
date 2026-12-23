<?php
/**
 * Perfil individual del empleado en su contexto activo de puesto y departamento.
 * La descripción general del catálogo de puestos se guarda por separado.
 */
require_once __DIR__ . '/includes/boot.php';
require_login();

$user      = $GLOBALS['current_user'];
$companyId = current_company_id();
$myEmpId   = my_employee_id();
$personal  = personal_scope();

$id = (int)($_GET['emp'] ?? 0) ?: $myEmpId;
if ($id <= 0) {
    set_flash('error', 'No tienes un registro de empleado vinculado.');
    redirect('dashboard.php');
}
$assignment = job_profile_assignment_for($id);
$reviewer = job_profile_reviewer($assignment);
if ($id !== $myEmpId) require_scope(job_profile_can_decide($assignment,$reviewer) || (company_wide_scope() && (can('puestos.ver') || can('empleados.ver')))
    || (managed_department_id() > 0 && can('empleados.ver') && can_manage_employee($id))
    || (can('tareas.asignar') && my_employee_id() > 0));

$isOwn = ($id === $myEmpId);

// ---- Datos del empleado y su puesto ----
$emp = Database::row(
    "SELECT e.id, e.status, e.position_id, e.department_id, e.supervisor_id,
            u.name, u.email, u.avatar,
            d.name AS department_name, p.name AS position_name,
            su.name AS supervisor_name
     FROM employees e
     JOIN users u ON u.id = e.user_id
     LEFT JOIN departments d ON d.id = e.department_id
     LEFT JOIN positions p ON p.id = e.position_id
     LEFT JOIN employees se ON se.id = e.supervisor_id
     LEFT JOIN users su ON su.id = se.user_id
     WHERE e.id = $id AND e.company_id = $companyId"
);
if (!$emp) {
    set_flash('error', 'Empleado no encontrado.');
    redirect($personal ? 'dashboard.php' : 'employees.php');
}

if ($id !== $myEmpId) require_scope((bool)$assignment);
$canEditProfile = can_edit_employee_job_profile($assignment);
$canReviewProfile = job_profile_can_decide($assignment,$reviewer);
$canSuperviseProfile = can_supervise_employee_job_profile($assignment);
$supervisedProfiles = $isOwn && can('tareas.asignar') && Database::tableExists('employee_job_profiles') ? Database::query(
    'SELECT a.id AS assignment_id,e.id AS employee_id,u.name AS employee_name,p.id AS profile_id
     FROM employee_assignments a JOIN employees e ON e.id=a.employee_id AND e.company_id=a.company_id
     JOIN users u ON u.id=e.user_id AND u.company_id=e.company_id
     LEFT JOIN employee_job_profiles p ON p.assignment_id=a.id AND p.company_id=a.company_id
     WHERE a.company_id=? AND a.supervisor_id=? AND a.status=?
       AND (a.start_date IS NULL OR a.start_date<=CURDATE())
       AND (a.end_date IS NULL OR a.end_date>=CURDATE()) AND '.first_profile_assignment_sql().' ORDER BY u.name',
    [$companyId, $myEmpId, 'active']
) : [];
$hasIndividualProfiles = Database::tableExists('employee_job_profiles');
if ($assignment) {
    $emp['position_id'] = $assignment['position_id'];
    $emp['department_id'] = $assignment['department_id'];
    $emp['supervisor_id'] = $assignment['supervisor_id'];
    $emp['position_name'] = $assignment['position_id'] ? Database::value('SELECT name FROM positions WHERE id = ? AND company_id = ?', [(int)$assignment['position_id'], $companyId]) : null;
    $emp['department_name'] = $assignment['department_id'] ? Database::value('SELECT name FROM departments WHERE id = ? AND company_id = ?', [(int)$assignment['department_id'], $companyId]) : null;
    $emp['supervisor_name'] = $assignment['supervisor_id'] ? Database::value('SELECT u.name FROM employees e JOIN users u ON u.id=e.user_id WHERE e.id = ? AND e.company_id = ?', [(int)$assignment['supervisor_id'], $companyId]) : null;
}

// Perfil individual de la persona en este contexto; el catálogo general no se
// presenta como si describiera automáticamente su trabajo real.
$profile = $hasIndividualProfiles && $assignment ? Database::row(
    'SELECT * FROM employee_job_profiles WHERE company_id = ? AND employee_id = ? AND assignment_id = ?',
    [$companyId, $id, (int)$assignment['id']]
) : null;
$profileReviewsReady = Database::tableExists('employee_job_profile_reviews');
$latestProfileReview = $profile && $profileReviewsReady ? Database::row(
    'SELECT r.*,u.name AS reviewer_name FROM employee_job_profile_reviews r JOIN users u ON u.id=r.reviewed_by WHERE r.company_id=? AND r.assignment_id=? ORDER BY r.id DESC LIMIT 1',
    [$companyId, (int)$assignment['id']]
) : null;
$matchesReview=$profile && $latestProfileReview && employee_job_profile_review_matches($profile,$latestProfileReview);
$rejection=$matchesReview ? (json_decode($latestProfileReview['snapshot_json'],true)['_rejection']??null) : null;
$profileNeedsReview=$profile && $rejection===null && (!$matchesReview || $latestProfileReview['next_review_on']<=date('Y-m-d'));
// ---- Mis solicitudes de actualización ----
$requests = $isOwn ? Database::query(
    "SELECT * FROM job_profile_updates
     WHERE company_id = ? AND employee_id = ? ORDER BY id DESC LIMIT 20",
    [$companyId, $id]
) : [];

// ---- Secciones del perfil ----
$sections = [
    ['icon' => 'compass',     'title' => 'Propósito real del puesto', 'key' => 'general_purpose',        'desc' => 'Para qué existe esta función en el equipo', 'acc' => 'acc-blue',    'span' => true],
    ['icon' => 'list-checks', 'title' => 'Responsabilidades actuales', 'key' => 'key_responsibilities',   'desc' => 'Qué hace esta persona en la práctica', 'acc' => 'acc-indigo',  'span' => false],
    ['icon' => 'package',     'title' => 'Entregables esperados',      'key' => 'key_deliverables',       'desc' => 'Resultados concretos de su trabajo', 'acc' => 'acc-emerald', 'span' => false],
    ['icon' => 'brain',       'title' => 'Competencias necesarias',    'key' => 'core_competencies',      'desc' => 'Conocimientos y habilidades aplicables', 'acc' => 'acc-violet',  'span' => false],
    ['icon' => 'award',       'title' => 'Liderazgo y coordinación',   'key' => 'leadership_competencies', 'desc' => 'Responsabilidades de liderazgo, si existen', 'acc' => 'acc-amber',   'span' => false],
    ['icon' => 'gauge',       'title' => 'Indicadores de desempeño',   'key' => 'performance_indicators', 'desc' => 'Cómo se mide su trabajo real', 'acc' => 'acc-rose',    'span' => false],
];

// Render known interface copy in the selected language on the first response.
// Keep the Spanish source on the element so changing language works immediately.
function jp_ui(string $source): string
{
    $en = [
        'Sin puesto asignado' => 'No position assigned', 'Sin departamento' => 'No department',
        'Propósito real del puesto' => 'Actual purpose of the position',
        'Para qué existe esta función en el equipo' => 'Why this role exists on the team',
        'Responsabilidades actuales' => 'Current responsibilities',
        'Qué hace esta persona en la práctica' => 'What this person does in practice',
        'Entregables esperados' => 'Expected deliverables',
        'Resultados concretos de su trabajo' => 'Concrete results of their work',
        'Competencias necesarias' => 'Required competencies',
        'Conocimientos y habilidades aplicables' => 'Relevant knowledge and skills',
        'Liderazgo y coordinación' => 'Leadership and coordination',
        'Responsabilidades de liderazgo, si existen' => 'Leadership responsibilities, if any',
        'Indicadores de desempeño' => 'Performance indicators',
        'Cómo se mide su trabajo real' => 'How their actual work is measured',
        'El perfil individual aún no está creado. Usa «Crear perfil» para describir tus funciones reales.' => 'The individual profile has not been created yet. Use “Create my profile” to describe your actual duties.',
        'El perfil individual aún no está creado. El empleado debe completar sus funciones reales desde su perfil de puesto.' => 'The individual profile has not been created yet. The employee must describe their actual duties in their job profile.',
    ];
    $fr = [
        'Sin puesto asignado' => 'Aucun poste attribué', 'Sin departamento' => 'Sans département',
        'Propósito real del puesto' => 'Objectif réel du poste',
        'Para qué existe esta función en el equipo' => 'Pourquoi ce rôle existe dans l’équipe',
        'Responsabilidades actuales' => 'Responsabilités actuelles',
        'Qué hace esta persona en la práctica' => 'Ce que cette personne fait en pratique',
        'Entregables esperados' => 'Livrables attendus',
        'Resultados concretos de su trabajo' => 'Résultats concrets de son travail',
        'Competencias necesarias' => 'Compétences requises',
        'Conocimientos y habilidades aplicables' => 'Connaissances et compétences utiles',
        'Liderazgo y coordinación' => 'Direction et coordination',
        'Responsabilidades de liderazgo, si existen' => 'Responsabilités de direction, le cas échéant',
        'Indicadores de desempeño' => 'Indicateurs de performance',
        'Cómo se mide su trabajo real' => 'Comment son travail est mesuré',
        'El perfil individual aún no está creado. Usa «Crear perfil» para describir tus funciones reales.' => 'Le profil individuel n’a pas encore été créé. Utilisez « Créer mon profil » pour décrire vos fonctions réelles.',
        'El perfil individual aún no está creado. El empleado debe completar sus funciones reales desde su perfil de puesto.' => 'Le profil individuel n’a pas encore été créé. L’employé doit décrire ses fonctions réelles dans son profil de poste.',
    ];
    return match (app_locale()) {
        'en' => $en[$source] ?? $source,
        'fr' => $fr[$source] ?? $source,
        default => $source,
    };
}

/** Renderiza el contenido de una sección: lista si tiene varias líneas, párrafo si es una. */
function jp_body($raw)
{
    $raw = trim((string)$raw);
    if ($raw === '') return '';
    $lines = array_values(array_filter(array_map('trim', preg_split('/\R+/', $raw)), fn($l) => $l !== ''));
    if (count($lines) <= 1) {
        return '<p data-work-text class="jp-text">' . nl2br(e($raw)) . '</p>';
    }
    $html = '<ul data-work-text class="jp-list">';
    foreach ($lines as $l) $html .= '<li>' . e($l) . '</li>';
    return $html . '</ul>';
}

// Cobertura del perfil (secciones completas sobre el total).
$filled = 0;
foreach ($sections as $s) {
    if ($profile && trim((string)($profile[$s['key']] ?? '')) !== '') $filled++;
}
$completeness = $profile ? (int)round($filled / count($sections) * 100) : 0;

// Estado del perfil (con o sin perfil definido).
if (!$emp['position_name']) {
    $statusPill = '<span class="jp-state off"><i></i> Sin puesto</span>';
} elseif (!$profile) {
    $statusPill = '<span class="jp-state warn"><i></i> Pendiente</span>';
} elseif ($completeness < 100) {
    $statusPill = '<span class="jp-state warn"><i></i> En elaboración</span>';
} else {
    $statusPill = '<span class="jp-state"><i></i> Perfil completo</span>';
}

if ($rejection!==null) $statusPill='<span class="jp-state warn">Perfil de puesto rechazado</span>';
$active_page = 'job_profile';
$page_title = 'Perfil de puesto';
require_once __DIR__ . '/partials/head.php';
require_once __DIR__ . '/partials/sidebar.php';
?>
      <div class="jp-wrap">

        <?php if ($f = flash('success')): ?>
          <div class="jp-note jp-note-success" style="margin:0 0 16px"><i data-lucide="check-circle-2"></i><span><?= e($f) ?></span></div>
        <?php endif; ?>
        <?php if ($err = flash('error')): ?>
          <div class="jp-note jp-note-error" style="margin:0 0 16px"><i data-lucide="alert-triangle"></i><span><?= e($err) ?></span></div>
        <?php endif; ?>

        <header class="jp-clean-heading card">
          <div><span class="profile-eyebrow">PERFORMANCE MANAGER / PERFIL DE PUESTO</span><h1 data-pm-key="ui.job_profile"><?= e(pm_text('ui.job_profile')) ?></h1><p data-pm-key="ui.information_responsibilities_competencies_and_indicator"><?= e(pm_text('ui.information_responsibilities_competencies_and_indicator')) ?></p></div>
          <span class="jp-clean-person"><?= person_avatar_html($emp['name'], $emp['avatar'] ?? '', 'avatar avatar-sm') ?> <?= e($emp['name']) ?></span>
        </header>

        <nav class="jp-clean-tabs" aria-label="Secciones del perfil">
          <a class="is-active" href="<?= $isOwn ? 'job-profile.php' : e('job-profile.php?emp=' . $id . '&assignment=' . (int)($assignment['id'] ?? 0)) ?>">Perfil del puesto</a>
          <?php if ($isOwn): ?><a href="mis-asignaciones.php">Mis asignaciones</a><?php endif; ?>
          <?php if ($canEditProfile && $hasIndividualProfiles): ?><a href="job-profile-editor.php?emp=<?= $id ?>&amp;assignment=<?= (int)$assignment['id'] ?>"><?= $profile ? 'Editar mi perfil' : 'Crear mi perfil' ?></a><?php endif; ?>
          <?php if ($canSuperviseProfile && $profile): ?><a href="job-profile-editor.php?emp=<?= $id ?>&amp;assignment=<?= (int)$assignment['id'] ?>">Editar perfil</a><?php endif; ?>
        </nav>
        <?php if ($supervisedProfiles): ?><section class="card jp-review-panel"><div><span class="profile-eyebrow">PERFILES QUE SUPERVISO</span><h2 data-pm-key="ui.my_team_s_profiles"><?= e(pm_text('ui.my_team_s_profiles')) ?></h2><p data-pm-key="ui.open_a_profile_to_review_correct_or_delete_it"><?= e(pm_text('ui.open_a_profile_to_review_correct_or_delete_it')) ?></p></div><div class="jp-supervised-links"><?php foreach ($supervisedProfiles as $supervised): ?><a class="btn btn-outline btn-small" href="job-profile.php?emp=<?= (int)$supervised['employee_id'] ?>&amp;assignment=<?= (int)$supervised['assignment_id'] ?>"><?= e($supervised['employee_name']) ?> · <?= $supervised['profile_id'] ? 'Ver perfil' : 'Pendiente' ?></a><?php endforeach; ?></div></section><?php endif; ?>

        <section class="jp-clean-person-card card" aria-label="Empleado y contexto">
          <?= person_avatar_html($emp['name'], $emp['avatar'] ?? '', 'jp-clean-avatar') ?>
          <div class="jp-clean-person-info"><h2 translate="no"><?= e($emp['name']) ?></h2><p<?= pm_department_attrs($emp['department_name'] ?? null) ?>><?php if ($emp['position_name']): ?><?= e($emp['position_name']) ?><?php else: ?><span data-locale-source="Sin puesto asignado"><?= e(jp_ui('Sin puesto asignado')) ?></span><?php endif; ?> · <?php if ($emp['department_name']): ?><?= e($emp['department_name']) ?><?php else: ?><span data-locale-source="Sin departamento"><?= e(jp_ui('Sin departamento')) ?></span><?php endif; ?></p><small><?= e($emp['email']) ?></small></div>
          <div class="jp-clean-facts"><div><span data-pm-key="ui.department"><?= e(pm_text('ui.department')) ?></span><strong<?= pm_department_attrs($emp['department_name'] ?? null) ?>><?= e($emp['department_name'] ?: '—') ?></strong></div><div><span data-pm-key="ui.direct_supervisor_2"><?= e(pm_text('ui.direct_supervisor_2')) ?></span><strong><?= e($emp['supervisor_name'] ?: 'No asignado') ?></strong></div><div><span data-pm-key="ui.profile_status"><?= e(pm_text('ui.profile_status')) ?></span><?= $statusPill ?></div></div>
        </section>

        <?php if ($profile && !$profileReviewsReady): ?>
          <p class="jp-note jp-note-warn" data-locale-text-es="Falta instalar la tabla de revisiones. Contacta al administrador." data-locale-text-en="The review table is missing. Contact your administrator." data-locale-text-fr="La table des révisions est absente. Contactez votre administrateur.">Falta instalar la tabla de revisiones. Contacta al administrador.</p>
        <?php endif; ?>
        <?php if ($profile && $profileReviewsReady): ?>
          <section class="card jp-review-panel">
            <div style="min-width:0;overflow-wrap:anywhere">
              <span class="profile-eyebrow">REVISIÓN DEL PERFIL</span>
              <h2><?= $rejection!==null?'Perfil de puesto rechazado':($profileNeedsReview?'Revisión pendiente':'Perfil de puesto aprobado') ?></h2>
              <?php if ($profileNeedsReview): ?>
                <p><span data-pm-key="ui.reviewer"><?= e(pm_text('ui.reviewer')) ?></span> · <?= e($reviewer['name']??'—') ?></p>
                <?php if ($reviewer && !$isOwn && !$canReviewProfile): ?>
                  <small data-i18n-skip><?= e(['en'=>'Reviewer account','es'=>'Cuenta revisora','fr'=>'Compte responsable'][app_locale()]) ?> #<?= (int)$reviewer['user_id'] ?> · <?= e(['en'=>'Your account','es'=>'Tu cuenta','fr'=>'Votre compte'][app_locale()]) ?> #<?= (int)$user['id'] ?></small>
                <?php endif; ?>
                <?php if (!$reviewer): ?><small data-pm-key="ui.no_reviewer_is_available_contact_your_administrator"><?= e(pm_text('ui.no_reviewer_is_available_contact_your_administrator')) ?></small><?php endif ?>
              <?php else: ?>
                <p><span data-pm-key="ui.reviewed_by"><?= e(pm_text('ui.reviewed_by')) ?></span> <?= e($latestProfileReview['reviewer_name']) ?></p>
                <?php if ($rejection!==null): ?>
                  <strong data-pm-key="ui.reason_for_rejection"><?= e(pm_text('ui.reason_for_rejection')) ?></strong>
                  <p translate="no" style="white-space:pre-wrap"><?= e($rejection) ?></p>
                  <?php if ($isOwn): ?><a class="btn btn-primary btn-small" href="job-profile-editor.php?emp=<?= $id ?>&amp;assignment=<?= (int)$assignment['id'] ?>">Corregir y volver a enviar</a><?php endif ?>
                <?php else: ?>
                  <?php if ($approvalNote = json_decode($latestProfileReview['snapshot_json'],true)['_approval_note'] ?? ''): ?>
                    <p translate="no" style="white-space:pre-wrap"><?= e($approvalNote) ?></p>
                  <?php endif; ?>
                  <p><span data-pm-key="ui.next_review"><?= e(pm_text('ui.next_review')) ?></span> · <span data-localized-short-date="<?= e($latestProfileReview['next_review_on']) ?>"><?= e(localized_short_date($latestProfileReview['next_review_on'])) ?></span></p>
                  <small><?= $latestProfileReview['employee_acknowledged_at']?'Lectura confirmada por el empleado':'Pendiente de lectura del empleado' ?></small>
                <?php endif ?>
              <?php endif ?>
            </div>
        <?php if ($profileReviewsReady && $canReviewProfile && $profileNeedsReview): ?>
          <section id="profile-decision" class="jp-decision" style="scroll-margin-top:110px;flex:1 0 100%;min-width:0;padding:16px 0 0;margin:0;border-top:1px solid #dbe5f1">
            <form method="post" action="actions/employee_job_profile_review.php">
              <?= csrf_field() ?>
              <input type="hidden" name="employee_id" value="<?= $id ?>">
              <input type="hidden" name="assignment_id" value="<?= (int)$assignment['id'] ?>">
              <input type="hidden" name="version" value="<?= hash('sha256',serialize($profile)) ?>">
              <label><strong data-locale-text-es="Motivo de la decisión" data-locale-text-en="Reason for your decision" data-locale-text-fr="Motif de la décision">Motivo de la decisión</strong>
                <small data-locale-text-es="El empleado recibirá este mensaje. Máximo 240 caracteres." data-locale-text-en="The employee will receive this message. Up to 240 characters." data-locale-text-fr="Le salarié recevra ce message. Maximum 240 caractères.">El empleado recibirá este mensaje. Máximo 240 caracteres.</small>
                <textarea class="form-input" name="reason" required rows="2" maxlength="240" style="width:100%;margin:10px 0"></textarea>
              </label>
              <div style="display:flex;gap:12px;flex-wrap:wrap">
                <button class="btn btn-primary" name="action" value="approve" data-locale-text-es="Aprobar perfil" data-locale-text-en="Approve profile" data-locale-text-fr="Approuver le profil">Aprobar perfil</button>
                <button class="btn btn-outline" name="action" value="reject" data-locale-text-es="Rechazar perfil" data-locale-text-en="Reject profile" data-locale-text-fr="Refuser le profil">Rechazar perfil</button>
              </div>
            </form>
          </section>
        <?php endif ?>
            <?php if ($profileNeedsReview && !$canReviewProfile && $reviewer && !$isOwn): ?>
              <?php if ((int)$reviewer['user_id'] !== (int)$user['id']): ?>
                <small data-locale-text-es="La revisión está asignada a otra cuenta. Comprueba el usuario vinculado al supervisor." data-locale-text-en="Another account is assigned to review this profile. Check the account linked to the supervisor." data-locale-text-fr="La validation est attribuée à un autre compte. Vérifiez le compte du responsable.">La revisión está asignada a otra cuenta. Comprueba el usuario vinculado al supervisor.</small>
              <?php else: ?>
                <small data-locale-text-es="Tu cuenta es la revisora, pero falta autorización en el contexto actual. Consulta al administrador." data-locale-text-en="You are the reviewer but lack permission in this context. Contact your administrator." data-locale-text-fr="Vous êtes responsable de la validation mais vos droits sont insuffisants dans ce contexte. Contactez votre administrateur.">Tu cuenta es la revisora, pero falta autorización en el contexto actual. Consulta al administrador.</small>
              <?php endif; ?>
            <?php endif; ?>
            <?php if ($isOwn && $rejection===null && !$profileNeedsReview && $latestProfileReview && !$latestProfileReview['employee_acknowledged_at']): ?><form class="jp-review-ack" method="post" action="actions/employee_job_profile_review.php"><?= csrf_field() ?><input type="hidden" name="action" value="acknowledge"><input type="hidden" name="employee_id" value="<?= $id ?>"><input type="hidden" name="assignment_id" value="<?= (int)$assignment['id'] ?>"><label>Comentario opcional<textarea class="form-input" name="employee_comment" rows="2" maxlength="10000"></textarea></label><button class="btn btn-outline btn-small">Confirmar lectura</button></form><?php endif; ?>
          </section>
        <?php endif; ?>

        <?php if (!$hasIndividualProfiles): ?>
          <div class="jp-note jp-note-warn"><i data-lucide="triangle-alert"></i><span data-pm-key="ui.the_individual_profiles_database_update_must_be_install"><?= e(pm_text('ui.the_individual_profiles_database_update_must_be_install')) ?></span></div>
        <?php elseif (!$assignment): ?>
          <div class="jp-note jp-note-warn"><i data-lucide="triangle-alert"></i><span data-pm-key="ui.an_active_assignment_is_required_for_this_context"><?= e(pm_text('ui.an_active_assignment_is_required_for_this_context')) ?></span></div>
        <?php elseif (!$profile): ?>
          <?php $missingProfileMessage = $canEditProfile ? 'El perfil individual aún no está creado. Usa «Crear perfil» para describir tus funciones reales.' : 'El perfil individual aún no está creado. El empleado debe completar sus funciones reales desde su perfil de puesto.'; ?>
          <div class="jp-note jp-note-info"><i data-lucide="info"></i><span data-locale-source="<?= e($missingProfileMessage) ?>"><?= e(jp_ui($missingProfileMessage)) ?></span></div>
        <?php endif; ?>

        <div class="jp-clean-sections" aria-label="Contenido del perfil">
          <?php foreach ($sections as $index => $section):
            $raw = trim((string)($profile[$section['key']] ?? ''));
            $body = jp_body($raw);
          ?>
            <details class="jp-clean-section" <?= $index === 0 ? 'open' : '' ?>>
              <summary><span class="jp-clean-section-icon"><i data-lucide="<?= e($section['icon']) ?>"></i></span><span class="jp-clean-section-label"><strong data-locale-source="<?= e($section['title']) ?>"><?= e(jp_ui($section['title'])) ?></strong><small data-locale-source="<?= e($section['desc']) ?>"><?= e(jp_ui($section['desc'])) ?></small></span><i data-lucide="chevron-down" class="jp-clean-chevron"></i></summary>
              <div class="jp-clean-section-body"><?= $body !== '' ? $body : '<p class="jp-clean-empty">Pendiente de completar por el empleado.</p>' ?></div>
            </details>
          <?php endforeach; ?>
        </div>

        <?php if ($canEditProfile && $hasIndividualProfiles): ?><div class="jp-clean-footer"><a class="btn btn-primary btn-small" href="job-profile-editor.php?emp=<?= $id ?>&amp;assignment=<?= (int)$assignment['id'] ?>"><i data-lucide="file-pen-line"></i> <?= $profile ? 'Editar mi perfil' : 'Crear mi perfil' ?></a></div><?php endif; ?>
        <?php if ($canSuperviseProfile && $profile): ?><div class="jp-clean-footer"><a class="btn btn-primary btn-small" href="job-profile-editor.php?emp=<?= $id ?>&amp;assignment=<?= (int)$assignment['id'] ?>"><i data-lucide="file-pen-line"></i> Editar perfil</a><form method="post" action="actions/employee_job_profile.php" onsubmit="return confirm(window.APP_LOCALE === 'en' ? 'Delete this person’s job profile? They will need to complete it again.' : (window.APP_LOCALE === 'fr' ? 'Supprimer le profil de poste de cette personne ? Elle devra le remplir de nouveau.' : '¿Eliminar el perfil de puesto de esta persona? Deberá completarlo de nuevo.'))"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="employee_id" value="<?= $id ?>"><input type="hidden" name="assignment_id" value="<?= (int)$assignment['id'] ?>"><button class="btn btn-outline btn-small" type="submit">Eliminar perfil</button></form></div><?php endif; ?>
        <!-- ================= MIS SOLICITUDES ================= -->
        <?php if ($isOwn && !empty($requests)): ?>
          <div class="jp-section-title">
            <i data-lucide="history"></i>
            <h2 data-pm-key="ui.my_update_requests"><?= e(pm_text('ui.my_update_requests')) ?></h2>
            <span class="badge badge-info"><?= count($requests) ?></span>
          </div>
          <div class="jp-reqs">
            <?php foreach ($requests as $r):
              $cls = $r['status'] === 'aprobado' ? ' ok' : ($r['status'] === 'rechazado' ? ' no' : '');
            ?>
              <div class="jp-req<?= $cls ?>">
                <div style="flex:1;min-width:0">
                  <div class="jp-req-head">
                    <span class="jp-req-date"><?= fecha($r['created_at'], 'd M Y H:i') ?></span>
                    <?= badge($r['status']) ?>
                  </div>
                  <p data-work-text class="jp-req-text"><?= e($r['description']) ?></p>
                  <?php if ($r['review_note']): ?>
                    <div class="jp-req-note"><i data-lucide="message-square-text"></i><span><b>Respuesta:</b> <?= e($r['review_note']) ?></span></div>
                  <?php endif; ?>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

<?php require_once __DIR__ . '/partials/footer.php'; ?>

