<?php
/**
 * Cierra la sesión actual y redirige al login para iniciar con otra cuenta.
 * (Equivalente a "cambiar de cuenta".) Requiere POST + CSRF.
 */
require_once __DIR__ . '/../includes/boot.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('login.php');
}
require_csrf();
audit('switch_account');
logout();
redirect('login.php');