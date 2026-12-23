<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/boot.php';
require_once __DIR__ . '/assignment_context_schema.php';
try {
    if (!assignments_available()) throw new RuntimeException('Ejecutar migrate_employee_assignments.php primero.');
    install_assignment_context_schema(Database::getInstance()->getPdo());
    echo "OK: contexto preparado; registros históricos conservados.\n";
} catch (Throwable $e) { fwrite(STDERR,$e->getMessage().PHP_EOL); exit(1); }
