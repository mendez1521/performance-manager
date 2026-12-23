<?php
/**
 * Sidebar + topbar de la aplicación.
 * Requiere variable: $active_page (nombre corto del módulo activo, ej: 'dashboard').
 * Requiere: $user (usuario logueado) - opcional.
 */
// An embedded view may require the layout again in the same request.
if (defined('PM_SIDEBAR_RENDERED')) return;
define('PM_SIDEBAR_RENDERED', true);
$active_page = $active_page ?? '';
$user = $user ?? current_user();
$sidebarCompany = current_company_id() > 0
    ? Database::row('SELECT name, logo FROM companies WHERE id = ?', [current_company_id()])
    : null;
$sidebarCompanyLogo = $sidebarCompany ? report_image_url($sidebarCompany['logo'] ?? '', 'company') : '';
$sidebarBrandLogo = $sidebarCompanyLogo ?: 'assets/img/stepsup-consulting.png';
$sidebarBrandName = $sidebarCompanyLogo ? (string)$sidebarCompany['name'] : 'StepsUP Consulting LTD';

// Nombre legible del rol para mostrar junto al nombre de usuario
$user_role = null;
if ($user && (int)$user['is_super_admin'] === 1) {
    $user_role = 'Super Admin';
} elseif ($user && contextual_role_name($user) !== null) {
    $user_role = match (contextual_role_name($user)) {
        'department_manager' => 'Responsable de departamento',
        'project_leader' => 'Líder de proyecto',
        'manager' => 'Manager',
        default => 'Miembro',
    };
} elseif ($user && !empty($user['role_id'])) {
    $user_role = Database::value('SELECT name FROM roles WHERE id = ?', [$user['role_id']]);
}
$user_role = $user_role ?: 'Miembro';

/** Helper: emite un link del sidebar con clase active si coincide.
 *  $icon: string con el SVG inline del icono (path dibujado a mano). */
if (!function_exists('nav_item')) {
function nav_item($href, $icon, $label, $key, $active_page) {
    $cls = ($key === $active_page) ? 'sidebar-link active' : 'sidebar-link';
    echo '<a href="' . e($href) . '" class="' . $cls . '"><span class="sidebar-icon" aria-hidden="true">' . $icon . '</span> ' . e($label) . "</a>\n";
}

}
/** Iconos SVG a mano: trazo fino y detalle propio (sin look genérico). */
$I = "\"";
$svg = function($body) use ($I) {
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">' . $body . '</svg>';
};

