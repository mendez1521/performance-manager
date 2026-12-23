<?php
require_once __DIR__.'/../includes/boot.php';
require_login();
require_once __DIR__.'/../includes/work_translation.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !is_string($_POST['csrf_token'] ?? null) || !csrf_verify()) {
    http_response_code(403);
    exit;
}
$target = $_POST['target'] ?? '';
$texts = $_POST['texts'] ?? null;
if (!in_array($target, ['es','en','fr'], true) || !is_array($texts) || !$texts || count($texts)>24
    || array_keys($texts)!==range(0,count($texts)-1)
    || array_filter($texts, static fn($s)=>!is_string($s) || trim($s)==='' || strlen($s)>8000)
    || strlen(implode('', $texts))>8000) {
    http_response_code(422);
    exit;
}
$now = time();
$calls = array_filter($_SESSION['pm_translation_calls'] ?? [], static fn($t)=>$t>$now-60);
if (count($calls)>=20) {
    http_response_code(429);
    exit;
}
$calls[] = $now;
$_SESSION['pm_translation_calls'] = $calls;
session_write_close();
try {
    echo json_encode(['texts'=>pm_translate_work($texts,$target)], JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    http_response_code(503);
    echo '{"error":"translation_unavailable"}';
}
