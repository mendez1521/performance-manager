<?php
/** Usa la elección guardada; la interfaz inicia en inglés. */
function app_locale(): string
{
    static $accounts = [];
    $id = (int)($_SESSION['user_id'] ?? 0);
    if ($id > 0) return $accounts[$id] ??= pm_user_locale($id);

    foreach (['pm_language_v3','pm_locale'] as $cookie) {
        $chosen = $_COOKIE[$cookie] ?? null;
        if (in_array($chosen, ['es','en','fr'], true)) return $chosen;
    }

    return 'en';
}

require_once __DIR__ . '/department_labels.php';

/** Mail must use the recipient's saved preference, independent of the sender's cookie. */
function pm_user_locale(int $userId): string {
    if ($userId > 0 && function_exists('get_setting')) {
        try {
            $value = get_setting('user_locale_' . $userId);
            if (in_array($value, ['es','en','fr'], true)) return $value;
        } catch (Throwable $error) { error_log('Locale preference unavailable'); }
    }
    return 'en';
}

function pm_catalog(): array {
    static $catalog;
    if (!isset($catalog)) {
        $file = __DIR__ . '/ui_catalog.json';
        $catalog = is_readable($file) ? json_decode(file_get_contents($file), true) : [];
        if (!$catalog) { error_log('Missing or invalid UI catalog'); $catalog = []; }
    }
    return $catalog;
}

function pm_text(string $key, array $params = [], ?string $lang = null): string {
    $index = ['es'=>0,'en'=>1,'fr'=>2][$lang ?? app_locale()] ?? 1;
    $text = pm_catalog()[$key][$index] ?? $key;
    $pairs = [];
    foreach ($params as $name=>$value) $pairs['{'.$name.'}'] = (string)$value;
    return strtr($text,$pairs);
}

/** Only for system-generated labels. Never pass arbitrary user content. */
function pm_system_label(string $label, ?string $lang = null): string {
    static $keys;
    if (!isset($keys)) {
        $keys = [];
        foreach (pm_catalog() as $key=>$row) $keys[$row[0]] = $key;
    }
    return isset($keys[$label]) ? pm_text($keys[$label], [], $lang) : $label;
}

/** Translate only recognized templates, preserving names and reviewer comments. */
function pm_message(string $text, string $lang): ?string {
    // Stored notifications can match an exact catalog entry outside message.*.
    $label = pm_system_label($text, $lang);
    if ($label !== $text) return $label;
    static $rules;
    if (!isset($rules)) {
        $rules = [];
        foreach (pm_catalog() as $key=>$row) {
            if (!str_starts_with($key,'message.')) continue;
            $parts = preg_split('/\{(\w+)\}/u',$row[0],-1,PREG_SPLIT_DELIM_CAPTURE);
            $pattern = '';
            foreach ($parts as $i=>$part) {
                $pattern .= ($i % 2) ? '(?<'.$part.'>'.($part==='count' ? '\d+' : '.+?').')' : preg_quote($part,'~');
            }
            $rules[$key] = '~^'.$pattern.'$~usD';
        }
    }
    foreach ($rules as $key=>$pattern) {
        if (!preg_match($pattern,$text,$match)) continue;
        if ($key === 'message.behavior') {
            $match['name'] = pm_system_label($match['name'], $lang);
        }
        return pm_text($key,$match,$lang);
    }
    return null;
}

/** Keep permission identifiers out of user-facing labels and preserve form IDs. */
function pm_permission_label(string $module, string $verb = ''): string {
    $moduleText = ['organizacion'=>'Organización','configuracion'=>'Configuración','suscripcion'=>'Suscripción','dashboard'=>'Panel principal'][$module] ?? ucfirst($module);
    $label = $verb === '' ? $moduleText : ($module === 'conversaciones' && $verb === 'enviar' ? 'Enviar mensajes' : ucfirst($verb).' '.$module);
    if ($module === '') $label = ucfirst($verb);
    return '<span data-locale-source="'.e($label).'">'.e(pm_system_label($label)).'</span>';
}

function pm_role_source(string $label): ?string {
    $known = ['Super Admin'=>'Superadministrador','Executive'=>'Ejecutivo','Director'=>'Director',
        'Department Manager'=>'Jefe de departamento','Project Leader'=>'Líder de proyecto',
        'Manager'=>'Gerente','Employee'=>'Empleado'];
    $key = ucwords(str_replace('_', ' ', strtolower(trim($label))));
    $known += ['Member'=>'Miembro', 'Supervisor'=>'Supervisor'];
    return $known[$key] ?? null;
}

function pm_role_caption(string $label): string {
    $source = pm_role_source($label);
    if ($source === null) return e($label);
    return '<span data-locale-source="'.e($source).'">'.e(pm_system_label($source)).'</span>';
}