$icons = [
    'dashboard'   => $svg('<rect x="3" y="3" width="7" height="8" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="15" width="7" height="6" rx="1.5"/>'),
    'notifications'=> $svg('<path d="M18 9a6 6 0 0 0-12 0c0 5-2 6-2 6h16s-2-1-2-6"/><path d="M13.7 20a2 2 0 0 1-3.4 0"/><circle cx="18" cy="5" r="2.2" fill="currentColor" stroke="none"/>'),
    'organization'=> $svg('<rect x="3" y="3" width="7" height="5" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><path d="M6.5 8v3h5v3"/><rect x="3" y="14" width="7" height="7" rx="1"/><path d="M17.5 8v4h-3.5"/><rect x="14" y="14" width="7" height="7" rx="1"/>'),
    'departments'=> $svg('<path d="M12 3v4"/><path d="M5 4.5 12 9l7-4.5"/><path d="m4 12 8 4.5L20 12"/><path d="m4 19 8 4.5L20 19"/><path d="M20 4.5V12"/><path d="M4 4.5V12"/>'),
    'positions'   => $svg('<rect x="3.5" y="6" width="17" height="13" rx="2"/><path d="M3.5 10.5h17"/><path d="M9.5 6v13"/><path d="m6.5 9 .8.8"/><path d="m13.5 9 .8.8"/><path d="m19.6 13 2.4 1.5v2.6l-2.4 1.5-2.4-1.5v-2.6z"/>'),
    'employees'   => $svg('<circle cx="9" cy="8" r="3.2"/><path d="M3.5 20c.4-3.6 2.6-5.5 5.5-5.5s5.1 1.9 5.5 5.5"/><path d="M16 5.2a3.2 3.2 0 0 1 0 5.6"/><path d="M17.4 14.6c2 .8 3.1 2.5 3.4 4.6"/>'),
    'tasks'       => $svg('<path d="M4 5.5 6 8l4-5"/><rect x="12" y="3.5" width="8.5" height="2.5" rx="1.2"/><path d="M4 12l2 2.5 4-5"/><rect x="12" y="10.7" width="8.5" height="2.5" rx="1.2"/><path d="M4 18.5 6 21l4-5"/><rect x="12" y="18" width="8.5" height="2.5" rx="1.2"/>'),
    'objectives'  => $svg('<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5.3"/><circle cx="12" cy="12" r="1.6" fill="currentColor" stroke="none"/><path d="M12 1.5v3"/><path d="M12 8v3"/><path d="M12 14v3"/><path d="M12 19.5v2.5"/><path d="M1.5 12h3"/><path d="M8 12h3"/><path d="M14 12h3"/>'),
    'evaluations' => $svg('<path d="M4 20V4"/><path d="M20 20H4"/><rect x="7" y="11" width="2.6" height="6" rx=".8"/><rect x="11" y="7" width="2.6" height="10" rx=".8"/><rect x="15" y="4" width="2.6" height="6" rx=".8"/>'),
    'competencies'=> $svg('<circle cx="12" cy="12" r="3.4"/><path d="M12 3.5v2.2"/><path d="M12 18.3v2.2"/><path d="M3.5 12h2.2"/><path d="M18.3 12h2.2"/><path d="m5.6 5.6 1.6 1.6"/><path d="m16.8 16.8 1.6 1.6"/><path d="m18.4 5.6-1.6 1.6"/><path d="m7.2 16.8-1.6 1.6"/>'),
    'deliverables'=> $svg('<path d="M12 3.5 4.5 7v7c0 3.5 3.2 6.3 7.5 6.2 4.3 0 7.5-2.7 7.5-6.2V7z"/><path d="M3.8 8 12 12l8.2-4"/><path d="M12 12v8.5"/>'),
    'reports'     => $svg('<path d="M4 20h16"/><path d="m5 15 4-5 3.5 3L18 6"/><path d="M15 6h3v3"/>'),
    'conversations'=> $svg('<path d="M12 3.5c-4.5 0-8 3-8 6.8 0 2 1.1 3.8 2.8 5l-.8 3.2 3.4-1.7c.8.2 1.7.4 2.6.4 4.5 0 8-2.9 8-6.9S16.5 3.5 12 3.5z"/><circle cx="8.5" cy="10" r="1" fill="currentColor" stroke="none"/><circle cx="12" cy="10" r="1" fill="currentColor" stroke="none"/><circle cx="15.5" cy="10" r="1" fill="currentColor" stroke="none"/>'),
    'users'       => $svg('<circle cx="9" cy="8" r="3.2"/><path d="M3.5 20c.4-3.6 2.6-5.5 5.5-5.5s5.1 1.9 5.5 5.5"/><circle cx="17" cy="9" r="2.6"/><path d="M20.5 19.5c-.4-2.6-1.9-4-4-4-.7 0-1.4.2-2 .5"/><path d="M15.6 12.6a3.7 3.7 0 0 0-1-4.9"/>'),
    'roles'       => $svg('<path d="M12 3 5 6v5c0 4.4 3 7.7 7 9 4-1.3 7-4.6 7-9V6z"/><path d="m9 12 2.2 2.2L15.5 9.8"/>'),
    'permissions' => $svg('<circle cx="8" cy="14" r="4.2"/><path d="m11.2 11 6.8-6.8"/><rect x="15" y="1.8" width="7" height="4" rx="1" transform="rotate(45 18.5 3.8)"/>'),
    'subscription'=> $svg('<rect x="2.5" y="5.5" width="19" height="13" rx="2.5"/><path d="M2.5 10h19"/><rect x="14" y="13" width="4" height="2.6" rx="1" fill="currentColor" stroke="none"/>'),
    'settings'    => $svg('<circle cx="12" cy="12" r="3.1"/><path d="M12 2.8v2.6M12 18.6v2.6M2.8 12h2.6M18.6 12h2.6M5.5 5.5l1.8 1.8M16.7 16.7l1.8 1.8M18.5 5.5l-1.8 1.8M7.3 16.7l-1.8 1.8"/>'),
    'saas_admin'  => $svg('<circle cx="12" cy="12" r="4"/><path d="M5 8.5A8 8 0 0 0 12 20a8 8 0 0 0 7-4.5"/><ellipse cx="12" cy="12" rx="9" ry="4"/><path d="M3.5 12h17"/>'),
    'globe'       => $svg('<circle cx="12" cy="12" r="9"/><path d="M3 12h18"/><path d="M12 3a15 15 0 0 1 0 18 15 15 0 0 1 0-18z"/>'),
    'search'      => $svg('<circle cx="11" cy="11" r="6.5"/><path d="m20.5 20.5-4.3-4.3"/><path d="m8.5 8.5.7-.7"/>'),
    'chevron_down'=> $svg('<path d="m6 9 6 6 6-6"/>'),
    'user'        => $svg('<circle cx="12" cy="8" r="3.6"/><path d="M4.5 20.5c.6-4.4 3.5-6.5 7.5-6.5s6.9 2.1 7.5 6.5"/><path d="M4.5 20.5h15"/>'),
    'repeat'      => $svg('<path d="M17 2.5 20.5 6 17 9.5"/><path d="M5 6h14"/><path d="m7 14.5-3.5 3.5L7 21.5"/><path d="M19 18H5"/>'),
    'log_out'     => $svg('<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5"/><path d="M21 12H9"/>'),
    'building'    => $svg('<rect x="4" y="3" width="16" height="18" rx="1.5"/><path d="M8 7h2M14 7h2M8 11h2M14 11h2M8 15h2M14 15h2"/><path d="M10 21v-4h4v4"/>'),
    'assignments' => $svg('<rect x="3" y="3" width="18" height="15" rx="2"/><path d="M3 8h18"/><path d="M8 3v5"/><path d="m7.5 13.5 1.5 1.5 3-3.5"/><path d="M14 14.5h4"/><path d="M14 11.5V6"/><circle cx="16.5" cy="12" r=".5" fill="currentColor" stroke="none"/>'),
    'levels'      => $svg('<path d="M12 3 2.5 8 12 13l9.5-5z"/><path d="m2.5 13 9.5 5 9.5-5"/><path d="m2.5 18 9.5 5 9.5-5"/>'),
    'company'     => $svg('<rect x="4.5" y="3" width="15" height="18" rx="2"/><path d="M9 7h1M14 7h1M9 11h1M14 11h1"/><path d="M4.5 15h15"/><path d="M12 15v6"/>'),
    'job_profile' => $svg('<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5"/><path d="M9 13h6M9 17h6"/>'),
    'community'   => $svg('<path d="M21 11.4a7.7 7.7 0 0 1-7.6 7.7c-.9 0-1.8-.2-2.6-.4L6 20.5l1.3-3.7A7.6 7.6 0 1 1 21 11.4z"/><path d="M8.5 11.5h7"/><path d="M8.5 14h4.5"/>'),
    'news'        => $svg('<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 9h18"/><path d="M7 13h3M14 13h3M7 17h3M14 17h3"/>'),
];

