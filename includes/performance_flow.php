<?php
/** A short, consistent guide across the performance cycle. */
function performance_flow(string $current, int $cycleId = 0, int $evaluationId = 0): void
{
    $locale = function_exists('app_locale') ? app_locale() : 'es';
    $copy = [
        'es' => [
            'title' => 'Ruta del desempeño', 'hint' => 'Sigue estos pasos en orden. Cada etapa deja información para la siguiente.',
            'steps' => ['Plan', 'Acuerdo', 'Comportamientos', 'Seguimientos', 'Revisión', 'Cierre'],
            'guides' => [
                'plan' => ['Qué hacer ahora', 'Define el período y una meta medible. Después vincula las metas del equipo y los objetivos de cada persona.', 'Resultado: todos saben qué deben lograr y cómo se medirá.'],
                'agreements' => ['Qué hacer ahora', 'El responsable presenta el plan; su superior lo revisa y, al aprobarse, el empleado confirma que lo recibió.', 'Resultado: objetivos y medidas de éxito compartidos.'],
                'behaviors' => ['Qué hacer ahora', 'Registra conductas que se puedan observar. El empleado puede aceptarlas o pedir una conversación para ajustarlas.', 'Resultado: expectativas claras para trabajar juntos.'],
                'checkins' => ['Qué hacer ahora', 'Registra logros, obstáculos, acuerdos y un próximo paso con responsable y fecha. El empleado confirma su lectura.', 'Resultado: avance documentado durante el período.'],
                'review' => ['Qué hacer ahora', 'Compara resultados con objetivos, conductas y seguimientos. Escribe hechos verificables antes de proponer la nota.', 'Resultado: evaluación respaldada por evidencia.'],
                'finalization' => ['Qué hacer ahora', 'Obtén la revisión superior, registra la reunión y la respuesta del empleado; después acuerda acciones de desarrollo y cierra.', 'Resultado: evaluación comunicada y próximos pasos asignados.'],
            ],
        ],
        'en' => [
            'title' => 'Performance path', 'hint' => 'Follow these steps in order. Each stage provides context for the next.',
            'steps' => ['Plan', 'Agreement', 'Behaviors', 'Check-ins', 'Review', 'Close'],
            'guides' => [
                'plan' => ['What to do now', 'Set the period and a measurable goal. Then connect team goals and each person’s objectives.', 'Outcome: everyone knows what to achieve and how it will be measured.'],
                'agreements' => ['What to do now', 'The manager submits the plan; their superior reviews it. Once approved, the employee confirms receipt.', 'Outcome: shared objectives and success measures.'],
                'behaviors' => ['What to do now', 'Record observable behaviors. The employee can accept them or request a conversation to adjust them.', 'Outcome: clear expectations for working together.'],
                'checkins' => ['What to do now', 'Record achievements, obstacles, agreements, and a next step with an owner and date. The employee confirms they read it.', 'Outcome: progress documented throughout the period.'],
                'review' => ['What to do now', 'Compare results with objectives, behaviors, and check-ins. Write verifiable facts before proposing a score.', 'Outcome: an evaluation supported by evidence.'],
                'finalization' => ['What to do now', 'Get superior approval, record the meeting and employee response, then assign development actions and close.', 'Outcome: a communicated evaluation with assigned next steps.'],
            ],
        ],
        'fr' => [
            'title' => 'Parcours de performance', 'hint' => 'Suivez ces étapes dans l’ordre. Chaque étape prépare la suivante.',
            'steps' => ['Plan', 'Accord', 'Comportements', 'Suivis', 'Évaluation', 'Clôture'],
            'guides' => [
                'plan' => ['Que faire maintenant', 'Définissez la période et un objectif mesurable. Reliez ensuite les objectifs de l’équipe et de chaque personne.', 'Résultat : chacun connaît ses objectifs et leur mesure.'],
                'agreements' => ['Que faire maintenant', 'Le responsable présente le plan ; son supérieur le valide, puis le salarié confirme sa réception.', 'Résultat : des objectifs et des critères partagés.'],
                'behaviors' => ['Que faire maintenant', 'Décrivez des comportements observables. Le salarié peut les accepter ou demander un échange.', 'Résultat : des attentes claires pour travailler ensemble.'],
                'checkins' => ['Que faire maintenant', 'Consignez les réussites, obstacles, accords et une prochaine étape avec responsable et date.', 'Résultat : un suivi documenté pendant la période.'],
                'review' => ['Que faire maintenant', 'Comparez les résultats aux objectifs, comportements et suivis. Notez les faits avant de proposer une note.', 'Résultat : une évaluation fondée sur des preuves.'],
                'finalization' => ['Que faire maintenant', 'Obtenez la validation, consignez la réunion et la réponse du salarié, puis les actions de développement.', 'Résultat : une évaluation communiquée et des suites attribuées.'],
            ],
        ],
    ];
    $words = $copy[$locale] ?? $copy['es'];
    $label = static function (...$path) use ($copy, $locale) {
        $attrs = '';
        foreach ($copy as $lang => $value) {
            foreach ($path as $key) $value = $value[$key];
            $attrs .= ' data-locale-text-'.$lang.'="'.e($value).'"';
            if ($lang === $locale) $text = $value;
        }
        return '<span'.$attrs.'>'.e($text ?? $value).'</span>';
    };
    $keys = ['plan', 'agreements', 'behaviors', 'checkins', 'review', 'finalization'];
    $urls = [
        'performance-plan.php', 'performance-agreements.php', 'performance-behaviors.php',
        'performance-checkins.php', 'evaluations.php', 'evaluations.php',
    ];
    echo '<section class="performance-flow" data-pm-label="audit.flow" aria-label="'.e($words['title']).'"><div class="performance-flow-head"><strong>'.$label('title').'</strong><span>'.$label('hint').'</span></div><nav class="performance-flow-steps">';
    foreach ($keys as $index => $key) {
        $url = $urls[$index];
        if ($cycleId && $index < 4) $url .= '?cycle='.$cycleId;
        if ($evaluationId && $index === 4) $url = 'evaluation-review.php?id='.$evaluationId;
        if ($evaluationId && $index === 5) $url = 'evaluation-finalization.php?id='.$evaluationId;
        $selected = $key === $current;
        echo '<a class="performance-flow-step'.($selected?' is-current':'').'" href="'.e($url).'"'.($selected?' aria-current="step"':'').'><b>'.sprintf('%02d',$index+1).'</b><span>'.$label('steps', $index).'</span></a>';
    }
    echo '</nav><div class="performance-flow-guide"><span class="performance-flow-icon" aria-hidden="true">→</span><div><strong>'.$label('guides', $current, 0).'</strong><p>'.$label('guides', $current, 1).'</p><small>'.$label('guides', $current, 2).'</small></div></div></section>';
}
