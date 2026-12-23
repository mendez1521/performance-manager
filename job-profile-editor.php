<?php
/** Edición del perfil real de una persona, independiente del catálogo de puestos. */
require_once __DIR__ . '/includes/boot.php';
require_login();

$employeeId = (int)($_GET['emp'] ?? 0);
$assignmentId = (int)($_GET['assignment'] ?? 0);
$assignment = job_profile_assignment_for($employeeId, $assignmentId);
require_scope($employeeId > 0 && $assignmentId > 0 && $assignment
    && (int)$assignment['id'] === $assignmentId);

$companyId = current_company_id();
$person = Database::row(
    'SELECT u.name, d.name AS department_name, p.name AS position_name
     FROM employees e JOIN users u ON u.id=e.user_id AND u.company_id=e.company_id
     LEFT JOIN departments d ON d.id=? AND d.company_id=e.company_id
     LEFT JOIN positions p ON p.id=? AND p.company_id=e.company_id
     WHERE e.id=? AND e.company_id=?',
    [(int)$assignment['department_id'], (int)$assignment['position_id'], $employeeId, $companyId]
);
require_scope((bool)$person);

$ready = Database::tableExists('employee_job_profiles');
$profile = $ready ? Database::row(
    'SELECT * FROM employee_job_profiles WHERE company_id=? AND employee_id=? AND assignment_id=?',
    [$companyId, $employeeId, $assignmentId]
) : null;
$isSupervisorEditor = $profile && can_supervise_employee_job_profile($assignment);
require_scope(can_edit_employee_job_profile($assignment) || $isSupervisorEditor);
$fields = [
    ['general_purpose', 'Propósito del puesto', 'Explica para qué existe tu función en este equipo.', 'Ej.: Coordinar la atención de solicitudes y resolver los casos complejos.'],
    ['key_responsibilities', 'Responsabilidades actuales', 'Describe tus tareas recurrentes y las decisiones que tomas. Un punto por línea.', 'Ej.: Priorizar solicitudes nuevas y dar seguimiento a las pendientes.'],
    ['key_deliverables', 'Entregables esperados', 'Indica los resultados concretos que produces, con frecuencia si aplica.', 'Ej.: Informe semanal de casos abiertos y cerrados.'],
    ['core_competencies', 'Competencias necesarias', 'Incluye conocimientos y habilidades que aplicas en tu trabajo real.', 'Ej.: Atención al cliente, análisis de incidencias y manejo del sistema.'],
    ['leadership_competencies', 'Liderazgo y coordinación', 'Completa esta sección solo si coordinas personas o el trabajo de otros.', 'Ej.: Distribuir casos y orientar a integrantes nuevos.'],
    ['performance_indicators', 'Indicadores de desempeño', 'Explica cómo se verifican tus resultados y de dónde sale el dato.', 'Ej.: 90 % de solicitudes respondidas en 24 horas; reporte mensual.'],
];
$filled = 0;
foreach ($fields as [$key]) if (trim((string)($profile[$key] ?? '')) !== '') $filled++;
$active_page = 'job_profile';
$page_title = ($profile ? 'Editar' : 'Crear') . ' perfil individual';
require __DIR__ . '/partials/head.php';
require __DIR__ . '/partials/sidebar.php';
?>
<div class="page-header job-editor-heading">
  <div><span class="profile-eyebrow"><?= $isSupervisorEditor ? 'PERFIL DEL EQUIPO' : 'MI PERFIL DE PUESTO' ?></span><h1><?php if ($isSupervisorEditor): ?><span>Editar perfil de</span> <?= e($person['name']) ?><?php else: ?><?= $profile ? 'Editar mi perfil' : 'Crear mi perfil' ?><?php endif; ?></h1><p<?= pm_department_attrs($person['department_name'] ?? null) ?> class="page-subtitle"><?= e($person['name']) ?> · <?= e($person['position_name'] ?: 'Sin puesto') ?> · <?= e($person['department_name'] ?: 'Sin departamento') ?></p></div>
  <a class="btn btn-outline btn-small" href="job-profile.php?emp=<?= $employeeId ?>&amp;assignment=<?= $assignmentId ?>">Volver al perfil</a>
</div>
<?php if ($message = flash('error')): ?><div class="alert alert-danger"><?= e($message) ?></div><?php endif; ?>
<?php if (!$ready): ?>
  <div class="card job-editor-note">Falta instalar la actualización de perfiles individuales en la base de datos.</div>
<?php else: ?>
<div class="job-editor-layout">
  <form class="card job-editor-form" method="post" action="actions/employee_job_profile.php">
    <?= csrf_field() ?>
    <input type="hidden" name="employee_id" value="<?= $employeeId ?>">
    <input type="hidden" name="assignment_id" value="<?= $assignmentId ?>">
    <div class="job-editor-intro"><h2><?= $isSupervisorEditor ? 'Funciones del empleado' : 'Mis funciones reales' ?></h2><p><?= $isSupervisorEditor ? 'Corrige la información del perfil según las funciones reales de esta persona. El empleado recibirá un aviso cuando guardes los cambios.' : 'Describe el trabajo que haces en este departamento. El formulario empieza vacío y no copia automáticamente la descripción general del puesto. Tu responsable podrá revisar lo que guardes.' ?></p></div>
    <?php foreach ($fields as $index => [$key, $label, $help, $example]): ?>
      <div class="job-editor-field">
        <div class="job-editor-field-head"><span><?= str_pad((string)($index + 1), 2, '0', STR_PAD_LEFT) ?></span><div><label for="jp-<?= e($key) ?>"><?= e($label) ?></label><small><?= e($help) ?></small></div></div>
        <textarea id="jp-<?= e($key) ?>" class="form-input" name="<?= e($key) ?>" rows="<?= $index === 0 ? 3 : 4 ?>" maxlength="10000" placeholder="<?= e($example) ?>"><?= e($profile[$key] ?? '') ?></textarea>
      </div>
    <?php endforeach; ?>
    <div class="job-editor-actions"><a class="btn btn-ghost btn-small" href="job-profile.php?emp=<?= $employeeId ?>&amp;assignment=<?= $assignmentId ?>">Cancelar</a><button class="btn btn-primary btn-small" type="submit"><?= $profile ? 'Guardar cambios' : 'Crear mi perfil' ?></button></div>
  </form>
  <aside class="card job-editor-aside"><span class="profile-eyebrow">GUÍA DE REDACCIÓN</span><h2>Describe tu trabajo</h2><p>El puesto y el nivel vienen de tu asignación. Aquí describes tus funciones concretas, tus resultados y cómo se miden.</p><div class="job-editor-progress"><strong><?= $filled ?> de <?= count($fields) ?> secciones</strong><span><?= $profile ? 'Registradas' : 'Pendientes de crear' ?></span></div><ul><li>Incluye funciones que realizas actualmente.</li><li>Escribe resultados observables.</li><li>Deja liderazgo vacío si no aplica.</li><li>Podrás editarlo cuando cambien tus funciones.</li></ul></aside>
</div>
<?php endif; ?>
<?php require __DIR__ . '/partials/footer.php'; ?>
