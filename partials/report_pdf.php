<?php
/**
 * Vista imprimible para exportar el reporte a PDF (Ctrl+P → Guardar como PDF).
 * Recibe variables: $eCompanyName, $eDeptAvg, $eTaskDone/Pending/Progress,
 * $eObjTotal/Done/Risk/Pending/Pct, $eAvgResp, $eTop, $eDist.
 */
$pdf_title = pm_system_label('Reporte de rendimiento') . ' — ' . $eCompanyName;
?>
<!DOCTYPE html>
<html lang="<?= e(app_locale()) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= htmlspecialchars($pdf_title) ?></title>
<style>
  :root { --report-accent: <?= htmlspecialchars($eReportColor ?? '#0a2f59', ENT_QUOTES, 'UTF-8') ?>; }
  * { margin:0; padding:0; box-sizing:border-box; }
  body { font-family:'Segoe UI', Tahoma, Arial, sans-serif; color:#0f172a; font-size:13px; padding:40px; }
  .header { display:flex; justify-content:space-between; align-items:flex-start; border-bottom:2px solid var(--report-accent); padding-bottom:14px; margin-bottom:24px; }
  .header h1 { font-size:20px; color:#1e293b; }
  .header .sub { color:#64748b; margin-top:4px; }
  .brand { color:var(--report-accent); font-weight:800; font-size:15px; }
  .company-logo { max-width:180px; max-height:68px; object-fit:contain; margin-bottom:10px; }
  .report-toolbar { display:flex; gap:10px; margin-bottom:20px; }
  .report-toolbar a, .report-toolbar button { border:1px solid var(--report-accent); border-radius:8px; background:#ffffff; color:var(--report-accent); padding:9px 14px; font:600 13px Arial,sans-serif; cursor:pointer; text-decoration:none; }
  @media print { .report-toolbar { display:none; } body { padding:20px; } }
  h2 { font-size:14px; color:var(--report-accent); margin:22px 0 10px; text-transform:uppercase; letter-spacing:.4px; }
  table { width:100%; border-collapse:collapse; margin-top:6px; }
  th, td { text-align:left; padding:8px 10px; border-bottom:1px solid #e2e8f0; }
  th { background:#f1f5f9; font-weight:700; color:#334155; }
  .grid { display:grid; grid-template-columns:1fr 1fr; gap:16px; margin-top:6px; }
  .kpi { background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:12px 14px; }
  .kpi .val { font-size:18px; font-weight:800; color:var(--report-accent); }
  .kpi .lbl { color:#64748b; font-size:11px; margin-top:2px; }
  small { color:#94a3b8; }
</style>
</head>
<body>
  <div class="report-toolbar"><a href="<?= htmlspecialchars($eBackUrl ?? 'reports.php', ENT_QUOTES, 'UTF-8') ?>"><?= e(pm_text('report.return')) ?></a><button type="button" onclick="window.print()"><?= e(pm_text('report.print')) ?></button></div>
  <div class="header">
    <div>
      <?php if (!empty($eCompanyLogo)): ?><img class="company-logo" src="<?= htmlspecialchars($eCompanyLogo, ENT_QUOTES, 'UTF-8') ?>" alt="Logo de <?= htmlspecialchars($eCompanyName, ENT_QUOTES, 'UTF-8') ?>"><?php endif; ?>
      <div class="brand">Performance<span style="font-weight:400">Manager</span></div>
      <h1>Reporte de rendimiento<?= !empty($eDepartmentName) ? ' · ' . htmlspecialchars($eDepartmentName, ENT_QUOTES, 'UTF-8') : '' ?></h1>
      <div class="sub"><span translate="no"><?= htmlspecialchars($eCompanyName) ?></span> · Generado el <?= date('d/m/Y H:i') ?></div>
      <?php if (!empty($eDateRange)): ?><div class="sub">Rango: <?= htmlspecialchars($eDateRange, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
    </div>
  </div>

  <h2 data-pm-key="ui.performance_by_department"><?= e(pm_text('ui.performance_by_department')) ?></h2>
  <?php if ($eDeptAvg): ?>
  <table>
    <thead><tr><th data-pm-key="ui.department"><?= e(pm_text('ui.department')) ?></th><th data-pm-key="ui.average"><?= e(pm_text('ui.average')) ?></th></tr></thead>
    <tbody>
      <?php foreach ($eDeptAvg as $d): ?>
        <tr><td><?= htmlspecialchars(pm_department_label((string)$d['dept'],app_locale())) ?></td><td><?= (float)$d['avg_score'] ?></td></tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  <?php else: ?>
    <p><small data-pm-key="ui.no_evaluation_data_by_department"><?= e(pm_text('ui.no_evaluation_data_by_department')) ?></small></p>
  <?php endif; ?>

  <h2 data-pm-key="ui.activity_summary"><?= e(pm_text('ui.activity_summary')) ?></h2>
  <div class="grid">
    <div class="kpi"><div class="val"><?= $eTaskDone ?> / <?= $eTaskTotal ?></div><div class="lbl">Tareas completadas / total</div></div>
    <div class="kpi"><div class="val"><?= $eTaskPending ?></div><div class="lbl">Tareas pendientes</div></div>
    <div class="kpi"><div class="val"><?= $eTaskProgress ?></div><div class="lbl">Tareas en progreso</div></div>
    <div class="kpi"><div class="val"><?= $eObjPct ?>%</div><div class="lbl">Objetivos completados</div></div>
    <div class="kpi"><div class="val"><?= $eAvgResp !== null ? e($eAvgResp) : '—' ?></div><div class="lbl">Días promedio de retraso</div></div>
    <div class="kpi"><div class="val"><?= $eObjTotal ?></div><div class="lbl">Total de objetivos</div></div>
  </div>

  <h2 data-pm-key="ui.objective_completion"><?= e(pm_text('ui.objective_completion')) ?></h2>
  <table>
    <thead><tr><th data-pm-key="ui.status"><?= e(pm_text('ui.status')) ?></th><th data-pm-key="ui.count"><?= e(pm_text('ui.count')) ?></th></tr></thead>
    <tbody>
      <tr><td>Completados</td><td><?= $eObjDone ?></td></tr>
      <tr><td>En riesgo</td><td><?= $eObjRisk ?></td></tr>
      <tr><td>Pendientes</td><td><?= $eObjPending ?></td></tr>
    </tbody>
  </table>

  <h2>Top performers</h2>
  <?php if ($eTop): ?>
  <table>
    <thead><tr><th>#</th><th data-pm-key="ui.employee_2"><?= e(pm_text('ui.employee_2')) ?></th><th data-pm-key="ui.department"><?= e(pm_text('ui.department')) ?></th><th data-pm-key="ui.score"><?= e(pm_text('ui.score')) ?></th></tr></thead>
    <tbody>
      <?php foreach ($eTop as $i => $t): ?>
        <tr>
          <td><?= $i + 1 ?></td>
          <td><span translate="no"><?= htmlspecialchars($t['employee_name']) ?></span></td>
          <td<?= pm_department_attrs($t['department_name'] ?? null) ?>><?= htmlspecialchars($t['department_name'] ?: '—') ?></td>
          <td><?= (float)$t['score'] ?></td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  <?php else: ?>
    <p><small data-pm-key="ui.no_completed_evaluations_yet"><?= e(pm_text('ui.no_completed_evaluations_yet')) ?></small></p>
  <?php endif; ?>

<script>window.APP_LOCALE = <?= json_encode(app_locale()) ?>;</script>
<script src="js/i18n.js?v=<?= substr(md5_file(__DIR__ . '/../js/i18n.js'), 0, 12) ?>"></script>
</body>
</html>
