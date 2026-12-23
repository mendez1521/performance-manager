<?php
/**
 * Vista imprimible para exportar el "Reporte individual de mejora" a PDF.
 * Recibe: $eImp (resultado de employee_improvement_report()),
 *         $eImpEmployeeName, $eCompanyName.
 */
$ename = $eImpEmployeeName ?? 'Empleado';
$eCompanyName = $eCompanyName ?? 'Mi empresa';
?>
<!DOCTYPE html>
<html lang="<?= e(app_locale()) ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e(pm_system_label("Reporte de mejora")) ?> — <?= htmlspecialchars($ename) ?></title>
<style>
  :root { --report-accent: <?= htmlspecialchars($eReportColor ?? '#0a2f59', ENT_QUOTES, 'UTF-8') ?>; }
  * { margin:0; padding:0; box-sizing:border-box; }
  body { font-family:'Segoe UI', Tahoma, Arial, sans-serif; color:#0f172a; font-size:13px; padding:40px; }
  .header { display:flex; justify-content:space-between; align-items:flex-start; border-bottom:2px solid var(--report-accent); padding-bottom:14px; margin-bottom:24px; }
  .header h1 { font-size:20px; color:#1e293b; }
  .header .sub { color:#64748b; margin-top:4px; }
  .brand { color:var(--report-accent); font-weight:800; font-size:15px; }
  .company-logo { max-width:180px; max-height:68px; object-fit:contain; margin-bottom:10px; }
  .employee-photo { width:80px; height:80px; border-radius:14px; object-fit:cover; border:1px solid #e2e8f0; margin-left:16px; }
  .report-toolbar { display:flex; gap:10px; margin-bottom:20px; }
  .report-toolbar a, .report-toolbar button { border:1px solid var(--report-accent); border-radius:8px; background:#ffffff; color:var(--report-accent); padding:9px 14px; font:600 13px Arial,sans-serif; cursor:pointer; text-decoration:none; }
  .identity-details { margin-top:7px; color:#475569; line-height:1.5; }
  @media print { .report-toolbar { display:none; } body { padding:20px; } }
  h2 { font-size:14px; color:var(--report-accent); margin:22px 0 10px; text-transform:uppercase; letter-spacing:.4px; }
  table { width:100%; border-collapse:collapse; margin-top:6px; }
  th, td { text-align:left; padding:8px 10px; border-bottom:1px solid #e2e8f0; vertical-align:top; }
  th { background:#f1f5f9; font-weight:700; color:#334155; }
  .grid { display:grid; grid-template-columns:1fr 1fr; gap:16px; margin-top:6px; }
  .kpi { background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; padding:12px 14px; }
  .kpi .val { font-size:18px; font-weight:800; color:var(--report-accent); }
  .kpi .lbl { color:#64748b; font-size:11px; margin-top:2px; }
  .area { display:flex; gap:10px; align-items:flex-start; margin-top:8px; padding:8px 0; border-bottom:1px solid #eef2f7; }
  .area .p { background:#dbeafe; color:var(--report-accent); font-weight:800; border-radius:999px; min-width:22px; text-align:center; padding:2px 6px; font-size:12px; }
  .area .t { font-weight:600; }
  .area .d { color:#64748b; font-size:12px; white-space:pre-line; }
  .strength { margin-top:6px; padding-left:2px; }
  .strength li { margin-bottom:4px; }
  small { color:#94a3b8; }
</style>
</head>
<body>
  <div class="report-toolbar"><a href="<?= htmlspecialchars($eBackUrl ?? 'reports.php?vista=individual', ENT_QUOTES, 'UTF-8') ?>"><?= e(pm_text('report.return')) ?></a><button type="button" onclick="window.print()"><?= e(pm_text('report.print')) ?></button></div>
  <div class="header">
    <div>
      <?php if (!empty($eCompanyLogo)): ?><img class="company-logo" src="<?= htmlspecialchars($eCompanyLogo, ENT_QUOTES, 'UTF-8') ?>" alt="Logo de <?= htmlspecialchars($eCompanyName, ENT_QUOTES, 'UTF-8') ?>"><?php endif; ?>
      <div class="brand">Performance<span style="font-weight:400">Manager</span></div>
      <h1>Reporte individual de mejora: <span translate="no"><?= htmlspecialchars($ename) ?></span></h1>
      <div class="sub"><span translate="no"><?= htmlspecialchars($eCompanyName) ?></span> · Generado el <?= date('d/m/Y H:i') ?></div>
      <div class="identity-details"><?= htmlspecialchars($eImp['employee']['position'] ?: 'Sin puesto') ?> · <?= htmlspecialchars($eImp['employee']['dept'] ?: 'Sin departamento') ?><br><?= htmlspecialchars($eImp['employee']['email'] ?? '') ?><?= !empty($eImp['employee']['hired_at']) ? ' · Ingreso: ' . htmlspecialchars((string)$eImp['employee']['hired_at']) : '' ?></div>
    </div>
    <?php if (!empty($eImp['employee']['avatar'])): ?><img class="employee-photo" src="<?= htmlspecialchars($eImp['employee']['avatar'], ENT_QUOTES, 'UTF-8') ?>" alt="Foto de <?= htmlspecialchars($ename, ENT_QUOTES, 'UTF-8') ?>"><?php endif; ?>
  </div>

  <h2 data-pm-key="ui.key_metrics"><?= e(pm_text('ui.key_metrics')) ?></h2>
  <?php $m = $eImp['metrics']; ?>
  <div class="grid">
    <?php if (!empty($eEmpScore)): ?>
      <div class="kpi"><div class="val"><?= number_format((float)$eEmpScore['total'],1) ?></div><div class="lbl">Puntaje / <?= (int)$eEmpScore['max_score'] ?></div></div>
    <?php endif; ?>
    <div class="kpi"><div class="val"><?= $m['eval_avg'] !== null ? $m['eval_avg'] : '—' ?></div><div class="lbl">Promedio de evaluaciones</div></div>
    <div class="kpi"><div class="val"><?= $m['competency_avg'] !== null ? $m['competency_avg'] : '—' ?></div><div class="lbl">Promedio de competencias</div></div>
    <?php if (!empty($m['deliverables'])): ?>
      <div class="kpi"><div class="val"><?= $m['deliverables']['rechazados'] ?></div><div class="lbl">Entregables rechazados</div></div>
      <div class="kpi"><div class="val"><?= $m['deliverables']['retrasos'] ?></div><div class="lbl">Entregas con retraso</div></div>
    <?php endif; ?>
  </div>

  <?php $rt = $eReportType ?? 'todo'; ?>
  <?php if ($rt === 'todo' || $rt === 'tareas'): ?>
    <h2>Tareas (<?= count($eEmpTasks ?? []) ?>)</h2>
    <table>
      <tr><th data-pm-key="ui.title"><?= e(pm_text('ui.title')) ?></th><th data-pm-key="ui.status"><?= e(pm_text('ui.status')) ?></th><th data-pm-key="ui.priority"><?= e(pm_text('ui.priority')) ?></th><th data-pm-key="ui.deadline"><?= e(pm_text('ui.deadline')) ?></th></tr>
      <?php foreach (($eEmpTasks ?? []) as $t): ?>
        <tr><td><span translate="no"><?= htmlspecialchars($t['title']) ?></span></td><td translate="no"><?= e(report_export_label($t['status'])) ?></td><td><?= e(report_export_label($t['priority'])) ?></td><td><?= $t['due_date'] ?></td></tr>
      <?php endforeach; ?>
    </table>
  <?php endif; ?>

  <?php if ($rt === 'todo' || $rt === 'objetivos'): ?>
    <h2>Objetivos (<?= count($eEmpObjectives ?? []) ?>)</h2>
    <table>
      <tr><th data-pm-key="ui.title"><?= e(pm_text('ui.title')) ?></th><th data-pm-key="ui.status"><?= e(pm_text('ui.status')) ?></th><th data-pm-key="ui.progress"><?= e(pm_text('ui.progress')) ?></th><th data-pm-key="ui.deadline"><?= e(pm_text('ui.deadline')) ?></th></tr>
      <?php foreach (($eEmpObjectives ?? []) as $o): ?>
        <tr><td><span translate="no"><?= htmlspecialchars($o['title']) ?></span></td><td translate="no"><?= e(report_export_label($o['status'])) ?></td><td><?= (float)$o['progress'] ?>%</td><td><?= $o['due_date'] ?></td></tr>
      <?php endforeach; ?>
    </table>
  <?php endif; ?>

  <?php if ($rt === 'todo' || $rt === 'entregables'): ?>
    <h2>Entregables (<?= count($eEmpDeliverables ?? []) ?>)</h2>
    <table>
      <tr><th data-pm-key="ui.title"><?= e(pm_text('ui.title')) ?></th><th data-pm-key="ui.status"><?= e(pm_text('ui.status')) ?></th><th data-pm-key="ui.deadline"><?= e(pm_text('ui.deadline')) ?></th><th data-pm-key="ui.submission"><?= e(pm_text('ui.submission')) ?></th><th data-pm-key="ui.delay"><?= e(pm_text('ui.delay')) ?></th></tr>
      <?php foreach (($eEmpDeliverables ?? []) as $d): ?>
        <tr><td><span translate="no"><?= htmlspecialchars($d['title']) ?></span></td><td translate="no"><?= e(report_export_label($d['status'])) ?></td><td><?= $d['due_date'] ?></td><td><?= $d['delivered_at'] ?></td><td><?= $d['response_days'] ?></td></tr>
      <?php endforeach; ?>
    </table>
  <?php endif; ?>

  <h2 data-pm-key="ui.areas_for_improvement"><?= e(pm_text('ui.areas_for_improvement')) ?></h2>
  <?php foreach ($eImp['suggestions'] as $s): ?>
    <div class="area">
      <span class="p"><?= (int)$s['priority'] ?></span>
      <div>
        <div class="t"><?= htmlspecialchars($s['text']) ?></div>
        <div class="d"><?= htmlspecialchars($s['detail']) ?></div>
      </div>
    </div>
  <?php endforeach; ?>

  <?php if ($eImp['strengths']): ?>
    <h2 data-pm-key="ui.identified_strengths"><?= e(pm_text('ui.identified_strengths')) ?></h2>
    <ul class="strength">
      <?php foreach ($eImp['strengths'] as $st): ?>
        <li><?= htmlspecialchars($st) ?></li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>

<script>window.APP_LOCALE = <?= json_encode(app_locale()) ?>;</script>
<script src="js/i18n.js?v=<?= substr(md5_file(__DIR__ . '/../js/i18n.js'), 0, 12) ?>"></script>
</body>
</html>
