<?php
/**
 * Mi Nivel - Guía del esquema de acceso según el rol.
 * Muestra el esquema del usuario, sus capacidades y cómo crece a los siguientes niveles.
 */
require_once __DIR__ . '/includes/boot.php';
require_login();
require_permission('dashboard.ver', 'dashboard.php');

$user = $GLOBALS['current_user'];
$isSuper = (int)$user['is_super_admin'] === 1;

$level = user_role_level();
$tier = level_tier($level);
$scheme = tier_scheme();
$current = $scheme[$tier];

// ---- Rol actual ----
$roleName = 'Miembro';
$roleRango = $current['rango'];
if ($isSuper) {
    $roleName = 'Super Admin';
    $roleRango = 'Plataforma';
} else {
    $contextRole = contextual_role_name($user);
    $roleId = $contextRole !== null
        ? (int)Database::value('SELECT id FROM roles WHERE name = ? AND is_company = 1', [$contextRole])
        : (int)($user['role_id'] ?? 0);
    if ($roleId > 0) {
        $role = Database::row('SELECT name, label, level FROM roles WHERE id = ?', [$roleId]);
        if ($role) {
            $roleName = $role['label'] ?: ($role['name'] ?: 'Rol');
        }
    }
}

// ---- Capacidades del rol (permisos agrupados por módulo) ----
$capGroups = [];
if ($isSuper) {
    $capGroups[] = ['module' => 'Plataforma', 'label' => 'Plataforma completa', 'verbs' => ['ver', 'gestionar']];
    $capGroups[] = ['module' => 'SaaS Admin', 'label' => 'SaaS Admin', 'verbs' => ['ver', 'gestionar']];
} else {
    $perms = current_permissions();
    if ($perms) {
        $rows = array_map(function ($key) {
            [$module, $name] = explode('.', $key, 2);
            return ['module' => $module, 'name' => $name];
        }, $perms);
        $grouped = [];
        foreach ($rows as $r) {
            $grouped[$r['module']][] = $r['name'];
        }
        foreach ($grouped as $mod => $verbs) {
            $capGroups[] = ['module' => $mod, 'label' => $mod, 'verbs' => $verbs];
        }
    }
}

$moduleLabels = [
    'dashboard' => ['Dashboard', 'bar-chart-3'], 'conversaciones' => ['Conversaciones', 'message-square'],
    'entregables' => ['Entregables', 'package'], 'tareas' => ['Tareas', 'list-checks'],
    'objetivos' => ['Objetivos', 'target'], 'evaluaciones' => ['Evaluaciones', 'bar-chart-3'],
    'competencias' => ['Competencias', 'brain'], 'empleados' => ['Empleados', 'users'],
    'departamentos' => ['Departamentos', 'boxes'], 'puestos' => ['Puestos', 'briefcase'],
    'organizacion' => ['Organización', 'building-2'], 'equipo' => ['Equipo', 'users'],
    'reportes' => ['Reportes', 'trending-up'], 'usuarios' => ['Usuarios', 'users-cog'],
    'roles' => ['Roles', 'shield'], 'permisos' => ['Permisos', 'key'],
    'suscripcion' => ['Suscripción', 'credit-card'], 'configuracion' => ['Configuración', 'settings'],
];
$verbLabels = [
    'ver' => 'Ver', 'crear' => 'Crear', 'editar' => 'Editar', 'eliminar' => 'Eliminar',
    'gestionar' => 'Gestionar', 'asignar' => 'Asignar', 'revisar' => 'Revisar',
    'descargar' => 'Descargar', 'calificar' => 'Calificar', 'exportar' => 'Exportar',
    'enviar' => 'Enviar', 'generar' => 'Generar', 'imprimir' => 'Imprimir',
];

$tierOrder = ['colaborador', 'lider', 'gestor', 'ejecutivo', 'super'];
$nextTier = $current['siguiente'];

