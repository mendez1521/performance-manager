<?php
/** Ruta retirada: los pagos se acuerdan fuera de la plataforma. */
http_response_code(410);
header('Content-Type: text/plain; charset=UTF-8');
exit('La gestión de pagos no está disponible en esta plataforma.');