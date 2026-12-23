<?php
/**
 * La antigua página de Comunidad fue reemplazada por el módulo
 * "Noticias y Comunicados" (noticias.php + noticia.php). Se mantiene
 * como redirección para no dejar enlaces rotos.
 */
require_once __DIR__ . '/includes/boot.php';
redirect('noticias.php');