$active_page = 'mi_nivel';
$page_title = 'Mi Nivel';
require_once __DIR__ . '/partials/head.php';
require_once __DIR__ . '/partials/sidebar.php';
?>
      <div class="page-header">
        <div>
          <h1>Mi Nivel</h1>
          <p class="page-subtitle">Tu esquema de acceso según tu rol en la empresa</p>
        </div>
      </div>

      <?php if ($f = flash('success')): ?>
        <div class="modal-overlay" style="position:static;margin-bottom:16px;background:#dcfce7;color:#16a34a;border-radius:10px;padding:12px;display:block"><?= e($f) ?></div>
      <?php endif; ?>

      <section class="level-hero">
        <div class="level-hero-main">
          <span class="level-eyebrow">TU ACCESO ACTUAL</span>
          <div class="level-hero-title"><h2><?= e($current['label']) ?></h2><span><?= e($current['rango']) ?></span></div>
          <p><?= e($current['desc']) ?></p>
          <div class="level-hero-facts"><span><i data-lucide="user-round"></i> <?= pm_role_caption((string)$roleName) ?></span><span><i data-lucide="shield-check"></i> <?= $isSuper ? 'Acceso a la plataforma' : 'Permisos de tu contexto activo' ?></span></div>
        </div>
        <div class="level-hero-mark"><i data-lucide="layers-3"></i><span>Tu esquema</span><strong><?= e($current['rango']) ?></strong></div>
      </section>

      <div class="level-details-grid">
        <section class="card level-capabilities">
          <div class="level-section-heading"><div><span class="level-eyebrow">PERMISOS ACTUALES</span><h2>Qué puedes hacer</h2><p>Acciones disponibles con tu rol y contexto de trabajo.</p></div><span class="level-count"><?= count($capGroups) ?> áreas</span></div>
          <?php if (!$capGroups): ?>
            <p class="level-empty">No hay permisos específicos asignados a este contexto.</p>
          <?php else: ?>
            <div class="level-permission-grid">
              <?php foreach ($capGroups as $cap): ?>
                <?php $mi = $moduleLabels[$cap['module']] ?? [$cap['label'], 'circle']; $verbs = array_filter(array_map(fn($v) => $verbLabels[$v] ?? ucfirst($v), $cap['verbs'])); ?>
                <div class="level-permission"><span class="level-permission-icon"><i data-lucide="<?= e($mi[1]) ?>"></i></span><div><strong><?= e($mi[0]) ?></strong><small><?= implode(' · ', array_map(static fn($v)=>pm_permission_label('', $v), $cap['verbs'])) ?></small></div></div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </section>
        <aside class="card level-next">
          <span class="level-eyebrow">PROGRESIÓN</span><h2><?= $nextTier ? 'El siguiente esquema' : 'Nivel máximo' ?></h2>
          <?php if ($nextTier): $nxt = $scheme[$nextTier]; ?>
            <div class="level-next-name"><i data-lucide="arrow-up-right"></i><strong><?= e($nxt['label']) ?></strong><span><?= e($nxt['rango']) ?></span></div>
            <p><?= e($current['avance']) ?></p>
          <?php else: ?>
            <div class="level-next-name"><i data-lucide="badge-check"></i><strong><?= e($current['label']) ?></strong></div>
            <p><?= e($current['avance']) ?></p>
          <?php endif; ?>
          <small>Los permisos reales dependen del rol y del departamento activo.</small>
        </aside>
      </div>

      <section class="card level-schemes">
        <div class="level-section-heading"><div><span class="level-eyebrow">GUÍA DE ACCESO</span><h2>Esquemas de la plataforma</h2><p>Resumen orientativo de cómo crece el acceso.</p></div></div>
        <div class="level-scheme-grid">
          <?php foreach ($tierOrder as $index => $tk): $ts = $scheme[$tk]; $isCur = $tk === $tier; ?>
            <article class="level-scheme<?= $isCur ? ' is-current' : '' ?>">
              <div class="level-scheme-top"><span class="level-scheme-number"><?= str_pad((string)($index + 1), 2, '0', STR_PAD_LEFT) ?></span><?php if ($isCur): ?><span class="level-current-tag">Tu nivel</span><?php endif; ?></div>
              <span class="level-scheme-range"><?= e($ts['rango']) ?></span>
              <h3><?= e($ts['label']) ?></h3>
              <p><?= e($ts['titulo']) ?></p>
              <ul><?php foreach ($ts['modulos'] as $module): ?><li><?= e($module) ?></li><?php endforeach; ?></ul>
            </article>
          <?php endforeach; ?>
        </div>
      </section>
<?php require_once __DIR__ . '/partials/footer.php'; ?>
