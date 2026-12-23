<?php
/** Comprobación de lectura del formulario público y catálogo de ubicaciones. */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/boot.php';
$countries = request_country_options();
if (!in_array('República Dominicana', $countries, true) || count($countries) < 100) {
    fwrite(STDERR, "FAIL: catálogo de países incompleto\n"); exit(1);
}
ob_start();
require __DIR__ . '/../solicitar-informacion.php';
$html = ob_get_clean();
foreach (['name="country"', 'name="sector"', 'company-map-canvas', 'company-sector-choice', 'data-country="DO"', 'const picker = document.querySelector'] as $expected) {
    if (!str_contains($html, $expected)) {
        fwrite(STDERR, "FAIL: falta $expected en la solicitud\n"); exit(1);
    }
}
echo "PASS: solicitud con mapa, países y sector (" . count($countries) . " países)\n";
