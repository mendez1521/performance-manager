<?php
/**
 * Guarda las competencias asignadas a un cargo (position_competencies).
 * POST desde competencies.php -> pestaña "Por cargo".
 */
require_once __DIR__ . '/../includes/boot.php';
require_login();
require_scope(company_wide_scope());
require_permission('competencias.gestionar', 'competencies.php');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('competencies.php');
}

require_csrf();
$companyId   = current_company_id();
$positionId  = (int)($_POST['position_id'] ?? 0);
$positionName = trim($_POST['position_name'] ?? '');
$compIds     = isset($_POST['competency_ids']) && is_array($_POST['competency_ids'])
    ? array_values(array_unique(array_map('intval', $_POST['competency_ids'])))
    : [];

try {
    // Validar que el cargo existe y pertenece a la empresa
    $pos = Database::row("SELECT id, name FROM positions WHERE id = $positionId AND company_id = $companyId");
    if (!$pos) {
        set_flash('error', 'El cargo seleccionado no es válido.');
        redirect('competencies.php');
    }

    // Validar que todas las competencias pertenecen a la empresa
    $valid = [];
    if ($compIds) {
        $ids = implode(',', $compIds);
        $rows = Database::query("SELECT id FROM competencies WHERE id IN ($ids) AND company_id = $companyId");
        foreach ($rows as $r) {
            $valid[] = (int)$r['id'];
        }
    }

    // Reemplazar el conjunto de competencias del cargo
    Database::execute("DELETE FROM position_competencies WHERE position_id = ?", [$positionId]);
    if ($valid) {
        $sql = "INSERT INTO position_competencies (position_id, competency_id) VALUES ";
        $parts = [];
        $params = [];
        foreach ($valid as $cid) {
            $parts[] = "(?,?)";
            $params[] = $positionId;
            $params[] = $cid;
        }
        Database::execute($sql . implode(',', $parts), $params);
    }

    audit('position_competencies.update', 'cargo #' . $positionId);
    set_flash('success', 'Competencias del cargo "' . $pos['name'] . '" guardadas correctamente.');
} catch (Exception $e) {
    set_flash('error', 'No se pudieron guardar las competencias del cargo.');
}

redirect('competencies.php');