<?php
/** Phase 1 compatibility layer. Read helpers are NOT authorization checks. */
function assignments_available() {
    return Database::tableExists('employee_assignments');
}

/** Company always comes from authenticated server context, never a form. */
function employee_assignments($employeeId, $activeOnly = false) {
    if (!assignments_available()) return [];
    $sql = 'SELECT a.* FROM employee_assignments a JOIN employees e ON e.id = a.employee_id AND e.company_id = a.company_id WHERE a.company_id = ? AND a.employee_id = ?';
    if ($activeOnly) $sql .= " AND a.status = 'active' AND (a.start_date IS NULL OR a.start_date <= CURDATE()) AND (a.end_date IS NULL OR a.end_date >= CURDATE())";
    return Database::query($sql . ' ORDER BY a.is_primary DESC, a.id', [current_company_id(), (int)$employeeId]);
}

function employee_assignment($assignmentId) {
    if (!assignments_available()) return null;
    return Database::row('SELECT a.* FROM employee_assignments a JOIN employees e ON e.id = a.employee_id AND e.company_id = a.company_id WHERE a.id = ? AND a.company_id = ?', [(int)$assignmentId, current_company_id()]);
}

function primary_employee_assignment($employeeId) {
    foreach (employee_assignments($employeeId) as $assignment) {
        if ((int)$assignment['is_primary'] === 1) return $assignment;
    }
    return null;
}

function user_has_assignment($assignmentId) {
    $a = employee_assignment($assignmentId);
    if (!$a || (int)$a['employee_id'] !== my_employee_id()) return false;
    foreach (employee_assignments(my_employee_id(), true) as $active) {
        if ((int)$active['id'] === (int)$assignmentId) return true;
    }
    return false;
}

/** Used by legacy writes and migration; table identifiers are a fixed allowlist. */
function validate_assignment_relations($companyId, $employeeId, $departmentId, $positionId, $supervisorId) {
    if ($departmentId && !Database::value('SELECT id FROM departments WHERE id = ? AND company_id = ? AND is_active = 1', [(int)$departmentId, (int)$companyId])) {
        throw new DomainException('No puedes crear ni modificar asignaciones en un departamento inactivo.');
    }
    foreach (['departments' => $departmentId, 'positions' => $positionId, 'employees' => $supervisorId] as $table => $id) {
        if ($id && !Database::value("SELECT id FROM $table WHERE id = ? AND company_id = ?", [(int)$id, (int)$companyId])) {
            throw new DomainException('La relación organizacional no pertenece a la empresa.');
        }
    }
    if ($employeeId && $supervisorId && (int)$employeeId === (int)$supervisorId) {
        throw new DomainException('Un empleado no puede ser su propio supervisor.');
    }
}

