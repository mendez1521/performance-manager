<?php
/** A company director keeps company scope in the primary context only.
 * Secondary assignments use their own role; the login identity stays the same.
 */
function account_scope_active() {
    $u = current_user();
    if (!$u) return false;
    if (!empty($u['is_super_admin'])) return true;
    if (account_role_level() < 4) return false;
    if (!my_employee_id()) return true;
    $assignment = active_employee_assignment();
    return !$assignment || (int)$assignment['is_primary'] === 1;
}

/** Organizational scope is additional to can()/require_permission(), never a replacement. */
function company_wide_scope() {
    return account_scope_active();
}

function active_employee_assignment() {
    $rows = employee_assignments(my_employee_id(), true);
    $selected = (int)($_SESSION['active_assignment_id'] ?? 0);
    foreach ($rows as $a) if ((int)$a['id'] === $selected) return $a;
    unset($_SESSION['active_assignment_id']);
    foreach ($rows as $a) if ((int)$a['is_primary'] === 1) return $a;
    return $rows[0] ?? null;
}

function managed_department_id() {
    $a = active_employee_assignment();
    if (!$a || empty($a['department_id'])) return 0;
    return in_array(contextual_role_name(), ['department_manager', 'project_leader'], true)
        ? (int)$a['department_id'] : 0;
}

function scope_denied() {
    http_response_code(403);
    exit(pm_system_label('Acceso denegado: el recurso no pertenece a tu alcance organizacional.'));
}

function require_scope($allowed) { if (!$allowed) scope_denied(); }

function can_manage_department($departmentId) {
    $id = (int)$departmentId;
    return $id > 0 && Database::value('SELECT id FROM departments WHERE id = ? AND company_id = ?', [$id, current_company_id()])
        && (company_wide_scope() || managed_department_id() === $id);
}

function can_manage_employee($employeeId) {
    $id = (int)$employeeId;
    if (!Database::value('SELECT id FROM employees WHERE id = ? AND company_id = ?', [$id,current_company_id()])) return false;
    if (company_wide_scope()) return true;
    $dept = managed_department_id();
    if (!$dept) return false;
    foreach (employee_assignments($id, true) as $a) if ((int)$a['department_id'] === $dept) return true;
    return false;
}

/** Password recovery by a higher-level supervisor in the active team only. */
function can_reset_employee_password($employeeId) {
    $id = (int)$employeeId;
    if ($id <= 0 || $id === my_employee_id()) return false;
    $target = Database::row('SELECT e.id,e.supervisor_id,e.user_id,u.is_super_admin,COALESCE(r.level,0) AS role_level FROM employees e JOIN users u ON u.id=e.user_id AND u.company_id=e.company_id LEFT JOIN roles r ON r.id=u.role_id AND r.is_company=1 WHERE e.id=? AND e.company_id=?', [$id,current_company_id()]);
    if (!$target || (int)$target['is_super_admin'] === 1 || (int)$target['user_id'] === (int)(current_user()['id'] ?? 0)) return false;
    if (company_wide_scope()) return can('usuarios.gestionar') || (can('empleados.editar') && user_role_level() > (int)$target['role_level']);
    if (!can('tareas.asignar')) return false;
    $me = my_employee_id();
    if ($me <= 0) return false;
    $department = managed_department_id();
    foreach (employee_assignments($id, true) as $assignment) {
        $contextLevel = match ((string)($assignment['context_role'] ?? 'member')) { 'department_manager' => 3, 'project_leader' => 2, 'manager' => 1, default => 0 };
        if (user_role_level() <= max((int)$target['role_level'], $contextLevel)) continue;
        if ($department > 0 && (int)$assignment['department_id'] === $department) return true;
        if ((int)($assignment['supervisor_id'] ?? 0) === $me) return true;
    }
    return (int)$target['supervisor_id'] === $me && user_role_level() > (int)$target['role_level'];
}

/** One employee can have a different real job profile in each active context. */
// Choose one profile per employee before applying the viewer's scope.
// The outer query uses employee_assignments a.
function first_profile_assignment_sql() {
    return "a.id = (SELECT x.id FROM employee_assignments x
        LEFT JOIN employee_job_profiles xp ON xp.company_id=x.company_id AND xp.employee_id=x.employee_id AND xp.assignment_id=x.id
        WHERE x.company_id=a.company_id AND x.employee_id=a.employee_id
          AND x.status='active' AND (x.start_date IS NULL OR x.start_date<=CURDATE())
          AND (x.end_date IS NULL OR x.end_date>=CURDATE())
        ORDER BY (xp.id IS NULL), xp.id, x.id LIMIT 1)";
}