$icons_map = [
    'layout-dashboard' => $icons['dashboard'],
    'bell'             => $icons['notifications'],
    'building-2'       => $icons['organization'],
    'boxes'            => $icons['departments'],
    'briefcase'        => $icons['positions'],
    'users'            => $icons['employees'],
    'list-checks'      => $icons['tasks'],
    'clipboard-list'   => $icons['tasks'],
    'target'           => $icons['objectives'],
    'bar-chart-3'      => $icons['evaluations'],
    'brain'            => $icons['competencies'],
    'package'          => $icons['deliverables'],
    'trending-up'      => $icons['reports'],
    'message-square'   => $icons['conversations'],
    'users-cog'        => $icons['users'],
    'shield'           => $icons['roles'],
    'key'              => $icons['permissions'],
    'credit-card'      => $icons['subscription'],
    'settings'         => $icons['settings'],
    'globe'            => $icons['saas_admin'],
    'saas_admin'       => $icons['saas_admin'],
    'search'           => $icons['search'],
    'chevron-down'     => $icons['chevron_down'],
    'user'             => $icons['user'],
    'repeat'           => $icons['repeat'],
    'log-out'          => $icons['log_out'],
    'levels'           => $icons['levels'],
    'community'        => $icons['community'],
    'news'             => $icons['news'],
    'file-text'        => $icons['job_profile'],
];

