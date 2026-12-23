<?php
/** Optional reference examples from the supplied management-competencies document. */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require_once __DIR__ . '/../config/database.php';
$companyId = 1;
if ((int)Database::value('SELECT is_demo FROM companies WHERE id=?', [$companyId]) !== 1) {
    fwrite(STDERR, "El destino debe ser una empresa de demostración.\n");
    exit(1);
}
$examples = [
    'Gestión de conflictos' => 'Aborda desacuerdos y busca soluciones justas con las personas involucradas.',
    'Desarrollo de talento' => 'Ofrece orientación, retroalimentación y oportunidades de aprendizaje.',
    'Construcción de equipos' => 'Define objetivos comunes y facilita la colaboración del equipo.',
    'Enfoque en clientes' => 'Comprende las necesidades del cliente y mejora la respuesta del área.',
    'Orientación a resultados' => 'Da seguimiento a metas y resuelve obstáculos para cumplirlas.',
    'Compromiso del equipo' => 'Escucha propuestas y conecta el trabajo diario con los objetivos.',
    'Mejora de procesos' => 'Detecta oportunidades y ajusta procesos de trabajo con evidencia.',
];
Database::begin();
try {
    foreach ($examples as $name => $description) {
        $title = '[Ejemplo] ' . $name;
        if (Database::value('SELECT id FROM competencies WHERE company_id=? AND name=?', [$companyId,$title])) continue;
        Database::execute('INSERT INTO competencies (company_id,name,type,description,evaluated_by) VALUES (?,?,?,?,?)',
            [$companyId,$title,'blanda',$description,'Responsable directo']);
    }
    Database::commit();
    echo "Competencias de referencia disponibles en la empresa de demostración.\n";
} catch (Throwable $error) {
    Database::rollback();
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
