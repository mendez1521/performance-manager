-- Ejecutar una vez en la base de Performance Manager antes de actualizar el código.
-- Permite distinguir un liderazgo de proyecto de una membresía ordinaria.
ALTER TABLE employee_assignments
  MODIFY context_role ENUM('member','department_manager','project_leader') NOT NULL DEFAULT 'member';

-- Activa el contexto principal de líderes existentes solo cuando tienen una
-- única asignación activa: así no se elige arbitrariamente entre varios equipos.
UPDATE employee_assignments a
JOIN employees e ON e.id = a.employee_id AND e.company_id = a.company_id
JOIN users u ON u.id = e.user_id AND u.company_id = e.company_id
JOIN roles r ON r.id = u.role_id AND r.name = 'project_leader'
LEFT JOIN employee_assignments other_assignment
       ON other_assignment.company_id = a.company_id
      AND other_assignment.employee_id = a.employee_id
      AND other_assignment.id <> a.id
      AND other_assignment.status = 'active'
      AND (other_assignment.start_date IS NULL OR other_assignment.start_date <= CURDATE())
      AND (other_assignment.end_date IS NULL OR other_assignment.end_date >= CURDATE())
SET a.context_role = 'project_leader'
WHERE a.context_role = 'member'
  AND a.is_primary = 1
  AND a.status = 'active'
  AND a.department_id IS NOT NULL
  AND (a.start_date IS NULL OR a.start_date <= CURDATE())
  AND (a.end_date IS NULL OR a.end_date >= CURDATE())
  AND other_assignment.id IS NULL;