/** Helper: devuelve el icono SVG para un nombre lucide (o un default). */
if (!function_exists('side_icon')) {
function side_icon($name, $map, $default_icon) {
    return $map[$name] ?? $default_icon;
}
}
?>
  <aside class="sidebar" id="sidebar">
    <a class="brand sidebar-brand" href="dashboard.php">
      <span class="sidebar-stepup-brand"><img src="<?= e($sidebarBrandLogo) ?>" alt="<?= e($sidebarBrandName) ?>"></span>
      <span class="sidebar-product-name">Performance Manager</span>
    </a>
    <?php
    // El cliente no gestiona pagos: el acuerdo comercial lo lleva el proveedor.
    // Por eso ya no se muestra aqui ningun aviso de prueba ni de suscripcion.
    ?>
    <nav class="sidebar-nav">
      <?php
      $tier = level_tier();
      $isSuper = $user && (int)$user['is_super_admin'] === 1;
      $activeAssignment = active_employee_assignment();
      $manageMenu = company_wide_scope() || managed_department_id() > 0;
      $teamLabel = ($activeAssignment['context_role'] ?? '') === 'project_leader' ? 'Mi equipo de proyecto' : 'Mi departamento';
      $adminMenu = company_wide_scope();
      $workPages = ['dashboard','notifications','mis_asignaciones','assigned_work','deliverables','performance_checkins','performance_behaviors','evaluations','my_department','my_profile','my_contexts','job_profile','mi_nivel','noticias','conversations'];
      $teamPages = ['conversations','my_department','tasks','assigned_work','performance_plan','performance_checkins','performance_behaviors','objectives','evaluations','evaluation_contributions','competencies','deliverables','reports'];
      $companyPages = ['organization','departments','positions','job_profiles','employees'];
      $adminPages = ['users','roles','permissions','company_permissions','team','settings','access_activity'];
      ?>
      <details class="sidebar-section" data-sidebar-section="work" <?= in_array($active_page, $workPages, true) && (!$manageMenu || !in_array($active_page, $teamPages, true)) ? 'open' : '' ?>><summary class="sidebar-section-label">Mi trabajo<span class="sidebar-section-chevron" aria-hidden="true"></span></summary><div class="sidebar-section-items">
      <?php
      nav_item('dashboard.php', side_icon('dashboard', $icons_map, $icons['settings']), 'Dashboard', 'dashboard', $active_page);
      nav_item('notifications.php', side_icon('bell', $icons_map, $icons['settings']), 'Notificaciones', 'notifications', $active_page);
      if (can('entregables.ver') || can('tareas.ver') || can('objetivos.ver')) {
          nav_item('mis-asignaciones.php', side_icon('assignments', $icons_map, $icons['settings']), 'Mis Asignaciones', 'mis_asignaciones', $active_page);
      }
      if (!$manageMenu && ((can('tareas.ver') && can('tareas.crear')) || (can('objetivos.ver') && can('objetivos.crear')) || (can('entregables.ver') && can('entregables.revisar')))) nav_item('assigned-work.php', side_icon('clipboard-list', $icons_map, $icons['settings']), 'Seguimiento de asignaciones', 'assigned_work', $active_page);
      if (!$manageMenu && can('entregables.ver')) nav_item('deliverables.php', side_icon('package', $icons_map, $icons['settings']), 'Entregables', 'deliverables', $active_page);
      if (!$manageMenu && can('objetivos.ver')) nav_item('performance-checkins.php', side_icon('message-square', $icons_map, $icons['settings']), 'Mis seguimientos', 'performance_checkins', $active_page);
      if (!$manageMenu && can('objetivos.ver')) nav_item('performance-behaviors.php', side_icon('brain', $icons_map, $icons['settings']), 'Mis comportamientos', 'performance_behaviors', $active_page);
      if (!$manageMenu && can('evaluaciones.ver')) nav_item('evaluations.php', side_icon('bar-chart-3', $icons_map, $icons['settings']), 'Mis evaluaciones', 'evaluations', $active_page);
      if (my_employee_id() > 0) {
          if (!$manageMenu && active_employee_assignment()) nav_item('my-department.php', $icons['user'], 'Mi departamento', 'my_department', $active_page);
          nav_item('employee_profile.php?id=' . my_employee_id(), $icons['user'], 'Mi perfil', 'my_profile', $active_page);
          nav_item('employee-assignments.php?id=' . my_employee_id(), $icons['assignments'], 'Mis contextos', 'my_contexts', $active_page);
          nav_item('job-profile.php', side_icon('file-text', $icons_map, $icons['settings']), 'Perfil de puesto', 'job_profile', $active_page);
      }
      nav_item('mi-nivel.php', side_icon('levels', $icons_map, $icons['settings']), 'Mi Nivel', 'mi_nivel', $active_page);
      nav_item('noticias.php', side_icon('community', $icons_map, $icons['settings']), 'Noticias', 'noticias', $active_page);
      if (!$manageMenu && can('conversaciones.ver')) nav_item('conversations.php', side_icon('message-square', $icons_map, $icons['settings']), 'Conversaciones', 'conversations', $active_page);
      echo '</div></details>' . "\n";

      if ($manageMenu) echo '<details class="sidebar-section" data-sidebar-section="team"' . (in_array($active_page, $teamPages, true) ? ' open' : '') . '><summary class="sidebar-section-label">Gestión del equipo<span class="sidebar-section-chevron" aria-hidden="true"></span></summary><div class="sidebar-section-items">' . "\n";
      if ($manageMenu && can('conversaciones.ver')) {
          nav_item('conversations.php', side_icon('message-square', $icons_map, $icons['settings']), 'Conversaciones', 'conversations', $active_page);
      }
      if ($manageMenu) {
          if (can('empleados.ver') || can('tareas.crear') || can('objetivos.crear')) {
              nav_item('my-department.php', side_icon('users', $icons_map, $icons['settings']), $teamLabel, 'my_department', $active_page);
          }
          if (can('tareas.ver')) {
              nav_item('tasks.php', side_icon('list-checks', $icons_map, $icons['settings']), 'Tareas', 'tasks', $active_page);
          }
          if ((can('tareas.ver') && can('tareas.crear')) || (can('objetivos.ver') && can('objetivos.crear')) || (can('entregables.ver') && (can('entregables.crear') || can('entregables.revisar')))) nav_item('assigned-work.php', side_icon('clipboard-list', $icons_map, $icons['settings']), 'Seguimiento de asignaciones', 'assigned_work', $active_page);
          if ($manageMenu) {
              if (can('objetivos.ver')) {
                  nav_item('performance-plan.php', side_icon('calendar-range', $icons_map, $icons['settings']), 'Plan de desempeño', 'performance_plan', $active_page);
                  nav_item('performance-checkins.php', side_icon('message-square', $icons_map, $icons['settings']), 'Seguimientos', 'performance_checkins', $active_page);
                  nav_item('performance-behaviors.php', side_icon('brain', $icons_map, $icons['settings']), 'Comportamientos', 'performance_behaviors', $active_page);
                  nav_item('objectives.php', side_icon('target', $icons_map, $icons['settings']), 'Objetivos', 'objectives', $active_page);
              }
              if (can('evaluaciones.ver')) {
                  nav_item('evaluations.php', side_icon('bar-chart-3', $icons_map, $icons['settings']), 'Evaluaciones', 'evaluations', $active_page);
                  if (can('evaluaciones.editar')) nav_item('evaluation-contributions.php', $icons['evaluations'], 'Aportar evaluación', 'evaluation_contributions', $active_page);
              }
              if (can('competencias.ver')) {
                  nav_item('competencies.php', side_icon('brain', $icons_map, $icons['settings']), 'Competencias', 'competencies', $active_page);
              }
              if (can('entregables.ver')) {
                  nav_item('deliverables.php', side_icon('package', $icons_map, $icons['settings']), 'Entregables', 'deliverables', $active_page);
              }
              if (can('reportes.ver')) {
                  nav_item('reports.php', side_icon('trending-up', $icons_map, $icons['settings']), 'Reportes', 'reports', $active_page);
              }
          }
      }
      if ($manageMenu) echo '</div></details>' . "\n";

      if ($manageMenu) {
          $showEmpresa = can('organizacion.ver') || can('departamentos.ver') || can('puestos.ver') || can('empleados.ver');
          if ($showEmpresa) {
              echo '<details class="sidebar-section" data-sidebar-section="company"' . (in_array($active_page, $companyPages, true) ? ' open' : '') . '><summary class="sidebar-section-label">Empresa<span class="sidebar-section-chevron" aria-hidden="true"></span></summary><div class="sidebar-section-items">' . "\n";
              if (can('organizacion.ver')) {
                  nav_item('organization.php', side_icon('building-2', $icons_map, $icons['settings']), 'Organización', 'organization', $active_page);
              }
              if (can('departamentos.ver')) {
                  nav_item('departments.php', side_icon('boxes', $icons_map, $icons['settings']), 'Departamentos', 'departments', $active_page);
              }
              if (can('puestos.ver')) {
                  nav_item('positions.php', side_icon('briefcase', $icons_map, $icons['settings']), 'Puestos', 'positions', $active_page);
              }
              if (can('puestos.ver')) {
                  nav_item('job-profiles.php', side_icon('file-text', $icons_map, $icons['settings']), 'Perfiles de puesto', 'job_profiles', $active_page);
              }
              if (can('empleados.ver')) {
                  nav_item('employees.php', side_icon('users', $icons_map, $icons['settings']), 'Empleados', 'employees', $active_page);
              }
              echo '</div></details>' . "\n";
          }
      }

      if ($adminMenu) {
          require_once __DIR__ . '/../includes/company_permissions.php';
          $showCompanyPermissions = can_manage_company_permissions();
          $showAdmin = can('usuarios.ver') || can('roles.gestionar') || can('permisos.gestionar') || can('configuracion.ver') || $showCompanyPermissions;
          if ($showAdmin) {
              echo '<details class="sidebar-section" data-sidebar-section="admin"' . (in_array($active_page, $adminPages, true) ? ' open' : '') . '><summary class="sidebar-section-label">Administración<span class="sidebar-section-chevron" aria-hidden="true"></span></summary><div class="sidebar-section-items">' . "\n";
              if (can('usuarios.ver')) {
                  nav_item('users.php', side_icon('users-cog', $icons_map, $icons['settings']), 'Usuarios', 'users', $active_page);
                  nav_item('access-activity.php', side_icon('bar-chart-3', $icons_map, $icons['settings']), 'Actividad de acceso', 'access_activity', $active_page);
              }
              if (can('roles.gestionar')) {
                  nav_item('roles.php', side_icon('shield', $icons_map, $icons['settings']), 'Roles', 'roles', $active_page);
              }
              if (can('permisos.gestionar')) {
                  nav_item('permissions.php', side_icon('key', $icons_map, $icons['settings']), 'Permisos', 'permissions', $active_page);
              }
              if ($showCompanyPermissions) {
                  nav_item('company-permissions.php', side_icon('key', $icons_map, $icons['settings']), 'Permisos de mi empresa', 'company_permissions', $active_page);
              }
              if (can('equipo.gestionar')) {
                  nav_item('team.php', side_icon('users', $icons_map, $icons['settings']), 'Equipo', 'team', $active_page);
              }
              if (can('configuracion.ver')) {
                  nav_item('settings.php', side_icon('settings', $icons_map, $icons['settings']), 'Configuración', 'settings', $active_page);
              }
              echo '</div></details>' . "\n";
          }
      }

      if ($isSuper) {
          echo '<details class="sidebar-section" data-sidebar-section="provider"' . (in_array($active_page, ['news_admin','saas_admin','company_create','access_activity'], true) ? ' open' : '') . '><summary class="sidebar-section-label">Proveedor<span class="sidebar-section-chevron" aria-hidden="true"></span></summary><div class="sidebar-section-items">' . "\n";
          nav_item('noticias-admin.php', side_icon('news', $icons_map, $icons['settings']), 'Noticias Admin', 'news_admin', $active_page);
          nav_item('saas-admin.php', side_icon('saas_admin', $icons_map, $icons['settings']), 'Proveedor', 'saas_admin', $active_page);
          nav_item('company-create.php', side_icon('company', $icons_map, $icons['settings']), 'Crear empresa', 'company_create', $active_page);
          nav_item('access-activity.php', side_icon('bar-chart-3', $icons_map, $icons['settings']), 'Actividad de acceso', 'access_activity', $active_page);
          echo '</div></details>' . "\n";
      }
      ?>
    </nav>
  </aside>

  <div class="app-main">
    <header class="topbar">
      <button class="sidebar-toggle" id="sidebarToggle">☰</button>
      <a class="topbar-stepup-brand" href="dashboard.php" aria-label="Performance Manager de <?= e($sidebarBrandName) ?>"><img src="<?= e($sidebarBrandLogo) ?>" alt="<?= e($sidebarBrandName) ?>"></a>
      <div class="topbar-search">
        <form method="get" action="search.php" style="display:flex;width:100%;margin:0" onsubmit="const v=this.q.value.trim(); if(!v){event.preventDefault(); return false;}">
          <span class="topbar-icon topbar-search-ic" aria-hidden="true"><?= side_icon('search', $icons_map, $icons['settings']) ?></span>
          <input type="text" name="q" value="<?= e($_GET['q'] ?? '') ?>" placeholder="Buscar empleados, tareas, objetivos...">
        </form>
      </div>
      <div class="topbar-actions">
        <button type="button" class="topbar-icon tour-launch" id="tourLaunch" aria-labelledby="tourLaunchLabel" aria-controls="tourOverlay" aria-haspopup="dialog">
          <img src="assets/img/stepsup-guide.png" width="26" height="26" style="object-fit:contain;flex:none" alt="">
          <span id="tourLaunchLabel" style="white-space:nowrap" data-locale-text-es="Muéstrame cómo" data-locale-text-en="Show me how" data-locale-text-fr="Montrez-moi comment"><?= e(['es'=>'Muéstrame cómo','en'=>'Show me how','fr'=>'Montrez-moi comment'][app_locale()] ?? 'Show me how') ?></span>
        </button>
        <?php $myAssignments = employee_assignments(my_employee_id(), true); if (count($myAssignments) > 1): ?>
        <form method="post" action="<?= e(base_url('actions/switch-assignment.php')) ?>" class="topbar-context-switch">
          <?= csrf_field() ?><span class="topbar-context-icon" aria-hidden="true"><?= side_icon('building-2', $icons_map, $icons['building']) ?></span>
          <span class="topbar-context-field"><label for="active-assignment">Área activa</label><select name="assignment_id" id="active-assignment" aria-label="Cambiar de área de trabajo" onchange="this.form.requestSubmit()">
          <?php foreach (assignment_display_rows(my_employee_id()) as $context): if (!in_array((int)$context['id'],array_map('intval',array_column($myAssignments,'id')),true)) continue; ?>
          <?php $primaryRole = (int)$context['is_primary'] === 1 && ($context['context_role'] ?? '') === 'member' ? (string)Database::value('SELECT name FROM roles WHERE id=? AND is_company=1', [(int)($user['role_id'] ?? 0)]) : ''; $contextLabel = (int)$context['is_primary'] === 1 && account_role_level() >= 4 ? (account_role_level() >= 5 ? 'Dirección ejecutiva' : 'Dirección') : (['department_manager'=>'Responsable','project_leader'=>'Líder de proyecto','manager'=>'Manager'][$primaryRole ?: $context['context_role']] ?? 'Miembro'); ?>
          <option<?= pm_department_attrs($context['department_name'] ?? null) ?> value="<?= (int)$context['id'] ?>" <?= (int)($activeAssignment['id'] ?? 0)===(int)$context['id']?'selected':'' ?>><?= e(($context['department_name'] ?: 'Sin departamento').' · '.$contextLabel) ?></option>
          <?php endforeach; ?></select></span>
        </form><?php endif; ?>
        <?php
          $bellUserId = (int)($user['id'] ?? 0);
          $bellUnread = $bellUserId ? (int)Database::value('SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0', [$bellUserId]) : 0;
          $bellRecent = $bellUserId ? Database::query('SELECT id,title,body,icon,is_read,created_at FROM notifications WHERE user_id=? ORDER BY created_at DESC,id DESC LIMIT 5', [$bellUserId]) : [];
        ?>
        <details class="topbar-notifications" id="topbarNotifications">
          <summary class="topbar-icon" aria-label="Notificaciones" title="Notificaciones"><?= side_icon('bell', $icons_map, $icons['settings']) ?><?php if ($bellUnread): ?><span class="topbar-notification-count"><?= $bellUnread > 99 ? '99+' : $bellUnread ?></span><?php endif; ?></summary>
          <div class="topbar-notification-panel">
            <div class="topbar-notification-heading"><strong>Notificaciones</strong><span><?= $bellUnread ?> sin leer</span></div>
            <?php if (!$bellRecent): ?><p class="topbar-notification-empty">No tienes notificaciones nuevas.</p><?php endif; ?>
            <?php foreach ($bellRecent as $bellNotice): ?>
              <form method="post" action="<?= e(base_url('actions/open-notification.php')) ?>" class="topbar-notification-item<?= (int)$bellNotice['is_read'] ? '' : ' is-unread' ?>">
                <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$bellNotice['id'] ?>">
                <button type="submit"><strong data-locale-text-en="<?= e(notification_readable_text((string)$bellNotice['title'], 'en')) ?>" data-locale-text-es="<?= e(notification_readable_text((string)$bellNotice['title'], 'es')) ?>" data-locale-text-fr="<?= e(notification_readable_text((string)$bellNotice['title'], 'fr')) ?>"><?= e(notification_readable_text((string)$bellNotice['title'])) ?></strong><span data-locale-text-en="<?= e(notification_readable_text((string)$bellNotice['body'], 'en')) ?>" data-locale-text-es="<?= e(notification_readable_text((string)$bellNotice['body'], 'es')) ?>" data-locale-text-fr="<?= e(notification_readable_text((string)$bellNotice['body'], 'fr')) ?>"><?= e(notification_readable_text((string)$bellNotice['body'])) ?></span><small><?= e(localized_short_date($bellNotice['created_at'], true)) ?></small></button>
              </form>
            <?php endforeach; ?>
            <a class="topbar-notification-all" href="notifications.php">Ver todas las notificaciones <span aria-hidden="true">→</span></a>
          </div>
        </details>
        <details class="quick-settings quick-language" id="quickLanguage">
          <summary title="Idioma" aria-label="Elegir idioma"><span data-current-language><?= e(strtoupper(app_locale())) ?></span></summary>
          <div class="quick-settings-panel quick-language-panel" role="group" aria-label="Idioma de la interfaz">
            <strong>Idioma</strong>
            <button type="button" data-language-choice="es" aria-pressed="<?= app_locale() === 'es' ? 'true' : 'false' ?>" translate="no">ES · Español</button>
            <button type="button" data-language-choice="en" aria-pressed="<?= app_locale() === 'en' ? 'true' : 'false' ?>" translate="no">EN · English</button>
            <button type="button" data-language-choice="fr" aria-pressed="<?= app_locale() === 'fr' ? 'true' : 'false' ?>" translate="no">FR · Français</button>
          </div>
        </details>
        <details class="quick-settings" id="quickSettings">
          <summary title="Ajustes de visualización" aria-label="Ajustes de visualización"><?= side_icon('settings', $icons_map, $icons['settings']) ?></summary>
          <div class="quick-settings-panel">
            <strong>Ajustes de visualización</strong>
            <span class="quick-settings-label">Apariencia</span>
            <div class="quick-theme-options" role="group" aria-label="Apariencia del panel">
              <button type="button" data-theme-choice="light" aria-pressed="true">☀ Claro</button>
              <button type="button" data-theme-choice="dark" aria-pressed="false">☾ Oscuro</button>
            </div>
          </div>
        </details>
        <div class="user-menu" id="userMenu">
          <button type="button" class="user-menu-btn" id="userMenuBtn" aria-haspopup="true" aria-expanded="false">
            <?= person_avatar_html($user['name'] ?? 'AD', $user['avatar'] ?? '') ?>
            <span style="text-align:left">
              <span class="user-name"><?= $user ? e(explode(' ', $user['name'])[0]) : 'Invitado' ?></span>
              <?php if ($user && (int)$user['is_super_admin'] === 1): ?>
                <span class="user-role">Super Admin</span>
              <?php elseif ($user): ?>
                <span class="user-role"><?= pm_role_caption($user_role) ?></span>
              <?php endif; ?>
            </span>
            <span class="user-caret"><?= side_icon('chevron-down', $icons_map, $icons['settings']) ?></span>
          </button>

          <div class="user-dropdown" id="userDropdown">
            <div class="user-dd-head">
              <?= person_avatar_html($user['name'] ?? 'AD', $user['avatar'] ?? '') ?>
              <div>
                <strong><?= $user ? e($user['name']) : 'Invitado' ?></strong>
                <span><?= $user ? e($user['email']) : '' ?></span>
              </div>
            </div>
            <div class="user-dd-links">
              <a href="settings.php"><span class="user-dd-ic" aria-hidden="true"><?= side_icon('user', $icons_map, $icons['settings']) ?></span> Mi cuenta / Configuración</a>
              <?php if ($user && (int)$user['is_super_admin'] === 1): ?>
                <a href="saas-admin.php"><span class="user-dd-ic" aria-hidden="true"><?= side_icon('globe', $icons_map, $icons['settings']) ?></span> Panel del proveedor</a>
                <a href="dashboard.php"><span class="user-dd-ic" aria-hidden="true"><?= side_icon('building-2', $icons_map, $icons['settings']) ?></span> Mi empresa</a>
              <?php endif; ?>
              <a href="#" data-post-action="actions/switch-account.php" data-post-dest="login.php" class="user-dd-exit"><span class="user-dd-ic" aria-hidden="true"><?= side_icon('repeat', $icons_map, $icons['settings']) ?></span> Cambiar de cuenta</a>
              <div class="user-dd-sep"></div>
              <a href="#" data-post-action="actions/logout.php" data-post-dest="index.php" class="user-dd-danger"><span class="user-dd-ic" aria-hidden="true"><?= side_icon('log-out', $icons_map, $icons['settings']) ?></span> Cerrar sesión</a>
            </div>
          </div>
        </div>
      </div>
    </header>
    <main class="app-content">
