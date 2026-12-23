<?php
/**
 * Gestiona competencias del catálogo (POST desde competencies.php):
 * create, update y delete. Valida que la competencia pertenezca a la empresa.
 */
require_once __DIR__ . '/../includes/boot.php';
require_login();
require_scope(company_wide_scope());
require_permission('competencias.gestionar', 'competencies.php');

$user = $GLOBALS['current_user'];
$companyId = current_company_id();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('competencies.php');
}

require_csrf();

$action = $_POST['action'] ?? 'create';

function comp_inputs() {
    $name        = trim($_POST['name'] ?? '');
    $type        = $_POST['type'] ?? 'blanda';
    $evaluatedBy = trim($_POST['evaluated_by'] ?? '');
    $description = trim($_POST['description'] ?? '');
    if ($name === '') {
        set_flash('error', 'El nombre de la competencia es obligatorio.');
        redirect('competencies.php');
    }
    if (!in_array($type, ['blanda', 'tecnica'])) {
        $type = 'blanda';
    }
    return [$name, $type, $description ?: null, $evaluatedBy ?: null];
}

try {
    if ($action === 'create') {
        [$name, $type, $description, $evaluatedBy] = comp_inputs();
        Database::execute(
            "INSERT INTO competencies (company_id, name, type, description, evaluated_by)
             VALUES (?,?,?,?,?)",
            [$companyId, $name, $type, $description, $evaluatedBy]
        );
        audit('competency.create', '#' . Database::getInstance()->getPdo()->lastInsertId() . ' ' . $name);
        set_flash('success', 'Competencia "' . $name . '" creada.');
    } elseif ($action === 'update') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) {
            set_flash('error', 'Competencia no válida.');
            redirect('competencies.php');
        }
        $existing = Database::row("SELECT id FROM competencies WHERE id = $id AND company_id = $companyId");
        if (!$existing) {
            set_flash('error', 'Competencia no válida.');
            redirect('competencies.php');
        }
        [$name, $type, $description, $evaluatedBy] = comp_inputs();
        Database::execute(
            "UPDATE competencies SET name = ?, type = ?, description = ?, evaluated_by = ? WHERE id = ?",
            [$name, $type, $description, $evaluatedBy, $id]
        );
        audit('competency.update', '#' . $id . ' ' . $name);
        set_flash('success', 'Competencia "' . $name . '" actualizada.');
    } elseif ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) {
            set_flash('error', 'Competencia no válida.');
            redirect('competencies.php');
        }
        $existing = Database::row("SELECT id FROM competencies WHERE id = $id AND company_id = $companyId");
        if (!$existing) {
            set_flash('error', 'Competencia no válida.');
            redirect('competencies.php');
        }
        Database::execute("DELETE FROM position_competencies WHERE competency_id = ?", [$id]);
        Database::execute("DELETE FROM competency_scores WHERE competency_id = ?", [$id]);
        Database::execute("DELETE FROM competencies WHERE id = ?", [$id]);
        audit('competency.delete', '#' . $id);
        set_flash('success', 'Competencia eliminada.');
    } else {
        set_flash('error', 'Acción no válida.');
    }
} catch (Exception $e) {
    set_flash('error', 'No se pudo guardar la competencia.');
}

redirect('competencies.php');
