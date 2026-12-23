<?php
/** Gráficas accesibles del tablero: datos calculados en dashboard.php. */
$taskChartLabels = [
    'pendiente' => 'Pendientes',
    'en_progreso' => 'En progreso',
    'en_revision' => 'En revisión',
    'completada' => 'Completadas',
];
$taskChartColors = [
    'pendiente' => '#f59e0b',
    'en_progreso' => 'var(--primary)',
    'en_revision' => 'var(--purple)',
    'completada' => '#16a34a',
];
$taskChartPct = [];
foreach ($taskChartCounts as $status => $count) {
    $taskChartPct[$status] = $taskChartTotal ? $count / $taskChartTotal * 100 : 0;
}
$taskChartA = $taskChartPct['pendiente'];
$taskChartB = $taskChartA + $taskChartPct['en_progreso'];
$taskChartC = $taskChartB + $taskChartPct['en_revision'];
?>
<section class="dashboard-visuals" aria-label="Gráficas del Dashboard">
  <div class="card dashboard-visual-card">
    <div class="dashboard-visual-heading">
      <div><span class="dashboard-visual-eyebrow">EVALUACIONES</span><h3>Rendimiento por período</h3><p>Promedio de evaluaciones completadas, sobre 100 puntos.</p></div>
      <span class="dashboard-visual-period"><?= e($periodLabel) ?></span>
    </div>
    <?php if ($scoreByPeriod): ?>
      <div class="dashboard-visual-score"><strong><?= $avgScore === null ? '—' : number_format((float)$avgScore, 1) ?></strong><span>promedio<?= $period === '' ? ' general' : ' del período' ?></span></div>
      <div class="dashboard-period-chart" role="list" aria-label="Promedios por período">
        <?php foreach ($scoreByPeriod as $point): $value = max(0, min(100, (float)$point['score'])); ?>
          <div class="dashboard-period-row" role="listitem">
            <span class="dashboard-period-label" title="<?= e($point['period'] ?? 'Sin período') ?>"><?= e($point['period'] ?? 'Sin período') ?></span>
            <div class="dashboard-period-track" aria-hidden="true"><span style="width:<?= $value ?>%"></span></div>
            <strong><?= number_format((float)$point['score'], 1) ?></strong>
          </div>
        <?php endforeach; ?>
      </div>
      <div class="dashboard-chart-axis" aria-hidden="true"><span>0</span><span>25</span><span>50</span><span>75</span><span>100</span></div>
    <?php else: ?>
      <div class="dashboard-visual-empty"><i data-lucide="chart-no-axes-combined"></i><strong>Sin evaluaciones completadas</strong><span>Cuando haya resultados, aparecerán aquí por período.</span></div>
    <?php endif; ?>
  </div>
  <div class="card dashboard-visual-card dashboard-task-visual">
    <div class="dashboard-visual-heading">
      <div><span class="dashboard-visual-eyebrow">TAREAS</span><h3>Estado del trabajo</h3><p>Distribución de todas las tareas según su estado actual.</p></div>
    </div>
    <?php if ($taskChartTotal): ?>
      <div class="dashboard-task-chart">
        <div class="dashboard-task-donut" style="--task-a:<?= $taskChartA ?>%;--task-b:<?= $taskChartB ?>%;--task-c:<?= $taskChartC ?>%" role="img" aria-label="<?= e('Total ' . $taskChartTotal . ' tareas; ' . implode(', ', array_map(fn($status) => $taskChartLabels[$status] . ' ' . $taskChartCounts[$status], array_keys($taskChartCounts)))) ?>">
          <div class="dashboard-task-donut-center"><strong><?= $taskChartTotal ?></strong><span>tareas</span></div>
        </div>
        <div class="dashboard-task-legend">
          <?php foreach ($taskChartCounts as $status => $count): ?>
            <div class="dashboard-task-legend-row"><span class="dashboard-task-dot" style="background:<?= $taskChartColors[$status] ?>"></span><span><?= e($taskChartLabels[$status]) ?></span><strong><?= $count ?></strong></div>
          <?php endforeach; ?>
        </div>
      </div>
    <?php else: ?>
      <div class="dashboard-visual-empty"><i data-lucide="list-checks"></i><strong>Sin tareas todavía</strong><span>La distribución aparecerá al crear tareas.</span></div>
    <?php endif; ?>
  </div>
</section>
