<?php
require_once __DIR__ . '/../includes/boot.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_verify()) { http_response_code(403); exit; }
require_login();
// Release the PHP session lock immediately; frequent background pings should not
// queue navigation or other requests from the same user.
session_write_close();
http_response_code(204);