function job_profile_assignment_for($employeeId, $requestedAssignmentId = 0) {
    $employeeId = (int)$employeeId;
    $rows = employee_assignments($employeeId, true);
    if (!$rows) return null;
    $first = count($rows) > 1 && Database::tableExists('employee_job_profiles')
        ? (int)Database::value('SELECT a.id FROM employee_assignments a WHERE a.company_id=? AND a.employee_id=? AND '.first_profile_assignment_sql(), [current_company_id(), $employeeId])
        : min(array_column($rows, 'id'));
    if ($requestedAssignmentId && (int)$requestedAssignmentId !== (int)$first) return null;
    foreach ($rows as $assignment) {
        if ((int)$assignment['id'] !== (int)$first) continue;
        if ($employeeId === my_employee_id()) return $assignment;
        if (!company_wide_scope() && (int)$assignment['department_id'] !== managed_department_id()
            && !((int)($assignment['supervisor_id'] ?? 0) === my_employee_id() && can('tareas.asignar'))
            && !job_profile_can_decide($assignment,job_profile_reviewer($assignment))) continue;
        return $assignment;
    }
    return null;
}

function can_edit_employee_job_profile($assignment) {
    if (!$assignment || (int)($assignment['id'] ?? 0) <= 0 || (int)($assignment['company_id'] ?? 0) !== (int)current_company_id()) return false;
    return my_employee_id() > 0 && (int)$assignment['employee_id'] === my_employee_id()
        && (int)$assignment['company_id'] === (int)current_company_id()
        && job_profile_assignment_for(my_employee_id(), (int)$assignment['id']) !== null;
}

function job_profile_reviewer($a) {
    if (!$a || (int)$a['company_id'] !== (int)current_company_id()) return null;
    $department=(int)$a['department_id'];
    $supervisor=(int)($a['supervisor_id']??0);
    $sql="SELECT e.id,e.user_id,u.name,subject.user_id AS subject_user_id FROM employees e
          JOIN users u ON u.id=e.user_id AND u.company_id=e.company_id
          JOIN employees subject ON subject.company_id=e.company_id AND subject.id=? AND subject.user_id<>e.user_id
          WHERE e.company_id=? AND e.status='active' AND u.is_active=1";
    $params=[$a['employee_id'],current_company_id()];
    if ($supervisor) {
        $direct=Database::row($sql.' AND e.id=?',array_merge($params,[$supervisor]));
        if ($direct) return $direct+['direct'=>true];
    }
    if (!$department) return null;
    $heads=Database::query($sql." AND EXISTS (
        SELECT 1 FROM departments d WHERE d.company_id=e.company_id AND d.id=? AND d.is_active=1
        AND (d.manager_id=e.id OR (d.manager_id IS NULL AND EXISTS (
          SELECT 1 FROM employee_assignments x WHERE x.company_id=e.company_id AND x.employee_id=e.id
          AND x.department_id=d.id AND x.context_role='department_manager' AND x.status='active'
          AND (x.start_date IS NULL OR x.start_date<=CURDATE()) AND (x.end_date IS NULL OR x.end_date>=CURDATE())
        )))) LIMIT 2",array_merge($params,[$department]));
    return count($heads)===1 ? $heads[0]+['direct'=>false] : null;
}

function job_profile_can_decide($assignment,$reviewer) {
    // The same login may have several employee records in one company.
    $account = current_user();
    return $assignment && $reviewer && $account && !empty($reviewer['subject_user_id'])
        && (int)$reviewer['user_id'] === (int)$account['id']
        && (int)$reviewer['subject_user_id'] !== (int)$account['id']
        && (int)$assignment['company_id'] === (int)current_company_id()
        && (int)$account['company_id'] === (int)current_company_id()
        && (can('empleados.ver') || can('puestos.gestionar') || can('tareas.asignar'));
}

