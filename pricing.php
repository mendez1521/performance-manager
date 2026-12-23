<?php
/**
 * Los planes ya no se publican: el precio se acuerda al contactarnos.
 * Mantenemos esta ruta redirigiendo a la solicitud de informacion.
 */
require_once __DIR__ . '/includes/boot.php';

header('Location: solicitar-informacion.php');
exit;
