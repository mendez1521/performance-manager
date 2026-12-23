<?php
/** Operational controls available to a company's own administrator. */
function company_permission_modules(): array {
    return ['tareas', 'objetivos', 'entregables', 'evaluaciones', 'competencias', 'reportes', 'conversaciones'];
}

function can_manage_company_permissions(): bool {
    $user = current_user();
    if (!$user || !empty($user['is_super_admin']) || empty($user['company_id']) || !company_wide_scope()) return false;
    return Database::value('SELECT name FROM roles WHERE id = ? AND is_company = 1', [(int)$user['role_id']]) === 'executive';
}

function company_permission_roles(): array {
    return Database::query("SELECT id, name, label, level FROM roles WHERE is_company = 1 AND level < 5 ORDER BY level DESC");
}

function company_permission_role(int $id): ?array {
    foreach (company_permission_roles() as $role) if ((int)$role['id'] === $id) return $role;
    return null;
}

function company_role_permissions(int $roleId): array {
    $modules = company_permission_modules();
    $placeholders = implode(',', array_fill(0, count($modules), '?'));
    return Database::query(
        "SELECT p.id, p.module, p.name FROM role_permission rp JOIN permissions p ON p.id = rp.permission_id WHERE rp.role_id = ? AND p.module IN ($placeholders) ORDER BY p.module, FIELD(p.name, 'ver','crear','editar','asignar','revisar','calificar','descargar','exportar','enviar','eliminar','gestionar')",
        array_merge([$roleId], $modules)
    );
}