function can_review_employee_job_profile($assignment) {
    if (!$assignment || (int)($assignment['company_id'] ?? 0) !== (int)current_company_id()
        || (int)$assignment['employee_id'] === my_employee_id()) return false;
    if (company_wide_scope()) return can('puestos.gestionar') || can('empleados.ver');
    if (!empty($assignment['department_id']) && managed_department_id() === (int)$assignment['department_id']
        && (can('empleados.ver') || can('puestos.gestionar'))) return true;
    return my_employee_id() > 0 && (int)($assignment['supervisor_id'] ?? 0) === my_employee_id()
        && can('tareas.asignar');
}

/** Supervisors may correct or remove an existing employee-authored profile. */
function can_supervise_employee_job_profile($assignment) {
    return can_review_employee_job_profile($assignment);
}

function can_access_assignment($assignmentId) {
    $a = employee_assignment($assignmentId);
    return $a && (user_has_assignment($assignmentId) || company_wide_scope() || can_manage_department($a['department_id']));
}

function can_evaluate_assignment($assignmentId) {
    $a = employee_assignment($assignmentId);
    if (!$a || (int)$a['employee_id'] === my_employee_id()) return false;
    $active = Database::value("SELECT id FROM employee_assignments WHERE id = ? AND company_id = ? AND status = 'active' AND (start_date IS NULL OR start_date <= CURDATE()) AND (end_date IS NULL OR end_date >= CURDATE())", [$assignmentId,current_company_id()]);
    return $active && (company_wide_scope() || can_manage_department($a['department_id']));
}

/** SQL fragments contain only fixed identifiers and integer IDs resolved by the server. */
function employee_scope_sql($column, $includeSelf = true) {
    if (!preg_match('/^[a-z_]+(?:\.[a-z_]+)?$/i', $column)) throw new InvalidArgumentException('Invalid identifier');
    $c = (int)current_company_id(); $me = my_employee_id(); $dept = managed_department_id();
    $condition = company_wide_scope() ? '1=1' : ($dept ? "EXISTS (SELECT 1 FROM employee_assignments sx WHERE sx.employee_id = se.id AND sx.company_id = $c AND sx.department_id = $dept AND sx.status = 'active' AND (sx.start_date IS NULL OR sx.start_date <= CURDATE()) AND (sx.end_date IS NULL OR sx.end_date >= CURDATE()))" : '0=1');
    if ($includeSelf && $me) $condition = "(se.id = $me OR $condition)";
    return "EXISTS (SELECT 1 FROM employees se WHERE se.id = $column AND se.company_id = $c AND ($condition))";
}

function resource_scope_sql($table, $alias, $includeSelf = true) {
    $fields = ['tasks'=>'assignee_id','objectives'=>'responsible_id','deliverables'=>'employee_id','evaluations'=>'employee_id'];
    if (!isset($fields[$table]) || !preg_match('/^[a-z_]+$/i', $alias)) throw new InvalidArgumentException('Invalid resource');
    $c = (int)current_company_id();
    if (company_wide_scope()) return "$alias.company_id = $c";
    $me = my_employee_id(); $dept = managed_department_id(); $owner = $fields[$table];
    $aid = $table === 'evaluations' ? 'primary_assignment_id' : 'assignment_id';
    $own = $includeSelf && $me ? "$alias.$owner = $me" : '0=1';
    if ($table === 'tasks' && $includeSelf && $me && can('tareas.crear')) {
        $own = "($own OR $alias.created_by = $me)";
    }
    $management = '0=1';
    if ($dept) {
        $fallback = $table === 'objectives' ? "$alias.department_id = $dept" : "EXISTS (SELECT 1 FROM employees ep WHERE ep.id = $alias.$owner AND ep.company_id = $c AND ep.department_id = $dept)";
        $management = "(EXISTS (SELECT 1 FROM employee_assignments ax WHERE ax.id = $alias.$aid AND ax.company_id = $c AND ax.department_id = $dept) OR ($alias.$aid IS NULL AND $fallback))";
        if ($table === 'evaluations') $management = "($management AND $alias.employee_id <> $me)";
    }
    return "($alias.company_id = $c AND ($own OR $management))";
}

function scoped_resource($table, $id, $manage = false) {
    $scope = resource_scope_sql($table, 'sr', !$manage);
    return Database::row("SELECT sr.* FROM $table sr WHERE sr.id = ? AND $scope", [(int)$id]);
}

