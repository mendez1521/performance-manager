<?php
/**
 * Guarda el contenido de un perfil de puesto (job_profiles).
 * POST desde job-profiles.php.
 */
require_once __DIR__ . '/../includes/boot.php';
require_login();
require_scope(company_wide_scope());
require_permission('puestos.gestionar', 'job-profiles.php');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('job-profiles.php');
}
require_csrf();

$user      = $GLOBALS['current_user'];
$companyId = current_company_id();
$positionId = (int)($_POST['position_id'] ?? 0);

$pos = Database::row(
    "SELECT id, name FROM positions WHERE id = ? AND company_id = ?",
    [$positionId, $companyId]
);
if (!$pos) {
    set_flash('error', 'El puesto seleccionado no es válido.');
    redirect('job-profiles.php');
}

$fields = [
    'general_purpose',
    'key_responsibilities',
    'key_deliverables',
    'core_competencies',
    'leadership_competencies',
    'performance_indicators',
];
$data = [];
foreach ($fields as $f) {
    $data[$f] = trim($_POST[$f] ?? '');
}

try {
    Database::begin();
    $existing = Database::row(
        "SELECT * FROM job_profiles WHERE position_id = ? AND company_id = ? FOR UPDATE",
        [$positionId, $companyId]
    );
    $changed = !$existing;
    if ($existing) {
        foreach ($fields as $f) {
            if (trim((string)($existing[$f] ?? '')) !== $data[$f]) { $changed = true; break; }
        }
    }
    if ($existing) {
        $profileId = (int)$existing['id'];
        $version = (int)Database::value('SELECT MAX(version_number) FROM job_profile_versions WHERE profile_id = ?', [$profileId]);
        if ($version === 0 && $changed) {
            $previous = [];
            foreach ($fields as $f) $previous[$f] = $existing[$f] ?? null;
            Database::execute('INSERT INTO job_profile_versions (company_id, profile_id, position_id, version_number, snapshot_json, changed_by) VALUES (?,?,?,?,?,?)', [$companyId, $profileId, $positionId, 1, json_encode($previous, JSON_UNESCAPED_UNICODE), $existing['updated_by'] ?: null]);
            $version = 1;
        }
        Database::execute(
            "UPDATE job_profiles
             SET general_purpose = ?, key_responsibilities = ?, key_deliverables = ?,
                 core_competencies = ?, leadership_competencies = ?, performance_indicators = ?,
                 status = 'active', updated_by = ?
             WHERE id = ? AND company_id = ?",
            [
                $data['general_purpose'] ?: null,
                $data['key_responsibilities'] ?: null,
                $data['key_deliverables'] ?: null,
                $data['core_competencies'] ?: null,
                $data['leadership_competencies'] ?: null,
                $data['performance_indicators'] ?: null,
                (int)$user['id'],
                (int)$existing['id'],
                $companyId,
            ]
        );
    } else {
        Database::execute(
            "INSERT INTO job_profiles
                (company_id, position_id, status, general_purpose, key_responsibilities,
                 key_deliverables, core_competencies, leadership_competencies,
                 performance_indicators, updated_by)
             VALUES (?,?, 'active', ?,?, ?,?, ?,?, ?)",
            [
                $companyId,
                $positionId,
                $data['general_purpose'] ?: null,
                $data['key_responsibilities'] ?: null,
                $data['key_deliverables'] ?: null,
                $data['core_competencies'] ?: null,
                $data['leadership_competencies'] ?: null,
                $data['performance_indicators'] ?: null,
                (int)$user['id'],
            ]
        );
        $profileId = (int)Database::getInstance()->getPdo()->lastInsertId();
        $version = 0;
    }

    if ($changed) {
        Database::execute('INSERT INTO job_profile_versions (company_id, profile_id, position_id, version_number, snapshot_json, changed_by) VALUES (?,?,?,?,?,?)', [$companyId, $profileId, $positionId, $version + 1, json_encode($data, JSON_UNESCAPED_UNICODE), (int)$user['id']]);
    }

    audit('job_profile.update', 'puesto #' . $positionId . ' ' . $pos['name']);
    Database::commit();
    set_flash('success', 'Perfil de puesto "' . $pos['name'] . '" guardado correctamente.');
} catch (Exception $e) {
    Database::rollback();
    set_flash('error', 'No se pudo guardar el perfil de puesto.');
}

redirect('job-profiles.php');
