<?php
/** Cierra la sesión y redirige a la landing. Requiere POST + CSRF. */
require_once __DIR__ . '/../includes/boot.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('index.php');
}
require_csrf();
audit('logout');
logout();
redirect('index.php');