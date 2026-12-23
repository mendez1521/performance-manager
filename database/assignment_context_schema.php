<?php
/** Shared by the explicit CLI migration and the development installer. */
function install_assignment_context_schema(PDO $pdo) {
    $database = $pdo->query('SELECT DATABASE()')->fetchColumn();
    foreach (['objectives'=>'assignment_id','tasks'=>'assignment_id','deliverables'=>'assignment_id','evaluations'=>'primary_assignment_id'] as $table=>$column) {
        $stmt=$pdo->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=? AND table_name=? AND column_name=?');
        $stmt->execute([$database,$table,$column]);
        if (!$stmt->fetchColumn()) $pdo->exec("ALTER TABLE $table ADD $column INT UNSIGNED NULL");
        $stmt=$pdo->prepare('SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=? AND table_name=? AND index_name=?');
        $stmt->execute([$database,$table,'idx_'.$table.'_assignment']);
        if (!$stmt->fetchColumn()) $pdo->exec("ALTER TABLE $table ADD KEY idx_{$table}_assignment ($column)");
        $stmt=$pdo->prepare('SELECT COUNT(*) FROM information_schema.table_constraints WHERE constraint_schema=? AND table_name=? AND constraint_name=?');
        $stmt->execute([$database,$table,'fk_'.$table.'_assignment']);
        if (!$stmt->fetchColumn()) $pdo->exec("ALTER TABLE $table ADD CONSTRAINT fk_{$table}_assignment FOREIGN KEY ($column) REFERENCES employee_assignments(id) ON DELETE SET NULL");
    }
    $pdo->exec(file_get_contents(__DIR__.'/evaluation_contributors.sql'));
}
