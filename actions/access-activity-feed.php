<?php
require_once __DIR__ . '/../includes/boot.php';
require_login();
$viewer = current_user();
$isProvider = (int)$viewer['is_super_admin'] === 1;
require_scope($isProvider || (company_wide_scope() && can('usuarios.ver')));
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, private');
if (!access_activity_ready()) { http_response_code(503); echo json_encode(['error'=>'Registro no disponible']); exit; }
$companyId = $isProvider ? max(0,(int)($_GET['company_id'] ?? 0)) : current_company_id();
session_write_close();
if ($isProvider && $companyId && !Database::value('SELECT id FROM companies WHERE id=?', [$companyId])) $companyId=0;
$where = $companyId ? 's.company_id=?' : '1=1';
$rows = Database::query("SELECT s.id,s.started_at,s.last_seen_at,s.ended_at,u.name AS user_name,u.email,c.name AS company_name,
    TIMESTAMPDIFF(SECOND,s.started_at,COALESCE(s.ended_at,s.last_seen_at)) AS duration_seconds,
    TIMESTAMPDIFF(SECOND,s.started_at,NOW()) AS live_seconds,
    CASE WHEN s.ended_at IS NULL AND s.last_seen_at >= DATE_SUB(NOW(), INTERVAL 5 MINUTE) THEN 1 ELSE 0 END AS online
    FROM user_access_sessions s JOIN users u ON u.id=s.user_id LEFT JOIN companies c ON c.id=s.company_id
    WHERE $where ORDER BY s.started_at DESC LIMIT 150", $companyId ? [$companyId] : []);
$online = 0;
foreach ($rows as &$row) {
    $row['online'] = (int)$row['online'];
    $row['duration_seconds'] = max(0,(int)$row['duration_seconds']);
    $row['live_seconds'] = max(0,(int)$row['live_seconds']);
    $online += $row['online'];
    foreach (['started_at','last_seen_at','ended_at'] as $key) {
        $row[$key . '_label'] = $row[$key] ? fecha($row[$key],'d M Y H:i') : '—';
    }
}
unset($row);
echo json_encode(['online'=>$online,'total'=>count($rows),'sessions'=>$rows,'provider'=>$isProvider],JSON_UNESCAPED_UNICODE);
