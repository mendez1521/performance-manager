<?php
/**
 * Ruta historica de "Solicitar informacion".
 *
 * El formulario completo vive ahora en `solicitar-informacion.php`. Esta ruta
 * se conserva para que enlaces antiguos (o marcadores) sigan funcionando y
 * no se rompan; no hay un segundo formulario que mantener.
 */
require_once __DIR__ . '/includes/boot.php';

header('Location: solicitar-informacion.php');
exit;
