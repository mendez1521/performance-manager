<?php
/** Ejemplos de referencia: nunca se guardan ni rellenan formularios automáticamente. */
function performance_example(string $section): void
{
    $examples = [
        'plan' => [
            'Plan de desempeño',
            [
                ['Período', 'Ciclo anual 2027 · 1 ene – 31 dic'],
                ['Meta de empresa', 'Reducir el tiempo de respuesta al cliente de 48 a 24 horas.'],
                ['Meta del departamento', 'Atender el 90 % de solicitudes de Soporte en menos de 24 horas.'],
                ['Objetivo individual', 'Resolver 35 solicitudes al mes con al menos 90 % de satisfacción.'],
                ['Medida de éxito', 'Reporte mensual de solicitudes y encuesta de satisfacción.'],
                ['Responsable y plazo', 'Equipo de Soporte · Revisión mensual durante el ciclo 2027.'],
            ],
        ],
        'agreements' => [
            'Acuerdo del plan individual',
            [
                ['Plan de acción', 'Durante el trimestre, atender las solicitudes asignadas, registrar cada solución y revisar los casos pendientes con el jefe cada viernes.'],
                ['Medidas de éxito', 'Al menos 35 casos resueltos al mes y 90 % dentro de 24 horas, según el reporte mensual del sistema.'],
                ['Comentario del revisor', 'Aprobado. Revisar el resultado en cada seguimiento mensual.'],
                ['Comentario del empleado', 'Recibido. Solicito confirmar qué casos cuentan como urgentes.'],
            ],
        ],
        'behaviors' => [
            'Comportamiento observable',
            [
                ['Nombre', 'Comunicación oportuna con el equipo'],
                ['Conducta observable', 'Informa al responsable sobre bloqueos dentro de un día laboral y propone el siguiente paso.'],
                ['Por qué importa', 'Permite resolver impedimentos antes de afectar la fecha de entrega.'],
                ['Respuesta del empleado', 'Acepto la expectativa o solicito conversar sobre el plazo.'],
            ],
        ],
        'checkins' => [
            'Conversación de seguimiento',
            [
                ['Avances y logros', 'Se resolvieron 32 solicitudes y se documentaron las soluciones recurrentes.'],
                ['Obstáculos', 'Faltó acceso a una herramienta durante tres días.'],
                ['Acuerdos', 'El responsable solicitará el acceso antes del 15 de febrero; el empleado actualizará la guía antes del 20 de febrero.'],
                ['Próximos pasos', 'Comparar los tiempos de respuesta con el reporte mensual en la reunión del 28 de febrero.'],
            ],
        ],
        'review' => [
            'Revisión del período',
            [
                ['Resultados obtenidos', 'Se resolvieron 108 casos en el trimestre (meta: 105) y el 92 % cumplió el plazo de 24 horas (meta: 90 %).'],
                ['Cómo se lograron', 'El empleado avisó los bloqueos a tiempo y compartió soluciones con el equipo.'],
                ['Evidencia de comportamiento', 'Avisos de bloqueos en el registro de incidencias y actas de dos seguimientos.'],
                ['Desarrollo', 'Completar un taller de análisis de causas antes del siguiente trimestre y aplicar la técnica a dos casos.'],
            ],
        ],
        'finalization' => [
            'Reunión final y desarrollo',
            [
                ['Revisión superior', 'Apruebo la nota propuesta; se discutieron resultados y evidencia.'],
                ['Resumen de la reunión', 'Se reconoció la mejora en los tiempos de respuesta y se acordó reforzar el análisis de causas.'],
                ['Respuesta del empleado', 'Recibí la evaluación. Solicito incluir el proyecto de automatización en el próximo plan.'],
                ['Acción de desarrollo', 'Empleado: completar el taller antes del 30 de junio. Responsable: revisar dos casos aplicados en el siguiente seguimiento.'],
            ],
        ],
    ];
    if (!isset($examples[$section])) return;
    [$title, $fields] = $examples[$section];
    $heading = pm_system_label('Ver ejemplo de llenado · ' . $title);
    $sourceIntro = 'Referencia ficticia. Adapta el texto a la persona, su puesto y la evidencia real.';
    $intro = pm_system_label($sourceIntro);
    echo '<details class="performance-example"><summary><span aria-hidden="true">✦</span> <strong data-example-source="'.e('Ver ejemplo de llenado · ' . $title).'">'.e($heading).'</strong></summary><div class="performance-example-body"><p data-example-source="'.e($sourceIntro).'">'.e($intro).'</p><dl>';
    foreach ($fields as [$label, $value]) {
        echo '<div><dt data-example-source="'.e($label).'">'.e(pm_system_label($label)).'</dt><dd data-example-source="'.e($value).'">'.e(pm_system_label($value)).'</dd></div>';
    }
    echo '</dl></div></details>';
}
