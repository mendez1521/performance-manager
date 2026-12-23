<?php
$assignableParents = array_values(array_filter($parents, static fn($p) => (int)$p['is_active']===1 && (company_wide_scope() || ($p['assignment_id'] && can_evaluate_assignment((int)$p['assignment_id'])))));
$quickMembers = array_values(array_filter($teamMembers, static fn($member) => trim((string)$member['department_ids']) !== ''));
$canQuickTask = $requiredReady && can('tareas.crear');
$canQuickObjective = $objectivesReady && can('objetivos.crear');
if ($assignableParents && $quickMembers && ($canQuickTask || $canQuickObjective)):
?>
<section id="assign-work" class="card continuous-quick-create" aria-labelledby="continuous-quick-title">
  <div class="continuous-quick-head"><small><?= continuous_ui('ASIGNAR TRABAJO','ASSIGN WORK','ATTRIBUER UN TRAVAIL') ?></small><h2 id="continuous-quick-title"><?= continuous_ui('Asigna un entregable o un objetivo','Assign a deliverable or objective','Attribuer un livrable ou un objectif') ?></h2><p><?= continuous_ui('Completa los datos básicos. El empleado recibirá el trabajo en su espacio.','Complete the basic details. The employee will receive the work in their space.','Renseignez les informations essentielles. L’employé recevra le travail dans son espace.') ?></p></div>
  <form id="continuous-quick-form" method="post" action="actions/continuous-work.php" class="continuous-quick-form">
    <?= csrf_field() ?><input type="hidden" name="action" id="continuous-quick-action" value="<?= $canQuickTask?'create_task':'create_objective' ?>">
    <p class="continuous-form-step"><span>1</span><?= continuous_ui('Elige qué vas a asignar','Choose what to assign','Choisissez ce que vous allez attribuer') ?></p>
    <div class="continuous-quick-types" role="group" aria-label="<?= e(continuous_plain('Tipo de trabajo','Work type','Type de travail')) ?>">
      <?php if($canQuickTask): ?><button type="button" class="continuous-type-button is-active" data-kind="create_task" onclick="continuousSetKind('create_task')"><?= continuous_ui('Entregable','Deliverable','Livrable') ?></button><?php endif; ?>
      <?php if($canQuickObjective): ?><button type="button" class="continuous-type-button <?= $canQuickTask?'':'is-active' ?>" data-kind="create_objective" onclick="continuousSetKind('create_objective')"><?= continuous_ui('Objetivo','Objective','Objectif') ?></button><?php endif; ?>
    </div>
    <p class="continuous-form-step"><span>2</span><?= continuous_ui('Elige la persona y su trabajo principal','Choose the person and their main work','Choisissez la personne et son travail principal') ?></p>
    <div class="continuous-quick-fields">
      <label><?= continuous_ui('¿A qué trabajo pertenece?','Which main work does it belong to?','À quel travail principal cela appartient-il ?') ?><select class="form-select" name="parent_id" id="continuous-quick-parent" onchange="continuousUpdateRecipients()" required><?php foreach($assignableParents as $p): ?><option value="<?= (int)$p['id'] ?>" data-department="<?= (int)$p['department_id'] ?>" data-work-part="first" data-lead="<?= (int)$p['employee_id'] ?>"><?= e($p['title'].' · '.$p['employee_name']) ?></option><?php endforeach; ?></select></label>
      <label><?= continuous_ui('¿Quién lo hará?','Who will do it?','Qui va le faire ?') ?><select class="form-select" name="assignee_id" id="continuous-quick-recipient" required><?php foreach($quickMembers as $member): ?><option value="<?= (int)$member['id'] ?>" data-departments="<?= e((string)$member['department_ids']) ?>"><?= e($member['name']) ?></option><?php endforeach; ?></select></label>
    </div>
    <p class="continuous-form-step"><span>3</span><?= continuous_ui('Escribe el resultado y la fecha','Enter the result and date','Saisissez le résultat et la date') ?></p>
    <div class="continuous-quick-fields">
      <label class="continuous-quick-title"><?= continuous_ui('¿Qué debe conseguir?','What should be achieved?','Quel résultat faut-il obtenir ?') ?><input class="form-input" name="title" maxlength="150" required placeholder="<?= e(continuous_plain('Ej. Entregar el informe mensual','E.g. Submit the monthly report','Ex. Remettre le rapport mensuel')) ?>" data-locale-placeholder-source="Ej. Entregar el informe mensual"></label>
      <label><?= continuous_ui('Fecha límite','Due date','Échéance') ?><input class="form-input" type="date" name="due_date"></label>
    </div>
    <details class="continuous-quick-more"><summary><?= continuous_ui('Añadir detalles opcionales','Add optional details','Ajouter des détails facultatifs') ?></summary><div class="continuous-quick-more-fields"><label><?= continuous_ui('Descripción o resultado esperado','Description or expected result','Description ou résultat attendu') ?><textarea class="form-input" name="description" rows="2"></textarea></label><label class="continuous-task-only"><?= continuous_ui('Criterio para aceptar la entrega','Criteria for accepting the submission','Critère d’acceptation de la soumission') ?><textarea class="form-input" name="acceptance_criteria" rows="2"></textarea></label><label class="continuous-task-only"><?= continuous_ui('Prioridad','Priority','Priorité') ?><select class="form-select" name="priority"><option value="media" data-locale-source="Media"><?= e(continuous_plain('Media','Medium','Moyenne')) ?></option><option value="alta" data-locale-source="Alta"><?= e(continuous_plain('Alta','High','Élevée')) ?></option><option value="baja" data-locale-source="Baja"><?= e(continuous_plain('Baja','Low','Faible')) ?></option></select></label><label class="continuous-task-only"><?= continuous_ui('Para completar el trabajo principal','To complete the main deliverable','Pour terminer le livrable principal') ?><select class="form-select" name="is_required"><option value="1" data-locale-source="Obligatoria"><?= e(continuous_plain('Obligatoria','Required','Obligatoire')) ?></option><option value="0" data-locale-source="Opcional"><?= e(continuous_plain('Opcional','Optional','Facultative')) ?></option></select></label></div></details>
    <p class="continuous-submit-note"><?= continuous_ui('Al guardar, la persona recibirá una notificación.','When saved, the person will receive a notification.','Après l’enregistrement, la personne recevra une notification.') ?></p>
    <button class="btn btn-primary" type="submit"><?= continuous_ui('Asignar ahora','Assign now','Attribuer maintenant') ?></button>
  </form>
