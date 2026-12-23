<?php
/** Color de marca por empresa, guardado sin cambiar el esquema de la base. */
function company_brand_color($companyId)
{
    static $cache = [];
    $companyId = (int)$companyId;
    if ($companyId <= 0) return '#0a2f59';
    if (!array_key_exists($companyId, $cache)) {
        $value = (string)get_setting('company_brand_color_' . $companyId);
        $cache[$companyId] = preg_match('/^#[0-9a-f]{6}$/i', $value) ? strtolower($value) : '#0a2f59';
    }
    return $cache[$companyId];
}

function company_palette($companyId)
{
    $companyId = (int)$companyId;
    $primary = company_brand_color($companyId);
    $defaults = ['primary' => $primary, 'button' => '#b33b2d', 'accent' => '#b33b2d', 'panel' => '#ffffff'];
    if ($companyId <= 0) return $defaults;
    foreach (['button', 'accent'] as $part) {
        $value = (string)get_setting('company_palette_' . $part . '_' . $companyId);
        if (preg_match('/^#[0-9a-f]{6}$/i', $value)) $defaults[$part] = strtolower($value);
    }
    return $defaults;
}

function brand_mix($hex, $target, $ratio)
{
    $out = '#';
    for ($i = 1; $i < 7; $i += 2) {
        $source = hexdec(substr($hex, $i, 2));
        $end = hexdec(substr($target, $i, 2));
        $out .= str_pad(dechex((int)round($source * (1 - $ratio) + $end * $ratio)), 2, '0', STR_PAD_LEFT);
    }
    return $out;
}

function brand_on_color($hex)
{
    $r = hexdec(substr($hex, 1, 2));
    $g = hexdec(substr($hex, 3, 2));
    $b = hexdec(substr($hex, 5, 2));
    return ($r * 299 + $g * 587 + $b * 114) / 1000 >= 150 ? '#0f172a' : '#ffffff';
}