function assignment_for_work($employeeId, $requestedId = 0, $departmentId = 0) {
    $employeeId = (int)$employeeId;
    if (!$employeeId) { require_scope(!$requestedId && (company_wide_scope() || can_manage_department($departmentId))); return null; }
    $rows = employee_assignments($employeeId, true);
    foreach ($rows as $a) {
        if ($requestedId && (int)$a['id'] !== (int)$requestedId) continue;
        if ($departmentId && (int)$a['department_id'] !== (int)$departmentId) continue;
        if (!company_wide_scope() && !can_manage_department($a['department_id'])) continue;
        return $a;
    }
    scope_denied();
}

/** Validate every submitted relation before existing handlers perform writes. */
function assignment_action_guard($resource) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit; }
    if (!csrf_verify()) scope_denied();
    $action = $_POST['action'] ?? 'create';
    $map = ['objectives'=>['objective_id','responsible_id'], 'tasks'=>['task_id','assignee_id'], 'evaluations'=>['evaluation_id','employee_id'], 'deliverables'=>['id','employee_id']];
    [$idKey,$ownerKey] = $map[$resource];
    $personalActions = ['set_progress','submit','submit_task','submit_objective'];
    if ($resource === 'tasks') $personalActions[] = 'set_status';
    if ($action !== 'create') {
        $table = $action === 'submit_task' ? 'tasks' : ($action === 'submit_objective' ? 'objectives' : $resource);
        $key = $action === 'submit_task' ? 'task_id' : ($action === 'submit_objective' ? 'objective_id' : $idKey);
        $row = scoped_resource($table, (int)($_POST[$key] ?? $_POST['id'] ?? 0), !in_array($action,$personalActions,true));
        require_scope((bool)$row);
        if ($resource === 'evaluations') require_scope((int)$row['employee_id'] !== my_employee_id());
        if ($action === 'review') require_scope((int)$row['employee_id'] !== my_employee_id());
    }
    if (!in_array($action,['create','update'],true)) return;
    foreach (['department_id'=>'departments','employee_id'=>'employees','assignee_id'=>'employees','responsible_id'=>'employees','evaluator_id'=>'employees','objective_id'=>'objectives','task_id'=>'tasks'] as $key=>$table) {
        $id = (int)($_POST[$key] ?? 0);
        if (!$id || $key === $idKey) continue;
        $activeClause = $table === 'departments' ? ' AND is_active = 1' : '';
        require_scope((bool)Database::value("SELECT id FROM $table WHERE id = ? AND company_id = ?$activeClause", [$id,current_company_id()]));
    }
    // Edit forms may leave the responsible person unchanged and omit that field.
    // Preserve the existing owner instead of resolving assignment for employee 0.
    if ($action === 'update' && empty($_POST[$ownerKey]) && !empty($row[$ownerKey])) {
        $_POST[$ownerKey] = (int)$row[$ownerKey];
    }
    $owner = (int)($_POST[$ownerKey] ?? 0);
    $requested = (int)($_POST['assignment_id'] ?? 0);
    $dept = (int)($_POST['department_id'] ?? 0);
    if ($action === 'update' && !$requested && !empty($row['assignment_id']) && (int)$row[$ownerKey] === $owner && (!$dept || empty($row['department_id']) || (int)$row['department_id'] === $dept)) {
        $prior = employee_assignment($row['assignment_id']);
        if ($prior && (int)$prior['employee_id'] === $owner) $requested = (int)$prior['id'];
    }
    $inherited = null;
    if ($resource === 'tasks' || $resource === 'deliverables') {
        foreach (['objective_id'=>'objectives','task_id'=>'tasks'] as $key=>$table) {
            $id = (int)($_POST[$key] ?? 0);
            if (!$id) continue;
            $parent = scoped_resource($table,$id,true);
            require_scope((bool)$parent);
            if (!empty($parent['assignment_id'])) {
                if ($inherited) require_scope($inherited === (int)$parent['assignment_id']);
                $inherited = (int)$parent['assignment_id'];
            }
        }
    }
    if ($inherited) {
        require_scope(!$requested || $requested === $inherited);
        $parentAssignment = employee_assignment($inherited);
        require_scope((bool)$parentAssignment);
        $dept = (int)$parentAssignment['department_id'];
        $requested = 0;
    }
    $a = assignment_for_work($owner,$requested,$dept);
    if ($resource === 'evaluations') {
        $a = $requested ? $a : primary_employee_assignment($owner);
        require_scope($a && can_evaluate_assignment($a['id']));
    }
    $_POST['resolved_assignment_id'] = $inherited ?: ($a ? (int)$a['id'] : null);
    if ($resource === 'objectives' && $a) $_POST['department_id'] = $a['department_id'];
}