/** Transaction ownership allows calls inside existing transactions without committing them. */
function assignment_transaction($callback) {
    $pdo = Database::getInstance()->getPdo();
    $owns = !$pdo->inTransaction();
    if ($owns) $pdo->beginTransaction();
    try {
        $result = $callback();
        if ($owns) $pdo->commit();
        return $result;
    } catch (Throwable $error) {
        if ($owns && $pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}

/** Internal compatibility write: caller already checks functional permission. */
function sync_primary_employee_assignment($employeeId, $companyId) {
    if (!assignments_available()) return;
    assignment_transaction(function () use ($employeeId, $companyId) {
        $emp = Database::row('SELECT * FROM employees WHERE id = ? AND company_id = ? FOR UPDATE', [(int)$employeeId, (int)$companyId]);
        if (!$emp) throw new DomainException('Empleado no encontrado en la empresa.');
        validate_assignment_relations($companyId, $employeeId, $emp['department_id'], $emp['position_id'], $emp['supervisor_id']);
        $old = Database::row('SELECT * FROM employee_assignments WHERE employee_id = ? AND company_id = ? AND is_primary = 1 FOR UPDATE', [$employeeId, $companyId]);
        $manager = $emp['department_id'] && Database::value('SELECT id FROM departments WHERE id = ? AND company_id = ? AND manager_id = ?', [$emp['department_id'], $companyId, $employeeId]);
        $role = $manager ? 'department_manager' : 'member';
        if (!$old) {
            if (Database::value('SELECT id FROM employee_assignments WHERE employee_id = ? AND company_id = ? LIMIT 1', [$employeeId, $companyId])) {
                throw new DomainException('El empleado tiene asignaciones pero falta su principal.');
            }
            Database::execute("INSERT INTO employee_assignments (company_id, employee_id, department_id, position_id, supervisor_id, context_role, is_primary) VALUES (?,?,?,?,?,?,1)", [$companyId, $employeeId, $emp['department_id'], $emp['position_id'], $emp['supervisor_id'], $role]);
            audit('assignment.create', 'employee #' . $employeeId . ' primary');
            return;
        }
        // Preserve a contextual role unless the legacy department itself changed.
        if ($old['department_id'] == $emp['department_id']) $role = $manager ? 'department_manager' : $old['context_role'];
        Database::execute('UPDATE employee_assignments SET department_id = ?, position_id = ?, supervisor_id = ?, context_role = ? WHERE id = ? AND company_id = ?', [$emp['department_id'], $emp['position_id'], $emp['supervisor_id'], $role, $old['id'], $companyId]);
        if ($old['department_id'] && $old['department_id'] != $emp['department_id'] && !Database::value("SELECT id FROM employee_assignments WHERE employee_id=? AND company_id=? AND department_id=? AND context_role='department_manager' AND status='active' LIMIT 1",[$employeeId,$companyId,$old['department_id']])) {
            Database::execute('UPDATE departments SET manager_id=NULL WHERE id=? AND company_id=? AND manager_id=?',[$old['department_id'],$companyId,$employeeId]);
        }
        foreach (['department_id' => 'department_change', 'position_id' => 'position_change', 'supervisor_id' => 'supervisor_change'] as $field => $event) {
            if ($old[$field] != $emp[$field]) audit('assignment.' . $event, '#' . $old['id'] . ' ' . $old[$field] . ' -> ' . $emp[$field]);
        }
        if ($old['context_role'] !== $role) audit('assignment.role_change', '#' . $old['id'] . ' -> ' . $role);
        if ($old['department_id'] != $emp['department_id'] || $old['position_id'] != $emp['position_id'] || $old['supervisor_id'] != $emp['supervisor_id'] || $old['context_role'] !== $role) {
            audit('assignment.update', '#' . $old['id'] . ' legacy primary synchronization');
        }
    });
}

/** Set the account's primary access level from its explicitly assigned position. */
function apply_primary_position_role($employeeId, $companyId) {
    $row = Database::row('SELECT e.user_id,p.level FROM employees e JOIN positions p ON p.id=e.position_id AND p.company_id=e.company_id WHERE e.id=? AND e.company_id=?', [(int)$employeeId,(int)$companyId]);
    if (!$row || !$row['user_id']) return;
    $level = max(0,min(5,(int)$row['level']));
    $roleName = ['employee','manager','project_leader','department_manager','director','executive'][$level];
    $roleId = Database::value('SELECT id FROM roles WHERE name=? AND is_company=1', [$roleName]);
    if (!$roleId) throw new DomainException('No existe un rol de empresa para el nivel del puesto.');
    Database::execute('UPDATE users SET role_id=? WHERE id=? AND company_id=? AND is_super_admin=0', [(int)$roleId,(int)$row['user_id'],(int)$companyId]);
    if (assignments_available()) {
        $contextRole = match($level) { 3=>'department_manager', 2=>'project_leader', default=>'member' };
        Database::execute('UPDATE employee_assignments SET context_role=? WHERE employee_id=? AND company_id=? AND is_primary=1', [$contextRole,(int)$employeeId,(int)$companyId]);
    }
    audit('assignment.position_role', 'employee #'.(int)$employeeId.' level '.$level);
}

/** No public endpoint in phase 1; restricted to existing company administration. */
function set_primary_employee_assignment($assignmentId) {
    if (!can('empleados.editar') || !company_wide_scope()) throw new DomainException('Acceso denegado.', 403);
    return assignment_transaction(function () use ($assignmentId) {
        $companyId = current_company_id();
        $a = employee_assignment($assignmentId);
        if (!$a) throw new DomainException('Acceso denegado.', 403);
        Database::row('SELECT id FROM employees WHERE id = ? AND company_id = ? FOR UPDATE', [$a['employee_id'], $companyId]);
        $a = Database::row('SELECT * FROM employee_assignments WHERE id = ? AND company_id = ? FOR UPDATE', [$assignmentId, $companyId]);
        if (!$a || $a['status'] !== 'active' || ($a['start_date'] && $a['start_date'] > date('Y-m-d')) || ($a['end_date'] && $a['end_date'] < date('Y-m-d'))) throw new DomainException('La principal debe estar vigente.');
        validate_assignment_relations($companyId, $a['employee_id'], $a['department_id'], $a['position_id'], $a['supervisor_id']);
        Database::execute('UPDATE employee_assignments SET is_primary = 0 WHERE employee_id = ? AND company_id = ? AND is_primary = 1', [$a['employee_id'], $companyId]);
        Database::execute('UPDATE employee_assignments SET is_primary = 1 WHERE id = ? AND company_id = ?', [$assignmentId, $companyId]);
        Database::execute('UPDATE employees SET department_id = ?, position_id = ?, supervisor_id = ? WHERE id = ? AND company_id = ?', [$a['department_id'], $a['position_id'], $a['supervisor_id'], $a['employee_id'], $companyId]);
        audit('assignment.set_primary', '#' . $assignmentId . ' employee #' . $a['employee_id']);
        return $a;
    });
}

/** The official manager remains authoritative during the compatibility phase. */
function sync_department_assignment_manager($departmentId, $companyId, $previousManagerId = null) {
    if (!assignments_available()) return;
    $dept = Database::row('SELECT manager_id FROM departments WHERE id = ? AND company_id = ?', [$departmentId, $companyId]);
    if (!$dept) return;
    if ($dept['manager_id'] && !Database::value("SELECT id FROM employee_assignments WHERE company_id=? AND employee_id=? AND department_id=? AND status='active' AND (start_date IS NULL OR start_date<=CURDATE()) AND (end_date IS NULL OR end_date>=CURDATE()) LIMIT 1",[$companyId,$dept['manager_id'],$departmentId])) {
        validate_assignment_relations($companyId,0,$departmentId,null,$dept['manager_id']);
        Database::execute("INSERT INTO employee_assignments (company_id,employee_id,department_id,context_role,allocation_percent) VALUES (?,?,?,'department_manager',0)",[$companyId,$dept['manager_id'],$departmentId]);
        audit('assignment.create','official manager employee #'.$dept['manager_id'].' department #'.$departmentId);
    }
    foreach (Database::query('SELECT id, employee_id, context_role FROM employee_assignments WHERE department_id = ? AND company_id = ?', [$departmentId, $companyId]) as $a) {
        $role = $a['context_role'];
        if ($previousManagerId && (int)$a['employee_id'] === (int)$previousManagerId) $role = 'member';
        if ($dept['manager_id'] && (int)$a['employee_id'] === (int)$dept['manager_id']) $role = 'department_manager';
        if ($role !== $a['context_role']) {
            Database::execute('UPDATE employee_assignments SET context_role = ? WHERE id = ? AND company_id = ?', [$role, $a['id'], $companyId]);
            audit('assignment.role_change', '#' . $a['id'] . ' -> ' . $role);
        }
    }
}

/** Legacy supervisor/manager columns have no FK; keep them aligned on deletion. */
function clear_employee_assignment_references($employeeId, $companyId) {
    Database::execute('UPDATE employees SET supervisor_id = NULL WHERE supervisor_id = ? AND company_id = ?', [$employeeId, $companyId]);
    Database::execute('UPDATE departments SET manager_id = NULL WHERE manager_id = ? AND company_id = ?', [$employeeId, $companyId]);
}

function save_employee_assignment($employeeId, $data, $assignmentId = 0) {
    if (!company_wide_scope() || !can('empleados.editar')) throw new DomainException('Acceso denegado.',403);
    return assignment_transaction(function () use ($employeeId,$data,$assignmentId) {
        $c = current_company_id();
        $employee = Database::row('SELECT id FROM employees WHERE id = ? AND company_id = ? FOR UPDATE', [(int)$employeeId,$c]);
        if (!$employee) throw new DomainException('Acceso denegado.',403);
        $old = $assignmentId ? employee_assignment($assignmentId) : null;
        if ($assignmentId && (!$old || (int)$old['employee_id'] !== (int)$employeeId)) throw new DomainException('Acceso denegado.',403);
        $values = [];
        foreach (['department_id','position_id','supervisor_id'] as $field) $values[$field] = (int)($data[$field] ?? 0) ?: null;
        validate_assignment_relations($c,$employeeId,$values['department_id'],$values['position_id'],$values['supervisor_id']);
        if (!$values['department_id']) throw new DomainException('Selecciona un departamento.');
        if ($values['position_id']) {
            $positionDept = Database::value('SELECT department_id FROM positions WHERE id = ? AND company_id = ?', [$values['position_id'],$c]);
            if ($positionDept && (int)$positionDept !== $values['department_id']) throw new DomainException('El puesto pertenece a otro departamento.');
        }
        $values['context_role'] = $data['context_role'] ?? 'member';
        if ($values['position_id'] && (!$old || (int)$old['position_id'] !== (int)$values['position_id'])) {
            $positionLevel = (int)Database::value('SELECT level FROM positions WHERE id=? AND company_id=?', [$values['position_id'],$c]);
            $values['context_role'] = match($positionLevel) { 3=>'department_manager', 2=>'project_leader', default=>'member' };
        }
        $values['status'] = $data['status'] ?? 'active';
        if (!in_array($values['context_role'],['member','department_manager','project_leader'],true) || !in_array($values['status'],['active','inactive'],true)) throw new DomainException('Rol o estado inválido.');
        $percent = filter_var($data['allocation_percent'] ?? 100,FILTER_VALIDATE_FLOAT);
        if ($percent === false || !is_finite($percent) || $percent < 0 || $percent > 100) throw new DomainException('La dedicación debe estar entre 0 y 100.');
        $values['allocation_percent'] = round($percent,2);
        foreach (['start_date','end_date'] as $key) {
            $date = trim((string)($data[$key] ?? ''));
            $parsed = $date ? DateTimeImmutable::createFromFormat('!Y-m-d',$date) : null;
            if ($date && (!$parsed || $parsed->format('Y-m-d') !== $date)) throw new DomainException('Fecha inválida.');
            $values[$key] = $date ?: null;
        }
        if ($values['start_date'] && $values['end_date'] && $values['end_date'] < $values['start_date']) throw new DomainException('El fin debe ser posterior al inicio.');
        $primary = !empty($data['is_primary']) || !empty($old['is_primary']);
        if ($primary && ($values['status'] !== 'active' || ($values['start_date'] && $values['start_date'] > date('Y-m-d')) || ($values['end_date'] && $values['end_date'] < date('Y-m-d')))) throw new DomainException('Selecciona otra principal antes de desactivar o finalizar esta asignación.');
        $official = !empty($data['official_manager']);
        if ($official && ($values['context_role'] !== 'department_manager' || $values['status'] !== 'active' || ($values['start_date'] && $values['start_date'] > date('Y-m-d')) || $values['end_date'])) throw new DomainException('El responsable oficial debe ser manager activo, sin fecha de fin.');
        $fields = array_keys($values);
        if ($old) {
            Database::execute('UPDATE employee_assignments SET '.implode(', ',array_map(fn($f)=>"$f = ?",$fields)).' WHERE id = ? AND company_id = ?',array_merge(array_values($values),[$assignmentId,$c]));
        } else {
            $assignmentId = (int)Database::execute('INSERT INTO employee_assignments ('.implode(',',$fields).',employee_id,company_id) VALUES ('.implode(',',array_fill(0,count($fields)+2,'?')).')',array_merge(array_values($values),[$employeeId,$c]));
        }
        if ($old && $old['department_id'] && ($old['department_id'] != $values['department_id'] || $values['context_role'] !== 'department_manager' || $values['status'] !== 'active')) {
            Database::execute('UPDATE departments SET manager_id = NULL WHERE id = ? AND company_id = ? AND manager_id = ?',[$old['department_id'],$c,$employeeId]);
        }
        if ($official) {
            $dept = Database::row('SELECT manager_id FROM departments WHERE id = ? AND company_id = ? FOR UPDATE',[$values['department_id'],$c]);
            Database::execute('UPDATE departments SET manager_id = ? WHERE id = ? AND company_id = ?',[$employeeId,$values['department_id'],$c]);
            sync_department_assignment_manager($values['department_id'],$c,$dept['manager_id']);
        }
        if ($primary) {
            set_primary_employee_assignment($assignmentId);
            if ($values['position_id'] && (!$old || (int)$old['position_id'] !== (int)$values['position_id'])) apply_primary_position_role($employeeId,$c);
        }
        audit($old ? 'assignment.update' : 'assignment.create','#'.$assignmentId.' employee #'.$employeeId);
        if ($old) {
            foreach (['context_role'=>'role_change','department_id'=>'department_change','position_id'=>'position_change','supervisor_id'=>'supervisor_change'] as $key=>$event) if ($old[$key] != $values[$key]) audit('assignment.'.$event,'#'.$assignmentId.' '.$old[$key].' -> '.$values[$key]);
            if ($old['status'] !== $values['status'] && $values['status'] === 'inactive') audit('assignment.deactivate','#'.$assignmentId);
        }
        return $assignmentId;
    });
}

function assignment_display_rows($employeeId) {
    return Database::query('SELECT a.*, d.name AS department_name, p.name AS position_name, u.name AS supervisor_name FROM employee_assignments a LEFT JOIN departments d ON d.id = a.department_id AND d.company_id = a.company_id LEFT JOIN positions p ON p.id = a.position_id AND p.company_id = a.company_id LEFT JOIN employees s ON s.id = a.supervisor_id AND s.company_id = a.company_id LEFT JOIN users u ON u.id = s.user_id AND u.company_id = a.company_id WHERE a.employee_id = ? AND a.company_id = ? ORDER BY a.is_primary DESC,a.id',[(int)$employeeId,current_company_id()]);
}
