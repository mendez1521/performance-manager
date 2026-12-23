<?php
require_once __DIR__.'/../includes/boot.php';
require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit; }
require_scope(csrf_verify());
$id = (int)($_POST['assignment_id'] ?? 0);
require_scope(user_has_assignment($id));
$_SESSION['active_assignment_id'] = $id;
audit('assignment.switch_context','#'.$id);
redirect('dashboard.php');