</section>
<script>
function continuousSetKind(kind) {
  const form = document.getElementById('continuous-quick-form');
  if (!form) return;
  form.querySelector('#continuous-quick-action').value = kind;
  form.classList.toggle('is-objective', kind === 'create_objective');
  form.querySelectorAll('.continuous-type-button').forEach(button => {
    const active = button.dataset.kind === kind;
    button.classList.toggle('is-active', active);
    button.setAttribute('aria-pressed', active ? 'true' : 'false');
  });
}
function continuousUpdateRecipients() {
  const parent = document.getElementById('continuous-quick-parent');
  const recipient = document.getElementById('continuous-quick-recipient');
  if (!parent || !recipient) return;
  const current = parent.selectedOptions[0];
  const department = current.dataset.department;
  const lead = current.dataset.lead;
  let first = null;
  for (const option of recipient.options) {
    const departments = (option.dataset.departments || '').split(',');
    const available = <?= company_wide_scope()?'true':'false' ?> || (department !== '0' && departments.includes(department));
    option.hidden = !available;
    option.disabled = !available;
    if (available && first === null) first = option.value;
  }
  if (recipient.selectedOptions[0]?.disabled || !recipient.value) {
    const preferred = [...recipient.options].find(option => !option.disabled && option.value === lead);
    recipient.value = preferred?.value || first || '';
  }
}
continuousSetKind(document.getElementById('continuous-quick-action').value);
continuousUpdateRecipients();
</script>
<?php endif; ?>
