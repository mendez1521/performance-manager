<?php
/**
 * Búsqueda global: empleados, tareas, objetivos y departamentos de la empresa.
 */
require_once __DIR__ . '/includes/boot.php';
require_login();

$user = $GLOBALS['current_user'];
$companyId = current_company_id();

$q = trim($_GET['q'] ?? '');
$results = ['employees' => [], 'tasks' => [], 'objectives' => [], 'departments' => [], 'positions' => []];

if ($q !== '') {
    $like = '%' . $q . '%';
    $personal = personal_scope();
    $myEmp = my_employee_id();

    $results['employees'] = [];
    if (!$personal) {
        $results['employees'] = Database::query(
            "SELECT e.id, u.name, u.email, u.avatar, d.name AS department_name
             FROM employees e
             JOIN users u ON u.id = e.user_id
             LEFT JOIN departments d ON d.id = e.department_id
             WHERE e.company_id = ? AND (u.name LIKE ? OR u.email LIKE ?)
             ORDER BY u.name LIMIT 10",
            [$companyId, $like, $like]
        );
    }

    $results['tasks'] = Database::query(
        "SELECT id, title, status, due_date FROM tasks
         WHERE company_id = ? AND (title LIKE ? OR description LIKE ?)" . ($personal ? ' AND assignee_id = ?' : '') . "
         ORDER BY id DESC LIMIT 10",
        $personal ? [$companyId, $like, $like, $myEmp] : [$companyId, $like, $like]
    );

    $results['objectives'] = Database::query(
        "SELECT id, title, status, progress FROM objectives
         WHERE company_id = ? AND title LIKE ?" . ($personal ? ' AND responsible_id = ?' : '') . "
         ORDER BY id DESC LIMIT 10",
        $personal ? [$companyId, $like, $myEmp] : [$companyId, $like]
    );

    $results['departments'] = $personal ? [] : Database::query(
        "SELECT id, name FROM departments WHERE company_id = ? AND name LIKE ? LIMIT 10",
        [$companyId, $like]
    );

    $results['positions'] = $personal ? [] : Database::query(
        "SELECT id, name FROM positions WHERE company_id = ? AND name LIKE ? LIMIT 10",
        [$companyId, $like]
    );
}

$total = count($results['employees']) + count($results['tasks']) + count($results['objectives'])
       + count($results['departments']) + count($results['positions']);

$active_page = '';
$page_title = 'Buscar: ' . ($q !== '' ? $q : '');
require_once __DIR__ . '/partials/head.php';
require_once __DIR__ . '/partials/sidebar.php';
?>
      <div class="page-header">
        <div>
          <h1>Búsqueda</h1>
          <p class="page-subtitle"><?= $q === '' ? 'Escribe para buscar en tu empresa' : ($total . ' resultado(s) para "' . e($q) . '"') ?></p>
        </div>
      </div>

      <?php if ($q === ''): ?>
        <div class="card" style="padding:24px;text-align:center;color:#64748b">
          Usa la barra de búsqueda en la parte superior para encontrar empleados, tareas, objetivos, departamentos o puestos.
        </div>
      <?php else: ?>

      <div style="display:grid;grid-template-columns:1fr;gap:20px">
        <div class="card">
          <div class="card-header"><h3>Empleados</h3><span class="text-muted"><?= count($results['employees']) ?></span></div>
          <table class="data-table">
            <thead><tr><th>Nombre</th><th>Correo</th><th>Departamento</th><th></th></tr></thead>
            <tbody>
              <?php if (!$results['employees']): ?><tr><td colspan="4" class="text-muted">Sin coincidencias.</td></tr><?php endif; ?>
              <?php foreach ($results['employees'] as $r): ?>
                <tr>
                  <td><div class="cell-user"><?= person_avatar_html($r['name'], $r['avatar'] ?? '', 'avatar avatar-sm') ?><?= e($r['name']) ?></div></td>
                  <td><?= e($r['email']) ?></td>
                  <td<?= pm_department_attrs($r['department_name'] ?? null) ?>><?= e($r['department_name'] ?: '—') ?></td>
                  <td><a href="employees.php" class="link-sm">Ver</a></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>

        <div class="card">
          <div class="card-header"><h3>Tareas</h3><span class="text-muted"><?= count($results['tasks']) ?></span></div>
          <table class="data-table">
            <thead><tr><th>Título</th><th>Estado</th><th>Vence</th><th></th></tr></thead>
            <tbody>
              <?php if (!$results['tasks']): ?><tr><td colspan="4" class="text-muted">Sin coincidencias.</td></tr><?php endif; ?>
              <?php foreach ($results['tasks'] as $r): ?>
                <tr>
                  <td data-work-text><?= e($r['title']) ?></td>
                  <td><?= badge($r['status']) ?></td>
                  <td><?= e(fecha($r['due_date'])) ?></td>
                  <td><a href="tasks.php" class="link-sm">Ver</a></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>

        <div class="card">
          <div class="card-header"><h3>Objetivos</h3><span class="text-muted"><?= count($results['objectives']) ?></span></div>
          <table class="data-table">
            <thead><tr><th>Título</th><th>Estado</th><th>Progreso</th><th></th></tr></thead>
            <tbody>
              <?php if (!$results['objectives']): ?><tr><td colspan="4" class="text-muted">Sin coincidencias.</td></tr><?php endif; ?>
              <?php foreach ($results['objectives'] as $r): ?>
                <tr>
                  <td data-work-text><?= e($r['title']) ?></td>
                  <td><?= badge($r['status']) ?></td>
                  <td><?= (int)$r['progress'] ?>%</td>
                  <td><a href="objectives.php" class="link-sm">Ver</a></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px">
          <div class="card">
            <div class="card-header"><h3>Departamentos</h3><span class="text-muted"><?= count($results['departments']) ?></span></div>
            <table class="data-table">
              <tbody>
                <?php if (!$results['departments']): ?><tr><td class="text-muted">Sin coincidencias.</td></tr><?php endif; ?>
                <?php foreach ($results['departments'] as $r): ?>
                  <tr><td><a href="departments.php" class="link-sm"><?= e($r['name']) ?></a></td></tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <div class="card">
            <div class="card-header"><h3>Puestos</h3><span class="text-muted"><?= count($results['positions']) ?></span></div>
            <table class="data-table">
              <tbody>
                <?php if (!$results['positions']): ?><tr><td class="text-muted">Sin coincidencias.</td></tr><?php endif; ?>
                <?php foreach ($results['positions'] as $r): ?>
                  <tr><td><a href="positions.php" class="link-sm"><?= e($r['name']) ?></a></td></tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        </div>
      </div>
      <?php endif; ?>
<?php require_once __DIR__ . '/partials/footer.php'; ?>

