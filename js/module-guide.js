window.pmGuideSteps = function (tr, intro) {
  const tips = {
    staff: tr('Cuenta las personas activas de la empresa indicada. No mide quién está conectado.', 'Counts active employees in the company shown below. This is not a count of people online.', 'Nombre de salariés actifs de l’entreprise indiquée, indépendamment des connexions.'),
    goals: tr('Arriba ves el total de objetivos. Abajo ves qué porcentaje ya se completó.', 'The number is the total number of objectives. The percentage below shows how many are complete.', 'Le nombre indique le total des objectifs. Le pourcentage indique la part atteinte.'),
    tasks: tr('Muestra el trabajo activo. La cifra inferior indica cuántas tareas siguen pendientes.', 'Shows active work. The smaller number below tells you how many tasks are still pending.', 'Le total indique les tâches actives. Le chiffre en dessous indique celles en attente.'),
    score: tr('Promedio de las evaluaciones completadas sobre 100. Sin datos significa que aún no hay una calificación disponible.', 'Average score out of 100 for completed evaluations. No data means there is no score available yet.', 'Moyenne sur 100 des évaluations terminées. Sans données signifie qu’aucune note n’est disponible.'),
    upload: tr('Estas entregas esperan tu archivo. En Mis asignaciones abre la tarea y adjunta la evidencia.', 'These items need a file. Open the task in My Assignments and attach your evidence.', 'Ces éléments attendent un fichier. Ouvrez la tâche dans Mes affectations et joignez votre justificatif.'),
    review: tr('Consulta el estado de lo que enviaste para saber si debes corregirlo.', 'Check your submissions to see if any changes are needed.', 'Vérifiez si vos travaux remis nécessitent des corrections.'),
    mine: tr('Revisa tus entregables recientes. El enlace superior abre la lista completa.', 'Review recent deliverables. The top link opens the full list.', 'Consultez vos livrables récents. Le lien en haut ouvre la liste complète.'),
    pending: tr('Revisa los plazos y abre el tablero para actualizar tu avance.', 'Check deadlines and open the board to update progress.', 'Vérifiez les échéances et ouvrez le tableau pour actualiser votre progression.'),
    activity: tr('Lee las últimas novedades. Comprueba quién hizo cada cambio y cuándo.', 'Read recent updates to see who did what and when.', 'Consultez les dernières activités pour savoir qui a fait quoi et quand.'),
    upcoming: tr('Consulta las próximas revisiones y prepara la evidencia antes de la fecha indicada.', 'Check upcoming reviews and prepare evidence before the date shown.', 'Consultez les évaluations à venir et préparez vos justificatifs avant la date indiquée.'),
    ranking: tr('Compara los resultados destacados. Abre un nombre para consultar su perfil.', 'Compare top results. Select a name to open the employee profile.', 'Comparez les meilleurs résultats. Sélectionnez un nom pour ouvrir le profil.'),
    areas: tr('Cuenta las áreas creadas en la empresa.', 'Counts the departments set up for the company.', 'Nombre de services créés dans l’entreprise.'),
    roles: tr('Cuenta los puestos definidos, aunque estén vacantes.', 'Counts defined positions, including vacant ones.', 'Nombre de postes définis, y compris les postes vacants.'),
    access: tr('Indica si la empresa tiene acceso a la plataforma.', 'Shows whether the company has access to the platform.', 'Indique si l’entreprise a accès à la plateforme.')
  };
  const result = [];
  const seen = new Set();
  const main = document.querySelector('main.app-content');
  if (!main) return result;
  const add = (node,t,d) => {
    if (!node || !node.getClientRects().length || node.closest('[hidden], [aria-hidden="true"]')) return;
    result.push({node,t,d});
  };
  add(main.querySelector('h1') || main.querySelector('h2'), intro.t, intro.d);
  const rules = [
    ['select[name="status"]',tr('Estado','Status','État'),tr('Elige un estado para ver solo los registros que lo tienen. Vuelve a Todos para quitar este filtro.','Choose a status to show only matching records. Select All to remove this filter.','Choisissez un état pour afficher les éléments correspondants. Sélectionnez Tous pour retirer ce filtre.')],
    ['select[name="priority"]',tr('Prioridad','Priority','Priorité'),tr('Elige Alta para identificar las tareas que necesitan atención primero. El filtro no cambia su prioridad.','Choose High to find tasks that need attention first. Filtering leaves their priority unchanged.','Choisissez Élevée pour repérer les tâches urgentes. Le filtre conserve leur priorité.')],
    ['form[method="get" i] button[type="submit"]',tr('Aplicar filtros','Apply filters','Appliquer les filtres'),tr('Combina tus criterios de búsqueda. Por ejemplo, selecciona un departamento y un estado para ver solo los resultados que coinciden con ambos.','Combine search criteria. For example, select a department and a status to see only results that match both.','Combinez les critères. Par exemple, choisissez un service et un état pour afficher les résultats qui correspondent aux deux.')],
    ['a[href="tasks.php"].btn',null,tr('Abre el tablero de tareas. Desde allí puedes consultar el avance y, si tienes permiso, asignar trabajo.','Open the task board to check progress and, if authorized, assign work.','Ouvrez le tableau des tâches pour suivre les progrès et attribuer du travail si vous y êtes autorisé.')],
    ['a[href="objectives.php"].btn',null,tr('Abre Objetivos para definir un resultado medible, elegir un responsable y fijar una fecha.','Open Objectives to define a measurable result, choose an owner and set a deadline.','Ouvrez Objectifs pour définir un résultat mesurable, un responsable et une échéance.')],
    ['a[href="my-department.php"].btn',null,tr('Consulta las personas de tu área y quién supervisa el trabajo.','See who works in your department and who supervises the team.','Consultez les membres de votre service et les responsables de l’équipe.')],
    ['.notification-preference-option',null,tr('Marca esta opción para recibir estos avisos. Guarda las preferencias para aplicar el cambio.', 'Check this option to receive these alerts. Save preferences to apply the change.', 'Cochez cette option pour recevoir ces alertes, puis enregistrez vos préférences.')],
    ['.notification-preferences-footer button',null,tr('Guarda las opciones de avisos y recordatorios para tu cuenta.', 'Save the alert and reminder settings for your account.', 'Enregistrez les paramètres des alertes et rappels de votre compte.')],
    ['.dashboard-activity-card .link-sm',null,tr('Abre Conversaciones para consultar los mensajes del equipo.', 'Open Conversations to read team messages.', 'Ouvrez les conversations pour lire les messages de l’équipe.')],
    ['[data-guide="ranking"] .link-sm',null,tr('Consulta el reporte completo para comparar el rendimiento del equipo.', 'Open the full report to compare team performance.', 'Consultez le rapport complet pour comparer les performances de l’équipe.')],
    ['[data-guide="upcoming"] .link-sm',null,tr('Abre la lista de evaluaciones para consultar sus fechas y estados.', 'Open evaluations to check dates and statuses.', 'Ouvrez les évaluations pour consulter les dates et les états.')],
    ['select[name="period"]',tr('Período','Period','Période'),tr('Elige un período para consultar sus evaluaciones. Todos los períodos permite compararlas.', 'Choose a period to see its evaluations. Select All periods to compare them.', 'Choisissez une période pour consulter ses évaluations ou toutes les périodes pour les comparer.')],
    ['.dashboard-visual-card:not(.dashboard-task-visual)',null,tr('Cada barra representa un período. Lee la nota a la derecha y compara las barras en la escala de 0 a 100.', 'Each bar represents a period. Read its score on the right and compare bars on the 0–100 scale.', 'Chaque barre représente une période. Comparez les notes à droite sur une échelle de 0 à 100.')],
    ['.dashboard-task-visual',null,tr('El centro suma todas las tareas, incluidas las completadas. Cada color representa un estado.', 'The center counts all tasks, including completed ones. Each color represents a status.', 'Le centre compte toutes les tâches, même terminées. Chaque couleur représente un état.')],
    ['.dashboard-task-legend',tr('Estados','Task statuses','États des tâches'),tr('Pendiente espera inicio. En progreso ya comenzó. En revisión espera aprobación. Completada ya terminó.', 'Pending means work has not started. In progress means work has begun. Under review awaits approval. Completed means finished.', 'En attente signifie à démarrer. En cours indique un travail commencé. En révision attend une validation. Terminée indique un travail fini.')],
    ['.dashboard-activity-card',null,tips.activity],
    ['.notification-row-open',null,tr('Abre este aviso para consultar el elemento relacionado.', 'Open this notice to see the related item.', 'Ouvrez cet avis pour consulter l’élément associé.')],
    ['input[type="search"], input[name="q"]',tr('Buscar','Search','Recherche'),tr('Escribe parte del nombre o título para limitar los resultados.', 'Enter part of a name or title to narrow results.', 'Saisissez une partie du nom ou du titre pour filtrer les résultats.')],
    ['form[method="get" i] select',null,tr('Elige un valor para limitar los resultados a esa opción.', 'Choose a value to narrow results to that option.', 'Choisissez une valeur pour limiter les résultats à cette option.')],
    ['.task-detail-link,.objective-detail-link',null,tr('Abre el título para consultar los detalles, el plazo y el avance.', 'Open the title to review details, deadline and progress.', 'Ouvrez le titre pour consulter les détails, l’échéance et la progression.')],
    ['.link-sm,.dashboard-team-actions a,.page-header a.btn',null,tr('Este enlace abre la vista indicada para continuar desde allí.', 'This link opens the indicated view so you can continue there.', 'Ce lien ouvre la vue indiquée pour poursuivre votre travail.')],
    ['button[onclick*="openModal"]',null,tr('Abre un formulario. Completa los campos obligatorios y revisa los datos antes de confirmar. Puedes cancelar para salir sin guardar.', 'Opens a form. Fill in the required fields and review your entries before confirming. Cancel to leave without saving.', 'Ouvre un formulaire. Remplissez les champs obligatoires et vérifiez les données avant de confirmer. Annulez pour quitter sans enregistrer.')],
    ['.page-header button.btn,button.btn-primary,button.btn-outline',null,intro.d],
    ['summary',null,tr('Despliega esta sección para consultar su contenido y vuelve a pulsar para ocultarlo.', 'Expand this section to see its contents. Select it again to collapse.', 'Dépliez cette section pour voir son contenu. Sélectionnez-la à nouveau pour la fermer.')],
    ['table thead',tr('Resultados','Results','Résultats'),tr('Lee cada registro por fila. Los encabezados indican qué contiene cada columna.', 'Read one record per row. The headings identify the information in each column.', 'Chaque ligne correspond à un enregistrement. Les en-têtes identifient les colonnes.')],
    ['.card-header h3,.stat-card',null,intro.d]
  ];
  for (const node of main.querySelectorAll('[data-guide],'+rules.map(r=>r[0]).join(','))) {
    if (node.closest('[data-guide],.dashboard-visual-card,.dashboard-activity-card') && node.matches('.card-header h3')) continue;
    const rule = rules.find(r=>node.matches(r[0]));
    const label = node.querySelector('.stat-label,h3') || node.labels?.[0] || node;
    const t = rule?.[1] || node.getAttribute('aria-label') || label.innerText.trim().split('\n')[0].slice(0,75) || intro.t;
    const d = tips[node.dataset.guide] || rule?.[2];
    const key = node.matches('.notification-row-open,.task-detail-link,.objective-detail-link') ? rule[0] : t;
    if (!d || seen.has(key) || !node.getClientRects().length) continue;
    seen.add(key);
    add(node,t,d);
  }
  const modal = document.getElementById('taskModal');
  const index = result.findIndex(step => step.node.getAttribute('onclick')?.includes("openModal('taskModal')"));
  if (modal && index >= 0) {
    result[index].d = tr('Pulsa Siguiente para ver cómo se asigna una tarea. La demostración no guarda cambios.', 'Select Next to see how to assign a task. This demonstration saves nothing.', 'Choisissez Suivant pour découvrir comment attribuer une tâche. La démonstration ne sauvegarde rien.');
    const fields = [];
    function field(selector, title, explanation) {
      const node = modal.querySelector(selector);
      if (node && !node.closest('[hidden]')) fields.push({node, modal, t:title, d:explanation});
    }
    field('[data-recipient-search]',tr('Buscar persona','Find a person','Rechercher une personne'),
      tr('Escribe parte del nombre para reducir la lista.','Type part of a name to narrow the list.','Saisissez une partie du nom pour filtrer la liste.'));
    field('[data-recipient-department]',tr('Departamento','Department','Service'),
      tr('Elige un área para ver sus integrantes. Si aparece Seleccionar equipo completo, puedes asignar la tarea a todos.','Choose a department to see its members. Use Select entire team when available to assign everyone.','Choisissez un service pour voir ses membres. Si disponible, sélectionnez toute l’équipe pour attribuer la tâche à tous.'));
    field('.assignment-recipient-option',tr('Elegir responsables','Choose recipients','Choisir les destinataires'),
      tr('Marca una o varias personas. Cada una tendrá su propio avance y entrega.','Check one or more people. Each person tracks progress and submits separately.','Cochez une ou plusieurs personnes. Chacune suit sa progression et remet son travail séparément.'));
    field('[name="title"]',tr('Título','Task title','Titre'),
      tr('Indica la acción y el resultado. Por ejemplo, «Preparar el informe de ventas de marzo».','State the action and the expected result. For example, “Prepare the March sales report”.','Indiquez l’action et le résultat attendu. Par exemple, « Préparer le rapport des ventes de mars ».'));
    field('[name="due_date"]',tr('Fecha límite','Due date','Échéance'),tr('Elige el último día para entregar el trabajo.','Choose the last day to submit the work.','Choisissez le dernier jour pour remettre le travail.'));
    field('[name="priority"]',tr('Prioridad','Priority','Priorité'),tr('Indica qué tan urgente es la tarea frente a las demás.','Set how urgent this task is compared with other work.','Précisez le degré d’urgence par rapport aux autres tâches.'));
    field('details summary',tr('Más detalles','More details','Plus de détails'),tr('Esta sección es opcional. En el siguiente paso se abrirá para ver qué puedes añadir.','This section is optional. The next step opens it to show what you can add.','Cette section est facultative. L’étape suivante affiche les champs disponibles.'));
    field('[name="description"]',tr('Descripción','Description','Description'),tr('Explica qué debe incluir el informe y dónde encontrar los datos.','Explain what the report should include and where to find the data.','Précisez le contenu du rapport et où trouver les données.'));
    field('[name="objective_id"]',tr('Objetivo relacionado','Related objective','Objectif associé'),tr('Vincula la tarea al objetivo que ayuda a cumplir o déjala sin vincular.','Link the task to the objective it supports, or leave it unlinked.','Associez la tâche à son objectif ou laissez ce champ vide.'));
    field('[name="acceptance_criteria"]',tr('Criterios de aceptación','Acceptance criteria','Critères d’acceptation'),tr('Describe cómo decidirás si el trabajo está completo. Por ejemplo, los totales deben coincidir con la facturación.','Explain how you will judge the work. For example, totals must match invoices.','Expliquez comment valider le travail. Par exemple, les totaux doivent correspondre aux factures.'));
    field('[name="evidence_notes"]',tr('Evidencia esperada','Expected evidence','Justificatifs attendus'),tr('Indica qué archivos o enlaces debe entregar la persona.','Specify which files or links the recipient should submit.','Précisez les fichiers ou liens à fournir.'));
    field('#newReqList + button',tr('Añadir requisito','Add requirement','Ajouter une exigence'),tr('Añade un requisito por línea. Marca como indispensable lo que debe cumplirse para aprobar.','Add one requirement per line. Mark essential items as mandatory for approval.','Ajoutez une exigence par ligne. Indiquez les critères obligatoires pour valider le travail.'));
    field('button[type="submit"]',tr('Crear tarea','Create task','Créer la tâche'),tr('Revisa los responsables y el plazo antes de pulsar este botón. En la guía, Siguiente cierra el ejemplo sin enviar nada.','Check recipients and the deadline before using this button. In the tour, Next closes the preview without submitting.','Vérifiez les destinataires et la date avant de créer la tâche. Suivant ferme cet aperçu sans rien envoyer.'));
    const items = fields.filter(item => !item.node.matches('summary'));
    items.forEach((item,n) => item.number = n+1);
    result.splice(index+1,0,{modal,node:modal,items,t:result[index].t,d:tr('Formulario completo de ejemplo. Sigue los números para aprender sin enviar datos.','Full form preview. Follow the numbers to learn without submitting data.','Aperçu du formulaire complet. Suivez les numéros sans envoyer de données.')});
  }
  for (const id of ['objectiveModal','deliverableModal']) {
    const dialog = document.getElementById(id);
    const at = result.findIndex(step => step.node.getAttribute('onclick')?.includes("openModal('" + id + "')"));
    const form = dialog?.querySelector('form');
    if (!form || at < 0) continue;
    const items = [];
    for (const node of form.querySelectorAll('input:not([type=hidden]),select,textarea,button[type=submit]')) {
      if (node.closest('[hidden],.assignment-recipient-list')) continue;
      const label = node.closest('.form-group')?.querySelector('label') || node.closest('label')?.querySelector('span');
      const t = label?.textContent.trim() || node.textContent.trim() || node.placeholder;
      if (!t) continue;
      const d = node.type === 'submit' ? tr('Revisa los datos antes de confirmar.','Check your entries before confirming.','Vérifiez les données avant de confirmer.')
        : node.hasAttribute('data-recipient-search') ? tr('Busca por nombre y marca a los responsables.','Search by name and select the recipients.','Recherchez par nom et cochez les destinataires.')
        : node.type === 'date' ? tr('Indica el plazo para completar el trabajo.','Choose the deadline for this work.','Indiquez la date limite du travail.')
        : node.placeholder || (node.tagName === 'SELECT' ? tr('Selecciona la opción correspondiente.','Select the relevant option.','Choisissez l’option appropriée.') : result[at].d);
      items.push({node,t,d,number:items.length+1});
    }
    result.splice(at+1,0,{modal:dialog,node:dialog,items,t:result[at].t,d:tr('Vista completa de ejemplo. No se guardan cambios.','Full preview. No changes are saved.','Aperçu complet. Aucune modification ne sera enregistrée.')});
  }
  // Keep form previews in their original position and never mix them with page controls.
  if (result.length < 5) return result;
  const pages = [];
  let pending = [], number = 0;
  function flush() {
    while (pending.length) {
      const size = Math.ceil(pending.length / Math.ceil(pending.length / 6));
      const items = pending.splice(0, size);
      if (items.length === 1) { pages.push(items[0]); continue; }
      items.forEach(item => item.number = ++number);
      pages.push({
        items, node:items[0].node, t:intro.t,
        d:tr('Selecciona un paso para localizarlo en la página.', 'Select a step to find it on the page.', 'Sélectionnez une étape pour la repérer sur la page.')
      });
    }
  }
  for (const step of result) {
    if (step.modal) { flush(); pages.push(step); }
    else pending.push(step);
  }
  flush();
  return pages;
};
