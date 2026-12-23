<?php
/**
 * Iconos SVG dibujados a mano para toda la aplicación.
 * Provee: $icons (mapa nombre => svg) y la función global icon($name, $cls='').
 * Los SVGs usan stroke="currentColor" para heredar el color del contenedor.
 */

if (isset($GLOBALS['__icons_loaded'])) {
    return;
}
$GLOBALS['__icons_loaded'] = true;

$icon_svg = function ($body) {
    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" '
         . 'stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $body . '</svg>';
};

$GLOBALS['icons'] = [
    'dashboard'      => $icon_svg('<rect x="3" y="3" width="7" height="8" rx="1.5"/><rect x="14" y="3" width="7" height="5" rx="1.5"/><rect x="14" y="12" width="7" height="9" rx="1.5"/><rect x="3" y="15" width="7" height="6" rx="1.5"/>'),
    'notifications'  => $icon_svg('<path d="M18 9a6 6 0 0 0-12 0c0 5-2 6-2 6h16s-2-1-2-6"/><path d="M13.7 20a2 2 0 0 1-3.4 0"/><circle cx="18" cy="5" r="2.2" fill="currentColor" stroke="none"/>'),
    'bell'           => $icon_svg('<path d="M18 9a6 6 0 0 0-12 0c0 5-2 6-2 6h16s-2-1-2-6"/><path d="M13.7 20a2 2 0 0 1-3.4 0"/><circle cx="18" cy="5" r="2.2" fill="currentColor" stroke="none"/>'),
    'organization'   => $icon_svg('<rect x="3" y="3" width="7" height="5" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><path d="M6.5 8v3h5v3"/><rect x="3" y="14" width="7" height="7" rx="1"/><path d="M17.5 8v4h-3.5"/><rect x="14" y="14" width="7" height="7" rx="1"/>'),
    'departments'    => $icon_svg('<path d="M12 3v4"/><path d="M5 4.5 12 9l7-4.5"/><path d="m4 12 8 4.5L20 12"/><path d="m4 19 8 4.5L20 19"/><path d="M20 4.5V12"/><path d="M4 4.5V12"/>'),
    'positions'      => $icon_svg('<rect x="3.5" y="6" width="17" height="13" rx="2"/><path d="M3.5 10.5h17"/><path d="M9.5 6v13"/><path d="m6.5 9 .8.8"/><path d="m13.5 9 .8.8"/><path d="m19.6 13 2.4 1.5v2.6l-2.4 1.5-2.4-1.5v-2.6z"/>'),
    'employees'      => $icon_svg('<circle cx="9" cy="8" r="3.2"/><path d="M3.5 20c.4-3.6 2.6-5.5 5.5-5.5s5.1 1.9 5.5 5.5"/><path d="M16 5.2a3.2 3.2 0 0 1 0 5.6"/><path d="M17.4 14.6c2 .8 3.1 2.5 3.4 4.6"/>'),
    'users'          => $icon_svg('<circle cx="9" cy="8" r="3.2"/><path d="M3.5 20c.4-3.6 2.6-5.5 5.5-5.5s5.1 1.9 5.5 5.5"/><circle cx="17" cy="9" r="2.6"/><path d="M20.5 19.5c-.4-2.6-1.9-4-4-4-.7 0-1.4.2-2 .5"/><path d="M15.6 12.6a3.7 3.7 0 0 0-1-4.9"/>'),
    'tasks'          => $icon_svg('<path d="M4 5.5 6 8l4-5"/><rect x="12" y="3.5" width="8.5" height="2.5" rx="1.2"/><path d="M4 12l2 2.5 4-5"/><rect x="12" y="10.7" width="8.5" height="2.5" rx="1.2"/><path d="M4 18.5 6 21l4-5"/><rect x="12" y="18" width="8.5" height="2.5" rx="1.2"/>'),
    'objectives'     => $icon_svg('<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5.3"/><circle cx="12" cy="12" r="1.6" fill="currentColor" stroke="none"/><path d="M12 1.5v3"/><path d="M12 8v3"/><path d="M12 14v3"/><path d="M12 19.5v2.5"/><path d="M1.5 12h3"/><path d="M8 12h3"/><path d="M14 12h3"/>'),
    'evaluations'    => $icon_svg('<path d="M4 20V4"/><path d="M20 20H4"/><rect x="7" y="11" width="2.6" height="6" rx=".8"/><rect x="11" y="7" width="2.6" height="10" rx=".8"/><rect x="15" y="4" width="2.6" height="6" rx=".8"/>'),
    'competencies'   => $icon_svg('<circle cx="12" cy="12" r="3.4"/><path d="M12 3.5v2.2"/><path d="M12 18.3v2.2"/><path d="M3.5 12h2.2"/><path d="M18.3 12h2.2"/><path d="m5.6 5.6 1.6 1.6"/><path d="m16.8 16.8 1.6 1.6"/><path d="m18.4 5.6-1.6 1.6"/><path d="m7.2 16.8-1.6 1.6"/>'),
    'deliverables'   => $icon_svg('<path d="M12 3.5 4.5 7v7c0 3.5 3.2 6.3 7.5 6.2 4.3 0 7.5-2.7 7.5-6.2V7z"/><path d="M3.8 8 12 12l8.2-4"/><path d="M12 12v8.5"/>'),
    'reports'        => $icon_svg('<path d="M4 20h16"/><path d="m5 15 4-5 3.5 3L18 6"/><path d="M15 6h3v3"/>'),
    'conversations'  => $icon_svg('<path d="M12 3.5c-4.5 0-8 3-8 6.8 0 2 1.1 3.8 2.8 5l-.8 3.2 3.4-1.7c.8.2 1.7.4 2.6.4 4.5 0 8-2.9 8-6.9S16.5 3.5 12 3.5z"/><circle cx="8.5" cy="10" r="1" fill="currentColor" stroke="none"/><circle cx="12" cy="10" r="1" fill="currentColor" stroke="none"/><circle cx="15.5" cy="10" r="1" fill="currentColor" stroke="none"/>'),
    'users_cog'      => $icon_svg('<circle cx="9" cy="8" r="3.2"/><path d="M3.5 20c.4-3.6 2.6-5.5 5.5-5.5s5.1 1.9 5.5 5.5"/><circle cx="17" cy="9" r="2.6"/><path d="M20.5 19.5c-.4-2.6-1.9-4-4-4-.7 0-1.4.2-2 .5"/><path d="M15.6 12.6a3.7 3.7 0 0 0-1-4.9"/>'),
    'roles'          => $icon_svg('<path d="M12 3 5 6v5c0 4.4 3 7.7 7 9 4-1.3 7-4.6 7-9V6z"/><path d="m9 12 2.2 2.2L15.5 9.8"/>'),
    'permissions'    => $icon_svg('<circle cx="8" cy="14" r="4.2"/><path d="m11.2 11 6.8-6.8"/><rect x="15" y="1.8" width="7" height="4" rx="1" transform="rotate(45 18.5 3.8)"/>'),
    'subscription'   => $icon_svg('<rect x="2.5" y="5.5" width="19" height="13" rx="2.5"/><path d="M2.5 10h19"/><rect x="14" y="13" width="4" height="2.6" rx="1" fill="currentColor" stroke="none"/>'),
    'settings'       => $icon_svg('<circle cx="12" cy="12" r="3.1"/><path d="M12 2.8v2.6M12 18.6v2.6M2.8 12h2.6M18.6 12h2.6M5.5 5.5l1.8 1.8M16.7 16.7l1.8 1.8M18.5 5.5l-1.8 1.8M7.3 16.7l-1.8 1.8"/>'),
    'saas_admin'     => $icon_svg('<circle cx="12" cy="12" r="4"/><path d="M5 8.5A8 8 0 0 0 12 20a8 8 0 0 0 7-4.5"/><ellipse cx="12" cy="12" rx="9" ry="4"/><path d="M3.5 12h17"/>'),
    'search'         => $icon_svg('<circle cx="11" cy="11" r="6.5"/><path d="m20.5 20.5-4.3-4.3"/><path d="m8.5 8.5.7-.7"/>'),
    'chevron_down'   => $icon_svg('<path d="m6 9 6 6 6-6"/>'),
    'user'           => $icon_svg('<circle cx="12" cy="8" r="3.6"/><path d="M4.5 20.5c.6-4.4 3.5-6.5 7.5-6.5s6.9 2.1 7.5 6.5"/><path d="M4.5 20.5h15"/>'),
    'repeat'         => $icon_svg('<path d="M17 2.5 20.5 6 17 9.5"/><path d="M5 6h14"/><path d="m7 14.5-3.5 3.5L7 21.5"/><path d="M19 18H5"/>'),
    'log_out'        => $icon_svg('<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5"/><path d="M21 12H9"/>'),
    'company'        => $icon_svg('<rect x="4.5" y="3" width="15" height="18" rx="2"/><path d="M9 7h1M14 7h1M9 11h1M14 11h1"/><path d="M4.5 15h15"/><path d="M12 15v6"/>'),
    'check'          => $icon_svg('<path d="m4.5 12.5 5 5 10-11"/>'),
    'clock'          => $icon_svg('<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3.5 2"/><path d="M12 3v2"/>'),
    'building'       => $icon_svg('<rect x="4" y="3" width="16" height="18" rx="1.5"/><path d="M8 7h2M14 7h2M8 11h2M14 11h2M8 15h2M14 15h2"/><path d="M10 21v-4h4v4"/>'),
    'mail'           => $icon_svg('<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3.5 6.5 8.5 6 8.5-6"/>'),
    'phone'          => $icon_svg('<path d="M5 4h4l1.5 4.5L8 10a12 12 0 0 0 6 6l1.5-2.5L20 15v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2z"/>'),
    'pin'            => $icon_svg('<path d="M12 21s7-5.5 7-11a7 7 0 1 0-14 0c0 5.5 7 11 7 11z"/><circle cx="12" cy="10" r="2.5"/>'),
    'map-pin'        => $icon_svg('<path d="M12 21s7-5.5 7-11a7 7 0 1 0-14 0c0 5.5 7 11 7 11z"/><circle cx="12" cy="10" r="2.5"/>'),
    'arrow_left'     => $icon_svg('<path d="M19 12H5"/><path d="m11 18-6-6 6-6"/>'),
    'file'           => $icon_svg('<path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5"/><path d="M9 13h6M9 17h4"/>'),
    'paperclip'      => $icon_svg('<path d="M21.4 11.1 12.5 20a5.5 5.5 0 0 1-7.8-7.8l8.4-8.5a3.8 3.8 0 0 1 5.4 5.4l-8.4 8.5a2.1 2.1 0 0 1-3-3l7.6-7.7"/>'),
    'image'          => $icon_svg('<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="9" cy="9" r="2"/><path d="m21 15-4.5-4.5L7 20"/>'),
    'send'           => $icon_svg('<path d="M22 2 11 13"/><path d="M22 2 15 22l-4-9-9-4z"/>'),
    'x'              => $icon_svg('<path d="M18 6 6 18M6 6l12 12"/>'),
    'check-check'    => $icon_svg('<path d="m5 12 3.5 3.5L19 6.5"/><path d="m11 12.5 2.5 2.5L19 10.5"/>'),
];

/**
 * Devuelve el SVG de un icono por nombre (con fallback a 'settings').
 * $cls: clases CSS extra aplicadas al svg (opcional).
 */
function icon($name, $cls = '') {
    $icons = $GLOBALS['icons'];
    if (!isset($icons[$name])) $name = 'settings';
    $svg = $icons[$name];
    if ($cls !== '') {
        $svg = str_replace('<svg ', '<svg class="' . $cls . '" ', $svg);
    }
    return $svg;
}