function assignment_select_field() {
    $c = current_company_id();
    $dept = managed_department_id();
    $scope = company_wide_scope() ? '' : ' AND a.department_id = '.(int)$dept;
    $rows = Database::query("SELECT a.id,a.employee_id,a.is_primary,d.name AS department_name,p.name AS position_name,u.name AS employee_name FROM employee_assignments a JOIN employees e ON e.id=a.employee_id AND e.company_id=a.company_id LEFT JOIN users u ON u.id=e.user_id AND u.company_id=e.company_id LEFT JOIN departments d ON d.id=a.department_id AND d.company_id=a.company_id LEFT JOIN positions p ON p.id=a.position_id AND p.company_id=a.company_id WHERE a.company_id=? AND a.status='active' AND (a.start_date IS NULL OR a.start_date<=CURDATE()) AND (a.end_date IS NULL OR a.end_date>=CURDATE()) $scope ORDER BY u.name,a.is_primary DESC",[$c]);
    echo '<label class="form-group">Asignación organizacional<select class="form-select" name="assignment_id"><option value="0">Automática según responsable / contexto</option>';
    foreach ($rows as $a) echo '<option'.pm_department_attrs($a['department_name']).' value="'.(int)$a['id'].'" data-employee-id="'.(int)$a['employee_id'].'">'.e(($a['is_primary']?'★ ':'').$a['employee_name'].' — '.$a['department_name'].' — '.$a['position_name']).'</option>';
    echo '</select></label>';
}

