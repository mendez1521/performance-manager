<?php
/** Translate report-generated labels in downloadable CSV and Excel files. */
function report_export_label($value) {
    if (!is_string($value) || app_locale() === 'es') return $value;
    static $en = [
        'Todo'=>'All','Solo tareas'=>'Tasks only','Solo objetivos'=>'Objectives only','Solo entregables'=>'Deliverables only',
        'Tipo de reporte'=>'Report type','Reporte de rendimiento'=>'Performance report','Generado'=>'Generated',
        'Departamento'=>'Department','Todos'=>'All','Rango'=>'Date range','Empresa'=>'Company','Fecha'=>'Date',
        'Puesto'=>'Position','MÉTRICAS'=>'METRICS','Métrica'=>'Metric','Valor'=>'Value',
        'Promedio evaluaciones'=>'Average evaluation score','Promedio competencias'=>'Average competency score',
        'Sin datos'=>'No data','Puntaje'=>'Score','Entregables totales'=>'Total deliverables',
        'Entregables rechazados'=>'Returned deliverables','Entregas con retraso'=>'Late submissions',
        'TAREAS'=>'TASKS','OBJETIVOS'=>'OBJECTIVES','ENTREGABLES'=>'DELIVERABLES',
        'Título'=>'Title','Estado'=>'Status','Prioridad'=>'Priority','Límite'=>'Due date',
        'Progreso %'=>'Progress %','Entrega'=>'Submission','Retraso'=>'Delay',
        'ÁREAS DE MEJORA'=>'AREAS FOR IMPROVEMENT','Área'=>'Area','Sugerencia'=>'Suggestion','Detalle'=>'Detail',
        'FORTALEZAS'=>'STRENGTHS','RENDIMIENTO POR DEPARTAMENTO'=>'PERFORMANCE BY DEPARTMENT',
        'TAREAS POR ESTADO'=>'TASKS BY STATUS','Completadas'=>'Completed','Completados'=>'Completed',
        'Pendientes'=>'Pending','En progreso'=>'In progress','En riesgo'=>'At risk',
        '% Cumplimiento'=>'% Completed','Tiempo prom. respuesta (días)'=>'Average response time (days)',
        'Retraso promedio (días)'=>'Average delay (days)','RETRASO DE ENTREGAS'=>'DELIVERY DELAYS',
        'TIEMPO DE RESPUESTA'=>'RESPONSE TIME','Promedio (días)'=>'Average (days)',
        'TOP PERFORMERS'=>'TOP PERFORMERS','Empleado'=>'Employee','Empleados evaluados'=>'Employees evaluated',
        'Promedio'=>'Average','Indicador'=>'Indicator','Cantidad'=>'Count','Total'=>'Total',
        'Resumen'=>'Summary','Reporte'=>'Report','Mi empresa'=>'My company',
        'pendiente'=>'Pending','en_progreso'=>'In progress','en_curso'=>'In progress','en_riesgo'=>'At risk','en_revision'=>'Under review',
        'completada'=>'Completed','completado'=>'Completed','aprobado'=>'Approved','rechazado'=>'Returned',
        'alta'=>'High','media'=>'Medium','baja'=>'Low',
        'general'=>'General','evaluaciones'=>'Evaluations','competencias'=>'Competencies',
        'entregables'=>'Deliverables','objetivos'=>'Objectives',
        'Desempeño general bajo'=>'Low overall performance',
        'Sin señales de mejora detectadas'=>'No improvement issues identified',
        'El empleado no tiene puntuaciones bajas ni comentarios pendientes. Mantener el buen ritmo e identificar nuevas metas de crecimiento.'=>'The employee has no low scores or pending comments. Maintain progress and identify new growth goals.',
    ];
    static $fr = [
        'Todo'=>'Tout','Solo tareas'=>'Tâches seulement','Solo objetivos'=>'Objectifs seulement','Solo entregables'=>'Livrables seulement',
        'Tipo de reporte'=>'Type de rapport','Reporte de rendimiento'=>'Rapport de performance','Generado'=>'Généré',
        'Departamento'=>'Service','Todos'=>'Tous','Rango'=>'Période','Empresa'=>'Entreprise','Fecha'=>'Date',
        'Puesto'=>'Poste','MÉTRICAS'=>'INDICATEURS','Métrica'=>'Indicateur','Valor'=>'Valeur',
        'Promedio evaluaciones'=>'Moyenne des évaluations','Promedio competencias'=>'Moyenne des compétences',
        'Sin datos'=>'Aucune donnée','Puntaje'=>'Score','Entregables totales'=>'Total des livrables',
        'Entregables rechazados'=>'Livrables retournés','Entregas con retraso'=>'Soumissions en retard',
        'TAREAS'=>'TÂCHES','OBJETIVOS'=>'OBJECTIFS','ENTREGABLES'=>'LIVRABLES',
        'Título'=>'Titre','Estado'=>'Statut','Prioridad'=>'Priorité','Límite'=>'Échéance',
        'Progreso %'=>'Progression %','Entrega'=>'Soumission','Retraso'=>'Retard',
        'ÁREAS DE MEJORA'=>'POINTS À AMÉLIORER','Área'=>'Domaine','Sugerencia'=>'Suggestion','Detalle'=>'Détail',
        'FORTALEZAS'=>'POINTS FORTS','RENDIMIENTO POR DEPARTAMENTO'=>'PERFORMANCE PAR SERVICE',
        'TAREAS POR ESTADO'=>'TÂCHES PAR STATUT','Completadas'=>'Terminées','Completados'=>'Terminés',
        'Pendientes'=>'En attente','En progreso'=>'En cours','En riesgo'=>'À risque',
        '% Cumplimiento'=>'% Réalisé','Tiempo prom. respuesta (días)'=>'Délai moyen de réponse (jours)',
        'Retraso promedio (días)'=>'Retard moyen (jours)','RETRASO DE ENTREGAS'=>'RETARDS DES LIVRABLES',
        'TIEMPO DE RESPUESTA'=>'DÉLAI DE RÉPONSE','Promedio (días)'=>'Moyenne (jours)',
        'Empleado'=>'Employé','Empleados evaluados'=>'Employés évalués','Promedio'=>'Moyenne',
        'Indicador'=>'Indicateur','Cantidad'=>'Nombre','Total'=>'Total','Resumen'=>'Résumé','Reporte'=>'Rapport',
        'Mi empresa'=>'Mon entreprise','pendiente'=>'En attente','en_progreso'=>'En cours','en_curso'=>'En cours','en_riesgo'=>'À risque',
        'en_revision'=>'En révision','completada'=>'Terminée','completado'=>'Terminé',
        'aprobado'=>'Approuvé','rechazado'=>'Retourné','alta'=>'Haute','media'=>'Moyenne','baja'=>'Basse',
        'general'=>'Général','evaluaciones'=>'Évaluations','competencias'=>'Compétences',
        'entregables'=>'Livrables','objetivos'=>'Objectifs',
        'Desempeño general bajo'=>'Performance globale faible',
        'Sin señales de mejora detectadas'=>'Aucun point d’amélioration détecté',
        'El empleado no tiene puntuaciones bajas ni comentarios pendientes. Mantener el buen ritmo e identificar nuevas metas de crecimiento.'=>'L’employé n’a pas de faibles scores ni de commentaires en attente. Maintenez les progrès et définissez de nouveaux objectifs.',
    ];
    $map = app_locale() === 'fr' ? $fr : $en;
    if (isset($map[$value])) return $map[$value];
    foreach (['Reporte individual: ' => app_locale() === 'fr' ? 'Rapport individuel : ' : 'Individual report: ',
              'Reporte de rendimiento - ' => app_locale() === 'fr' ? 'Rapport de performance - ' : 'Performance report - '] as $from => $to) {
        if (str_starts_with($value, $from)) return $to . substr($value, strlen($from));
    }
    $prefixes = app_locale() === 'fr' ? [
        'Promedio de evaluaciones: '=>'Moyenne des évaluations : ',
        'Baja calificación en período '=>'Faible score pour la période ',
        'Reforzar competencia '=>'Renforcer la compétence ',
        'Puntuación de '=>'Score de ',
        'Entregable rechazado: '=>'Livrable retourné : ',
        'Comentario del revisor: '=>'Commentaire du réviseur : ',
        'Atender comentario en entregable: '=>'Traiter le commentaire du livrable : ',
        'Buen desempeño en entregable '=>'Bonne performance sur le livrable ',
        'Entregas con retraso: '=>'Livrables en retard : ',
        'Retraso de '=>'Retard de ', 'Entregado '=>'Soumis ',
        'Avanzar en objetivo '=>'Faire progresser l’objectif ',
        'Progreso actual: '=>'Progression actuelle : ',
        'Promedio de evaluaciones sólido: '=>'Bonne moyenne des évaluations : ',
        'Desempeño equilibrado en competencias: '=>'Compétences équilibrées : ',
        'Competencia destacada: '=>'Compétence remarquable : ',
    ] : [
        'Promedio de evaluaciones: '=>'Evaluation average: ',
        'Baja calificación en período '=>'Low score in period ',
        'Reforzar competencia '=>'Strengthen competency ',
        'Puntuación de '=>'Score of ',
        'Entregable rechazado: '=>'Returned deliverable: ',
        'Comentario del revisor: '=>'Reviewer comment: ',
        'Atender comentario en entregable: '=>'Address comment on deliverable: ',
        'Buen desempeño en entregable '=>'Good performance on deliverable ',
        'Entregas con retraso: '=>'Late deliverables: ',
        'Retraso de '=>'Delay of ', 'Entregado '=>'Submitted ',
        'Avanzar en objetivo '=>'Advance objective ',
        'Progreso actual: '=>'Current progress: ',
        'Promedio de evaluaciones sólido: '=>'Strong evaluation average: ',
        'Desempeño equilibrado en competencias: '=>'Balanced competency performance: ',
        'Competencia destacada: '=>'Outstanding competency: ',
    ];
    foreach ($prefixes as $from => $to) {
        if (str_starts_with($value, $from)) {
            $rest = substr($value, strlen($from));
            $rest = preg_replace('/\b(días respecto a lo planificado)\.$/u', app_locale() === 'fr' ? 'jours par rapport au plan.' : 'days compared with the plan.', $rest);
            if ($from === 'Progreso actual: ') {
                foreach (['en_riesgo','en_curso','pendiente'] as $status) {
                    $rest = str_replace('(' . $status . ')', '(' . report_export_label($status) . ')', $rest);
                }
            }
            return $to . $rest;
        }
    }
    return pm_system_label($value);
}

// Raw cells are employee-supplied data, not interface labels.
function report_raw_cell($value): array {
    return ['v'=>$value,'raw'=>true];
}
function report_department_cell($name): array {
    return report_raw_cell(pm_department_label((string)$name,app_locale()));
}

function report_export_csv_row($out, array $row): void {
    fputcsv($out, array_map(static fn($v) => is_array($v) && !empty($v['raw']) ? $v['v'] : report_export_label($v), $row));
}

function report_export_sheet_rows(array $rows): array {
    foreach ($rows as &$row) {
        foreach ($row as &$cell) {
            if (is_array($cell) && !empty($cell['raw'])) {
                unset($cell['raw']);
                if (count($cell) === 1) $cell = $cell['v'];
            } elseif (is_array($cell) && isset($cell['v'])) $cell['v'] = report_export_label($cell['v']);
            elseif (is_string($cell)) $cell = report_export_label($cell);
        }
        unset($cell);
    }
    unset($row);
    return $rows;
}
