<?php
/**
 * Cierre de página de la app.
 * Cierra: </main> ... </div> (app-main) ... </body></html>
 */
if (defined('AJAX_REQUEST') && AJAX_REQUEST) {
    // Navegación SPA: extraer y devolver solo el contenido de <main class="app-content">.
    // Emitimos el cierre </main> para que quede dentro del buffer antes de capturarlo.
    echo '</main>';
    $html = ob_get_clean();
    if (preg_match('#<main class="app-content">(.*)</main>#s', $html, $m)) {
        $content = $m[1];
    } else {
        $content = $html; // fallback completo
    }
    // El contenido se inyectará vía innerHTML en el navegador; devolver como JSON
    // con JSON_UNESCAPED para que el SPA lo interprete sin escapar <script>.
    header('Content-Type: application/json; charset=utf-8');
    $cssFile = __DIR__ . '/../css/style.css';
    $cssVersion = is_file($cssFile) ? substr(md5_file($cssFile), 0, 12) : '1';
    echo json_encode(['html' => $content, 'page' => $active_page ?? '', 'title' => $page_title ?? APP_NAME,
        'cssVersion' => $cssVersion,
        'palette' => [
            'primary' => $palette['primary'], 'primaryDark' => $brandDark,
            'button' => $palette['button'], 'buttonDark' => $buttonDark, 'buttonOn' => $buttonOn,
            'accent' => $palette['accent'], 'panel' => $palette['panel']
        ]]);
    exit;
}
?>
  </main>
  </div><?php /* cierra .app-main */ ?>
  <?php if (is_file(__DIR__.'/stepsup-local-widget.php')) require __DIR__.'/stepsup-local-widget.php'; ?>

  <script>
  (function () {
    var token = <?= json_encode(csrf_token()) ?>;
    setInterval(function () {
      if (document.visibilityState !== 'visible') return;
      fetch('actions/access-heartbeat.php', {
        method: 'POST', credentials: 'same-origin', keepalive: true,
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: 'csrf_token=' + encodeURIComponent(token)
      }).catch(function () {});
    }, 60000);
  })();
  </script>

  <?php
  $guideLogin = $_SESSION['pm_intro_token'] ?? session_id();
  $showTourNow = !empty($GLOBALS['current_user']) && $guideLogin !== '' &&
      ($_SESSION['pm_guide_prompted'] ?? null) !== $guideLogin;
  if ($showTourNow) $_SESSION['pm_guide_prompted'] = $guideLogin;
  unset($_SESSION['show_tour']);
  ?>
  <script src="js/module-guide.js?v=<?= filemtime(__DIR__.'/../js/module-guide.js') ?>"></script>
  <style>
    #tourOverlay.group-guide{background:transparent;backdrop-filter:none;justify-content:flex-end;padding:12px}
    #tourOverlay.group-guide #tourCard{width:min(460px,43vw);max-width:none;padding:20px;max-height:96dvh;display:flex;flex-direction:column;background:white}
    .group-guide #tourTitle{padding-right:34px;font-size:21px}
    .group-guide #tourDesc,.group-guide #tourDots{font-size:14px;margin-bottom:10px}
    #tourOverlay.group-guide #tourChoices{max-height:calc(96dvh - 205px)!important;margin-bottom:10px;gap:10px!important;min-height:0;grid-auto-rows:max-content}
    #tourChoices .guide-line{display:flex;align-items:flex-start;gap:9px;text-align:left;border:1px solid #dbe5f1;background:#f6f9fc;color:#17365b;padding:14px;border-radius:14px;font:15px/1.45 system-ui;cursor:pointer}
    #tourChoices .guide-line:hover,#tourChoices .guide-line:focus-visible{border-color:#ae3527;background:#fff6f3}
    .guide-line strong{display:block;font-size:16px;margin-bottom:4px;color:#092f54}
    .guide-line .pm-guide-number{min-width:30px;height:30px;font-size:15px;background:#103b62}
    .guide-line[aria-current="step"] .pm-guide-number{background:#ad382a}
    .guide-arrow{position:fixed;height:4px;background:#ad382a;box-shadow:0 0 0 2px white;transform-origin:left center;pointer-events:none;z-index:3}
    .guide-arrow::after{content:"";position:absolute;right:-2px;top:-7px;border-left:16px solid #ad382a;border-top:9px solid transparent;border-bottom:9px solid transparent;filter:drop-shadow(0 0 1px white)}
    .pm-guide-number{display:inline-grid;place-items:center;min-width:23px;height:23px;border-radius:50%;background:#ad382a;color:white;font:700 12px system-ui;margin-right:5px;vertical-align:middle}
    #tourOverlay.form-guide{padding:10px}
    #tourOverlay.form-guide #tourCard{width:min(100%,1080px);max-width:none;height:calc(100dvh - 20px);max-height:none;box-sizing:border-box;display:flex;flex-direction:column;padding:clamp(12px,2vw,22px);background:white;overflow:hidden}
    .field-coach{flex:none;display:grid;grid-template-columns:minmax(0,35%) 1fr;gap:12px;align-items:center;padding:10px 14px;margin:0 0 10px;border-left:4px solid #ad382a;border-radius:12px;background:#edf5fc;color:#10365a;font:15px/1.4 system-ui;max-height:26dvh;overflow:auto}
    .field-coach select{width:100%;min-width:0;height:40px;padding:0 8px;background:white;border:1px solid #b7cbdf;border-radius:8px;color:#10365a;font:600 14px system-ui}
    .form-guide .guide-arrow{position:absolute;z-index:6;filter:drop-shadow(0 2px 3px #092f5433)}
    .form-guide .guide-arrow[hidden]{display:none!important}
    .form-guide .guide-arrow:before{content:'';position:absolute;left:-5px;top:-4px;width:12px;height:12px;border-radius:50%;background:#ad382a;box-shadow:0 0 0 2px white}
    .guide-form .field-current{outline:3px solid #b33724!important;outline-offset:2px;box-shadow:0 0 0 7px #b337241c!important;opacity:1!important}
    #tourOverlay.form-guide #tourChoices{padding:10px 12px;outline:none}
    @media(max-width:650px){.field-coach{grid-template-columns:1fr;gap:5px;font-size:13px;padding:7px}}
    .form-guide #tourTitle{padding-right:36px;color:#0c365e}
    .form-guide #tourChoices{display:block!important;max-height:none!important;min-height:0;flex:1;overflow:auto;overscroll-behavior:contain;padding:4px 8px 12px}
    .form-guide #tourDots{margin:6px 0;color:#516780;font-size:13px}
    .form-guide .tour-actions{flex:none;border-top:1px solid #dee7ef;padding-top:10px}
    .form-guide .guide-form{display:block!important;overflow:visible!important;max-height:none!important;height:auto!important;padding:0!important}
    .guide-form .modal-footer{position:static!important;flex-wrap:wrap}
    .guide-form .assignment-recipient-list{max-height:none!important;overflow:visible!important}
    .guide-form .guide-tip{display:flex!important;align-items:flex-start;gap:9px;background:#edf5fc;color:#10365a;border-left:3px solid #ad382a;padding:10px;border-radius:9px;margin:8px 0;line-height:1.45;font:14px/1.45 system-ui;white-space:normal;grid-column:1/-1;flex-basis:100%}
    .guide-tip .pm-guide-number{flex:0 0 26px;width:26px;height:26px;margin:0}
    .guide-tip strong{display:block}
    @media(max-width:650px){.guide-form :is(.form-row,.assignment-recipient-controls){display:grid!important;grid-template-columns:minmax(0,1fr)!important}.form-guide #tourDesc{font-size:12px;margin-bottom:4px}}
    @media(max-height:520px){.form-guide #tourDesc,.form-guide #tourDots{display:none!important}}
    body.tour-open:has(#tourOverlay.group-guide){overflow:visible}
    #tourOverlay.group-guide #tourCard{position:fixed;z-index:4;width:min(370px,calc(100vw - 24px));max-height:calc(100dvh - 24px);transition:none;transform:none}
    .guide-spot{position:fixed;pointer-events:none;border:2px solid #b23826;border-radius:12px;box-shadow:0 0 0 3px white,0 0 0 200vmax rgba(8,28,53,.52);background:rgba(99,179,255,.07)}
    #tourChoices .guide-line[aria-current="step"]{border-color:#ad382a;background:#fff5f2}
    #tourOverlay .guide-marker{position:fixed;pointer-events:none;box-shadow:0 0 0 2px white}
    @media(max-width:740px){
      #tourOverlay.group-guide{align-items:flex-end;padding:6px}
      #tourOverlay.group-guide #tourCard{width:100%;max-width:none;max-height:51dvh;padding:12px}
      #tourOverlay.group-guide #tourChoices{max-height:26dvh!important}
      .group-guide #tourDesc,.group-guide #tourDots{display:none!important}
    }
  
    #tourOverlay.invitation{inset:auto 16px 18px auto;width:min(408px,calc(100vw - 32px));height:auto;padding:0;background:transparent;backdrop-filter:none;pointer-events:none;justify-content:flex-end}
    #tourOverlay.invitation.open #tourCard{animation:pmGuideArrival .35s ease-out both;pointer-events:auto}
    #tourOverlay.invitation #tourCard{box-sizing:border-box;position:relative;flex:none;width:calc(100% - 128px);padding:16px;background:#0b3157!important;border:1px solid #ffffff40;border-radius:18px;box-shadow:0 6px 22px #051b3438;overflow:visible;max-height:none}
    #tourOverlay.invitation #tourCard:before{content:'';position:absolute;left:-10px;top:46%;border:11px solid transparent;border-right-color:#0b3157;border-left:0}
    #tourOverlay.invitation #tourClose{top:8px;right:8px;color:#fff;background:transparent}
    #tourOverlay.invitation #tourIcon, #pmGuideBuddy, body:has(#tourOverlay.invitation.open) #su-local{display:none!important}
    #tourOverlay.invitation #pmGuideBuddy{display:block!important;position:absolute;right:calc(100% + 14px);top:50%;transform:translateY(-50%);width:112px;height:140px;filter:drop-shadow(0 3px 3px #08294d30);pointer-events:none}
    #pmGuideBuddy img{position:absolute;top:-4%;left:8%;width:73%;height:58.4%;object-fit:contain}
    #pmGuideBuddy svg{width:100%;height:100%;overflow:visible}
    #tourOverlay.invitation #tourTitle{color:white;font-size:16px;line-height:1.3;margin:0 22px 6px 0}
    #tourOverlay.invitation #tourDesc{color:#dfedfc;font-size:14px;line-height:1.4;margin:0 0 14px}
    #tourOverlay.invitation #tourSkip{background:transparent;color:white;border:1px solid #ffffff70}
    #tourOverlay.invitation #tourNext{background:white;color:#0b3157;border:1px solid white}
    #tourOverlay.invitation .tour-actions button:hover{background:#d9eeff;color:#082b50}
    @media(max-width:430px){
      #tourOverlay.invitation #tourCard{width:100%;padding:14px}
      #tourOverlay.invitation #pmGuideBuddy{position:relative;float:left;top:auto;right:auto;transform:none;width:80px;height:100px;margin:0 8px 8px -6px}
      #tourOverlay.invitation #tourCard:before{display:none}
      #tourOverlay.invitation .tour-actions{clear:both}
    }
    @media(max-height:340px){#tourOverlay.invitation{max-height:calc(100dvh - 28px);overflow:auto;align-items:flex-start;pointer-events:auto}}
    @media(prefers-reduced-motion:no-preference){
      #tourOverlay.invitation.open .pm-wave{transform-origin:65px 66px;animation:pmWave 1.5s .32s ease-in-out}
      @keyframes pmWave{0%,100%{transform:rotate(0)}25%,65%{transform:rotate(-24deg)}45%,85%{transform:rotate(12deg)}}
    }
    #tourOverlay.invitation .tour-actions{flex-wrap:wrap;gap:6px}
    #tourOverlay.invitation .tour-actions button{padding:8px 12px;font-size:13px;min-height:38px;width:auto}
    @keyframes pmGuideArrival{from{opacity:0;transform:translateY(16px)}to{opacity:1;transform:translateY(0)}}
    @media(prefers-reduced-motion:reduce){#tourOverlay.invitation,#tourOverlay.invitation.open #tourCard{animation:none;transition:none}}
  </style>
  <?php
  $guidePermissions = ['tareas.crear','objetivos.crear','entregables.revisar','entregables.crear','evaluaciones.crear','evaluaciones.editar','empleados.crear','puestos.gestionar','usuarios.gestionar'];
  $guideAccess = [
      'level' => function_exists('user_role_level') ? user_role_level() : 0,
      'company' => company_wide_scope(),
      'department' => function_exists('managed_department_id') && managed_department_id() > 0,
      'permissions' => array_values(array_filter($guidePermissions, static fn($permission) => can($permission)))
  ];
  ?>
  <div class="tour-overlay" id="tourOverlay" data-access="<?= e(json_encode($guideAccess)) ?>" aria-hidden="true" data-auto-open="<?= $showTourNow ? '1' : '0' ?>" translate="no">
    <div class="tour-highlight" id="tourHighlight" aria-hidden="true"></div>
    <div class="tour-card" id="tourCard" role="dialog" aria-modal="true" aria-label="Guided tour">
      <button type="button" class="tour-close" id="tourClose" aria-label="Close tour"><i data-lucide="x"></i></button>
      <div class="tour-icon" id="tourIcon"><i data-lucide="sparkles"></i></div>
      <div id="pmGuideBuddy" aria-hidden="true">
        <svg viewBox="0 0 96 120" fill="#edf5ff" stroke="#123459" stroke-width="2.5" stroke-linejoin="round">
          <ellipse cx="43" cy="114" rx="34" ry="4" stroke="none" fill="#163562" opacity=".12"/>
          <rect x="25" y="85" width="14" height="21" rx="6" fill="#15365b"/>
          <rect x="46" y="85" width="14" height="21" rx="6" fill="#15365b"/>
          <rect x="18" y="100" width="22" height="12" rx="6"/>
          <rect x="45" y="100" width="22" height="12" rx="6"/>
          <path d="M24 66 Q10 67 12 84" fill="none" stroke-width="10" stroke-linecap="round"/>
          <circle cx="12" cy="86" r="7"/>
          <g class="pm-wave">
            <path d="M62 66 Q80 79 84 55" stroke-width="10" fill="none" stroke-linecap="round"/>
            <path d="M62 66 Q80 79 84 55" stroke="#dfebfa" stroke-width="5" fill="none"/>
            <rect x="77" y="39" width="15" height="18" rx="7" transform="rotate(15 84 48)"/>
            <path d="M79 56L87 58" stroke="#bd3324" stroke-width="4"/>
          </g>
          <rect x="21" y="56" width="43" height="38" rx="15"/>
          <path d="M26 83 Q43 92 59 83" fill="none" stroke="#a8bdd7"/>
          <image href="assets/img/stepsup-consulting.png" x="20" y="64" width="45" height="17" preserveAspectRatio="xMidYMid meet"/>
        </svg>
        <img loading="lazy" src="assets/img/stepsup-guide.png" alt="">
      </div>
      <h2 id="tourTitle"></h2>
      <p id="tourDesc" aria-live="polite"></p>
      <div id="tourChoices" style="display:grid;gap:8px;max-height:42dvh;overflow:auto"></div>
      <div class="tour-dots" id="tourDots"></div>
      <div class="tour-actions">
        <button type="button" class="btn btn-ghost tour-ghost" id="tourSkip">Skip tour</button>
        <button type="button" class="btn btn-primary btn-small" id="tourNext">Next</button>
      </div>
    </div>
  </div>
  <script>
  (function () {
    if (!document.getElementById('tourOverlay')) return;
    var steps = [
      { t: 'Welcome to ' + (window.__APP_NAME__ || 'Performance Manager') + '!', d: 'Follow the arrows to learn where to find your work and the tools available to your role.' },
      { t: 'Dashboard', d: 'See your most important work, progress, and team results here.', href: 'dashboard.php' },
      { t: 'Notifications', d: 'Open an alert to go directly to the task, objective, or review that needs your attention.', href: 'notifications.php' },
      { t: 'My Assignments', d: 'Find the tasks, objectives, and deliverables assigned to you. Open an item to update progress or submit your work.', href: 'mis-asignaciones.php' },
      { t: 'Job profile', d: 'Describe your actual duties, expected results, skills, and performance measures.', href: 'job-profile.php' },
      { t: 'Team tasks', d: 'Create and assign tasks, set deadlines, and follow each person’s progress.', href: 'tasks.php' },
      { t: 'Assignment follow-up', d: 'See the tasks, objectives, and deliverables you assigned, then open their submissions for review.', href: 'assigned-work.php' },
      { t: 'Deliverables', d: 'Review submitted work, approve it, or request changes with clear feedback.', href: 'deliverables.php' },
      { t: 'Performance plan', d: 'Connect company and department goals to individual objectives for the selected period.', href: 'performance-plan.php' },
      { t: 'Evaluations', d: 'Review results and document performance at the end of the period.', href: 'evaluations.php' },
      { t: 'Reports', d: 'Explore progress and performance results for the people in your scope.', href: 'reports.php' },
      { t: 'Employees', d: 'Add employees and manage their department assignments and supervisors.', href: 'employees.php' },
      { t: 'Positions', d: 'Define position levels. A person’s primary position sets their primary access level.', href: 'positions.php' },
      { t: 'Users', d: 'Manage sign-in accounts, access, and password resets for your company.', href: 'users.php' }
    ].filter(function (step) { return !step.href || document.querySelector('.sidebar a[href="' + step.href + '"]'); });
    var tourCopy = {
      es: {
        welcome: ['¡Bienvenido a Performance Manager!', 'Sigue las flechas para conocer tu trabajo y las herramientas disponibles para tu función.'],
        'dashboard.php': ['Panel principal', 'Consulta aquí tu trabajo más importante, el avance y los resultados del equipo.'],
        'notifications.php': ['Notificaciones', 'Abre un aviso para ir directamente a la tarea, el objetivo o la revisión que requiere tu atención.'],
        'mis-asignaciones.php': ['Mis asignaciones', 'Encuentra tus tareas, objetivos y entregables. Abre uno para actualizar el avance o enviar tu trabajo.'],
        'job-profile.php': ['Perfil de puesto', 'Describe tus funciones reales, resultados esperados, competencias e indicadores.'],
        'tasks.php': ['Tareas del equipo', 'Crea y asigna tareas, define plazos y sigue el avance de cada persona.'],
        'assigned-work.php': ['Seguimiento de asignaciones', 'Consulta las tareas, objetivos y entregables que asignaste y revisa las entregas.'],
        'deliverables.php': ['Entregables', 'Revisa el trabajo enviado, apruébalo o solicita cambios con comentarios claros.'],
        'performance-plan.php': ['Plan de desempeño', 'Relaciona las metas de la empresa y los departamentos con los objetivos individuales del período.'],
        'evaluations.php': ['Evaluaciones', 'Revisa los resultados y registra el desempeño al final del período.'],
        'reports.php': ['Reportes', 'Consulta el avance y los resultados de las personas dentro de tu alcance.'],
        'employees.php': ['Empleados', 'Agrega empleados y gestiona sus departamentos y supervisores.'],
        'positions.php': ['Puestos', 'Define los niveles de los puestos. El puesto principal determina el nivel de acceso principal.'],
        'users.php': ['Usuarios', 'Gestiona las cuentas, el acceso y el restablecimiento de contraseñas de tu empresa.']
      },
      fr: {
        welcome: ['Bienvenue sur Performance Manager !', 'Suivez les flèches pour découvrir votre travail et les outils adaptés à votre rôle.'],
        'dashboard.php': ['Tableau de bord', 'Consultez vos priorités, votre progression et les résultats de l’équipe.'],
        'notifications.php': ['Notifications', 'Ouvrez une alerte pour accéder à la tâche, à l’objectif ou à la révision qui demande votre attention.'],
        'mis-asignaciones.php': ['Mes affectations', 'Retrouvez vos tâches, objectifs et livrables. Ouvrez un élément pour actualiser sa progression ou remettre votre travail.'],
        'job-profile.php': ['Profil de poste', 'Décrivez vos fonctions réelles, les résultats attendus, vos compétences et vos indicateurs.'],
        'tasks.php': ['Tâches de l’équipe', 'Créez et attribuez des tâches, fixez les échéances et suivez la progression de chacun.'],
        'assigned-work.php': ['Suivi des affectations', 'Consultez les tâches, objectifs et livrables que vous avez attribués et examinez les remises.'],
        'deliverables.php': ['Livrables', 'Examinez le travail remis, approuvez-le ou demandez des modifications avec des commentaires clairs.'],
        'performance-plan.php': ['Plan de performance', 'Reliez les objectifs de l’entreprise et des services aux objectifs individuels de la période.'],
        'evaluations.php': ['Évaluations', 'Examinez les résultats et consignez la performance à la fin de la période.'],
        'reports.php': ['Rapports', 'Consultez la progression et les résultats des personnes de votre périmètre.'],
        'employees.php': ['Employés', 'Ajoutez des employés et gérez leurs services et superviseurs.'],
        'positions.php': ['Postes', 'Définissez les niveaux des postes. Le poste principal détermine le niveau d’accès principal.'],
        'users.php': ['Utilisateurs', 'Gérez les comptes, les accès et la réinitialisation des mots de passe de votre entreprise.']
      }
    };
    var i = 0, card = document.getElementById('tourCard'), overlay = document.getElementById('tourOverlay'),
        title = document.getElementById('tourTitle'), desc = document.getElementById('tourDesc'),
        next = document.getElementById('tourNext'), skip = document.getElementById('tourSkip'),
        dots = document.getElementById('tourDots'), close = document.getElementById('tourClose'),
        highlight = document.getElementById('tourHighlight'), launch = document.getElementById('tourLaunch');
    var openedSections = [], previousFocus = null;
    const choices = document.getElementById('tourChoices');
    const catalog = steps;
    let mode = 'home', selectedLink;
    const tr = (es,en,fr) => ({es,en,fr}[window.APP_LOCALE] || en);
    const help = {
      employee_profile: ['Consulta tus datos, tu puesto y tus asignaciones.','Review your details, position and assignments.','Consultez vos informations, votre poste et vos affectations.'],
      objectives: ['Define el resultado, el responsable y la fecha. Revisa el avance y las tareas vinculadas.','Set the result, owner and deadline. Check progress and linked tasks.','Définissez le résultat, le responsable et la date. Suivez les tâches liées.'],
      'my-department': ['Consulta tu supervisor, compañeros y trabajo del área.','Find your supervisor, teammates and department work.','Retrouvez votre responsable, vos collègues et le travail du service.'],
      profile: ['Actualiza tu foto y cambia tu contraseña.','Update your photo and change your password.','Modifiez votre photo et votre mot de passe.'],
      'employee-assignments': ['Consulta tus puestos y cambia de contexto para trabajar en otra área.','Review your positions and switch contexts to work in another area.','Consultez vos postes et changez de contexte pour travailler dans un autre service.'],
      'mi-nivel': ['Consulta tu nivel y las funciones disponibles.','Check your level and available features.','Consultez votre niveau et les fonctions disponibles.'],
      'performance-checkins': ['Revisa avances, obstáculos y acuerdos para la próxima reunión.','Review progress, blockers and next steps for the next meeting.','Consultez les progrès, obstacles et actions convenues pour la prochaine réunion.'],
      'performance-behaviors': ['Consulta las conductas acordadas y cómo demostrarlas.','Review agreed behaviors and how to demonstrate them.','Consultez les comportements convenus et les moyens de les démontrer.'],
      conversations: ['Elige una conversación para leer mensajes y responder.','Choose a conversation to read messages and reply.','Choisissez une conversation pour lire les messages et répondre.'],
      noticias: ['Lee los comunicados y abre una noticia para ver el contenido.','Read announcements and open a story for details.','Lisez les annonces et ouvrez un article pour en savoir plus.'],
      'noticias-admin': ['Publica noticias y modera los comentarios.','Publish news and moderate comments.','Publiez des articles et modérez les commentaires.'],
      departments: ['Organiza las áreas y consulta quién las dirige.','Organize departments and see who leads them.','Organisez les services et consultez leurs responsables.'],
      organization: ['Explora la jerarquía y las relaciones de supervisión.','Explore the reporting structure and supervisors.','Explorez la hiérarchie et les liens de supervision.'],
      'job-profiles': ['Busca a una persona y revisa sus funciones y responsabilidades.','Find an employee and review their duties and responsibilities.','Recherchez une personne et vérifiez ses fonctions et responsabilités.'],
      competencies: ['Identifica las habilidades necesarias para cada puesto.','Identify the skills required for each position.','Identifiez les compétences requises pour chaque poste.'],
      team: ['Elige un integrante para consultar su trabajo.','Select a team member to review their work.','Sélectionnez un membre pour consulter son travail.'],
      'access-activity': ['Filtra las sesiones para consultar entradas y última actividad.','Filter sessions to see sign-ins and recent activity.','Filtrez les sessions pour consulter les connexions et la dernière activité.'],
      settings: ['Revisa la configuración de tu empresa antes de guardar cambios.','Review company settings before saving changes.','Vérifiez les paramètres de votre entreprise avant de les enregistrer.'],
      roles: ['Consulta los roles y sus niveles de acceso.','Review roles and their access levels.','Consultez les rôles et leurs niveaux d’accès.'],
      permissions: ['Selecciona un rol y revisa qué acciones permite.','Select a role to check its allowed actions.','Sélectionnez un rôle pour vérifier les actions autorisées.'],
      'company-permissions': ['Ajusta los permisos de los roles dentro de tu empresa.','Adjust role permissions within your company.','Ajustez les autorisations des rôles dans votre entreprise.'],
      'company-create': ['Registra la empresa, su logo y su primer administrador.','Register the company, its logo and first administrator.','Enregistrez l’entreprise, son logo et son premier administrateur.'],
      'saas-admin': ['Revisa solicitudes y administra el acceso de las empresas.','Review requests and manage company access.','Examinez les demandes et gérez les accès des entreprises.'],
      'evaluation-contributions': ['Revisa las aportaciones para la evaluación del empleado.','Review feedback for the employee evaluation.','Consultez les contributions à l’évaluation de l’employé.']
    };
    const access = JSON.parse(overlay.dataset.access);
    const allowed = key => access.permissions.includes(key);
    const manages = access.company || access.department;
    function tourIntro() {
      const level = access.level;
      const scope = level >= 6 ? tr('Administración de plataforma','Platform administration','Administration de la plateforme')
        : access.company ? tr('Gestión de empresa','Company management','Gestion de l’entreprise')
        : access.department ? tr('Gestión de departamento','Department management','Gestion du service')
        : level > 0 ? tr('Trabajo en equipo','Team work','Travail en équipe') : tr('Mi trabajo','My work','Mon travail');
      return tr('Nivel ','Level ','Niveau ') + level + ' · ' + scope;
    }
    function explain(link) {
      const key = link.pathname.split('/').pop();
      const item = catalog.find(step => step.href === key);
      const fallback = item ? (tourCopy[window.APP_LOCALE]?.[key]?.[1] || item.d) : tr(...help[key.replace(/\.php$/, '')]);
      switch (key) {
        case 'dashboard.php':
          return access.company ? tr('Compara los resultados de la empresa y revisa las áreas que necesitan apoyo.','Compare company results and identify departments that need support.','Comparez les résultats de l’entreprise et identifiez les services à accompagner.')
            : access.department ? tr('Revisa la carga de trabajo y el avance de tu departamento.','Review your department’s workload and progress.','Consultez la charge et la progression de votre service.')
            : tr('Revisa tus tareas pendientes, entregas y resultados personales.','Check your pending tasks, submissions and personal results.','Consultez vos tâches en attente, vos remises et vos résultats.');
        case 'deliverables.php':
          if (allowed('entregables.revisar')) return fallback;
          return allowed('entregables.crear') ? tr('Prepara el entregable, adjunta la evidencia y consulta la respuesta del revisor.','Prepare the deliverable, attach evidence and check reviewer feedback.','Préparez le livrable, joignez les justificatifs et consultez les commentaires.')
            : tr('Consulta el estado y los comentarios de los entregables disponibles.','Check the status and feedback on available deliverables.','Consultez les états et commentaires des livrables accessibles.');
        case 'evaluations.php':
          if (allowed('evaluaciones.crear')) return tr('Elige a la persona y el período para iniciar una evaluación.','Choose a person and period to start an evaluation.','Choisissez une personne et une période pour lancer une évaluation.');
          if (allowed('evaluaciones.editar')) return fallback;
          return tr('Abre una evaluación para consultar el período, la nota y los comentarios disponibles.','Open an evaluation to see the period, score and available feedback.','Ouvrez une évaluation pour consulter la période, la note et les commentaires disponibles.');
        case 'tasks.php':
          if (!allowed('tareas.crear')) return tr('Consulta el plazo y el estado de las tareas a las que tienes acceso.','Check deadlines and status for tasks you can access.','Vérifiez les échéances et les états des tâches accessibles.');
          break;
        case 'objectives.php':
          if (!allowed('objetivos.crear')) return tr('Consulta el resultado esperado y cuánto falta para alcanzarlo.','Check the expected result and how much remains to reach it.','Consultez le résultat attendu et les progrès restants.');
          break;
        case 'assigned-work.php':
          if (!allowed('entregables.revisar')) return tr('Comprueba a quién asignaste cada actividad y cuánto ha avanzado.','See who received each assignment and how far they have progressed.','Consultez les destinataires des affectations et leur progression.');
          break;
        case 'employees.php':
          if (!allowed('empleados.crear')) return tr('Busca una persona para consultar su puesto y departamento.','Find a person to check their position and department.','Recherchez une personne pour consulter son poste et son service.');
          break;
        case 'positions.php':
          if (!allowed('puestos.gestionar')) return tr('Consulta el nivel y las responsabilidades de cada puesto.','Check the level and duties of each position.','Consultez le niveau et les responsabilités de chaque poste.');
          break;
        case 'users.php':
          if (!allowed('usuarios.gestionar')) return tr('Consulta las cuentas visibles y sus roles.','View available accounts and their roles.','Consultez les comptes accessibles et leurs rôles.');
          break;
      }
      return fallback;
    }
    function basicSteps() {
      const links = modules();
      const order = ['dashboard','notifications'];
      if (access.level >= 6) order.push('saas-admin','access-activity');
      if (!manages) order.push('mis-asignaciones','job-profile','my-department');
      if (allowed('tareas.crear')) order.push('tasks');
      if (allowed('objetivos.crear')) order.push('objectives');
      if (manages || access.level > 0 || allowed('entregables.revisar')) order.push('assigned-work');
      order.push('deliverables','evaluations');
      if (manages) order.push('reports');
      if (allowed('usuarios.gestionar')) order.push('users');
      return [{t:tourIntro(),d:tr('Sigue las flechas para conocer tus herramientas.','Follow the arrows to explore your tools.','Suivez les flèches pour découvrir vos outils.')}].concat(order.flatMap(name => {
        const link = links.find(a => a.pathname.endsWith('/'+name+'.php'));
        return link ? [{link,t:link.textContent.trim(),d:explain(link)}] : [];
      }));
    }
    function choice(label, action) {
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.style.cssText = 'font:inherit;font-size:15px;font-weight:600;display:flex;justify-content:space-between;gap:12px;text-align:left;align-items:center;background:#f3f7fc;color:#0b3156;border:1px solid #d5e3ef;border-radius:12px;padding:13px 16px;cursor:pointer';
      btn.textContent = label;
      const arrow = document.createElement('span');
      arrow.textContent = '→'; arrow.style.color = '#ad382a';
      btn.append(arrow);
      btn.onclick = action;
      choices.append(btn);
    }
    function menu(view) {
      mode = view;
      steps = [catalog[0]]; i = 0;
      selectedLink = null;
      render();
      choices.replaceChildren();
      dots.style.display = next.style.display = 'none';
      const home = view === 'home';
      title.textContent = home ? tr('¿Qué quieres aprender?', 'What would you like to learn?', 'Que souhaitez-vous apprendre ?') : tr('Elige un módulo','Choose a module','Choisissez un module');
      desc.textContent = home ? tr('Conoce lo principal o elige una herramienta.','Explore the basics or choose a tool.','Découvrez les bases ou choisissez un outil.') : tr('Selecciona una opción para ver dónde está y para qué sirve.','Choose a tool to see where it is and what it does.','Choisissez un outil pour découvrir son emplacement et son rôle.');
      skip.textContent = home ? tr('Cerrar','Close','Fermer') : tr('Volver','Back','Retour');
      if (home) {
        desc.textContent = tourIntro();
        choice(tr('1. Lo principal','1. The basics','1. Les bases'), () => start('basic', basicSteps()));
        choice(tr('2. Guía por módulos','2. Module guide','2. Guide par module'), () => menu('list'));
      } else {
        modules().forEach(link => choice(link.textContent.trim(), () => visit(link)));
      }
      choices.scrollTop = 0;
      (choices.firstElementChild || skip).focus();
    }
    function modules() {
      return Array.from(document.querySelectorAll('.sidebar a.sidebar-link')).filter(link => {
        const key = link.pathname.split('/').pop();
        return link.origin === location.origin && (catalog.some(item => item.href === key) || Object.hasOwn(help,key.replace(/\.php$/, '')));
      });
    }
    function following() {
      const links = modules(), current = links.indexOf(selectedLink);
      return current < 0 ? null : links[current+1];
    }
    function currentModule() {
      const links = modules();
      const same = links.filter(link => link.pathname === location.pathname);
      return same.find(link => link.search === location.search) || same.find(link => !link.search)
        || links.find(link => link.classList.contains('active')) || null;
    }
    function visit(link, here = false) {
      if (!here && (link.pathname !== location.pathname || (link.search && link.search !== location.search))) {
        const url = new URL(link.href);
        url.hash = 'pm-guide';
        location.assign(url.href);
        return;
      }
      selectedLink = link;
      const description = explain(link);
      const intro = {t:link.textContent.trim(),d:description};
      const items = window.pmGuideSteps(tr,intro);
      start('detail', items.length ? items : [intro]);
    }
    function pointAt(node) {
      const arrow = document.getElementById('guidePointer');
      if (arrow) arrow.remove();
      card.classList.remove('is-pointing','points-left','points-right');
      overlay.classList.add('has-target');
      node.scrollIntoView({block:'nearest',inline:'nearest',behavior:'instant'});
      const r = node.getBoundingClientRect(), w = innerWidth, h = innerHeight;
      const x = Math.max(6,r.left), y = Math.max(6,r.top);
      Object.assign(highlight.style,{display:'block',left:x-4+'px',top:y-4+'px',width:Math.min(w-6,r.right)-x+8+'px',height:Math.min(h-6,r.bottom)-y+8+'px'});
      const cw = card.offsetWidth, ch = card.offsetHeight;
      let left = Math.max(12,Math.min(w-cw-12,x+(r.width-cw)/2));
      let top = h-r.bottom > y ? r.bottom+18 : y-ch-18;
      if (w-r.right > cw+40 || x > cw+40) {
        const right = w-r.right > cw+40;
        left = right ? r.right+28 : x-cw-28;
        top = y+r.height/2-40;
        card.classList.add('is-pointing',right?'points-left':'points-right');
      }
      Object.assign(card.style,{left:left+'px',right:'auto',top:Math.max(12,Math.min(h-ch-12,top))+'px'});
      const rect = card.getBoundingClientRect();
      const pointer = document.createElement('span');
      pointer.id = 'guidePointer';
      pointer.setAttribute('aria-hidden','true');
      const side = rect.left >= r.right || rect.right <= r.left;
      const px = side ? (rect.left >= r.right ? r.right+4 : x-32) : x+(r.right-x)/2-14;
      const py = side ? y+(r.bottom-y)/2-14 : (rect.top >= r.bottom ? r.bottom+3 : y-31);
      pointer.style.cssText = 'position:fixed;z-index:2;border-radius:50%;background:#ae3527;color:white;text-align:center;width:28px;font:bold 21px/28px sans-serif;pointer-events:none;left:'+px+'px;top:'+py+'px';
      pointer.textContent = side ? (rect.left >= r.right ? '←' : '→') : (rect.top >= r.bottom ? '↑' : '↓');
      overlay.append(pointer);
    }
    function start(view, items) {
      mode = view; steps = items; i = 0;
      choices.replaceChildren();
      next.style.display = '';
      dots.style.display = view === 'basic' ? '' : 'none';
      render(); next.focus();
    }
    function positionStep() {
      document.getElementById('guidePointer')?.remove();
      document.getElementById('tourIcon').style.display = mode === 'detail' ? 'none' : '';
      if (steps[i].items) {
        overlay.classList.remove('has-target');
        card.classList.remove('is-pointing','points-left','points-right');
        card.style.left = card.style.top = card.style.right = '';
        highlight.style.display = 'none';
        return;
      }
      if (mode === 'detail' && steps[i].node) return pointAt(steps[i].node);
      var s = steps[i], target = selectedLink || s.link || (s.href ? document.querySelector('.sidebar a[href="' + s.href + '"]') : null);
      card.classList.remove('is-pointing', 'points-left', 'points-right');
      overlay.classList.toggle('has-target', !!target);
      highlight.style.display = 'none';
      if (!target) { card.style.left = ''; card.style.top = ''; card.style.right = ''; return; }
      var section = target.closest('details.sidebar-section');
      if (section && !section.open) { section.open = true; if (!openedSections.includes(section)) openedSections.push(section); }
      target.scrollIntoView({ block: 'nearest', behavior: 'auto' });
      var box = target.getBoundingClientRect(), margin = 12;
      highlight.style.display = 'block';
      highlight.style.left = Math.max(margin, box.left - 5) + 'px';
      highlight.style.top = Math.max(margin, box.top - 5) + 'px';
      highlight.style.width = box.width + 10 + 'px';
      highlight.style.height = box.height + 10 + 'px';
      if (window.innerWidth < 900) {
        card.style.left = '12px'; card.style.right = 'auto';
        card.style.top = Math.max(margin, window.innerHeight - card.offsetHeight - margin) + 'px';
        return;
      }
      card.classList.add('is-pointing');
      var cardWidth = Math.min(390, window.innerWidth - 24);
      var left = box.right + 25;
      if (left + cardWidth > window.innerWidth - margin) left = Math.max(margin, box.left - cardWidth - 25);
      card.classList.add(left > box.right ? 'points-left' : 'points-right');
      card.style.left = left + 'px'; card.style.right = 'auto';
      card.style.top = Math.max(margin, Math.min(box.top - 12, window.innerHeight - card.offsetHeight - margin)) + 'px';
    }
    let clearGroup = null, fieldMove = null;
    function updateProgress(index,count) {
      if(mode!=='detail') return;
      const size=s=>Math.max(1,s.items?.length||1);
      const before=steps.slice(0,i).reduce((n,s)=>n+size(s),0);
      const total=before+count+steps.slice(i+1).reduce((n,s)=>n+size(s),0);
      const pos=before+index+1;
      dots.textContent=selectedLink.textContent.trim()+' · '+pos+' / '+total;
      skip.textContent=tr('Atrás','Back','Retour');
      next.textContent=pos<total ? tr('Siguiente','Next','Suivant')
        : following() ? tr('Siguiente módulo','Next module','Module suivant')+' →'
        : tr('Terminar','Done','Terminer');
    }
    function showPreview(step,reverse=false) {
      if (clearGroup) { clearGroup(); clearGroup = null; }
      if (!step?.items) return;
      if (!step.modal) return showGroup(step, reverse);
      overlay.classList.add('form-guide');
      choices.replaceChildren();
      const source = step.modal.querySelector('form');
      const form = document.createElement('div');
      form.className = source.className + ' guide-form';
      for (const child of source.children) form.append(child.cloneNode(true));
      const originals = Array.from(source.querySelectorAll('*'));
      const copies = Array.from(form.querySelectorAll('*'));
      copies.forEach((element,index) => {
        for (const attr of Array.from(element.attributes)) {
          if (/^(on|data-)|^(id|name|form|for|required|autofocus|href)$/i.test(attr.name)) element.removeAttribute(attr.name);
        }
        if (element.matches('input[type="hidden"],script,iframe')) element.remove();
        if (element.matches('input,textarea,select,button')) {
          element.disabled = true;
          if (element.matches('select')) element.selectedIndex = originals[index].selectedIndex;
        }
        if (element.matches('details')) element.open = true;
      });
      choices.append(form);
      choices.scrollTop = card.scrollTop = 0;
      const fields=step.items.map(item=>({item,field:copies[originals.indexOf(item.node)]}))
        .filter(({field})=>field && form.contains(field));
      const tip=document.createElement('div'),picker=document.createElement('select'),hint=document.createElement('div');
      tip.className='field-coach';
      picker.setAttribute('aria-label',tr('Ir al paso','Go to step','Aller à l’étape'));
      hint.setAttribute('aria-live','polite');
      const label=tr('Paso','Step','Étape');
      fields.forEach(({item},n)=>picker.add(new Option(label+' '+(n+1)+' / '+fields.length+' · '+item.t,n)));
      tip.append(picker,hint);
      if(fields.length) choices.before(tip);
      let current=-1, pending;
      const pointer=document.createElement('span');
      pointer.className='guide-arrow';
      pointer.hidden=true;
      pointer.setAttribute('aria-hidden','true');
      card.append(pointer);
      function connect(){
        pointer.hidden=true;
        if(!fields[current] || !pointer.isConnected) return;
        const r=fields[current].field.getBoundingClientRect(), area=choices.getBoundingClientRect();
        if(!r.width || r.bottom<=area.top || r.top>=area.bottom) return;
        const origin=card.getBoundingClientRect(), bar=tip.getBoundingClientRect(), text=hint.getBoundingClientRect();
        const end=r.left+r.width*.62;
        const x=Math.max(text.left,Math.min(end,text.right-12)), y=bar.bottom-2;
        const dx=end-x,dy=Math.max(area.top+10,r.top-7)-y;
        Object.assign(pointer.style,{left:x-origin.left+'px',top:y-origin.top-2+card.scrollTop+'px',
          width:Math.hypot(dx,dy)+'px',transform:'rotate('+Math.atan2(dy,dx)+'rad)'});
        pointer.hidden=false;
      }
      const observer=new ResizeObserver(connect);
      [choices,tip,form].forEach(el=>observer.observe(el));
      choices.addEventListener('scroll',connect);
      function focusField(n){
        if(n<0 || n>=fields.length) return false;
        fields[current]?.field.classList.remove('field-current');
        current=n;
        updateProgress(n,fields.length);
        picker.selectedIndex=n;
        const {field,item}=fields[n];
        hint.textContent=item.d;
        field.classList.add('field-current');
        cancelAnimationFrame(pending);
        pending=requestAnimationFrame(()=>{
          const box=choices.getBoundingClientRect(),r=field.getBoundingClientRect();
          if(r.top<box.top+18 || r.bottom>box.bottom-18)
            choices.scrollTop+=r.top-box.top-Math.max(18,(box.height-r.height)/2);
          connect();
        });
        return true;
      }
      picker.onchange=()=>focusField(picker.selectedIndex);
      fieldMove=delta=>focusField(current+delta);
      focusField(reverse?fields.length-1:0);
      clearGroup = () => {
        cancelAnimationFrame(pending);
        fieldMove=null;
        observer.disconnect();
        choices.removeEventListener('scroll',connect);
        pointer.remove();
        tip.remove();
        overlay.classList.remove('form-guide');
        choices.removeAttribute('tabindex');
        choices.replaceChildren();
      };
    }
    function showGroup(step, reverse) {
      overlay.classList.add('group-guide');
      const spot=document.createElement('div');
      spot.className='guide-spot';
      spot.setAttribute('aria-hidden','true');
      overlay.insertBefore(spot,card);
      const markers = [];
      let active, frame;
      const arrow = document.createElement('span');
      arrow.className = 'guide-arrow';
      arrow.setAttribute('aria-hidden','true');
      overlay.append(arrow);
      function drawArrow() {
        if (!active || !arrow.isConnected) return;
        const r = active.node.getBoundingClientRect();
        const w=document.documentElement.clientWidth,h=innerHeight;
        const clamp=(n,a,b)=>Math.max(a,Math.min(b,n));
        const left=Math.max(6,r.left),right=Math.min(w-6,r.right);
        const top=Math.max(6,r.top),bottom=Math.min(h-6,r.bottom);
        const cx=(left+right)/2,cy=(top+bottom)/2;
        spot.hidden=arrow.hidden=right<=left || bottom<=top;
        if(spot.hidden) return;
        Object.assign(spot.style,{left:left-4+'px',top:top-4+'px',width:right-left+8+'px',height:bottom-top+8+'px'});
        const width=card.offsetWidth;
        const side=w-right>=width+52?1:left>=width+52?-1:0;
        const below=h-bottom>=top;
        const space=below?h-bottom:top;
        card.style.maxHeight=(side?h-24:Math.min(h-24,Math.max(Math.min(245,h*.46),space-52)))+'px';
        const height=card.offsetHeight;
        card.style.left=(side>0?Math.min(w-width-12,right+66):side<0?Math.max(12,left-width-66):clamp(cx-width/2,12,w-width-12))+'px';
        card.style.top=(side?clamp(cy-height/2,12,h-height-12):below?h-height-12:12)+'px';
        const panel=card.getBoundingClientRect();
        const line = choices.children[step.items.indexOf(active)].getBoundingClientRect();
        const list = choices.getBoundingClientRect();
        const x=side ? (side>0?panel.left:panel.right) : clamp(cx,panel.left+18,panel.right-18);
        const y=side ? clamp(line.top+line.height/2,list.top+6,list.bottom-6) : below?panel.top:panel.bottom;
        const dx=(side?(side>0?right+6:left-6):cx)-x;
        const dy=(side?cy:below?Math.min(bottom+6,y-32):Math.max(top-6,y+32))-y;
        Object.assign(arrow.style,{left:x+'px',top:(y-2)+'px',width:Math.hypot(dx,dy)+'px',transform:'rotate('+Math.atan2(dy,dx)+'rad)'});
      }
      function updateMarkers() {
        cancelAnimationFrame(frame);
        frame = requestAnimationFrame(drawArrow);
        for (const [node,badge] of markers) {
          const r = node.getBoundingClientRect();
          const bottom = innerHeight;
          badge.style.display = r.bottom < 60 || r.top > bottom-12 || !r.width ? 'none' : 'inline-grid';
          badge.style.left = Math.max(3,r.left-13)+'px';
          badge.style.top = Math.max(60,r.top-9)+'px';
        }
      }
      clearGroup = () => {
        cancelAnimationFrame(frame);
        arrow.remove();
        window.removeEventListener('scroll',updateMarkers,true);
        window.removeEventListener('resize',updateMarkers);
        markers.forEach(([,badge]) => badge.remove());
        overlay.classList.remove('group-guide');
        choices.replaceChildren();
        spot.remove();
        fieldMove=null;
        card.style.maxHeight=card.style.left=card.style.top='';
      };
      const locate = item => {
        if(!item) return false;
        active = item;
        const index=step.items.indexOf(item);
        updateProgress(index,step.items.length);
        Array.from(choices.children).forEach((line,index) => line.setAttribute('aria-current',step.items[index] === item ? 'step' : 'false'));
        const rect=item.node.getBoundingClientRect();
        const edge=document.querySelector('.topbar')?.getBoundingClientRect().bottom || 0;
        if(rect.top<edge || rect.bottom>innerHeight)
          item.node.scrollIntoView({block:'center',inline:'nearest',behavior:'instant'});
        const line=choices.children[index];
        if(line) line.scrollIntoView({block:'nearest',inline:'nearest',behavior:'instant'});
        updateMarkers();
        return true;
      };
      step.items.forEach(item => {
        const badge = document.createElement('span');
        badge.className = 'pm-guide-number';
        badge.textContent = item.number;
        const marker = badge.cloneNode(true);
        marker.classList.add('guide-marker');
        marker.setAttribute('aria-hidden','true');
        overlay.append(marker);
        markers.push([item.node,marker]);
        const line = document.createElement('button');
        line.type = 'button';
        line.className = 'guide-line';
        const text = document.createElement('span'), heading = document.createElement('strong');
        heading.textContent = item.t;
        text.append(heading,item.d);
        line.append(badge.cloneNode(true),text);
        line.onclick = () => locate(item);
        choices.append(line);
      });
      choices.scrollTop = 0;
      card.scrollTop = 0;
      window.addEventListener('scroll',updateMarkers,true);
      window.addEventListener('resize',updateMarkers);
      fieldMove=delta=>locate(step.items[step.items.indexOf(active)+delta]);
      locate(step.items[reverse?step.items.length-1:0]);
    }
    function render(reverse=false) {
      var s = steps[i];
      var language = window.APP_LOCALE || 'en';
      var copy = mode === 'home' && tourCopy[language] && tourCopy[language].welcome;
      title.textContent = copy ? copy[0] : s.t;
      desc.textContent = s.modal && s.items ? tr('Vista de práctica. No se guardan cambios.','Practice preview. No changes are saved.','Aperçu de démonstration. Aucun changement enregistré.') : copy ? copy[1] : s.d;
      dots.innerHTML = '';
      steps.forEach(function (_, x) { var d = document.createElement('span'); d.className = 'tour-dot' + (x === i ? ' active' : ''); dots.appendChild(d); });
      next.textContent = i === steps.length - 1 ? (language === 'es' ? 'Terminar' : language === 'fr' ? 'Terminer' : 'Done') : (language === 'es' ? 'Siguiente' : language === 'fr' ? 'Suivant' : 'Next');
      skip.textContent = language === 'es' ? 'Omitir guía' : language === 'fr' ? 'Passer la visite' : 'Skip tour';
      close.setAttribute('aria-label', language === 'es' ? 'Cerrar guía' : language === 'fr' ? 'Fermer la visite' : 'Close tour');
      card.setAttribute('aria-label', language === 'es' ? 'Guía interactiva' : language === 'fr' ? 'Visite guidée' : 'Guided tour');
      if (mode === 'detail') {
        dots.style.display = 'block';
        updateProgress(0,Math.max(1,s.items?.length||1));
      }
      skip.textContent = tr('Atrás','Back','Retour');
      showPreview(s,reverse);
      positionStep();
    }
    function invite() {
      previousFocus = document.activeElement;
      overlay.classList.add('open','invitation');
      overlay.setAttribute('aria-hidden','false');
      card.setAttribute('aria-modal','false');
      mode = 'invite';
      steps = [catalog[0]]; i = 0;
      render();
      dots.style.display = 'none';
      title.textContent = tr('¡Hola! ¿Te guío por esta pantalla?', 'Hi! Want a quick tour of this page?', 'Bonjour ! On fait le tour de cette page ?');
      desc.textContent = tr('Usa ← y → para avanzar o volver. También puedes pulsar «Muéstrame cómo» más tarde.', 'Use ← and → to move between steps. You can also select “Show me how” later.', 'Utilisez ← et → pour naviguer. Vous pouvez aussi sélectionner « Montrez-moi comment » plus tard.');
      skip.textContent = tr('Ahora no','Not now','Plus tard');
      next.textContent = tr('Iniciar guía','Start tour','Démarrer la visite');

    }
    function enterTour() {
      overlay.classList.remove('invitation');
      card.setAttribute('aria-modal','true');
      document.body.classList.add('tour-open');
    }
    function go() {
      if (mode === 'invite') {
        enterTour();
        const current = currentModule();
        if (current) visit(current,true);
        else start('basic', basicSteps());
        return;
      }
      if(fieldMove?.(1)) return;
      if (mode === 'detail' && i === steps.length-1 && following()) return visit(following());
      i++;
      if (i >= steps.length) { closeTour(); return; }
      render();
    }
    function closeTour() {
      showPreview(null);
      overlay.classList.remove('open'); overlay.setAttribute('aria-hidden', 'true');
      document.body.classList.remove('tour-open');
      openedSections.forEach(function (section) { section.open = false; }); openedSections = [];
      if (previousFocus) previousFocus.focus();
    }
    var open = function (direct = true) {
      i = 0; previousFocus = document.activeElement;
      enterTour();
      overlay.classList.add('open'); overlay.setAttribute('aria-hidden', 'false');
      const current = direct && currentModule();
      if (current) visit(current,true);
      else menu('home');
    };
    document.addEventListener('keydown', function (event) {
      if (!overlay.classList.contains('open') || !['basic','detail'].includes(mode)) return;
      if (event.defaultPrevented || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey ||
          event.isComposing || event.target.isContentEditable || event.target.closest('input,textarea,select,[role="slider"]')) return;
      if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') return;
      event.preventDefault();
      event.stopPropagation();
      if (!event.repeat) (event.key === 'ArrowRight' ? next : skip).click();
    }, true);
    overlay.addEventListener('keydown', function (event) {
      if (event.key === 'Escape') { event.stopPropagation(); closeTour(); }
      if (event.key === 'Tab' && mode !== 'invite') {
        const last = next.style.display === 'none' ? skip : next;
        if (event.shiftKey && document.activeElement === close) { event.preventDefault(); last.focus(); }
        else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); close.focus(); }
      }
    });
    next.addEventListener('click', go);
    skip.addEventListener('click', function () {
      if(fieldMove?.(-1)) return;
      if (mode === 'home' || mode === 'invite') closeTour();
      else if ((mode === 'basic' || mode === 'detail') && i > 0) { i--; render(true); }
      else menu(mode === 'detail' ? 'list' : 'home');
    });
    close.addEventListener('click', closeTour);
    overlay.addEventListener('click', function (e) { if (e.target === overlay && !overlay.classList.contains('group-guide')) closeTour(); });
    window.pmOpenGuidedTour = open;
    document.addEventListener('click', function (event) {
      if (event.target.closest('#tourLaunch')) { event.preventDefault(); open(); }
    });
    document.addEventListener('pm:language-changed', function () {
      if (!overlay.classList.contains('open')) return;
      if (mode === 'invite') return invite();
      if (mode === 'basic') { steps = basicSteps(); i = Math.min(i,steps.length-1); render(); }
      else menu(mode === 'home' ? 'home' : 'list');
    });
    window.addEventListener('resize', function () { if (overlay.classList.contains('open')) positionStep(); });
    document.addEventListener('spa:loaded', function () {
      if (mode === 'invite' && overlay.classList.contains('open')) { previousFocus = null; closeTour(); }
    });
    if (location.hash === '#pm-guide') {
      history.replaceState(history.state,'',location.pathname+location.search);
      window.addEventListener('load', () => requestAnimationFrame(() => {
        const link = modules().find(a => a.pathname === location.pathname && (!a.search || a.search === location.search));
        if (link) open();
      }), {once:true});
    } else if (overlay.dataset.autoOpen === '1') invite();
    if (window.lucide) { lucide.createIcons(); }
  })();
  </script>

  <script src="js/lucide.min.js"></script>
  <script src="js/app.js?v=<?= substr(file_exists(__DIR__ . '/../js/app.js') ? md5_file(__DIR__ . '/../js/app.js') : '1', 0, 12) ?>"></script>
  <script src="js/brand-palette.js?v=<?= substr(file_exists(__DIR__ . '/../js/brand-palette.js') ? md5_file(__DIR__ . '/../js/brand-palette.js') : '1', 0, 12) ?>"></script>
  <script src="js/direct-supervisor.js?v=<?= substr(file_exists(__DIR__ . '/../js/direct-supervisor.js') ? md5_file(__DIR__ . '/../js/direct-supervisor.js') : '1', 0, 12) ?>"></script>
  <script src="js/assignment-recipients.js?v=<?= substr(file_exists(__DIR__ . '/../js/assignment-recipients.js') ? md5_file(__DIR__ . '/../js/assignment-recipients.js') : '1', 0, 12) ?>"></script>
  <script src="js/access-activity.js?v=<?= substr(file_exists(__DIR__ . '/../js/access-activity.js') ? md5_file(__DIR__ . '/../js/access-activity.js') : '1', 0, 12) ?>"></script>
  <script src="js/company-admin-email.js?v=<?= substr(file_exists(__DIR__ . '/../js/company-admin-email.js') ? md5_file(__DIR__ . '/../js/company-admin-email.js') : '1', 0, 12) ?>"></script>
  <script src="js/user-password.js?v=<?= substr(file_exists(__DIR__ . '/../js/user-password.js') ? md5_file(__DIR__ . '/../js/user-password.js') : '1', 0, 12) ?>"></script>
</body>
</html>
