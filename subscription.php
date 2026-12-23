<?php
/** El acuerdo comercial y el acceso se gestionan manualmente por el proveedor. */
require_once __DIR__ . '/includes/boot.php';
require_super_admin();
redirect('saas-admin.php');