/** Render a reusable recipient picker for create forms. Each recipient gets an individual record. */
function assignment_recipient_field() {
    $companyId = (int)current_company_id();
    $scope = company_wide_scope() ? '' : ' AND a.department_id = ' . (int)managed_department_id();
    $rows = Database::query("SELECT e.id, u.name, a.id AS assignment_id, a.department_id, d.name AS department_name
        FROM employee_assignments a
        JOIN employees e ON e.id = a.employee_id AND e.company_id = a.company_id
        JOIN users u ON u.id = e.user_id AND u.company_id = e.company_id
        JOIN departments d ON d.id = a.department_id AND d.company_id = a.company_id
        WHERE a.company_id = ? AND a.status = 'active'
          AND (a.start_date IS NULL OR a.start_date <= CURDATE())
          AND (a.end_date IS NULL OR a.end_date >= CURDATE()) $scope
        ORDER BY u.name, a.is_primary DESC, d.name", [$companyId]) ?: [];
    $people = []; $departments = [];
    foreach ($rows as $row) {
        $id = (int)$row['id']; $dept = (int)$row['department_id'];
        if (!isset($people[$id])) $people[$id] = ['name' => $row['name'], 'departments' => [], 'department_names' => [], 'assignments' => []];
        $people[$id]['departments'][] = $dept;
        $people[$id]['department_names'][$dept] = $row['department_name'];
        $people[$id]['assignments'][$dept] = (int)$row['assignment_id'];
        $departments[$dept] = $row['department_name'];
    }
    echo '<div class="form-group assignment-recipients" data-assignment-recipients>';
    echo '<div class="recipient-picker-head"><div><strong>Asignar a miembros</strong><small>Busca personas o filtra por departamento. Cada una tendrá su propia asignación.</small></div><span class="recipient-picker-count" data-recipient-count>0 seleccionados</span></div>';
    echo '<div class="assignment-recipient-controls"><label class="recipient-picker-search"><span>Buscar persona</span><input type="search" class="form-input" data-recipient-search placeholder="Nombre o departamento" autocomplete="off"></label><label class="recipient-picker-department"><span>Departamento</span><select class="form-select" data-recipient-department aria-label="Filtrar miembros por departamento"><option value="">Todos los departamentos</option>';
    foreach ($departments as $id => $name) echo '<option'.pm_department_attrs($name).' value="'.(int)$id.'">'.e($name).'</option>';
    echo '</select></label><button type="button" class="btn btn-ghost btn-small" data-recipient-add-department hidden>Seleccionar equipo completo</button></div>';
    echo '<small class="assignment-recipient-hint" data-recipient-visible aria-live="polite"></small>';
    echo '<div class="recipient-picker-selected" data-recipient-selected aria-live="polite"><span class="recipient-picker-empty">Nadie seleccionado todavía</span></div>';
    echo '<div class="assignment-recipient-list">';
    foreach ($people as $id => $person) {
        $contextPairs = [];
        foreach ($person['assignments'] as $dept => $assignmentId) $contextPairs[] = (int)$dept . ':' . (int)$assignmentId;
        $departmentNames = implode(' · ', array_values($person['department_names']));
        echo '<label class="assignment-recipient-option" data-search="'.e($person['name'].' '.$departmentNames).'"><input type="checkbox" name="recipient_ids[]" value="'.(int)$id.'" data-departments="'.e(implode(',', $person['departments'])).'" data-assignments="'.e(implode(',', $contextPairs)).'"><span class="recipient-picker-avatar" aria-hidden="true">'.e(initials($person['name'])).'</span><span class="recipient-picker-person"><strong>'.e($person['name']).'</strong><small'.pm_department_attrs($departmentNames).'>'.e($departmentNames).'</small></span><span class="recipient-picker-check" aria-hidden="true">✓</span></label>';
    }
    echo '</div><div class="recipient-picker-no-results" data-recipient-no-results hidden>No hay personas con ese filtro.</div>';
    echo '<input type="hidden" name="batch_assignment" value="1"></div>';
}

/** Resolve a batch against active organizational assignments and the current user's scope. */
function assignment_batch_recipients() {
    $raw = $_POST['recipient_ids'] ?? [];
    if (!is_array($raw)) throw new InvalidArgumentException('Selecciona los miembros correctamente.');
    if (isset($_POST['recipient_contexts']) && !is_array($_POST['recipient_contexts'])) throw new InvalidArgumentException('El contexto de los miembros no es válido.');
    $ids = array_values(array_unique(array_filter(array_map('intval', $raw), fn($id) => $id > 0)));
    if (!$ids || count($ids) > 400) throw new InvalidArgumentException('Selecciona entre 1 y 400 miembros.');
    foreach ($ids as $id) {
        if (!can_manage_employee($id)) throw new InvalidArgumentException('No tienes acceso a uno de los miembros seleccionados.');
    }
    return $ids;
}

/** Preflight every recipient before a batch write; preserve the assignment chosen for each. */
function assignment_batch_assignments($resource, $ownerKey, $ids) {
    $assignments = [];
    foreach ($ids as $id) {
        $_POST[$ownerKey] = $id;
        $_POST['assignment_id'] = (int)($_POST['recipient_contexts'][$id] ?? 0);
        if ($resource === 'objectives' || $resource === 'evaluations') $_POST['department_id'] = 0;
        if ($resource === 'evaluations') $_POST['evaluator_id'] = 0;
        foreach (['objective_id' => 'objectives', 'task_id' => 'tasks'] as $key => $table) {
            $parentId = (int)($_POST[$key] ?? 0);
            if (!$parentId || !in_array($resource, ['tasks', 'deliverables'], true)) continue;
            $parent = scoped_resource($table, $parentId, true);
            $parentOwner = $table === 'tasks' ? 'assignee_id' : 'responsible_id';
            if (!$parent || (int)$parent[$parentOwner] !== $id) {
                throw new InvalidArgumentException('La tarea u objetivo relacionado debe pertenecer a cada miembro seleccionado.');
            }
        }
        assignment_action_guard($resource);
        $assignments[$id] = (int)($_POST['resolved_assignment_id'] ?? 0);
    }
    return $assignments;
}

function department_options_sql($column) {
    if (!preg_match('/^[a-z_]+(?:\.[a-z_]+)?$/i',$column)) throw new InvalidArgumentException('Invalid identifier');
    return company_wide_scope() ? '1=1' : $column.' = '.managed_department_id();
}
