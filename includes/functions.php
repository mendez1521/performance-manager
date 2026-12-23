<?php
require_once __DIR__ . '/employee_assignments.php';
require_once __DIR__ . '/assignment_scope.php';
require_once __DIR__ . '/i18n.php';

/**
 * Funciones auxiliares de la aplicación.
 */

/** Escapa una cadena para salida HTML segura. */
function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Devuelve la URL base de la aplicación. */
function base_url($path = '') {
    return APP_URL . '/' . ltrim($path, '/');
}

/** Redirige a una ruta y termina. */
function redirect($path) {
    header('Location: ' . base_url($path));
    exit;
}

/** Genera un token CSRF y lo guarda en sesión. */
function csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/** Emite un campo oculto con el token CSRF. */
function csrf_field() {
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/**
 * Verifica el token CSRF recibido. Devuelve true si es válido.
 * Usado en los handlers POST (y en GET sensibles pasando el token explícito).
 */
function csrf_verify($token = null) {
    $token = $token ?? ($_POST['csrf_token'] ?? '');
    if ($token === '' || !isset($_SESSION['csrf_token'])) return false;
    return hash_equals($_SESSION['csrf_token'], $token);
}

/** Valida CSRF en un POST; si falla, redirige con error. */
function require_csrf($redirect_to = 'dashboard.php') {
    if (!csrf_verify()) {
        set_flash('error', 'Sesión de seguridad no válida. Inténtalo de nuevo.');
        redirect($redirect_to);
    }
}

/**
 * Registra un intento de una acción sensible (login, reset, etc.)
 * y devuelve true si aún está dentro del límite (por sesión + IP).
 */
function rate_limit($key, $max = 5, $window = 300) {
    $k = 'rl_' . $key . '_' . md5($_SERVER['REMOTE_ADDR'] ?? '');
    $now = time();
    $data = $_SESSION[$k] ?? [];
    if (!is_array($data) || !isset($data['start']) || $data['start'] + $window < $now) {
        $data = ['start' => $now, 'count' => 0];
    }
    $data['count']++;
    $_SESSION[$k] = $data;
    return $data['count'] <= $max;
}

/** Segundos restantes de espera tras superar el límite de una acción. */
function rate_limit_cooldown($key, $max = 5, $window = 300) {
    $k = 'rl_' . $key . '_' . md5($_SERVER['REMOTE_ADDR'] ?? '');
    $data = $_SESSION[$k] ?? [];
    if (is_array($data) && $data['count'] > $max && $data['start'] + $window > time()) {
        return $data['start'] + $window - time();
    }
    return 0;
}

/** Limpia el contador de intentos de una acción (p. ej. tras login correcto). */
function rate_limit_clear($key) {
    $k = 'rl_' . $key . '_' . md5($_SERVER['REMOTE_ADDR'] ?? '');
    unset($_SESSION[$k]);
}

/** Devuelve iniciales de un nombre (para avatares). */
function initials($name) {
    $parts = preg_split('/\s+/', trim((string)$name));
    if (count($parts) >= 2) {
        return strtoupper(mb_substr($parts[0], 0, 1) . mb_substr(end($parts), 0, 1));
    }
    return strtoupper(mb_substr((string)$name, 0, 2));
}

/** Devuelve un valor flash de sesión (y lo borra). */
function flash($key, $default = '') {
    if (isset($_SESSION['flash'][$key])) {
        $value = $_SESSION['flash'][$key];
        unset($_SESSION['flash'][$key]);
        return $value;
    }
    return $default;
}

function set_flash($key, $value) {
    $_SESSION['flash'][$key] = $value;
}

/**
 * Registra una acción sensible en el log de auditoría.
 * Nunca lanza excepciones: si falla el insert se ignora.
 */
function audit($action, $detail = '') {
    static $ip = null;
    if ($ip === null) {
        $ip = isset($_SERVER['REMOTE_ADDR']) ? substr((string)$_SERVER['REMOTE_ADDR'], 0, 45) : '';
    }
    $userId = !empty($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
    $companyId = null;
    if ($userId !== null) {
        $companyId = function_exists('current_company_id') ? current_company_id() : null;
    } elseif (!empty($_SESSION['company_id'])) {
        $companyId = (int)$_SESSION['company_id'];
    }
    try {
        Database::execute(
            'INSERT INTO audit_log (user_id, company_id, action, detail, ip) VALUES (?,?,?,?,?)',
            [$userId, $companyId, substr($action, 0, 64), substr($detail, 0, 500), $ip]
        );
    } catch (Exception $e) {
        // auditoría nunca debe tumbar la operación principal
    }
}

/**
 * Crea una notificación para un usuario.
 * Íconos típicos (mapa de Lucide): bell, check, alert-triangle, target,
 * clock, clipboard-list, package, users, message-square, trending-up.
 */
function create_notification($userId, $title, $body, $icon = 'bell', $targetUrl = null) {
    $userId = (int)$userId;
    if ($userId <= 0) return false;
    try {
        $recipient = Database::row('SELECT company_id, email FROM users WHERE id = ?', [$userId]);
        if (!$recipient) return false;
        $prefix = 'notify_' . (int)$recipient['company_id'] . '_' . $userId . '_';
        $saved = false;
        if (get_setting($prefix . 'in_app') !== '0') {
            if ($targetUrl !== null && Database::value("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='notifications' AND column_name='target_url'")) {
                Database::execute('INSERT INTO notifications (user_id, title, body, icon, target_url) VALUES (?,?,?,?,?)', [$userId, $title, $body ?: '', $icon, $targetUrl]);
            } else {
                Database::execute('INSERT INTO notifications (user_id, title, body, icon) VALUES (?,?,?,?)', [$userId, $title, $body ?: '', $icon]);
            }
            $saved = true;
        }
        if (get_setting($prefix . 'email') === '1') {
            $language = pm_user_locale($userId);
            $saved = send_notification_email((string)$recipient['email'], notification_readable_text((string)$title, $language), notification_readable_text((string)$body, $language)) || $saved;
        }
        return $saved;
    } catch (Exception $e) {
        return false;
    }
}

/** Only internal pages can be opened from a notification. */
function notification_target(array $notification): string {
    $target = trim((string)($notification['target_url'] ?? ''));
    $allowed = ['tasks.php', 'objectives.php', 'deliverables.php', 'evaluations.php', 'job-profile.php', 'performance-checkins.php', 'performance-behaviors.php', 'performance-plan.php', 'conversations.php', 'notifications.php', 'mis-asignaciones.php'];
    if ($target !== '' && !preg_match('/[\x00-\x1F\\\\#]/', $target)) {
        $parts = parse_url($target);
        if (is_array($parts) && !isset($parts['scheme'], $parts['host']) && in_array($parts['path'] ?? '', $allowed, true)) return $target;
    }
    $icon = (string)($notification['icon'] ?? '');
    $text = mb_strtolower((string)($notification['title'] ?? '') . ' ' . (string)($notification['body'] ?? ''));
    if ($icon === 'clipboard-list' || str_contains($text, 'tarea') || str_contains($text, 'task')) return 'tasks.php';
    if ($icon === 'target' || str_contains($text, 'objetivo') || str_contains($text, 'objective')) return 'objectives.php';
    if ($icon === 'package' || str_contains($text, 'entrega') || str_contains($text, 'deliverable')) return 'deliverables.php';
    if (str_contains($text, 'perfil') || str_contains($text, 'profile')) return 'job-profile.php';
    if (str_contains($text, 'evaluaci') || str_contains($text, 'evaluation')) return 'evaluations.php';
    if ($icon === 'message-square') return 'conversations.php';
    return 'notifications.php';
}

/** Optional email delivery via the hosting mail service. A false result never cancels the in-app alert. */
function send_notification_email($recipient, $title, $body) {
    if (str_ends_with(strtolower((string)$recipient), '.pm.local')) return false;
    if (!function_exists('mail') || !defined('MAIL_FROM') || !filter_var(MAIL_FROM, FILTER_VALIDATE_EMAIL)
        || !filter_var($recipient, FILTER_VALIDATE_EMAIL)) return false;
    $subjectText = trim(preg_replace('/[\r\n]+/', ' ', $title));
    if ($subjectText === '') return false;
    $subject = '=?UTF-8?B?' . base64_encode($subjectText . ' - ' . APP_NAME) . '?=';
    $message = $title . "\n\n" . $body . "\n\n" . base_url('notifications.php') . "\n";
    $headers = [
        'From' => MAIL_FROM,
        'Content-Type' => 'text/plain; charset=UTF-8',
        'MIME-Version' => '1.0',
    ];
    try {
        return @mail($recipient, $subject, $message, $headers);
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * Telefono celular + preferencia SMS del employee vinculado a un usuario.
 * Devuelve ['phone'=>..,'sms_enabled'=>0|1] o null si no hay empleado.
 */
function employee_notify_meta($userId) {
    $userId = (int)$userId;
    if ($userId <= 0) return null;
    return Database::row(
        'SELECT phone, sms_enabled FROM employees WHERE user_id = ?',
        [$userId]
    );
}

/**
 * Envía una notificación por SMS al celular del empleado si está configurado.
 *
 * Reglas:
 *  - Sin celular o con sms_enabled desactivado: no envía ni registra.
 *  - Con SMS_PROVIDER 'twilio' y credenciales: envía real y marca delivered=1.
 *  - Cuenta pero SMS_PROVIDER vacío: registra en `sms_log` con delivered=0
 *    (bitácora sin gateway).
 */
function notify_user_sms($userId, $message) {
    $userId = (int)$userId;
    if ($userId <= 0 || $message === '') return false;
    $meta = employee_notify_meta($userId);
    if (!$meta || empty($meta['phone']) || !(int)$meta['sms_enabled']) {
        return false;
    }
    $message = substr($message, 0, 255);
    $phone   = $meta['phone'];
    $provider = null;
    $delivered = 0;

    if (defined('SMS_PROVIDER') && SMS_PROVIDER === 'twilio' && defined('SMS_TWILIO_SID') && SMS_TWILIO_SID) {
        $sid    = SMS_TWILIO_SID;
        $token  = defined('SMS_TWILIO_TOKEN') ? SMS_TWILIO_TOKEN : '';
        $from   = defined('SMS_TWILIO_FROM') ? SMS_TWILIO_FROM : '';
        if ($token && $from) {
            $url = 'https://api.twilio.com/2010-04-01/Accounts/' . rawurlencode($sid) . '/Messages.json';
            $post = http_build_query([
                'From' => $from,
                'To'   => $phone,
                'Body' => $message,
            ]);
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $post,
                CURLOPT_USERPWD        => $sid . ':' . $token,
                CURLOPT_TIMEOUT        => 10,
            ]);
            $resp = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($code >= 200 && $code < 300 && $resp !== false) {
                $provider  = 'twilio';
                $delivered = 1;
            }
        }
    }

    try {
        Database::execute(
            'INSERT INTO sms_log (user_id, phone, message, delivered, provider) VALUES (?,?,?,?,?)',
            [$userId, $phone, $message, $delivered, $provider]
        );
    } catch (Exception $e) {
        return false;
    }
    return $delivered === 1;
}

/** User_id vinculado a un employee (0 si no tiene cuenta de usuario). */
function employee_user_id($employeeId) {
    $employeeId = (int)$employeeId;
    if ($employeeId <= 0) return 0;
    return (int)Database::value('SELECT user_id FROM employees WHERE id = ? AND company_id = ?', [$employeeId,current_company_id()]);
}

/**
 * Mensaje motivacional para una calificación o resultado de desempeño.
 * Devuelve ['title','body','icon'] según el rango de nota:
 *  - >= 70 : felicitación (icono check / trending-up)
 *  - >= 50 : aviso constructivo (icono target)
 *  - <  50 : aliento motivador (icono alert-triangle)
 * $kind  : 'evaluación' o 'entrega'.
 */
function score_motivation($score, $kind = 'evaluación', $period = null) {
    $score = (float)$score;
    $label = $kind;
    if ($kind === 'evaluación') $label = 'evaluación' . ($period ? ' de ' . $period : '');

    if ($score >= 70) {
        $titles = ["¡Excelente desempeño!", "¡Gran resultado!", "¡Sigue así!"];
        $msgs = [
            "Tu puntaje en tu $label fue de $score/100. Estamos muy orgullosos de tu trabajo.",
            "Lograste $score/100 en tu $label. Tu esfuerzo se nota, ¡felicidades!",
            "Resultado: $score/100 en tu $label. Sigue manteniendo este nivel, ¡vamos por más!",
        ];
        return ['title' => $titles[array_rand($titles)], 'body' => $msgs[array_rand($msgs)], 'icon' => 'check'];
    }
    if ($score >= 50) {
        $msgs = [
            "Tu $label marca $score/100. Vas por buen camino, un poco más de dedicación y mejorará aún más.",
            "Obtuviste $score/100 en tu $label. Buen avance; identifica las áreas a reforzar y vendrán mejores notas.",
            "$score/100 en tu $label. Vas bien encaminado, ¡estamos aquí para ayudarte a subir ese puntaje!",
        ];
        return ['title' => 'Buen avance, sigue mejorando', 'body' => $msgs[array_rand($msgs)], 'icon' => 'target'];
    }
    $msgs = [
        "Tu $label marcó $score/100. No te desanimes, hoy es un punto de partida; estoy seguro de que puedes mejorar.",
        "Obtuviste $score/100. Todos tenemos tropiezos; lo importante es aprender y volver más fuerte. Cuenta con nuestro apoyo.",
        "$score/100 no define tu valor. Conversemos para apoyarte y juntos subir ese puntaje en el próximo ciclo.",
    ];
    return ['title' => 'Nueva oportunidad para crecer', 'body' => $msgs[array_rand($msgs)], 'icon' => 'alert-triangle'];
}

/**
 * Resuelve el ID de empresa activo para el usuario logueado.
 * - Usa el company_id del usuario si existe.
 * - Si el usuario no pertenece a una empresa (p. ej. Super Admin o recién
 *   registrado), elige una empresa "activa": la guardada en sesión si existe,
 *   o la primera registrada en la base de datos.
 * Esto evita violaciones de llave foránea (1452) al crear registros con
 * company_id inexistente (0/NULL).
 */
function current_company_id() {
    $user = current_user();
    if ($user && !empty($user['company_id']) && (int)$user['company_id'] > 0) {
        return (int)$user['company_id'];
    }
    // Empresa elegida por el Super Admin (se guarda por identificador de usuario,
    // no en una clave global, para no heredarla entre cuentas en el mismo navegador).
    if ($user && !empty($_SESSION['uc_' . (int)$user['id']]) && (int)$_SESSION['uc_' . (int)$user['id']] > 0) {
        return (int)$_SESSION['uc_' . (int)$user['id']];
    }
    $fallback = Database::value("SELECT id FROM companies ORDER BY id LIMIT 1");
    if ($fallback) {
        if ($user) {
            $_SESSION['uc_' . (int)$user['id']] = (int)$fallback;
        }
        return (int)$fallback;
    }
    return 0;
}

/** Formatea un monto. */
function money($amount, $symbol = '$') {
    return $symbol . number_format((float)$amount, 2);
}

/** Formatea una fecha a formato legible. */
function fecha($date, $format = 'd M Y') {
    if (!$date || $date === '0000-00-00') return '—';
    $ts = strtotime($date);
    return $ts ? date($format, $ts) : '—';
}

/** Short date with the month abbreviation of the selected interface language. */
function localized_short_date($value, bool $withTime = false, ?string $language = null): string {
    if (!$value || $value === '0000-00-00') return '—';
    try { $date = new DateTimeImmutable((string)$value); }
    catch (Exception $error) { return '—'; }
    $months = [
        'es' => [1=>'ene','feb','mar','abr','may','jun','jul','ago','sep','oct','nov','dic'],
        'en' => [1=>'Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'],
        'fr' => [1=>'janv.','févr.','mars','avr.','mai','juin','juil.','août','sept.','oct.','nov.','déc.'],
    ];
    $language = function_exists('app_locale') ? ($language ?? app_locale()) : 'es';
    $label = $date->format('d') . ' ' . $months[$language][(int)$date->format('n')];
    return $label . ($withTime ? ' ' . $date->format('H:i') : ' ' . $date->format('Y'));
}

/** Normalize legacy notification text for display without changing stored messages. */
function notification_readable_text(string $text, ?string $language = null): string {
    $text = strtr($text, [
        'Ã¡' => 'á', 'Ã©' => 'é', 'Ã­' => 'í', 'Ã³' => 'ó', 'Ãº' => 'ú', 'Ã±' => 'ñ',
        'Ã' => 'Á', 'Ã‰' => 'É', 'Ã' => 'Í', 'Ã“' => 'Ó', 'Ãš' => 'Ú', 'Ã‘' => 'Ñ',
        'Â¡' => '¡', 'Â¿' => '¿', 
    ]);
    // Correct legacy words only after decoding their damaged accent bytes.
    $text = strtr($text, ['tÚcnico'=>'técnico', 'cuando la mejorés.'=>'cuando la mejores.']);
    $language = $language ?? (function_exists('app_locale') ? app_locale() : 'es');
    // Only replace known reference titles inside notifications, never the reviewer’s comment.
    if (preg_match('/^(Tu entrega |Tu tarea |Se te asignó (?:el objetivo|la tarea|el entregable) |)"([^"]+)"(?= (?:fue |te fue |cambió )|\.)/u', $text, $titleMatch)) {
        $title = $titleMatch[2];
        if (str_starts_with($title, '[Ejemplo] ') || in_array($title, ['Revicion del sistema','Revisión del sistema','Resumen de soporte técnico','Informe financiero del trimestre'], true)) {
            $text = $titleMatch[1].'"'.pm_system_label($title,$language).'"'.substr($text,strlen($titleMatch[0]));
        }
    }
    if ($text === 'New task assigned') $text = 'Nueva tarea asignada';
    if ($text === 'New objective assigned') $text = 'Nuevo objetivo asignado';
    if (preg_match('/^“(.*)” was assigned to you in an ongoing deliverable\.$/us', $text, $m)) {
        return match ($language) {
            'es' => 'Se te asignó «'.$m[1].'» en un entregable continuo.',
            'fr' => '« '.$m[1].' » vous a été attribué dans le cadre d’un livrable continu.',
            default => $text,
        };
    }
    // Localize the fixed parts of legacy decisions without rewriting reviewer input.
    if (preg_match('/^Tu entrega "(.+?)" fue APROBADA con nota (\d{1,3}(?:[.,]\d+)?)\/100 \(([^)]+)\)\.(?: Revisor: (.*))?$/usD', $text, $m)) {
        $grade = deliverable_classification_label(str_replace(' ', '_', strtolower($m[3])));
        $result = pm_text('audit.graded', [
            'title'=>$m[1], 'score'=>strtr($m[2], $language==='en' ? [','=>'.'] : ['.'=>',']),
            'grade'=>pm_system_label($grade, $language)
        ], $language);
        return $result . (isset($m[4]) ? ' '.pm_text('ui.reviewer_2', [], $language).' '.$m[4] : '');
    }
    if (preg_match('/^Tu entrega "(.+?)" fue devuelta para corrección\. Puedes volver a entregarla cuando la mejores\.(?: Sugerencia del revisor: (.*))?$/usD', $text, $m)) {
        return pm_text('audit.returned_body',['title'=>$m[1]],$language)
            . (isset($m[2]) ? ' '.pm_text('audit.feedback', [], $language).' '.$m[2] : '');
    }
    if (preg_match('/^Se registró una conversación de desempeño del (\d{1,2} [A-Za-z]{3} \d{4}) en tu plan\./u', $text, $m)) {
        $date = DateTimeImmutable::createFromFormat('!d M Y', $m[1]);
        if ($date && str_ends_with($text,'Revísala y confirma su lectura.')) {
            return pm_text('message.checkin_logged',['date'=>localized_short_date($date->format('Y-m-d'),false,$language)],$language);
        }
    }
    $template = pm_message($text, $language);
    if ($template !== null) return $template;
    $decisionTitles = [
        'Perfil de puesto rechazado'=>['en'=>'Job profile rejected','fr'=>'Profil de poste refusé'],
        'Perfil de puesto aprobado'=>['en'=>'Job profile approved','fr'=>'Profil de poste approuvé']
    ];
    if (isset($decisionTitles[$text][$language])) return $decisionTitles[$text][$language];
    if ($language === 'fr') {
        $titles = [
            'Nueva tarea asignada' => 'Nouvelle tâche attribuée', 'New task assigned' => 'Nouvelle tâche attribuée',
            'Nuevo objetivo asignado' => 'Nouvel objectif attribué', 'New objective assigned' => 'Nouvel objectif attribué',
            'Cambio de estado' => 'Statut modifié', 'Revisa tu perfil de puesto' => 'Consultez votre profil de poste',
            'Nuevo entregable asignado' => 'Nouveau livrable attribué', 'Entrega pendiente de revisión' => 'Livrable à examiner',
            'Tarea completada' => 'Tâche terminée', 'Tarea eliminada' => 'Tâche supprimée',
            'Fecha límite actualizada' => 'Date limite mise à jour', 'Requisitos de la tarea actualizados' => 'Exigences de la tâche mises à jour',
            'Objetivo en riesgo' => 'Objectif à risque', 'Objetivo completado' => 'Objectif atteint',
            'Perfil de puesto listo para revisión' => 'Profil de poste prêt à être examiné',
            'Perfil de puesto recibido' => 'Profil de poste reçu', 'Perfil de puesto eliminado' => 'Profil de poste supprimé',
            'Tienes una evaluación de desempeño' => 'Vous avez une évaluation de performance',
            'Tu evaluación está en curso' => 'Votre évaluation est en cours',
            'Evaluación finalizada' => 'Évaluation terminée', 'Nuevo seguimiento de desempeño' => 'Nouveau suivi de performance',
            'Nueva expectativa de desempeño' => 'Nouvelle attente de performance', 'Expectativa actualizada' => 'Attente mise à jour',
            'Respuesta sobre expectativa' => 'Réponse à une attente', 'Plan pendiente de revisión' => 'Plan à examiner',
            'Plan de desempeño revisado' => 'Plan de performance examiné',
            'Tu plan de desempeño está disponible' => 'Votre plan de performance est disponible',
            'Plan recibido por el empleado' => 'Plan reçu par l’employé',
            'Solicitud de actualización de perfil' => 'Demande de mise à jour du profil',
            'Solicitud aprobada' => 'Demande approuvée', 'Solicitud no aprobada' => 'Demande refusée',
        ];
        if (isset($titles[$text])) return $titles[$text];
        if (preg_match('/^Se te asignó (el objetivo|la tarea|el entregable) (.+?)\. Fecha límite: (.+)\.$/u', $text, $m)
            || preg_match('/^Se te asignó (el objetivo|la tarea|el entregable) (.+)\.$/u', $text, $m)) {
            $subject = ['el objetivo' => 'L’objectif', 'la tarea' => 'La tâche', 'el entregable' => 'Le livrable'][$m[1]];
            return notification_localize_months($subject . ' ' . $m[2] . ' vous a été attribué' . ($m[1] === 'la tarea' ? 'e' : '') . '.' . (isset($m[3]) ? ' Date limite : ' . $m[3] . '.' : ''), 'fr');
        }
        $text = strtr($text, [
            ' te fue asignada.' => ' vous a été attribuée.',
            ' te fue reasignada.' => ' vous a été réattribuée.',
            'Tu responsable revisó tu perfil individual. Léelo y confirma su recepción.' => 'Votre responsable a examiné votre profil de poste. Lisez-le et confirmez sa réception.',
            'El empleado confirmó la lectura de su perfil individual.' => 'L’employé a confirmé avoir lu son profil de poste.',
            ' Fecha límite: ' => ' Date limite : ', ' Due date: ' => ' Date limite : ',
            'Tu tarea ' => 'Votre tâche ', 'La tarea ' => 'La tâche ', ' cambió a: ' => ' est passée au statut : ',
            ' está en progreso.' => ' est en cours.', ' fue completada al aprobar su entrega.' => ' a été terminée après approbation du livrable.',
            ' fue eliminada.' => ' a été supprimée.', 'El objetivo ' => 'L’objectif ',
            ' está en riesgo de no cumplirse.' => ' risque de ne pas être atteint.',
            ' Revisa el avance; estamos aquí para apoyarte a retomarlo.' => ' Vérifiez sa progression ; nous sommes là pour vous aider.',
            ' fue completado al 100%' => ' a été atteint à 100 %',
            ' tiene nueva fecha límite: ' => ' a une nouvelle date limite : ',
            'Revisa los requisitos de aceptación de ' => 'Vérifiez les critères d’acceptation de ',
            ' antes de entregar.' => ' avant de soumettre.',
            ' fue entregado (' => ' a été soumis (', '). Revisa la entrega.' => '). Examinez le livrable.',
            ' fue asignada a ti en un entregable continuo.' => ' vous a été attribuée dans un livrable continu.',
            ' was assigned to you in an ongoing deliverable.' => ' vous a été attribué dans un livrable continu.',
            ' requisito(s) de aceptación: revísalos antes de entregar.' => ' critères d’acceptation : vérifiez-les avant de soumettre.',
            'Tiene ' => 'Il y a ',
        ]);
        return notification_localize_months($text, 'fr');
    }
    if ($language === 'en') {
        $titles = [
            'Nueva tarea asignada' => 'New task assigned', 'Cambio de estado' => 'Status changed',
            'Revisa tu perfil de puesto' => 'Review your job profile', 'Perfil de puesto listo para revisión' => 'Job profile ready for review',
            'Perfil de puesto recibido' => 'Job profile acknowledged', 'Perfil de puesto eliminado' => 'Job profile deleted',
            'Nuevo objetivo asignado' => 'New objective assigned', 'Objetivo en riesgo' => 'Objective at risk',
            'Objetivo completado' => 'Objective completed', 'Nuevo entregable asignado' => 'New deliverable assigned',
            'Entrega pendiente de revisión' => 'Submission awaiting review', 'Tarea completada' => 'Task completed',
            'Entrega devuelta para corrección' => 'Submission returned for revision', 'Tarea eliminada' => 'Task deleted',
            'Fecha límite actualizada' => 'Due date updated', 'Requisitos de la tarea actualizados' => 'Task requirements updated',
            'Tu evaluación está en curso' => 'Your evaluation is in progress', 'Tienes una evaluación de desempeño' => 'You have a performance evaluation',
            'Nuevo seguimiento de desempeño' => 'New performance check-in', 'Nueva expectativa de desempeño' => 'New performance expectation',
            'Expectativa actualizada' => 'Expectation updated', 'Respuesta sobre expectativa' => 'Response to expectation',
            'Plan pendiente de revisión' => 'Plan awaiting review', 'Plan de desempeño revisado' => 'Performance plan reviewed',
            'Tu plan de desempeño está disponible' => 'Your performance plan is available', 'Plan recibido por el empleado' => 'Plan acknowledged by employee',
            'Evaluación pendiente de revisión superior' => 'Evaluation awaiting senior review', 'Revisión superior de evaluación' => 'Senior evaluation review',
            'Reunión de evaluación registrada' => 'Evaluation meeting recorded', 'Respuesta del empleado registrada' => 'Employee response recorded',
            'Evaluación finalizada' => 'Evaluation completed', 'Nueva acción de desarrollo' => 'New development action',
            'Solicitud de actualización de perfil' => 'Job profile update request', 'Solicitud aprobada' => 'Request approved',
            'Solicitud no aprobada' => 'Request declined',
        ];
        if (isset($titles[$text])) return $titles[$text];
        if (preg_match('/^Tarea (.+)$/u', $text, $m)) return 'Task ' . notification_status_en($m[1]);
        $text = strtr($text, [
            'Tu responsable revisó tu perfil individual. Léelo y confirma su recepción.' => 'Your manager reviewed your job profile. Read it and confirm receipt.',
            'El empleado confirmó la lectura de su perfil individual.' => 'The employee confirmed reading their job profile.',
            'Se te asignó el objetivo ' => 'You were assigned the objective ',
            'Se te asignó la tarea ' => 'You were assigned the task ',
            'Se te asignó el entregable ' => 'You were assigned the deliverable ',
            'La evaluación está lista para conversar con el empleado.' => 'The evaluation is ready to discuss with the employee.',
            'La evaluación requiere ajustes antes de la reunión.' => 'The evaluation needs changes before the meeting.',
            'Revisa la conversación final y deja tu respuesta.' => 'Review the final conversation and leave your response.',
            'El empleado recibió la conversación final y dejó su respuesta.' => 'The employee received the final conversation and left a response.',
            'La evaluación de tu período está disponible con el resultado final.' => 'Your period evaluation is available with its final result.',
            'Tienes una acción de desarrollo asignada en tu evaluación.' => 'You have a development action assigned in your evaluation.',
            'Revisa el plan de desempeño presentado para un integrante del equipo.' => 'Review the performance plan submitted for a team member.',
            'El plan fue aprobado. Ya puede consultarlo el empleado.' => 'The plan was approved. The employee can now view it.',
            'El plan requiere ajustes. Consulta el comentario del revisor.' => 'The plan needs changes. Read the reviewer’s comment.',
            'Revisa tu plan del período y confirma su recepción o deja una observación.' => 'Review your plan for this period and confirm receipt or leave a comment.',
            'El empleado confirmó la recepción del plan y puede haber dejado una observación.' => 'The employee confirmed receipt of the plan and may have left a comment.',
            'Un colaborador solicitó actualizar su perfil de puesto.' => 'An employee requested an update to their job profile.',
            'Revisa las solicitudes pendientes de perfiles de puesto.' => 'Review pending job profile update requests.',
            'Tu solicitud de actualización de perfil fue aprobada.' => 'Your job profile update request was approved.',
            'Consulta los detalles con tu jefe directo.' => 'Ask your direct manager for details.',
            ' te fue asignada.' => ' was assigned to you.', ' te fue reasignada.' => ' was reassigned to you.',
            ' Fecha límite: ' => ' Due date: ', ' tiene nueva fecha límite: ' => ' has a new due date: ',
            'Tu tarea ' => 'Your task ', 'La tarea ' => 'The task ', ' cambió a: ' => ' changed to ',
            ' está en progreso.' => ' is in progress.', ' fue completada al aprobar su entrega.' => ' was completed when its submission was approved.',
            ' fue eliminada.' => ' was deleted.', 'El objetivo ' => 'The objective ',
            ' fue completado al 100%' => ' reached 100% completion', ' por ' => ' by ',
            ' requisito(s) de aceptación: revísalos antes de entregar.' => ' acceptance requirement(s): review them before submitting.',
            'Tiene ' => 'There are ', 'Revisa los requisitos de aceptación de ' => 'Review the acceptance requirements for ',
            ' antes de entregar.' => ' before submitting.', ' fue entregado (' => ' was submitted (',
            '). Revisa la entrega.' => '). Review the submission.',
        ]);
        $text = preg_replace_callback('/(changed to |Task |is )(?:(en progreso|pendiente|completada|en revisión))(?=[. ]|$)/u',
            static fn($m) => $m[1] . notification_status_en($m[2]), $text) ?? $text;
        return notification_localize_months($text, 'en');
    }
    return preg_replace_callback('/\((excelente|muy_bueno|cumple|requiere_mejora)\)/u',
        static fn($match) => '(' . deliverable_classification_label($match[1]) . ')', $text) ?? $text;
}

function notification_status_en(string $status): string {
    return ['en progreso' => 'in progress', 'pendiente' => 'pending', 'completada' => 'completed', 'en revisión' => 'in review'][$status] ?? $status;
}

function notification_localize_months(string $text, string $language): string {
    $months = [
        'en' => ['ene' => 'Jan', 'feb' => 'Feb', 'mar' => 'Mar', 'abr' => 'Apr', 'may' => 'May', 'jun' => 'Jun', 'jul' => 'Jul', 'ago' => 'Aug', 'sep' => 'Sep', 'oct' => 'Oct', 'nov' => 'Nov', 'dic' => 'Dec'],
        'fr' => ['ene' => 'janv.', 'feb' => 'févr.', 'mar' => 'mars', 'abr' => 'avr.', 'may' => 'mai', 'jun' => 'juin', 'jul' => 'juil.', 'ago' => 'août', 'sep' => 'sept.', 'oct' => 'oct.', 'nov' => 'nov.', 'dic' => 'déc.'],
    ];
    return preg_replace_callback('/\b(\d{1,2}) (ene|feb|mar|abr|may|jun|jul|ago|sep|oct|nov|dic) (\d{4})\b/iu',
        static fn($match) => $match[1] . ' ' . $months[$language][mb_strtolower($match[2])] . ' ' . $match[3], $text) ?? $text;
}

/** Badge HTML según estado (colores ya definidos en CSS). */
function badge($status) {
    $map = [
        'active' => 'success', 'aprobado' => 'success', 'completada' => 'success', 'completado' => 'success',
        'paid' => 'success', 'trial' => 'info', 'programada' => 'info',
        'warning' => 'warning', 'pendiente' => 'warning', 'en_curso' => 'success',
        'en_progreso' => 'info', 'en_riesgo' => 'warning', 'en_revision' => 'warning',
        'entregado' => 'info',
        'inactive' => 'secondary', 'cancelled' => 'secondary', 'rechazado' => 'danger',
        'failed' => 'danger', 'suspendido' => 'danger',
        'past_due' => 'warning', 'suspended' => 'danger', 'refunded' => 'secondary',
        'pending' => 'info', 'new' => 'warning', 'in_review' => 'info',
        'discarded' => 'secondary', 'converted' => 'success',
    ];
    $class = $map[strtolower((string)($status ?? ''))] ?? 'secondary';
    $label = badge_label($status);
    return '<span class="badge badge-' . $class . '">' . e($label) . '</span>';
}

/** Nombre legible de un estado (para textos que no son badge). */
function badge_label($status)
{
    $map = [
        'active' => 'Activa', 'aprobado' => 'Aprobado', 'completada' => 'Completada',
        'trial' => 'Prueba', 'pending' => 'Pendiente', 'suspended' => 'Suspendida',
        'inactive' => 'Inactiva', 'cancelled' => 'Cancelada', 'past_due' => 'Vencida',
        'new' => 'Nueva', 'in_review' => 'En revisión', 'converted' => 'Convertida',
        'discarded' => 'Descartada', 'delivered' => 'Entregada', 'pendiente' => 'Pendiente',
    ];
    return $map[strtolower((string)$status)] ?? ucfirst(str_replace('_', ' ', (string)$status));
}

/** Extensiones permitidas para subir archivos de entregas. */
function upload_allowed_exts() {
    return ['pdf','doc','docx','xls','xlsx','ppt','pptx','txt','csv','png','jpg','jpeg','gif','webp','zip'];
}

/** Tamaño máximo de subida (20 MB). */
function upload_max_bytes() {
    return 20 * 1024 * 1024;
}

/** Comprueba que el MIME real del archivo coincida con la extensión permitida. */
function upload_mime_allowed($ext, $mime) {
    $map = [
        'pdf'  => ['application/pdf'],
        'doc'  => ['application/msword'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
        'xls'  => ['application/vnd.ms-excel', 'application/vnd.ms-office'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        'ppt'  => ['application/vnd.ms-powerpoint'],
        'pptx' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation'],
        'txt'  => ['text/plain'],
        'csv'  => ['text/plain', 'text/csv'],
        'png'  => ['image/png'],
        'jpg'  => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'gif'  => ['image/gif'],
        'webp' => ['image/webp'],
        'zip'  => ['application/zip', 'application/x-zip-compressed', 'application/octet-stream'],
    ];
    $mime = strtolower(trim((string)$mime));
    return in_array($mime, $map[strtolower($ext)] ?? [], true);
}

/** Devuelve el MIME real de un archivo temporal subido ('' si no se puede detectar). */
function upload_real_mime($tmpPath) {
    if (!function_exists('finfo_open')) return '';
    $fi = @finfo_open(FILEINFO_MIME_TYPE);
    if ($fi === false) return '';
    $mime = @finfo_file($fi, $tmpPath);
    @finfo_close($fi);
    return is_string($mime) ? strtolower(trim($mime)) : '';
}

/**
 * Guarda un archivo subido desde $_FILES[$field].
 * Devuelve ['ok'=>bool, 'error'=>string, 'path'=>ruta_relativa_en_uploads, 'name'=>nombre_original].
 */
function save_deliverable_upload($field) {
    if (empty($_FILES[$field]) || ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => false, 'error' => 'Selecciona un archivo para subir.'];
    }
    $file = $_FILES[$field];
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Error al subir el archivo (código ' . (int)$file['error'] . ').'];
    }
    if ($file['size'] > upload_max_bytes()) {
        return ['ok' => false, 'error' => 'El archivo supera el tamaño máximo de 20 MB.'];
    }
    $orig = basename($file['name']);
    $ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
    if (!in_array($ext, upload_allowed_exts(), true)) {
        return ['ok' => false, 'error' => 'Tipo de archivo no permitido. Usa PDF, DOC, XLS, imágenes, TXT/CSV o ZIP.'];
    }
    $realMime = upload_real_mime($file['tmp_name']);
    if ($realMime !== '' && !upload_mime_allowed($ext, $realMime)) {
        return ['ok' => false, 'error' => 'El contenido del archivo no coincide con el formato ' . strtoupper($ext) . ' permitido.'];
    }
    $dir = __DIR__ . '/../uploads/deliverables';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $stored = 'delivery_' . bin2hex(random_bytes(6)) . '_' . time() . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $stored)) {
        return ['ok' => false, 'error' => 'No se pudo guardar el archivo en el servidor.'];
    }
    return ['ok' => true, 'path' => 'deliverables/' . $stored, 'name' => $orig];
}

/**
 * Guarda un adjunto de chat (imagen o documento) desde $_FILES[$field].
 * Devuelve ['ok'=>bool, 'error'=>string, 'type'=>'image'|'file', 'path'=>ruta_relativa_en_uploads, 'name'=>nombre_original].
 */
function save_chat_upload($field) {
    if (empty($_FILES[$field]) || ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => false, 'error' => 'Selecciona un archivo para enviar.'];
    }
    $file = $_FILES[$field];
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Error al subir el archivo (código ' . (int)$file['error'] . ').'];
    }
    if ($file['size'] > upload_max_bytes()) {
        return ['ok' => false, 'error' => 'El archivo supera el tamaño máximo de 20 MB.'];
    }
    $orig = basename($file['name']);
    $ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
    if (!in_array($ext, upload_allowed_exts(), true)) {
        return ['ok' => false, 'error' => 'Tipo de archivo no permitido.'];
    }
    $realMime = upload_real_mime($file['tmp_name']);
    if ($realMime !== '' && !upload_mime_allowed($ext, $realMime)) {
        return ['ok' => false, 'error' => 'El contenido del archivo no coincide con el formato ' . strtoupper($ext) . ' permitido.'];
    }
    $type = in_array($ext, ['png','jpg','jpeg','gif','webp'], true) ? 'image' : 'file';
    $dir = __DIR__ . '/../uploads/chat';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $stored = 'chat_' . bin2hex(random_bytes(6)) . '_' . time() . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $stored)) {
        return ['ok' => false, 'error' => 'No se pudo guardar el archivo en el servidor.'];
    }
    return ['ok' => true, 'type' => $type, 'path' => 'chat/' . $stored, 'name' => $orig];
}

/**
 * Sube una imagen local para una noticia desde $_FILES[$field].
 * Devuelve ['ok'=>bool, 'error'=>string|null, 'path'=>ruta_relativa (uploads/news/...)].
 * error es null cuando no se envió archivo (sin problema).
 */
function save_news_image_upload($field) {
    if (empty($_FILES[$field]) || ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => false, 'error' => null];
    }
    $file = $_FILES[$field];
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Error al subir la imagen (código ' . (int)$file['error'] . ').'];
    }
    if ($file['size'] > upload_max_bytes()) {
        return ['ok' => false, 'error' => 'La imagen supera el tamaño máximo de 20 MB.'];
    }
    $orig = basename($file['name']);
    $ext = strtolower(pathinfo($orig, PATHINFO_EXTENSION));
    if (!in_array($ext, ['png', 'jpg', 'jpeg', 'gif', 'webp'], true)) {
        return ['ok' => false, 'error' => 'Formato de imagen no permitido. Usa PNG, JPG, GIF o WEBP.'];
    }
    $realMime = upload_real_mime($file['tmp_name']);
    if ($realMime !== '' && !upload_mime_allowed($ext, $realMime)) {
        return ['ok' => false, 'error' => 'El contenido del archivo no es una imagen ' . strtoupper($ext) . ' válida.'];
    }
    $dir = __DIR__ . '/../uploads/news';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $stored = 'news_' . bin2hex(random_bytes(6)) . '_' . time() . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $stored)) {
        return ['ok' => false, 'error' => 'No se pudo guardar la imagen en el servidor.'];
    }
    return ['ok' => true, 'error' => null, 'path' => 'uploads/news/' . $stored, 'name' => $orig];
}

/** Devuelve true si la ruta de imagen es una subida local de noticia (uploads/news/...). */
function is_news_local_image($path) {
    return is_string($path) && preg_match('#^uploads/news/[a-z0-9_]+\.(png|jpe?g|gif|webp)$#i', $path) === 1;
}

/** URL para abrir una conversación directa por GET (incluye token CSRF). */
function conv_open_href($otherUserId, $taskId = 0, $deliverableId = 0, $objectiveId = 0) {
    $url = 'actions/conversations.php?user_id=' . (int)$otherUserId;
    if ((int)$taskId > 0) $url .= '&task_id=' . (int)$taskId;
    if ((int)$deliverableId > 0) $url .= '&deliverable_id=' . (int)$deliverableId;
    if ((int)$objectiveId > 0) $url .= '&objective_id=' . (int)$objectiveId;
    return $url . '&csrf=' . rawurlencode(csrf_token());
}

/** Account-wide role remains authoritative for company administrators. */
function account_role_level() {
    $user = current_user();
    if (!$user) return 0;
    if ((int)$user['is_super_admin'] === 1) return 6;
    return (int)Database::value('SELECT level FROM roles WHERE id = ? AND is_company = 1', [(int)($user['role_id'] ?? 0)]);
}

/** Active department function, without changing the login identity. */
function contextual_role_name($user = null) {
    $user = $user ?? current_user();
    if (!$user || (int)$user['is_super_admin'] === 1 || account_scope_active() || my_employee_id() <= 0) return null;
    $assignment = active_employee_assignment();
    if (!$assignment) return 'employee';
    if (!empty($assignment['position_id'])) {
        $positionLevel = Database::value('SELECT level FROM positions WHERE id=? AND company_id=?', [(int)$assignment['position_id'],current_company_id()]);
        if ($positionLevel !== false && $positionLevel !== null) {
            return match((int)$positionLevel) { 1=>'manager', 2=>'project_leader', 3,4,5=>'department_manager', default=>'employee' };
        }
    }
    // A promoted account may still have an older primary assignment marked member.
    // The account role applies only in that primary department, never elsewhere.
    if ((int)$assignment['is_primary'] === 1 && $assignment['context_role'] === 'member') {
        $accountRole = Database::value('SELECT name FROM roles WHERE id = ? AND is_company = 1', [(int)$user['role_id']]);
        if (in_array($accountRole, ['department_manager', 'project_leader', 'manager'], true)) return $accountRole;
    }
    return match ($assignment['context_role']) {
        'department_manager' => 'department_manager',
        'project_leader' => 'project_leader',
        default => 'employee',
    };
}

/**
 * Effective permissions follow the active assignment for employees. Company
 * administrators retain their account-wide permissions. The context is part of
 * the cache key so switching departments never reuses the previous role.
 */
function current_permissions() {
    static $cache = null;
    static $cacheKey = null;
    $user = current_user();
    $contextRole = $user ? contextual_role_name($user) : null;
    $assignment = $contextRole !== null ? active_employee_assignment() : null;
    $key = $user ? implode(':', [$user['id'], $user['role_id'], $user['is_super_admin'], $contextRole ?? 'global', (int)($assignment['id'] ?? 0)]) : 'guest';
    if ($key !== $cacheKey) { $cache = null; $cacheKey = $key; }
    if ($cache !== null) return $cache;
    if (!$user) return $cache = [];
    if ((int)$user['is_super_admin'] === 1) return $cache = ['*'];
    $cache = [];
    $roleId = $contextRole !== null
        ? (int)Database::value('SELECT id FROM roles WHERE name = ? AND is_company = 1', [$contextRole])
        : (int)Database::value('SELECT id FROM roles WHERE id = ? AND is_company = 1', [(int)($user['role_id'] ?? 0)]);
    if ($roleId > 0) {
        $rows = Database::query(
            "SELECT p.module, p.name
             FROM role_permission rp
             JOIN permissions p ON p.id = rp.permission_id
             WHERE rp.role_id = ?",
            [$roleId]
        );
        foreach ($rows as $r) {
            $permission = $r['module'] . '.' . $r['name'];
            // Roles and permissions are global to every company: only the provider may manage them.
            if (in_array($permission, ['roles.gestionar', 'permisos.gestionar', 'equipo.gestionar', 'suscripcion.gestionar'], true)) continue;
            // Structural account administration cannot be delegated by a department context.
            if ($contextRole !== null && in_array($permission, [
                'empleados.crear', 'empleados.editar', 'empleados.eliminar',
                'organizacion.gestionar', 'puestos.gestionar',
                'usuarios.ver', 'usuarios.gestionar', 'roles.gestionar', 'permisos.gestionar',
                'configuracion.gestionar', 'suscripcion.gestionar', 'equipo.gestionar',
            ], true)) continue;
            $cache[] = $permission;
        }
    }
    // Company controls can remove an operational permission, never grant one
    // beyond the provider's global matrix. The active company is read from the
    // authenticated account, not from a request parameter.
    if (!empty($user['company_id']) && Database::tableExists('company_permission_restrictions')) {
        $restricted = Database::query(
            'SELECT p.module, p.name FROM company_permission_restrictions cpr JOIN permissions p ON p.id = cpr.permission_id WHERE cpr.company_id = ? AND cpr.role_id = ?',
            [(int)$user['company_id'], $roleId]
        );
        $denied = array_flip(array_map(static fn($r) => $r['module'] . '.' . $r['name'], $restricted));
        $cache = array_values(array_filter($cache, static fn($permission) => !isset($denied[$permission])));
    }
    return $cache;
}

/** ¿Puede el usuario logueado realizar la acción clave "modulo.permiso"? */
function can($key) {
    $perms = current_permissions();
    if (in_array('*', $perms, true)) return true;
    return in_array($key, $perms, true);
}

/** Bloquea el acceso si el usuario no tiene el permiso indicado. */
function require_permission($key, $redirect_to = 'dashboard.php') {
    if (!can($key)) {
        set_flash('error', 'No tienes permisos para acceder a esta sección.');
        redirect($redirect_to);
    }
}

/** Personal = Employee o Manager (nivel <= 1): ve solo sus datos. */
function personal_scope() {
    return !company_wide_scope();
}

/** Effective level in the active context (0-5; super_admin = 6). */
function user_role_level() {
    $user = current_user();
    if (!$user) return 0;
    if ((int)$user['is_super_admin'] === 1) return 6;
    $contextRole = contextual_role_name($user);
    if ($contextRole !== null) return (int)Database::value('SELECT level FROM roles WHERE name = ? AND is_company = 1', [$contextRole]);
    return account_role_level();
}

/** Esquema por nivel: colaborador(0), lider(1), gestor(2-3), ejecutivo(4-5), super(6+). */
function level_tier($level = null) {
    $level = $level === null ? user_role_level() : (int)$level;
    if ($level >= 6) return 'super';
    if ($level >= 4) return 'ejecutivo';
    if ($level >= 2) return 'gestor';
    if ($level === 1) return 'lider';
    return 'colaborador';
}

/** Descripción de cada esquema por nivel (guía de rol). */
function tier_scheme() {
    return [
        'colaborador' => [
            'label'    => 'Colaborador',
            'rango'    => 'Nivel 0',
            'badge'    => 'info',
            'titulo'   => 'Tu espacio de trabajo',
            'desc'     => 'Esquema centrado en tu trabajo personal: sabes qué tienes que hacer, cuándo y cómo va tu rendimiento. La gestión se mantiene oculta.',
            'modulos'  => ['Dashboard personal', 'Mis Asignaciones', 'Conversaciones', 'Notificaciones'],
            'siguiente'=> 'lider',
            'avance'   => 'Cuando se habilite tu rol de Líder de equipo podrás asignar y dar seguimiento a tareas.',
        ],
        'lider' => [
            'label'    => 'Líder de equipo',
            'rango'    => 'Nivel 1',
            'badge'    => 'success',
            'titulo'   => 'Tu trabajo + tu equipo',
            'desc'     => 'Suma la gestión de tareas del equipo a tu espacio personal: asignas, editas y haces seguimiento sin perder tu propia carga de trabajo.',
            'modulos'  => ['Dashboard personal', 'Mis Asignaciones', 'Tareas', 'Conversaciones', 'Notificaciones'],
            'siguiente'=> 'gestor',
            'avance'   => 'Al asumir la gestión de un área (Project Leader o Department Manager) accedes a la sección Empresa y a todos los módulos de Performance.',
        ],
        'gestor' => [
            'label'    => 'Gestor de área',
            'rango'    => 'Niveles 2-3',
            'badge'    => 'warning',
            'titulo'   => 'Rendimiento de tu área',
            'desc'     => 'Visión completa del área: estructura de la empresa, tareas, objetivos, entregables, reportes y rendimiento de los equipos que dependen de ti.',
            'modulos'  => ['Dashboard de área', 'Empresa: Organización · Departamentos · Puestos · Empleados', 'Performance: Tareas · Objetivos · Evaluaciones · Competencias · Entregables · Reportes', 'Conversaciones'],
            'siguiente'=> 'ejecutivo',
            'avance'   => 'Al alcanzar Director o Ejecutivo se abre el panel de Administración de la plataforma.',
        ],
        'ejecutivo' => [
            'label'    => 'Ejecutivo',
            'rango'    => 'Niveles 4-5',
            'badge'    => 'danger',
            'titulo'   => 'Visión ejecutiva',
            'desc'     => 'Además de todo el esquema de Gestor, administras la plataforma: usuarios, roles y permisos, suscripción y configuración del sistema.',
            'modulos'  => ['Todo el esquema Gestor', 'Administración: Usuarios · Roles · Permisos · Suscripción · Equipo · Configuración'],
            'siguiente'=> 'super',
            'avance'   => 'El nivel máximo es Super Admin, con control total de la plataforma.',
        ],
        'super' => [
            'label'    => 'Super Admin',
            'rango'    => 'Plataforma',
            'badge'    => 'secondary',
            'titulo'   => 'Control total',
            'desc'     => 'Acceso total a todas las empresas y al panel de administración SaaS de la plataforma.',
            'modulos'  => ['Todo el sistema', 'SaaS Admin'],
            'siguiente'=> null,
            'avance'   => 'Tu esquema es el máximo de la plataforma.',
        ],
    ];
}

/** Etiqueta legible de un esquema (o el del usuario actual). */
function tier_label($tier = null) {
    $tier = $tier === null ? level_tier() : $tier;
    $scheme = tier_scheme();
    return $scheme[$tier]['label'] ?? 'Miembro';
}

/** ID del registro employee vinculado al usuario logueado (0 si no tiene). */
function my_employee_id() {
    $user = current_user();
    if (!$user) return 0;
    $id = (int)Database::value('SELECT id FROM employees WHERE user_id = ? AND company_id = ?', [$user['id'], current_company_id()]);
    return $id;
}

/**
 * Datos de departamento y rol del employee vinculado a un usuario
 * (null si el usuario no tiene registro de empleado en la empresa actual).
 */
function user_employee_info($userId) {
    $info = Database::row(
        "SELECT e.id AS emp_id, e.department_id, r.level AS role_level, r.name AS role_name
         FROM employees e
         JOIN users u ON u.id = e.user_id
         LEFT JOIN roles r ON r.id = u.role_id
         WHERE u.id = ? AND e.company_id = ?",
        [$userId, current_company_id()]
    );
    if ($info && assignments_available()) {
        $primary = primary_employee_assignment($info['emp_id']);
        $info['primary_assignment_id'] = $primary ? (int)$primary['id'] : null;
        if ($primary) $info['department_id'] = $primary['department_id'];
    }
    return $info;
}

/**
 * Modo de conversación entre el usuario logueado y otro usuario:
 *  - 'free'    : conversación directa permitida (compañeros de departamento
 *                o superior de la empresa).
 *  - 'reason'  : requiere indicar el motivo (encargado de otra área) y la
 *                solicitud debe ser aprobada por la otra persona.
 *  - 'blocked' : no permitida (otro empleado de otra área).
 *  - 'self'    : es el mismo usuario.
 * Para roles de nivel superior (fuera del alcance personal) todo es 'free'.
 */
function conversation_mode_with($otherUserId) {
    $user = current_user();
    if (!$user) return 'blocked';
    if ((int)$otherUserId === (int)$user['id']) return 'self';
    if (!Database::value('SELECT id FROM users WHERE id = ? AND company_id = ?', [(int)$otherUserId,current_company_id()])) return 'blocked';
    if (!personal_scope()) return 'free';

    $me = user_employee_info($user['id']);
    $other = user_employee_info($otherUserId);
    if (!$other) return 'blocked';

    // Mismo departamento: compañeros (cualquier nivel) → libre
    $myDepartments = $me ? array_filter(array_column(employee_assignments($me['emp_id'], true), 'department_id')) : [];
    $otherDepartments = array_filter(array_column(employee_assignments($other['emp_id'], true), 'department_id'));
    if (array_intersect($myDepartments, $otherDepartments) || (!assignments_available() && $me && $me['department_id'] !== null && $me['department_id'] === $other['department_id'])) {
        return 'free';
    }

    $otherLevel = (int)$other['role_level'];
    if ($otherLevel >= 4) return 'free';    // director/ejecutivo: superior de toda la empresa
    if ($otherLevel >= 2) return 'reason';  // encargado/líder de otra área
    return 'blocked';
}

/**
 * Devuelve el usuario (id) con mayor nivel de rol de la empresa; usado como
 * superior por defecto cuando una tarea no registra quién la asignó.
 */
function company_top_user_id() {
    return (int)Database::value(
        "SELECT u.id FROM employees e
         JOIN users u ON u.id = e.user_id
         LEFT JOIN roles r ON r.id = u.role_id
         WHERE e.company_id = ?
         ORDER BY r.level DESC, e.id ASC LIMIT 1",
        [current_company_id()]
    );
}

/**
 * User_id del encargado de un objetivo: el supervisor directo del responsable
 * (employees.supervisor_id) o, si no está registrado, el de mayor rango de la empresa.
 */
function objective_manager_user_id($objective) {
    $objective = (array)$objective;
    $responsibleId = (int)($objective['responsible_id'] ?? 0);
    if ($responsibleId > 0) {
        $sup = Database::row(
            "SELECT se.user_id FROM employees re JOIN employees se ON se.id = re.supervisor_id WHERE re.id = ?",
            [$responsibleId]
        );
        if ($sup && (int)$sup['user_id'] > 0) return (int)$sup['user_id'];
    }
    return company_top_user_id();
}

/**
 * Notifica al encargado (supervisor directo o de mayor rango) que un objetivo
 * fue completado al 100%. Omite al propio usuario que lo completó.
 */
function notify_objective_completed_to_manager($objective) {
    $objective = (array)$objective;
    $title = (string)($objective['title'] ?? '');
    $responsibleId = (int)($objective['responsible_id'] ?? 0);
    $who = '';
    if ($responsibleId > 0) {
        $r = Database::row(
            "SELECT u.name FROM employees e JOIN users u ON u.id = e.user_id WHERE e.id = ?",
            [$responsibleId]
        );
        $who = $r ? (string)$r['name'] : '';
    }
    $boss = objective_manager_user_id($objective);
    $me = function_exists('current_user') && current_user() ? (int)current_user()['id'] : 0;
    if ($boss && $boss !== $me) {
        create_notification($boss, 'Objetivo completado', 'El objetivo "' . $title . '" fue completado al 100%' . ($who !== '' ? ' por ' . $who : '') . '.', 'target');
    }
}

/**
 * Sincroniza el estado de las suscripciones según pagos vencidos.
 *
 * En este modelo las empresas las activa y las suspende el super admin a mano:
 * el sincronizador SOLO actúa sobre empresas en 'trial' (prueba que se agota).
 * Una empresa 'active' nunca se suspende sola, porque su renovacion se
 * registra manualmente segun el acuerdo comercial con el cliente.
 *
 * Reglas (solo empresas en trial):
 *  - trial que ya venció (ends_at < hoy) sin pago de renovación: pasa a
 *    'past_due' y la empresa a 'suspended'.
 *  - Si sigue sin pagar tras $graceDays días: 'cancelled' y la empresa 'inactive'.
 * Devuelve ['updated'=>int, 'next_due'=>int] (filas tocadas / vencidas sin cancelar).
 */
function sync_company_subscriptions($companyId = null, $graceDays = 7) {
    $whereCompany = '';
    if ($companyId) {
        $whereCompany = " AND c.id = " . (int)$companyId;
    }
    $rows = Database::query(
        "SELECT c.id AS company_id, c.status AS company_status,
                s.id AS sub_id, s.status AS sub_status,
                s.starts_at AS sub_starts, s.ends_at AS sub_ends,
                (SELECT COUNT(*) FROM payments p
                 WHERE p.company_id = c.id AND p.status = 'paid'
                   AND COALESCE(p.paid_at, p.created_at) >= s.ends_at
                 ) AS renewal_paid
         FROM companies c
         LEFT JOIN subscriptions s ON s.id = (SELECT MAX(id) FROM subscriptions WHERE company_id = c.id)
         WHERE c.status = 'trial'$whereCompany"
    );

    $updated = 0;
    $nextDue = 0;
    foreach ($rows as $r) {
        if (!$r['sub_id'] || !$r['sub_ends']) continue;
        if (!in_array($r['sub_status'], ['trial', 'active', 'past_due'], true)) continue;

        $ended = $r['sub_ends'] < date('Y-m-d');
        $graceEnd = date('Y-m-d', strtotime($r['sub_ends'] . ' +' . (int)$graceDays . ' days'));

        if ($r['sub_status'] === 'past_due') {
            if (date('Y-m-d') >= $graceEnd) {
                Database::execute("UPDATE subscriptions SET status = 'cancelled' WHERE id = ?", [$r['sub_id']]);
                Database::execute("UPDATE companies SET status = 'inactive' WHERE id = ?", [$r['company_id']]);
                $updated++;
            } else {
                $nextDue++;
            }
            continue;
        }

        // trial que ya venció sin pago de renovación
        if ($ended && (int)$r['renewal_paid'] === 0) {
            if (date('Y-m-d') >= $graceEnd) {
                Database::execute("UPDATE subscriptions SET status = 'cancelled' WHERE id = ?", [$r['sub_id']]);
                Database::execute("UPDATE companies SET status = 'inactive' WHERE id = ?", [$r['company_id']]);
            } else {
                Database::execute("UPDATE subscriptions SET status = 'past_due' WHERE id = ?", [$r['sub_id']]);
                Database::execute("UPDATE companies SET status = 'suspended' WHERE id = ?", [$r['company_id']]);
                $nextDue++;
            }
            $updated++;
        }
    }
    return ['updated' => $updated, 'next_due' => $nextDue];
}

/**
 * Devuelve el plan vigente de una empresa (por companies.plan_id).
 * $withStatus: incluye la suscripción más reciente.
 */
function current_plan($companyId) {
    return Database::row(
        "SELECT p.* FROM plans p
         JOIN companies c ON c.plan_id = p.id
         WHERE c.id = ?",
        [$companyId]
    );
}

/**
 * Límites vigentes de la empresa durante la PRUEBA GRATUITA (trial).
 * Devuelve un array de topes por cantidad, o null si la empresa ya pagó
 * (suscripción active) y por tanto no tiene límites de prueba.
 *
 * Uso típico:
 *   $limits = company_limits($companyId);
 *   if ($limits && $limits['departments'] <= (int)Database::value('SELECT COUNT(*) ...')) {...}
 *
 * Si en el futuro un plan de pago tiene topes propios, basta con ampliar este array.
 */
function company_limits($companyId = null) {
    $companyId = $companyId ?: current_company_id();
    if (!$companyId) return null;

    // Solo aplica límites mientras la suscripción vigente sea 'trial'.
    $trial = Database::value(
        "SELECT COUNT(*) FROM subscriptions
         WHERE company_id = ? AND status = 'trial'
           AND ends_at >= CURDATE()",
        [$companyId]
    );
    if (!$trial) return null;

    // Topes de la prueba gratuita (16 días = 14 días de trial + margen).
    return [
        'departments' => 1,
        'employees'   => 5,
        'tasks'       => 10,
        'objectives'  => 5,
    ];
}

/**
 * ¿Se alcanzó el tope de la prueba gratuita para un recurso dado?
 *
 * En el modelo actual no hay autoservicio ni membresías: el proveedor define
 * el plan con cada cliente. Por eso ya no se aplica ningún tope automático.
 * Se conserva la función para no romper los llamados existentes.
 */
function trial_limit_reached($resource, $count, $companyId = null) {
    return false;
}

/**
 * Montos a cobrar al seleccionar un plan.
 * Si la empresa ya pagó el período actual, el upgrade descuenta el precio del
 * plan actual (pago solo la diferencia) y el downgrade no cobra nada.
 * Sin período pagado se cobra el precio completo del nuevo plan.
 */
function subscription_charge($companyId, $planId) {
    $plan = Database::row("SELECT * FROM plans WHERE id = ?", [$planId]);
    if (!$plan) return null;

    $current = current_plan($companyId);
    $sub = Database::row(
        "SELECT * FROM subscriptions WHERE company_id = ? AND status IN ('trial','active','past_due')
         ORDER BY id DESC LIMIT 1",
        [$companyId]
    );

    $paidThisPeriod = 0;
    if ($sub && $sub['starts_at']) {
        $paidThisPeriod = (int)Database::value(
            "SELECT COUNT(*) FROM payments
             WHERE company_id = ? AND status = 'paid'
               AND COALESCE(paid_at, created_at) >= ?",
            [$companyId, $sub['starts_at']]
        );
    }

    $newPrice = (float)$plan['price_monthly'];
    $oldPrice = $current ? (float)$current['price_monthly'] : 0.0;

    // Mismo plan = renovación: cobro completo.
    if ($current && (int)$current['id'] === (int)$planId) {
        return ['amount' => $newPrice, 'credit' => 0.0, 'same_plan' => true, 'plan' => $plan, 'current' => $current, 'paid_period' => (bool)$paidThisPeriod];
    }

    // Sin período pagado vigente: cobro completo del nuevo plan.
    if (!$current || (int)$paidThisPeriod === 0) {
        return ['amount' => $newPrice, 'credit' => 0.0, 'same_plan' => false, 'plan' => $plan, 'current' => $current, 'paid_period' => false];
    }

    // Upgrade: descuento del monto ya pagado del plan actual.
    if ($newPrice > $oldPrice) {
        return ['amount' => round($newPrice - $oldPrice, 2), 'credit' => $oldPrice, 'same_plan' => false, 'plan' => $plan, 'current' => $current, 'paid_period' => true];
    }

    // Plan igual o menor: sin cargo (aplica crédito del plan pagado).
    return ['amount' => 0.0, 'credit' => $oldPrice, 'same_plan' => false, 'plan' => $plan, 'current' => $current, 'paid_period' => true];
}

/**
 * Áreas de mejora y fortalezas de un empleado, calculadas a partir de
 * sus evaluaciones, competencias, entregables (comentarios + tiempos) y
 * objetivos. Devuelve un array descriptivo para mostrar o exportar.
 *
 * @param int $employeeId ID en `employees`.
 * @param int $companyId  ID de la empresa.
 * @return array
 */
function employee_improvement_report($employeeId, $companyId)
{
    $employeeId = (int)$employeeId;
    $companyId  = (int)$companyId;
    $eid = $employeeId;

    // ---- Datos del empleado ----
    $emp = Database::row(
        "SELECT u.name AS name, d.name AS dept, p.name AS position
         FROM employees e
         JOIN users u ON u.id = e.user_id
         LEFT JOIN departments d ON d.id = e.department_id
         LEFT JOIN positions p ON p.id = e.position_id
         WHERE e.id = $eid AND e.company_id = $companyId"
    );
    if (!$emp) {
        return ['employee' => ['name' => '—', 'dept' => null, 'position' => null], 'metrics' => [], 'suggestions' => [], 'strengths' => []];
    }

    // ---- Evaluaciones ----
    $evalAvg = Database::value("SELECT ROUND(AVG(score),1) FROM evaluations WHERE employee_id=$eid AND company_id=$companyId AND status='completada' AND score IS NOT NULL");
    $evalLow = Database::query(
        "SELECT period, score FROM evaluations
         WHERE employee_id=$eid AND company_id=$companyId AND status='completada' AND score IS NOT NULL AND score < 70
         ORDER BY score ASC"
    );

    // ---- Competencias ----
    $compAvg  = Database::value("SELECT ROUND(AVG(cs.score),1) FROM competency_scores cs WHERE cs.employee_id=$eid");
    $compLow  = Database::query(
        "SELECT c.name AS name, cs.score FROM competency_scores cs
         JOIN competencies c ON c.id = cs.competency_id
         WHERE cs.employee_id=$eid AND cs.score < 70 ORDER BY cs.score ASC"
    );
    $compHigh = Database::query(
        "SELECT c.name AS name, cs.score FROM competency_scores cs
         JOIN competencies c ON c.id = cs.competency_id
         WHERE cs.employee_id=$eid AND cs.score >= 85 ORDER BY cs.score DESC"
    );

    // ---- Entregables (comentarios + tiempos) ----
    $delivRejected = Database::query(
        "SELECT title, feedback FROM deliverables
         WHERE employee_id=$eid AND company_id=$companyId AND status='rechazado' AND feedback <> ''
         ORDER BY id DESC"
    );
    $delivFeedback = Database::query(
        "SELECT title, feedback, status FROM deliverables
         WHERE employee_id=$eid AND company_id=$companyId AND feedback <> ''
         ORDER BY id DESC"
    );
    $delivLate = Database::query(
        "SELECT title, response_days FROM deliverables
         WHERE employee_id=$eid AND company_id=$companyId AND response_days > 2
         ORDER BY response_days DESC"
    );
    $delivStat = Database::row(
        "SELECT COUNT(*) AS total,
                SUM(status='rechazado') AS rechazados,
                SUM(status='entregado') AS en_revision
         FROM deliverables WHERE employee_id=$eid AND company_id=$companyId"
    );
    $delivStat = $delivStat ?: ['total'=>0,'rechazados'=>0,'en_revision'=>0];

    // ---- Objetivos ----
    $objRisk = Database::query(
        "SELECT title, progress, status FROM objectives
         WHERE company_id=$companyId AND (responsible_id=$eid OR responsible_id IS NULL AND id IN (SELECT objective_id FROM deliverables WHERE employee_id=$eid))
         AND (status IN ('en_riesgo','pendiente') OR progress < 70)
         ORDER BY progress ASC"
    );

    $metrics = [
        'eval_avg'       => $evalAvg !== null ? (float)$evalAvg : null,
        'competency_avg' => $compAvg !== null ? (float)$compAvg : null,
        'deliverables'   => [
            'total'       => (int)$delivStat['total'],
            'rechazados'  => (int)$delivStat['rechazados'],
            'en_revision' => (int)$delivStat['en_revision'],
            'retrasos'    => count($delivLate),
        ],
        'objectives'     => [
            'total'    => count($objRisk),
            'en_riesgo'=> count(array_filter($objRisk, fn($o) => $o['status'] === 'en_riesgo')),
        ],
    ];

    // Palabras que sugieren comentarios de mejora / negativos
    $improveWords = ['falta','faltante','faltan','mejorar','mejorable','corregir','correcc','retraso','completar','detallar','precisar','cuidar','reforzar','incluir','asegurar','verificar','revisar','errores','error','incompleto','rechaz','aplazar','pendiente'];

    // Palabras de refuerzo positivo
    $positiveWords = ['bien','buen','buena','excelente','aprobado','correcto','cumple','destaca','gran','claro','completo'];

    $suggestions = [];
    $strengths   = [];

    // 1) Evaluaciones bajas
    if ($evalAvg !== null && $evalAvg < 70) {
        $suggestions[] = [
            'area' => 'evaluaciones',
            'priority' => 5,
            'text' => 'Desempeño general bajo',
            'detail' => 'Promedio de evaluaciones: ' . $evalAvg . '/100.',
        ];
    }
    foreach ($evalLow as $ev) {
        $suggestions[] = [
            'area' => 'evaluaciones',
            'priority' => 4,
            'text' => 'Baja calificación en período ' . $ev['period'],
            'detail' => 'Puntuación de ' . (float)$ev['score'] . '/100.',
        ];
    }

    // 2) Competencias bajas
    foreach ($compLow as $c) {
        $suggestions[] = [
            'area' => 'competencias',
            'priority' => 4,
            'text' => 'Reforzar competencia "' . $c['name'] . '"',
            'detail' => 'Puntuación de ' . (float)$c['score'] . '/100.',
        ];
    }

    // 3) Entregables: rechazados / comentarios de mejora / retrasos
    foreach ($delivRejected as $d) {
        $suggestions[] = [
            'area' => 'entregables',
            'priority' => 5,
            'text' => 'Entregable rechazado: "' . $d['title'] . '"',
            'detail' => 'Comentario del revisor: ' . $d['feedback'],
        ];
    }
    foreach ($delivFeedback as $d) {
        $low = mb_strtolower((string)$d['feedback']);
        $found = false;
        foreach ($improveWords as $w) {
            if (mb_strpos($low, $w) !== false) { $found = true; break; }
        }
        if ($found) {
            $suggestions[] = [
                'area' => 'entregables',
                'priority' => ($d['status'] === 'rechazado') ? 5 : 3,
                'text' => 'Atender comentario en entregable: "' . $d['title'] . '"',
                'detail' => $d['feedback'],
            ];
        } else {
            foreach ($positiveWords as $w) {
                if (mb_strpos($low, $w) !== false) {
                    $strengths[] = 'Buen desempeño en entregable "' . $d['title'] . '": ' . $d['feedback'];
                    break;
                }
            }
        }
    }
    foreach ($delivLate as $d) {
        $suggestions[] = [
            'area' => 'entregables',
            'priority' => 3,
            'text' => 'Entregas con retraso: "' . $d['title'] . '"',
            'detail' => ((float)$d['response_days'] > 0 ? 'Retraso de ' : 'Entregado ') . (float)$d['response_days'] . ' días respecto a lo planificado.',
        ];
    }

    // 4) Objetivos en riesgo / sin avance
    foreach ($objRisk as $o) {
        $suggestions[] = [
            'area' => 'objetivos',
            'priority' => 3,
            'text' => 'Avanzar en objetivo "' . $o['title'] . '"',
            'detail' => 'Progreso actual: ' . (float)$o['progress'] . '% (' . ($o['status'] ?? 'en_curso') . ').',
        ];
    }

    // 5) Sin datos: mensaje genérico si no hay nada que analizar
    if (!$suggestions) {
        $suggestions[] = [
            'area' => 'general',
            'priority' => 0,
            'text' => 'Sin señales de mejora detectadas',
            'detail' => 'El empleado no tiene puntuaciones bajas ni comentarios pendientes. Mantener el buen ritmo e identificar nuevas metas de crecimiento.',
        ];
    }

    // Fortalezas numéricas
    if ($evalAvg !== null && $evalAvg >= 80) {
        $strengths[] = 'Promedio de evaluaciones sólido: ' . $evalAvg . '/100.';
    }
    if ($compAvg !== null && $compAvg >= 80) {
        $strengths[] = 'Desempeño equilibrado en competencias: ' . $compAvg . '/100.';
    }
    foreach ($compHigh as $c) {
        $strengths[] = 'Competencia destacada: "' . $c['name'] . '" (' . (float)$c['score'] . '/100).';
    }

    // Ordenar sugerencias por prioridad (mayor primero)
    usort($suggestions, fn($a, $b) => $b['priority'] <=> $a['priority']);
    $suggestions = array_slice($suggestions, 0, 8);

    return [
        'employee'   => $emp,
        'metrics'    => $metrics,
        'suggestions'=> $suggestions,
        'strengths'  => $strengths,
    ];
}

/**
 * Activa un plan: desactiva las suscripciones anteriores, crea la nueva
 * suscripción, registra el pago y actualiza la empresa. Devuelve un array
 * con un mensaje de éxito.
 *
 * @param int    $companyId
 * @param int    $planId
 * @param string $method    'card' | 'paypal'
 * @param string $reference Identificador de la transacción (ej. capture id).
 * @return array ['success' => bool, 'message' => string]
 */
function activate_subscription_plan($companyId, $planId, $method = 'card', $reference = '')
{
    $companyId = (int)$companyId;
    $planId    = (int)$planId;

    $plan = Database::row("SELECT * FROM plans WHERE id = ?", [$planId]);
    if (!$plan) {
        return ['success' => false, 'message' => 'Plan no válido.'];
    }

    // Calcular monto: upgrade descuenta lo ya pagado del plan actual
    $charge = subscription_charge($companyId, $planId);
    if (!$charge) {
        return ['success' => false, 'message' => 'No se pudo calcular el monto del plan.'];
    }
    $amount = (float)$charge['amount'];
    $credit = (float)$charge['credit'];
    $currentPlan = $charge['current'];
    $oldName = $currentPlan ? $currentPlan['name'] : 'ninguno';

    // Desactivar suscripciones anteriores y crear la nueva
    Database::execute("UPDATE subscriptions SET status = 'cancelled' WHERE company_id = ? AND status IN ('active','trial','past_due')", [$companyId]);
    $subId = Database::execute(
        "INSERT INTO subscriptions (company_id, plan_id, status, starts_at, ends_at)
         VALUES (?,?, 'active', CURDATE(), DATE_ADD(CURDATE(), INTERVAL 1 MONTH))",
        [$companyId, $planId]
    );

    // Concepto según tipo de cambio de plan
    $concept = match (true) {
        $charge['same_plan'] && $credit > 0 => 'Renovación ' . $plan['name'] . ' (mensual)',
        $credit > 0 && $amount > 0 => 'Cambio de plan: ' . $oldName . ' → ' . $plan['name'] . ' (descuento de ' . money($credit) . ' ya pagado, cobro solo la diferencia)',
        $credit > 0 && $amount == 0 => 'Cambio de plan: ' . $oldName . ' → ' . $plan['name'] . ' (se aplica crédito de ' . money($credit) . ', sin cargo)',
        default => 'Plan ' . $plan['name'] . ' (mensual)',
    };

    Database::execute(
        "INSERT INTO payments (company_id, subscription_id, amount, concept, method, reference, status, paid_at)
         VALUES (?,?,?,?,?,?, 'paid', CURDATE())",
        [$companyId, $subId ?: null, $amount, $concept, $method, $reference]
    );
    // Actualizar el plan en la empresa
    Database::execute("UPDATE companies SET plan_id = ?, status = 'active' WHERE id = ?", [$planId, $companyId]);

    // Mensaje
    if ($credit > 0 && $amount > 0) {
        $msg = 'Plan "' . $plan['name'] . '" activado. Se descontaron ' . money($credit) . ' ya pagados del plan anterior: hoy solo pagas ' . money($amount) . '.';
    } elseif ($credit > 0 && $amount == 0) {
        $msg = 'Plan "' . $plan['name'] . '" activado sin cargo (se aplicó el crédito de ' . money($credit) . ' ya pagado).';
    } else {
        $msg = 'Plan "' . $plan['name'] . '" activado correctamente (' . money($amount) . ').';
    }
    return ['success' => true, 'message' => $msg];
}

/** Lee un ajuste de la tabla `settings` (devuelve null si no existe). */
function get_setting($key)
{
    return Database::value("SELECT svalue FROM settings WHERE skey = ?", [$key]);
}

/** Guarda (INSERT ... ON DUPLICATE) un ajuste en `settings`. */
function set_setting($key, $value)
{
    Database::execute(
        "INSERT INTO settings (skey, svalue) VALUES (?, ?)
         ON DUPLICATE KEY UPDATE svalue = VALUES(svalue)",
        [$key, (string)$value]
    );
}

/** Number of agreed behaviours expected for each employee in a cycle. */
function performance_behavior_target(int $companyId): int
{
    $configured = (int)get_setting('performance_behavior_target_' . $companyId);
    return $configured >= 1 && $configured <= 10 ? $configured : 4;
}

function performance_checkin_interval_days(int $companyId): int
{
    $configured = (int)get_setting('performance_checkin_days_' . $companyId);
    return $configured >= 14 && $configured <= 180 ? $configured : 30;
}

/** A cycle can progress to behaviours and formal check-ins after plan receipt. */
function performance_plan_acknowledged(int $companyId, int $cycleId, int $assignmentId): bool
{
    return Database::tableExists('performance_plan_agreements') && (bool)Database::value(
        "SELECT id FROM performance_plan_agreements WHERE company_id=? AND cycle_id=? AND assignment_id=? AND status='acknowledged'",
        [$companyId, $cycleId, $assignmentId]
    );
}

/** Whether the latest signed-off profile still describes the saved content. */
function employee_job_profile_review_matches(array $profile, array $review): bool
{
    $snapshot = json_decode((string)($review['snapshot_json'] ?? ''), true);
    if (!is_array($snapshot)) return false;
    foreach (['position_id','general_purpose','key_responsibilities','key_deliverables','core_competencies','leadership_competencies','performance_indicators'] as $field) {
        if ((string)($snapshot[$field] ?? '') !== (string)($profile[$field] ?? '')) return false;
    }
    return true;
}

/** Credenciales PayPal guardadas en el panel (con fallback a config.php). */
function paypal_credentials_from_db()
{
    $mode = get_setting('paypal_mode');
    $clientId = get_setting('paypal_client_id');
    $secret = get_setting('paypal_client_secret');

    if ($clientId === null && $secret === null && defined('PAYPAL_CLIENT_ID')) {
        // Fallback a constantes si el dev las define en config.php
        return [
            'mode'     => defined('PAYPAL_MODE') ? PAYPAL_MODE : 'sandbox',
            'client_id'=> PAYPAL_CLIENT_ID,
            'secret'   => PAYPAL_CLIENT_SECRET,
        ];
    }
    return [
        'mode'     => $mode ?: 'sandbox',
        'client_id'=> (string)$clientId,
        'secret'   => (string)$secret,
    ];
}

/** Todos los métodos de pago (habilitados y deshabilitados), ordenados. */
function get_payment_methods()
{
    return Database::query(
        "SELECT * FROM payment_methods ORDER BY sort_order ASC, id ASC"
    ) ?: [];
}

/** Solo los métodos de pago habilitados. */
function get_enabled_payment_methods()
{
    return Database::query(
        "SELECT * FROM payment_methods WHERE enabled = 1 ORDER BY sort_order ASC, id ASC"
    ) ?: [];
}

/** Indica si existe un método de pago habilitado identificado por su id. */
function is_payment_method_active($id)
{
    return (bool)Database::value("SELECT id FROM payment_methods WHERE id = ? AND enabled = 1", [(int)$id]);
}

/** Crea o actualiza un método de pago. Devuelve la id. */
function save_payment_method($data)
{
    $name    = trim((string)($data['name'] ?? ''));
    $kind    = in_array($data['kind'] ?? '', ['card', 'paypal', 'bank', 'other'], true) ? $data['kind'] : 'other';
    $enabled = !empty($data['enabled']) ? 1 : 0;
    $reqPay  = !empty($data['requires_paypal']) ? 1 : 0;
    $sort    = (int)($data['sort_order'] ?? 0);
    $instructions = trim((string)($data['instructions'] ?? ''));

    if ($name === '') {
        throw new RuntimeException('El nombre del método de pago es obligatorio.');
    }

    if (!empty($data['id'])) {
        Database::execute(
            'UPDATE payment_methods SET name=?, kind=?, enabled=?, requires_paypal=?, sort_order=?, instructions=? WHERE id=?',
            [$name, $kind, $enabled, $reqPay, $sort, $instructions, (int)$data['id']]
        );
        return (int)$data['id'];
    }

    $last = Database::execute(
        'INSERT INTO payment_methods (name, kind, enabled, requires_paypal, sort_order, instructions) VALUES (?,?,?,?,?,?)',
        [$name, $kind, $enabled, $reqPay, $sort, $instructions]
    );
    return (int)$last;
}

/** Borra un método de pago. */
function delete_payment_method($id)
{
    Database::execute('DELETE FROM payment_methods WHERE id = ?', [(int)$id]);
}

/** Lista de tipos de método de pago con su etiqueta. */
function payment_method_kinds()
{
    return [
        'card'   => 'Tarjeta (crédito/débito)',
        'paypal' => 'PayPal',
        'bank'   => 'Transferencia bancaria',
        'other'  => 'Otro (efectivo, app, etc.)',
    ];
}

/** Miembros del equipo (dueño, colaboradores y desarrollador), ordenados. */
function get_team_members()
{
    $order = "ORDER BY FIELD(role,'owner','colaborador','desarrollador'), sort_order ASC, id ASC";
    return Database::query("SELECT * FROM team_members $order") ?: [];
}

/** Miembros por rol: devuelve owner / colaboradores / desarrollador. */
function get_team_grouped()
{
    $out = ['owner' => [], 'colaboradores' => [], 'desarrollador' => []];
    foreach (get_team_members() as $m) {
        $k = in_array($m['role'], ['owner', 'desarrollador'], true) ? $m['role'] : 'colaboradores';
        $out[$k][] = $m;
    }
    return $out;
}

/** Etiquetas de los roles de equipo. */
function team_role_labels()
{
    return [
        'owner'        => 'Dueño / Líder',
        'colaborador'  => 'Colaborador',
        'desarrollador' => 'Desarrollador',
    ];
}

/** Crea o actualiza un miembro del equipo. Devuelve la id. */
function save_team_member($data)
{
    $role    = in_array($data['role'] ?? '', ['owner', 'colaborador', 'desarrollador'], true) ? $data['role'] : 'colaborador';
    $name    = trim((string)($data['name'] ?? ''));
    $title   = trim((string)($data['title'] ?? ''));
    $desc    = trim((string)($data['description'] ?? ''));
    $photo   = trim((string)($data['photo'] ?? ''));
    $sort    = (int)($data['sort_order'] ?? 0);

    if ($name === '') {
        throw new RuntimeException('El nombre del miembro es obligatorio.');
    }

    if (!empty($data['id'])) {
        Database::execute(
            'UPDATE team_members SET role=?, name=?, title=?, description=?, photo=?, sort_order=? WHERE id=?',
            [$role, $name, $title, $desc, $photo, $sort, (int)$data['id']]
        );
        return (int)$data['id'];
    }

    return (int)Database::execute(
        'INSERT INTO team_members (role, name, title, description, photo, sort_order) VALUES (?,?,?,?,?,?)',
        [$role, $name, $title, $desc, $photo, $sort]
    );
}

/** Borra un miembro del equipo. */
function delete_team_member($id)
{
    Database::execute('DELETE FROM team_members WHERE id = ?', [(int)$id]);
}

/**
 * Sube una foto de un miembro del equipo desde $_FILES[$field].
 * Devuelve ['ok'=>bool, 'error'=>string|null, 'path'=>ruta_relativa_en_uploads].
 */
function save_team_photo_upload($field)
{
    $allowed = ['png', 'jpg', 'jpeg', 'gif', 'webp'];
    if (empty($_FILES[$field]) || ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['ok' => false, 'error' => null]; // no se subió archivo
    }
    $file = $_FILES[$field];
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Error al subir la foto (código ' . (int)$file['error'] . ').'];
    }
    if ($file['size'] > upload_max_bytes()) {
        return ['ok' => false, 'error' => 'La foto supera el tamaño máximo de 20 MB.'];
    }
    $ext = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $allowed, true)) {
        return ['ok' => false, 'error' => 'Formato no permitido. Usa JPG, PNG, GIF o WEBP.'];
    }
    $realMime = upload_real_mime($file['tmp_name']);
    if ($realMime !== '' && !upload_mime_allowed($ext, $realMime)) {
        return ['ok' => false, 'error' => 'El contenido del archivo no es una imagen ' . strtoupper($ext) . ' válida.'];
    }
    $dir = __DIR__ . '/../uploads/team';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $stored = 'team_' . bin2hex(random_bytes(6)) . '_' . time() . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $stored)) {
        return ['ok' => false, 'error' => 'No se pudo guardar la foto en el servidor.'];
    }
    return ['ok' => true, 'error' => null, 'path' => 'uploads/team/' . $stored];
}

/* =====================================================================
 * Metodología de puntaje por empresa (scoring).
 * Cada empresa define cuánto pesa cada tipo (tareas, objetivos, entregables)
 * (% sobre el max_score) y el sistema calcula el puntaje por empleado.
 * weight_assignments = % de la nota de evaluación que cuenta el
 * cumplimiento de asignaciones (el resto lo pone el evaluador).
 * ===================================================================== */

/** Crea la tabla de scoring si falta y migra columnas nuevas en instalaciones existentes. */
function scoring_ensure_table()
{
    if (!Database::tableExists('scoring_config')) {
        Database::execute(
            "CREATE TABLE IF NOT EXISTS scoring_config (
                company_id INT UNSIGNED NOT NULL,
                weight_tasks DECIMAL(5,2) NOT NULL DEFAULT 40.00,
                weight_objectives DECIMAL(5,2) NOT NULL DEFAULT 35.00,
                weight_deliverables DECIMAL(5,2) NOT NULL DEFAULT 25.00,
                weight_assignments DECIMAL(5,2) NOT NULL DEFAULT 60.00,
                max_score INT NOT NULL DEFAULT 100,
                enabled TINYINT(1) NOT NULL DEFAULT 1,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (company_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
        return;
    }
    $col = Database::row(
        "SELECT COUNT(*) AS c FROM information_schema.columns
         WHERE table_schema = ? AND table_name = 'scoring_config' AND column_name = 'weight_assignments'",
        [DB_NAME]
    );
    if (!$col || (int)$col['c'] === 0) {
        Database::execute(
            "ALTER TABLE scoring_config ADD COLUMN weight_assignments DECIMAL(5,2) NOT NULL DEFAULT 60.00 AFTER weight_deliverables"
        );
    }
}

/** Crea las columnas de composición del puntaje en evaluations si faltan (migración). */
function evaluations_ensure_columns()
{
    $cols = [
        'auto_score'       => "ALTER TABLE evaluations ADD COLUMN auto_score DECIMAL(5,2) NULL AFTER score",
        'evaluator_score'  => "ALTER TABLE evaluations ADD COLUMN evaluator_score DECIMAL(5,2) NULL AFTER auto_score",
    ];
    foreach ($cols as $col => $sql) {
        $exists = Database::row(
            "SELECT COUNT(*) AS c FROM information_schema.columns
             WHERE table_schema = ? AND table_name = 'evaluations' AND column_name = ?",
            [DB_NAME, $col]
        );
        if (!$exists || (int)$exists['c'] === 0) {
            Database::execute($sql);
        }
    }
}

/**
 * Migración: agrega el estado 'completada' al ENUM de deliverables si falta.
 * Se invoca al revisar aprobaciones para no romper instalaciones existentes.
 */
/**
 * Migracion idempotente de la calificacion de entregas:
 *  - crea la tabla `deliverable_reviews` (historial de revisiones),
 *  - agrega a `deliverables` las columnas de calificacion.
 * Se invoca antes de registrar una revision y antes de leer los datos, de
 * modo que las instalaciones existentes se actualizan solas, sin duplicar
 * estructuras ni perder aprobaciones anteriores.
 */
function deliverables_ensure_review_schema()
{
    static $done = false;
    if ($done) return;
    $done = true;

    try {
        if (!Database::tableExists('deliverable_reviews')) {
            Database::execute(
                "CREATE TABLE IF NOT EXISTS deliverable_reviews (
                    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    company_id INT UNSIGNED NOT NULL,
                    deliverable_id INT UNSIGNED NOT NULL,
                    reviewer_employee_id INT UNSIGNED,
                    reviewer_user_id INT UNSIGNED,
                    decision ENUM('aprobar','devolver') NOT NULL DEFAULT 'aprobar',
                    attempt INT UNSIGNED NOT NULL DEFAULT 1,
                    score_quality DECIMAL(5,2) NULL,
                    score_compliance DECIMAL(5,2) NULL,
                    score_punctuality DECIMAL(5,2) NULL,
                    final_score DECIMAL(5,2) NULL,
                    classification VARCHAR(20) NULL,
                    feedback TEXT,
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    KEY dr_deliverable (deliverable_id),
                    KEY dr_company (company_id),
                    KEY dr_reviewer (reviewer_user_id),
                    CONSTRAINT fk_dr_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
                    CONSTRAINT fk_dr_deliverable FOREIGN KEY (deliverable_id) REFERENCES deliverables(id) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
            );
        }

        $cols = [
            'score_quality'     => "ALTER TABLE deliverables ADD COLUMN score_quality DECIMAL(5,2) NULL AFTER feedback",
            'score_compliance'  => "ALTER TABLE deliverables ADD COLUMN score_compliance DECIMAL(5,2) NULL AFTER score_quality",
            'score_punctuality' => "ALTER TABLE deliverables ADD COLUMN score_punctuality DECIMAL(5,2) NULL AFTER score_compliance",
            'final_score'       => "ALTER TABLE deliverables ADD COLUMN final_score DECIMAL(5,2) NULL AFTER score_punctuality",
            'classification'    => "ALTER TABLE deliverables ADD COLUMN classification VARCHAR(20) NULL AFTER final_score",
            'review_round'      => "ALTER TABLE deliverables ADD COLUMN review_round INT UNSIGNED NOT NULL DEFAULT 0 AFTER reviewed_at",
            'reviewer_user_id'  => "ALTER TABLE deliverables ADD COLUMN reviewer_user_id INT UNSIGNED NULL AFTER review_round",
            'original_due_date' => "ALTER TABLE deliverables ADD COLUMN original_due_date DATE NULL AFTER due_date",
            'correction_due_date' => "ALTER TABLE deliverables ADD COLUMN correction_due_date DATE NULL AFTER original_due_date",
            'evaluation_kind'   => "ALTER TABLE deliverables ADD COLUMN evaluation_kind VARCHAR(20) NULL AFTER classification",
            'methodology'       => "ALTER TABLE deliverables ADD COLUMN methodology TEXT NULL AFTER evaluation_kind",
        ];
        foreach ($cols as $name => $sql) {
            $exists = Database::row(
                "SELECT COUNT(*) AS c FROM information_schema.columns
                 WHERE table_schema = ? AND table_name = 'deliverables' AND column_name = ?",
                [DB_NAME, $name]
            );
            if ($exists && (int)$exists['c'] > 0) continue;
            try {
                Database::execute($sql);
            } catch (Exception $e) {
                // una columna que ya existe o no se puede agregar no debe tumbar la operacion
            }
        }

        // Columnas nuevas del historial de revisiones (evaluacion por niveles).
        $revCols = [
            'evidence_score'         => "ALTER TABLE deliverable_reviews ADD COLUMN evidence_score DECIMAL(5,2) NULL AFTER score_punctuality",
            'level_compliance'       => "ALTER TABLE deliverable_reviews ADD COLUMN level_compliance VARCHAR(20) NULL AFTER evidence_score",
            'level_quality'          => "ALTER TABLE deliverable_reviews ADD COLUMN level_quality VARCHAR(20) NULL AFTER level_compliance",
            'level_evidence'         => "ALTER TABLE deliverable_reviews ADD COLUMN level_evidence VARCHAR(20) NULL AFTER level_quality",
            'methodology'            => "ALTER TABLE deliverable_reviews ADD COLUMN methodology TEXT NULL AFTER classification",
            'punctuality_applicable' => "ALTER TABLE deliverable_reviews ADD COLUMN punctuality_applicable TINYINT(1) NOT NULL DEFAULT 1 AFTER methodology",
            'punctuality_basis'      => "ALTER TABLE deliverable_reviews ADD COLUMN punctuality_basis VARCHAR(40) NULL AFTER punctuality_applicable",
            'late_days'              => "ALTER TABLE deliverable_reviews ADD COLUMN late_days DECIMAL(6,2) NULL AFTER punctuality_basis",
            'review_wait_days'       => "ALTER TABLE deliverable_reviews ADD COLUMN review_wait_days DECIMAL(6,2) NULL AFTER late_days",
            'due_date_snapshot'      => "ALTER TABLE deliverable_reviews ADD COLUMN due_date_snapshot DATE NULL AFTER review_wait_days",
            'correction_due_date'    => "ALTER TABLE deliverable_reviews ADD COLUMN correction_due_date DATE NULL AFTER due_date_snapshot",
            'provisional'            => "ALTER TABLE deliverable_reviews ADD COLUMN provisional TINYINT(1) NOT NULL DEFAULT 0 AFTER correction_due_date",
            'requirements_ok'        => "ALTER TABLE deliverable_reviews ADD COLUMN requirements_ok TINYINT(1) NOT NULL DEFAULT 1 AFTER provisional",
            'requirements_pending'   => "ALTER TABLE deliverable_reviews ADD COLUMN requirements_pending TEXT NULL AFTER requirements_ok",
            'redistribution_note'    => "ALTER TABLE deliverable_reviews ADD COLUMN redistribution_note VARCHAR(255) NULL AFTER requirements_pending",
        ];
        foreach ($revCols as $name => $sql) {
            $exists = Database::row(
                "SELECT COUNT(*) AS c FROM information_schema.columns
                 WHERE table_schema = ? AND table_name = 'deliverable_reviews' AND column_name = ?",
                [DB_NAME, $name]
            );
            if ($exists && (int)$exists['c'] > 0) continue;
            try {
                Database::execute($sql);
            } catch (Exception $e) {
                // idem: no tumbar la operacion
            }
        }

        task_eval_ensure_schema();
    } catch (Exception $e) {
        // la migracion nunca debe tumbar la operacion principal
    }
}

/**
 * Migracion idempotente del modelo de evaluacion de tareas:
 *  - tablas `task_requirements`, `task_scope_changes`, `deliverable_review_requirements`,
 *  - columnas de definicion en `tasks`,
 *  - politica de puntualidad en `scoring_config`.
 * Se invoca desde el expediente de revision, de modo que una instalacion sin
 * migracion previa se actualiza sola al primer uso.
 */
function task_eval_ensure_schema()
{
    static $done = false;
    if ($done) return;
    $done = true;

    try {
        if (!Database::tableExists('task_requirements')) {
            Database::execute(
                "CREATE TABLE IF NOT EXISTS task_requirements (
                    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    company_id INT UNSIGNED NOT NULL,
                    task_id INT UNSIGNED NOT NULL,
                    label VARCHAR(200) NOT NULL,
                    description VARCHAR(500) NULL,
                    is_required TINYINT(1) NOT NULL DEFAULT 0,
                    evidence_expected VARCHAR(300) NULL,
                    sort_order INT NOT NULL DEFAULT 0,
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    KEY tr_task (task_id),
                    KEY tr_company (company_id),
                    CONSTRAINT fk_tr_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
                    CONSTRAINT fk_tr_task FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
            );
        }
        if (!Database::tableExists('task_scope_changes')) {
            Database::execute(
                "CREATE TABLE IF NOT EXISTS task_scope_changes (
                    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    company_id INT UNSIGNED NOT NULL,
                    task_id INT UNSIGNED NOT NULL,
                    field_name VARCHAR(40) NOT NULL,
                    old_value TEXT NULL,
                    new_value TEXT NULL,
                    reason VARCHAR(300) NULL,
                    changed_by_user_id INT UNSIGNED NULL,
                    authorized_by_user_id INT UNSIGNED NULL,
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    KEY tsc_task (task_id),
                    KEY tsc_company (company_id),
                    CONSTRAINT fk_tsc_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
                    CONSTRAINT fk_tsc_task FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
            );
        }
        if (!Database::tableExists('deliverable_review_requirements')) {
            Database::execute(
                "CREATE TABLE IF NOT EXISTS deliverable_review_requirements (
                    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    company_id INT UNSIGNED NOT NULL,
                    review_id INT UNSIGNED NOT NULL,
                    requirement_id INT UNSIGNED NULL,
                    label VARCHAR(200) NULL,
                    is_required TINYINT(1) NOT NULL DEFAULT 0,
                    status ENUM('cumple','parcial','no_cumple') NOT NULL DEFAULT 'cumple',
                    note VARCHAR(300) NULL,
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    KEY drr_review (review_id),
                    KEY drr_company (company_id),
                    CONSTRAINT fk_drr_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE,
                    CONSTRAINT fk_drr_review FOREIGN KEY (review_id) REFERENCES deliverable_reviews(id) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
            );
        }

        $taskCols = [
            'acceptance_criteria' => "ALTER TABLE tasks ADD COLUMN acceptance_criteria TEXT NULL AFTER description",
            'evidence_notes'      => "ALTER TABLE tasks ADD COLUMN evidence_notes TEXT NULL AFTER acceptance_criteria",
        ];
        foreach ($taskCols as $name => $sql) {
            $exists = Database::row(
                "SELECT COUNT(*) AS c FROM information_schema.columns
                 WHERE table_schema = ? AND table_name = 'tasks' AND column_name = ?",
                [DB_NAME, $name]
            );
            if ($exists && (int)$exists['c'] > 0) continue;
            try { Database::execute($sql); } catch (Exception $e) {}
        }

        scoring_ensure_table();
        $scoreCols = [
            'punctuality_policy'      => "ALTER TABLE scoring_config ADD COLUMN punctuality_policy VARCHAR(30) NOT NULL DEFAULT 'sin_penalizacion'",
            'punctuality_grace_days'  => "ALTER TABLE scoring_config ADD COLUMN punctuality_grace_days INT NOT NULL DEFAULT 0",
            'punctuality_step_points' => "ALTER TABLE scoring_config ADD COLUMN punctuality_step_points DECIMAL(5,2) NOT NULL DEFAULT 10.00",
            'punctuality_min'         => "ALTER TABLE scoring_config ADD COLUMN punctuality_min DECIMAL(5,2) NOT NULL DEFAULT 0.00",
        ];
        foreach ($scoreCols as $name => $sql) {
            $exists = Database::row(
                "SELECT COUNT(*) AS c FROM information_schema.columns
                 WHERE table_schema = ? AND table_name = 'scoring_config' AND column_name = ?",
                [DB_NAME, $name]
            );
            if ($exists && (int)$exists['c'] > 0) continue;
            try { Database::execute($sql); } catch (Exception $e) {}
        }
    } catch (Exception $e) {
        // nunca tumbar la operacion principal
    }
}

/**
 * Opciones admitidas por el formulario publico de solicitud de informacion.
 * Fuente unica: la usan tanto la pagina para pintar el formulario como el
 * handler que valida lo recibido, para que nunca se desincronicen.
 */
function request_interest_options(): array
{
    return [
        'informacion'  => 'Información general',
        'demostracion' => 'Agendar una demostración',
        'propuesta'    => 'Preparar una propuesta',
    ];
}

/** Rangos aproximados de tamano de equipo (clave = valor enviado). */
function request_employee_range_options(): array
{
    return [
        10  => 'Hasta 10',
        25  => 'Entre 11 y 25',
        50  => 'Entre 26 y 50',
        100 => 'Entre 51 y 100',
        250 => 'Más de 100',
    ];
}

/** Paises ofrecidos en el formulario publico. */
function request_country_options(): array
{
    static $options = null;
    if ($options === null) {
        $countries = json_decode((string)file_get_contents(__DIR__ . '/../assets/countries.json'), true);
        $options = is_array($countries) ? array_values(array_unique(array_column($countries, 'name'))) : [];
        $options[] = 'Otro';
    }
    return $options;
}

/**
 * Migracion idempotente del modelo de altas por el proveedor:
 *  - crea la tabla `company_requests` (solicitudes de informacion),
 *  - agrega a `companies` las columnas `is_demo`, `provisioned_by` y `activated_at`,
 *  - agrega el estado 'pending' al ENUM de `companies.status`.
 * Se invoca desde las paginas de alta y desde el panel del proveedor, de modo que
 * las instalaciones existentes se actualizan solas sin duplicar estructuras.
 */
function onboarding_ensure_schema()
{
    static $done = false;
    if ($done) return;
    $done = true;

    try {
        if (!Database::tableExists('company_requests')) {
            Database::execute(
                "CREATE TABLE IF NOT EXISTS company_requests (
                    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    company_name VARCHAR(120) NOT NULL,
                    contact_name VARCHAR(120) NOT NULL,
                    email VARCHAR(150) NOT NULL,
                    phone VARCHAR(30) NULL,
                    country VARCHAR(60) NULL,
                    sector VARCHAR(80) NULL,
                     employees_estimate INT UNSIGNED NULL,
                     interest VARCHAR(30) NULL,
                     message TEXT NULL,
                    status ENUM('new','in_review','converted','discarded') NOT NULL DEFAULT 'new',
                    notes TEXT NULL,
                    company_id INT UNSIGNED NULL,
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    KEY cr_status (status),
                    KEY cr_email (email),
                    KEY cr_created (created_at),
                    CONSTRAINT fk_cr_company FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE SET NULL
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
            );
        }

        $hasColumn = function ($table, $name) {
            $row = Database::row(
                "SELECT COUNT(*) AS c FROM information_schema.columns
                 WHERE table_schema = ? AND table_name = ? AND column_name = ?",
                [DB_NAME, $table, $name]
            );
            return $row && (int)$row['c'] > 0;
        };

        $cols = [
            ['company_requests', 'interest', 'ALTER TABLE company_requests ADD COLUMN interest VARCHAR(30) NULL AFTER employees_estimate'],
            ['companies', 'is_demo',        'ALTER TABLE companies ADD COLUMN is_demo TINYINT(1) NOT NULL DEFAULT 0 AFTER status'],
            ['companies', 'provisioned_by', 'ALTER TABLE companies ADD COLUMN provisioned_by INT UNSIGNED NULL AFTER is_demo'],
            ['companies', 'activated_at',   'ALTER TABLE companies ADD COLUMN activated_at DATETIME NULL AFTER provisioned_by'],
            ['company_requests', 'sector',  'ALTER TABLE company_requests ADD COLUMN sector VARCHAR(80) NULL AFTER country'],
        ];
        foreach ($cols as [$table, $name, $sql]) {
            if ($hasColumn($table, $name)) continue;
            try {
                Database::execute($sql);
            } catch (Exception $e) {
                // una columna que ya existe o no se puede agregar no debe tumbar la operacion
            }
        }

        $col = Database::row("SHOW COLUMNS FROM companies LIKE 'status'");
        if ($col && isset($col['Type']) && stripos($col['Type'], "'pending'") === false) {
            try {
                Database::execute(
                    "ALTER TABLE companies MODIFY COLUMN status
                     ENUM('pending','trial','active','suspended','inactive') NOT NULL DEFAULT 'pending'"
                );
            } catch (Exception $e) {
                // si el ENUM no se puede ampliar, el resto del flujo sigue funcionando
            }
        }
    } catch (Exception $e) {
        // la migracion nunca debe tumbar la operacion principal
    }
}

/**
 * Estado de acceso de una empresa. Las empresas las creamos nosotros, asi que
 * el sistema de suscripciones ya no gobierna el acceso: lo gobierna el estado.
 *   pending   = creada, el administrador aun no ha entrado
 *   trial     = periodo de prueba en curso
 *   active    = operando con normalidad
 *   suspended = suspendida temporalmente, no puede entrar
 *   inactive  = cancelada, no puede entrar
 */
function company_access_status($companyId)
{
    $status = (string)Database::value("SELECT status FROM companies WHERE id = ?", [(int)$companyId]);
    if ($status === '') $status = 'pending';
    return [
        'status'   => $status,
        'blocked'  => in_array($status, ['suspended', 'inactive'], true),
        'label'    => badge_label($status),
    ];
}

/**
 * Crea una empresa con su usuario administrador y su departamento inicial.
 * Todo en una transaccion: o queda completa o no queda nada.
 *
 * @return array{ok:bool, company_id?:int, message:string}
 */
function provision_company(array $data)
{
    $name      = trim((string)($data['name'] ?? ''));
    $adminName = trim((string)($data['admin_name'] ?? ''));
    $email     = trim((string)($data['admin_email'] ?? ''));
    $contactEmail = trim((string)($data['contact_email'] ?? ''));
    $password  = (string)($data['password'] ?? '');
    $phone     = trim((string)($data['phone'] ?? ''));
    $country   = trim((string)($data['country'] ?? ''));
    $sector    = trim((string)($data['sector'] ?? ''));
    $manualAgreement = !empty($data['manual_agreement']);
    $planId    = $manualAgreement ? 0 : (int)($data['plan_id'] ?? 0);
    $trialDays = max(0, (int)($data['trial_days'] ?? 0));
    $isDemo    = !empty($data['is_demo']) ? 1 : 0;
    $byUser    = !empty($data['provisioned_by']) ? (int)$data['provisioned_by'] : null;

    if ($name === '' || $adminName === '' || $email === '') {
        return ['ok' => false, 'message' => 'Completa el nombre de la empresa y los datos del administrador.'];
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'message' => 'El correo del administrador no es valido.'];
    }
    if ($contactEmail !== '' && !filter_var($contactEmail, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'message' => 'El correo de contacto de la empresa no es válido.'];
    }
    if (strlen($password) < 8) {
        return ['ok' => false, 'message' => 'La contrasena del administrador debe tener al menos 8 caracteres.'];
    }
    if (Database::row('SELECT id FROM users WHERE email = ?', [$email])) {
        return ['ok' => false, 'message' => 'Ese correo ya esta registrado.'];
    }

    $role = Database::row("SELECT id FROM roles WHERE name = 'executive'");
    if (!$role) return ['ok' => false, 'message' => 'No existe el rol de administrador de empresa.'];

    $plan = $planId > 0 ? Database::row('SELECT * FROM plans WHERE id = ?', [$planId]) : null;
    if (!$plan && !$manualAgreement) $plan = Database::row('SELECT * FROM plans ORDER BY id LIMIT 1');
    // Sin pago previo arrancamos en 'pending': el super admin activa cuando quiera.
    $status = $isDemo ? 'active' : 'pending';

    try {
        Database::begin();

        $companyId = (int)Database::execute(
            "INSERT INTO companies (name, email, phone, country, sector, plan_id, status, is_demo, provisioned_by, activated_at)
             VALUES (?,?,?,?,?,?,?,?,?, " . ($status === 'active' ? 'NOW()' : 'NULL') . ")",
            [$name, $contactEmail !== '' ? $contactEmail : (str_ends_with(strtolower($email), '.pm.local') ? null : $email), $phone ?: null, $country ?: null, $sector ?: null, $plan['id'] ?? null, $status, $isDemo, $byUser]
        );

        Database::execute(
            "INSERT INTO users (company_id, role_id, name, email, password, is_active, email_verified_at)
             VALUES (?,?,?,?,?,1,NOW())",
            [$companyId, (int)$role['id'], $adminName, $email, password_hash($password, PASSWORD_DEFAULT)]
        );
        Database::execute("INSERT INTO departments (company_id, name) VALUES (?, 'General')", [$companyId]);

        // Periodo de prueba opcional (lo define el super admin al aprovisionar).
        if ($trialDays > 0 && !$isDemo && !$manualAgreement) {
            Database::execute(
                "INSERT INTO subscriptions (company_id, plan_id, status, starts_at, ends_at)
                 VALUES (?,?, 'trial', CURDATE(), DATE_ADD(CURDATE(), INTERVAL " . (int)$trialDays . " DAY))",
                [$companyId, $plan['id']]
            );
            Database::execute("UPDATE companies SET status = 'trial' WHERE id = ?", [$companyId]);
        }

        Database::commit();
        return ['ok' => true, 'company_id' => $companyId, 'message' => 'Empresa creada.'];
    } catch (Exception $e) {
        Database::rollback();
        return ['ok' => false, 'message' => 'No se pudo crear la empresa: ' . $e->getMessage()];
    }
}

/** Version de la metodologia de evaluacion (se guarda en cada revision). */
function task_eval_rubric_version()
{
    return '2026.1';
}

/**
 * Criterios de evaluacion con su peso relativo (%).
 * Cumplimiento 35, Calidad 30, Puntualidad 20, Evidencia 15.
 * `computed` = lo calcula el sistema (puntualidad).
 */
function deliverable_review_criteria()
{
    return [
        'compliance' => [
            'label'  => 'Cumplimiento de lo solicitado',
            'weight' => 35.0,
            'hint'   => 'Cuanto cumple la entrega con los requisitos acordados, sin exigir nada no comunicado.',
        ],
        'quality' => [
            'label'  => 'Calidad y exactitud',
            'weight' => 30.0,
            'hint'   => 'Correccion, orden y nivel de acabado del resultado entregado.',
        ],
        'punctuality' => [
            'label'  => 'Puntualidad',
            'weight' => 20.0,
            'hint'   => 'Cumplimiento del plazo vigente, sin contar el tiempo de espera por revision.',
            'computed' => true,
        ],
        'evidence' => [
            'label'  => 'Evidencia y documentación',
            'weight' => 15.0,
            'hint'   => 'Archivos, enlaces, pruebas o documentacion que respaldan el resultado.',
        ],
    ];
}

/** Niveles de logro con su puntaje (0..100). */
function task_eval_levels()
{
    return [
        'sobresaliente' => ['score' => 100.0, 'label' => 'Sobresaliente'],
        'satisfactorio' => ['score' => 85.0,  'label' => 'Satisfactorio'],
        'parcial'       => ['score' => 70.0,  'label' => 'Parcial'],
        'insuficiente'  => ['score' => 50.0,  'label' => 'Insuficiente'],
        'no_cumple'     => ['score' => 0.0,   'label' => 'No cumple'],
    ];
}

/** Puntaje de un nivel. Devuelve null si la clave no es valida. */
function task_eval_level_value($key)
{
    $levels = task_eval_levels();
    $key = (string)$key;
    return isset($levels[$key]) ? (float)$levels[$key]['score'] : null;
}

/** Etiqueta legible de un nivel. */
function task_eval_level_label($key)
{
    $levels = task_eval_levels();
    return $levels[(string)$key]['label'] ?? '';
}

/** Descripcion de cada nivel por criterio (guia de calificacion). */
function task_eval_level_descriptions($criterion)
{
    $c = (string)$criterion;
    $all = [
        'sobresaliente' => [
            'compliance' => 'Cumple todos los requisitos y aporta valor adicional dentro del alcance.',
            'quality'    => 'Resultado correcto, verificado y con acabado ejemplar.',
            'evidence'   => 'Evidencia completa y clara; permite reproducir el trabajo.',
            'punctuality'=> 'Entregado dentro del plazo vigente.',
        ],
        'satisfactorio' => [
            'compliance' => 'Cumple todos los requisitos solicitados.',
            'quality'    => 'Resultado correcto y utilizable, sin errores relevantes.',
            'evidence'   => 'Evidencia suficiente que respalda el resultado.',
            'punctuality'=> 'Entregado en el plazo, con demora dentro de la tolerancia.',
        ],
        'parcial' => [
            'compliance' => 'Cumple la mayoria, pero quedan requisitos pendientes.',
            'quality'    => 'Utilizable, con errores menores que no impiden usarlo.',
            'evidence'   => 'Evidencia parcial; falta alguna prueba o documento.',
            'punctuality'=> 'Entregado con demora respecto del plazo vigente.',
        ],
        'insuficiente' => [
            'compliance' => 'Cumple una parte minima; falta la mayor parte de lo solicitado.',
            'quality'    => 'Errores que dificultan su uso.',
            'evidence'   => 'Evidencia escasa o poco clara.',
            'punctuality'=> 'Entregado con una demora considerable.',
        ],
        'no_cumple' => [
            'compliance' => 'No entrega lo solicitado.',
            'quality'    => 'Errores que impiden utilizarlo.',
            'evidence'   => 'Ausencia de la evidencia requerida.',
            'punctuality'=> 'No aplica / sin fecha valida.',
        ],
    ];
    $out = [];
    foreach (task_eval_levels() as $k => $l) {
        $out[$k] = $all[$k][$c] ?? '';
    }
    return $out;
}

/**
 * Pesos normalizados (suman 100) solo para los criterios aplicables.
 * Si la puntualidad no aplica, su peso se reparte proporcionalmente entre
 * los demas criterios.
 */
function task_eval_weights(array $applicable = null)
{
    $criteria = deliverable_review_criteria();
    if ($applicable === null) $applicable = array_keys($criteria);
    $applicable = array_values(array_intersect(array_keys($criteria), array_map('strval', $applicable)));
    $w = [];
    $sum = 0.0;
    foreach ($applicable as $k) {
        $w[$k] = max(0, (float)$criteria[$k]['weight']);
        $sum += $w[$k];
    }
    foreach ($w as $k => $v) $w[$k] = $sum > 0 ? $v / $sum * 100 : 0.0;
    return $w;
}

/**
 * Nota ponderada server-side (0..100, 2 decimales) con redistribucion.
 * $scores: criterio => puntaje 0..100 (solo aplicables).
 */
function task_eval_weighted_score(array $scores, array $applicable)
{
    $weights = task_eval_weights($applicable);
    $total = 0.0;
    foreach ($weights as $k => $w) {
        $total += ((float)($scores[$k] ?? 0)) * $w / 100;
    }
    return (float) max(0, min(100, round($total, 2)));
}

/** Pesos de los criterios normalizados a 100 (compatibilidad). */
function deliverable_review_weights()
{
    return task_eval_weights();
}

/** Normaliza un valor de criterio a 0..100. Devuelve null si no es valido. */
function deliverable_criterion_value($raw)
{
    if ($raw === null || $raw === '' || !is_numeric($raw)) return null;
    $v = round((float)$raw, 2);
    if ($v < 0 || $v > 100) return null;
    return $v;
}

/** Nota ponderada: compatibilidad con la firma anterior (quality/compliance/punctuality). */
function deliverable_weighted_score($quality, $compliance, $punctuality)
{
    return task_eval_weighted_score([
        'quality'     => (float)$quality,
        'compliance'  => (float)$compliance,
        'punctuality' => (float)$punctuality,
    ], ['quality', 'compliance', 'punctuality']);
}

/**
 * Politica de puntualidad configurada para la empresa.
 * Por defecto `sin_penalizacion`: no se inventan descuentos; la puntualidad
 * no aplica y su peso se reparte. El proveedor/admin puede activar una regla.
 */
function task_punctuality_policy($companyId)
{
    $cfg = scoring_config($companyId);
    $policy = (string)($cfg['punctuality_policy'] ?? 'sin_penalizacion');
    if (!in_array($policy, ['sin_penalizacion', 'binaria', 'proporcional'], true)) {
        $policy = 'sin_penalizacion';
    }
    return [
        'policy'      => $policy,
        'grace_days'  => max(0, (int)($cfg['punctuality_grace_days'] ?? 0)),
        'step_points' => max(0, (float)($cfg['punctuality_step_points'] ?? 10)),
        'min'         => max(0, min(100, (float)($cfg['punctuality_min'] ?? 0))),
    ];
}

/** Etiqueta legible de la politica de puntualidad. */
function task_punctuality_policy_label($policy)
{
    $map = [
        'sin_penalizacion' => 'Sin penalización automática (peso redistribuido)',
        'binaria'          => 'Binaria (a tiempo 100 / tarde 0)',
        'proporcional'     => 'Proporcional (descuento por día de demora)',
    ];
    return $map[(string)$policy] ?? (string)$policy;
}

/**
 * Plazo efectivo de una entrega: el de correccion si existe (reentrega),
 * si no el plazo original. Se conserva el original por separado.
 */
function task_effective_due_date($deliverable)
{
    $correction = $deliverable['correction_due_date'] ?? null;
    if ($correction) return ['date' => $correction, 'basis' => 'plazo_correccion'];
    $orig = $deliverable['original_due_date'] ?? ($deliverable['due_date'] ?? null);
    return ['date' => $orig, 'basis' => 'plazo_original'];
}

/**
 * Calcula la puntualidad (0..100) desde el plazo vigente y la fecha de entrega.
 * El tiempo de espera por revision se resta/excluye por separado
 * (`review_wait_days`); aqui solo se comparan plazo y fecha de entrega.
 *
 * @param string|null $basis 'plazo_original' o 'plazo_correccion', para que el
 *                           historial diga contra qué fecha se midió.
 * @return array{applicable:bool,score:?float,basis:string,late_days:?float,label:string}
 */
function task_compute_punctuality($dueDate, $deliveredDate, $companyId, $policy = null, $basis = 'plazo_original')
{
    if ($policy === null) $policy = task_punctuality_policy($companyId);
    $basis = ($basis === 'plazo_correccion') ? 'plazo_correccion' : 'plazo_original';

    if (!$dueDate || !$deliveredDate) {
        return [
            'applicable' => false, 'score' => null, 'basis' => 'no_aplica', 'late_days' => null,
            'label' => 'Sin fecha límite válida: el peso de puntualidad se reparte entre los demás criterios.',
        ];
    }
    if ($policy['policy'] === 'sin_penalizacion') {
        return [
            'applicable' => false, 'score' => null, 'basis' => 'no_aplica', 'late_days' => null,
            'label' => 'Política sin penalización automática: el peso de puntualidad se reparte entre los demás criterios.',
        ];
    }

    $due = date_create($dueDate);
    $del = date_create($deliveredDate);
    if (!$due || !$del) {
        return [
            'applicable' => false, 'score' => null, 'basis' => 'no_aplica', 'late_days' => null,
            'label' => 'Fecha límite inválida: el peso de puntualidad se reparte entre los demás criterios.',
        ];
    }

    $diffDays = (int)$due->diff($del)->format('%r%a'); // positivo = entregado despues del plazo
    $lateDays = max(0, $diffDays);
    $netLate  = max(0, $lateDays - $policy['grace_days']);

    if ($policy['policy'] === 'binaria') {
        $score = ($netLate > 0) ? 0.0 : 100.0;
    } else { // proporcional
        $score = 100.0 - ($policy['step_points'] * $netLate);
        $score = max($policy['min'], min(100.0, $score));
    }
    $score = round($score, 2);

    $dueLabel = date_format($due, 'd/m/Y');
    if ($netLate <= 0) {
        $label = 'Entregado a tiempo (plazo ' . $dueLabel . ').';
    } else {
        $label = 'Entregado ' . $netLate . ' día(s) tarde (plazo ' . $dueLabel . ').';
    }
    return [
        'applicable' => true,
        'score'      => $score,
        'basis'      => $basis,
        'late_days'  => $lateDays,
        'label'      => $label . ($basis === 'plazo_correccion' ? ' (plazo de corrección acordado tras la devolución).' : ''),
    ];
}

/** Clasificacion automatica segun la nota final. */
function deliverable_classification($score)
{
    $s = (float)$score;
    if ($s >= 90) return 'excelente';
    if ($s >= 80) return 'muy_bueno';
    if ($s >= 70) return 'cumple';
    return 'requiere_mejora';
}

/** Texto legible de la clasificacion. */
function deliverable_classification_label($key)
{
    $map = [
        'excelente'       => 'Excelente',
        'muy_bueno'       => 'Muy bueno',
        'cumple'          => 'Cumple',
        'requiere_mejora' => 'Requiere mejora',
    ];
    return $map[(string)$key] ?? (string)$key;
}

/** Clase CSS del badge segun la clasificacion. */
function deliverable_classification_badge($key)
{
    $map = [
        'excelente'       => 'badge-success',
        'muy_bueno'       => 'badge-success',
        'cumple'          => 'badge-info',
        'requiere_mejora' => 'badge-warning',
    ];
    return $map[(string)$key] ?? 'badge-secondary';
}

/**
 * Factor (0..1) con que una entrega aprobado aporta al desempeno.
 * Una aprobacion anterior sin calificacion conserva su aporte completo.
 */
function deliverable_score_factor($deliverable)
{
    $score = $deliverable['final_score'] ?? null;
    if ($score === null || $score === '') return 1.0;
    return max(0, min(1, (float)$score / 100));
}

/**
 * Mapa task_id => factor (0..1) de la entrega aprobada que calificio cada
 * tarea del empleado (solo la entrega aprobada mas reciente de cada tarea).
 * La nota vive en la entrega y se aplica una sola vez: sobre la tarea que
 * completo, de modo que no se cuenta dos veces la misma calificacion.
 */
function deliverable_task_grade_map($companyId, $employeeId)
{
    $map = [];
    try {
    $rows = Database::query(
        "SELECT d.task_id, d.final_score
         FROM deliverables d
         JOIN (
             SELECT task_id, employee_id, MAX(id) AS last_id
             FROM deliverables
             WHERE company_id = ? AND employee_id = ? AND task_id IS NOT NULL
               AND status IN ('aprobado','completada')
             GROUP BY task_id, employee_id
         ) x ON x.last_id = d.id",
        [(int)$companyId, (int)$employeeId]
    );
    } catch (Exception $e) {
        // Sin la columna final_score no se puede ponderar: aporte completo.
        return [];
    }
    foreach ($rows as $r) {
        $score = $r['final_score'];
        $map[(int)$r['task_id']] = ($score === null || $score === '')
            ? 1.0
            : max(0, min(1, (float)$score / 100));
    }
    return $map;
}

/** Historial de revisiones de una entrega (revisor, fecha, decision, nota, comentario). */
function deliverable_reviews($deliverableId, $companyId)
{
    deliverables_ensure_review_schema();
    return Database::query(
        "SELECT dr.*, u.name AS reviewer_name
         FROM deliverable_reviews dr
         LEFT JOIN users u ON u.id = dr.reviewer_user_id
         WHERE dr.deliverable_id = ? AND dr.company_id = ?
         ORDER BY dr.id ASC",
        [(int)$deliverableId, (int)$companyId]
    );
}

/**
 * El usuario actual puede consultar el detalle de la entrega?
 * (empleado dueno de la entrega o revisor autorizado dentro de la empresa)
 */
function can_view_deliverable_review($deliverable, $userId = null)
{
    if (empty($deliverable['id']) || !scoped_resource('deliverables', $deliverable['id'])) return false;
    $uid   = (int)($userId ?? (int)($GLOBALS['current_user']['id'] ?? 0));
    $myEmp = (int)(my_employee_id() ?: 0);
    if ($myEmp > 0 && (int)$deliverable['employee_id'] === $myEmp) return true;
    return can('entregables.revisar') && (bool)scoped_resource('deliverables', $deliverable['id'], true);
}

/**
 * Datos de nota listos para pintar: nota final, clasificacion y el aviso de
 * aprobacion anterior sin calificacion (compatibilidad con los datos previos).
 */
function deliverable_score_display($deliverable)
{
    $isApproved = in_array($deliverable['status'] ?? '', ['aprobado', 'completada'], true);
    $score      = $deliverable['final_score'] ?? null;
    $class      = $deliverable['classification'] ?? null;
    if (!$class && $score !== null && $score !== '') $class = deliverable_classification($score);
    return [
        'score'         => ($score === null || $score === '') ? null : (float)$score,
        'classification' => $class ?: null,
        'label'         => $class ? deliverable_classification_label($class) : '',
        'badge'         => $class ? deliverable_classification_badge($class) : 'badge-secondary',
        'legacy'        => $isApproved && ($score === null || $score === ''),
        'approved'      => $isApproved,
        'weight'        => ($score === null || $score === '') ? null : deliverable_score_factor($deliverable) * 100,
    ];
}

/** Nota final en texto ("85 / 100") o el aviso de aprobacion anterior. */
function deliverable_score_text($deliverable)
{
    $d = deliverable_score_display($deliverable);
    if ($d['score'] === null) {
        return $d['legacy'] ? 'Aprobación anterior sin calificación' : '—';
    }
    return number_format($d['score'], 1, ',', '.') . ' / 100';
}

/** Badge de la nota + clasificacion (o el aviso de aprobacion anterior). */
function deliverable_score_badge($deliverable)
{
    $d = deliverable_score_display($deliverable);
    if ($d['score'] === null) {
        if ($d['legacy']) {
            return '<span class="badge badge-secondary" title="Aprobación registrada antes de la calificación por criterios">Aprobación anterior sin calificación</span>';
        }
        return '';
    }
    return '<span class="badge ' . $d['badge'] . '" title="Nota ponderada: '
        . e(number_format($d['score'], 1, ',', '.')) . ' / 100">'
        . e(number_format($d['score'], 1, ',', '.')) . ' &middot; ' . e($d['label']) . '</span>';
}

/**
 * Criterios manuales (cumplimiento, calidad, evidencia) con su peso y un
 * selector de nivel. La puntualidad se pinta aparte (calculada por el sistema).
 * $inputName: prefijo de los names (por defecto "level").
 * $values: criterio => clave de nivel seleccionada.
 */
function deliverable_criteria_rows_html($inputName = 'level', $values = null)
{
    $out = '';
    foreach (deliverable_review_criteria() as $key => $c) {
        if (!empty($c['computed'])) continue;
        $val    = is_array($values) ? (string)($values[$key] ?? '') : '';
        $levels = task_eval_levels();
        $descs  = task_eval_level_descriptions($key);
        $descJson = json_encode($descs, JSON_UNESCAPED_UNICODE);

        $options = '<option value="">— Seleccionar —</option>';
        foreach ($levels as $lk => $lv) {
            $sel = ($val === (string)$lk) ? ' selected' : '';
            $options .= '<option value="' . e($lk) . '" data-score="' . e((string)(float)$lv['score']) . '"' . $sel . '>' . e($lv['label']) . ' · ' . e(number_format($lv['score'], 0, ',', '.')) . '</option>';
        }

        $out .= '<div class="review-criterion" data-criterion="' . e($key) . '"'
            . ' data-weight="' . e(number_format($c['weight'], 2, '.', '')) . '"'
            . ' data-descriptions="' . e($descJson) . '"'
            . ' style="padding:12px;border:1px solid #e2e8f0;border-radius:10px;margin-bottom:8px">'
            . '<div style="font-size:13px;font-weight:600;color:#334155">' . e($c['label'])
            . ' <span class="badge badge-info">' . e(number_format($c['weight'], 0, ',', '.')) . ' %</span></div>'
            . '<div class="text-muted" style="font-size:12px;margin-bottom:8px">' . e($c['hint']) . '</div>'
            . '<select name="' . e($inputName) . '[' . e($key) . ']" class="form-input js-level" data-criterion="' . e($key) . '">'
            . $options . '</select>'
            . '<div class="js-level-desc text-muted" data-criterion="' . e($key) . '" style="font-size:12px;margin-top:6px"></div>'
            . '</div>';
    }
    return $out;
}

/** Fila informativa de puntualidad (calculada por el sistema) para el formulario. */
function deliverable_punctuality_row_html($deliverable, $companyId)
{
    $eff = task_effective_due_date($deliverable);
    $delivered = $deliverable['submitted_at'] ?? ($deliverable['created_at'] ?? date('Y-m-d'));
    $p = task_compute_punctuality($eff['date'], $delivered, $companyId);
    $policy = task_punctuality_policy($companyId);

    $weight = (float)(deliverable_review_criteria()['punctuality']['weight'] ?? 0);
    $out  = '<div class="review-criterion review-criterion-computed" data-criterion="punctuality"'
          . ' data-weight="' . e(number_format($weight, 2, '.', '')) . '" data-computed="1"'
          . ' data-applicable="' . ($p['applicable'] ? '1' : '0') . '"'
          . ' data-score="' . ($p['applicable'] ? e(number_format((float)$p['score'], 2, '.', '')) : '') . '"'
          . ' style="padding:12px;border:1px solid #e2e8f0;border-radius:10px;margin-bottom:8px;background:#f8fafc">'
          . '<div style="font-size:13px;font-weight:600;color:#334155">'
          . e(deliverable_review_criteria()['punctuality']['label'])
          . ' <span class="badge badge-info">' . e(number_format($weight, 0, ',', '.')) . ' %</span></div>'
          . '<div class="text-muted" style="font-size:12px;margin-bottom:6px">Política: '
          . e(task_punctuality_policy_label($policy['policy'])) . '</div>'
          . '<div style="font-size:13px;color:#334155">'
          . ($p['applicable']
                ? '<strong>' . e(number_format((float)$p['score'], 0, ',', '.')) . ' / 100</strong> · ' . e($p['label'])
                : '<strong>No aplica</strong> · ' . e($p['label']))
          . '</div>'
          . '</div>';
    return $out;
}

/**
 * Verificación de requisitos para el formulario de revisión (HTML).
 * Cada requisito se marca cumple / parcial / no cumple, con nota opcional.
 */
function deliverable_requirements_rows_html($taskId, $companyId)
{
    $reqs = task_requirements($taskId, $companyId);
    if (!$reqs) {
        return '<p class="text-muted" style="font-size:13px;margin:0">Esta entrega no tiene requisitos de aceptación definidos en su tarea.</p>';
    }
    $out = '';
    foreach ($reqs as $r) {
        $rid = (int)$r['id'];
        $required = (int)$r['is_required'] === 1;
        $out .= '<div class="review-requirement" data-required="' . ($required ? '1' : '0') . '" style="padding:10px 12px;border:1px solid #e2e8f0;border-radius:10px;margin-bottom:8px">'
            . '<div style="font-size:13px;font-weight:600;color:#334155">' . e($r['label'])
            . ($required ? ' <span class="badge badge-warning">Indispensable</span>' : '')
            . '</div>'
            . (!empty($r['description']) ? '<div class="text-muted" style="font-size:12px">' . e($r['description']) . '</div>' : '')
            . (!empty($r['evidence_expected']) ? '<div class="text-muted" style="font-size:12px">Evidencia esperada: ' . e($r['evidence_expected']) . '</div>' : '')
            . '<div style="display:grid;grid-template-columns:170px 1fr;gap:8px;margin-top:6px">'
            . '<select name="req[' . $rid . ']" class="form-select js-requirement">'
            . '<option value="">— Seleccionar —</option>'
            . '<option value="cumple">Cumple</option>'
            . '<option value="parcial">Parcial</option>'
            . '<option value="no_cumple">No cumple</option>'
            . '</select>'
            . '<input type="text" name="req_note[' . $rid . ']" class="form-input" placeholder="Nota (opcional)">'
            . '</div></div>';
    }
    return $out;
}

/**
 * Requisitos definidos para una tarea, ordenados.
 * Por defecto excluye los dados de baja (se conservan como historial, pero no
 * se vuelven a exigir en revisiones ni nuevas entregas).
 */
function task_requirements($taskId, $companyId, $includeRetired = false)
{
    task_eval_ensure_schema();
    try {
        $sql = "SELECT * FROM task_requirements WHERE task_id = ? AND company_id = ?";
        if (!$includeRetired) $sql .= " AND label NOT LIKE '[retirado] %'";
        $sql .= " ORDER BY sort_order ASC, id ASC";
        return Database::query($sql, [(int)$taskId, (int)$companyId]);
    } catch (Exception $e) {
        return [];
    }
}

/** Verificacion de requisitos registrada en una revision. */
function deliverable_review_requirements($reviewId, $companyId)
{
    task_eval_ensure_schema();
    try {
        return Database::query(
            "SELECT * FROM deliverable_review_requirements WHERE review_id = ? AND company_id = ? ORDER BY id ASC",
            [(int)$reviewId, (int)$companyId]
        );
    } catch (Exception $e) {
        return [];
    }
}

/**
 * Desglose de una revisión para el historial: niveles, pesos aplicados,
 * puntualidad y requisitos verificados/pendientes. Usa el snapshot guardado
 * en la revisión, no la rúbrica vigente (el historial es inmutable).
 */
function review_breakdown_html($review, $companyId = null)
{
    $parts = [];

    $lv = [
        'compliance'  => $review['level_compliance'] ?? null,
        'quality'     => $review['level_quality'] ?? null,
        'evidence'    => $review['level_evidence'] ?? null,
        'punctuality' => null,
    ];
    $meta = [];
    $decoded = null;
    if (!empty($review['methodology'])) {
        $decoded = json_decode($review['methodology'], true);
        if (is_array($decoded)) $meta = $decoded;
    }
    $weights = (is_array($meta) && isset($meta['weights_applied']) && is_array($meta['weights_applied']))
        ? $meta['weights_applied']
        : [];

    foreach (['compliance' => 'Cumplimiento', 'quality' => 'Calidad', 'evidence' => 'Evidencia'] as $k => $label) {
        $score = $review['score_' . $k] ?? null;
        if ($score === null && $k === 'evidence') $score = $review['evidence_score'] ?? null;
        if ($score === null) continue;
        $w = $weights[$k] ?? null;
        $text = $label . ': <b>' . e(number_format((float)$score, 0, ',', '.')) . '</b>';
        if ($w !== null) $text .= ' (' . e(number_format((float)$w, 1, ',', '.')) . ' %)';
        $lvl = $lv[$k] ?? null;
        if ($lvl) $text .= ' · ' . e(task_eval_level_label($lvl));
        $parts[] = $text;
    }
    $ps = $review['score_punctuality'] ?? null;
    if ($ps !== null) {
        $w = $weights['punctuality'] ?? null;
        $text = 'Puntualidad: <b>' . e(number_format((float)$ps, 0, ',', '.')) . '</b>';
        if ($w !== null) $text .= ' (' . e(number_format((float)$w, 1, ',', '.')) . ' %)';
        if (!empty($review['late_days'])) $text .= ' · ' . e(number_format((float)$review['late_days'], 0, ',', '.')) . ' día(s) tarde';
        $parts[] = $text;
    }

    $out = '';
    if ($parts) {
        $out .= '<div class="text-muted" style="font-size:12px">' . implode(' · ', $parts) . '</div>';
    }
    if (!empty($review['redistribution_note'])) {
        $out .= '<div class="text-muted" style="font-size:12px">' . e($review['redistribution_note']) . '</div>';
    }
    if (!empty($review['requirements_pending'])) {
        $out .= '<div class="badge badge-warning" style="font-size:12px">Requisitos sin cumplir: ' . e($review['requirements_pending']) . '</div>';
    }
    return $out;
}

/** Snapshot JSON de la metodologia aplicada (los cambios futuros no alteran el historial). */
function task_eval_methodology_snapshot(array $data = [])
{
    $criteria = [];
    foreach (deliverable_review_criteria() as $k => $c) $criteria[$k] = (float)$c['weight'];
    $levels = [];
    foreach (task_eval_levels() as $k => $l) $levels[$k] = (float)$l['score'];
    return json_encode([
        'rubric_version'            => task_eval_rubric_version(),
        'criteria'                  => $criteria,
        'levels'                    => $levels,
        'applicable'                => $data['applicable'] ?? array_keys($criteria),
        'weights_applied'           => $data['weights'] ?? [],
        'punctuality'               => $data['punctuality'] ?? null,
        'classification_thresholds' => ['excelente' => 90, 'muy_bueno' => 80, 'cumple' => 70],
        'computed_at'               => date('c'),
    ], JSON_UNESCAPED_UNICODE);
}

function deliverables_ensure_status()
{
    try {
        $col = Database::row("SHOW COLUMNS FROM deliverables LIKE 'status'");
        if ($col && isset($col['Type']) && stripos($col['Type'], "'completada'") !== false) {
            return;
        }
        Database::execute(
            "ALTER TABLE deliverables MODIFY COLUMN status ENUM('pendiente','entregado','aprobado','rechazado','completada') NOT NULL DEFAULT 'pendiente'"
        );
    } catch (Exception $e) {
        // la migración nunca debe tumbar la operación principal
    }
}

/** Devuelve la configuración de scoring de una empresa (crea la fila por defecto si falta). */
function scoring_config($companyId)
{
    scoring_ensure_table();
    $cfg = Database::row('SELECT * FROM scoring_config WHERE company_id = ?', [(int)$companyId]);
    if ($cfg) return $cfg;
    // Default sensible: equilibrado.
    $key = (int)$companyId;
    // No insertamos en cada lectura; solo devolvemos los defaults.
    return ['company_id' => $key, 'weight_tasks' => 40.0, 'weight_objectives' => 35.0, 'weight_deliverables' => 25.0, 'weight_assignments' => 60.0, 'max_score' => 100, 'enabled' => 1, 'updated_at' => null];
}

/** Pesos normalizados [tasks, objectives, deliverables] en puntos dentro del max_score. */
function scoring_weights($companyId)
{
    $cfg = scoring_config($companyId);
    $max = max(1, (float)$cfg['max_score']);
    $t  = max(0, (float)$cfg['weight_tasks']);
    $o  = max(0, (float)$cfg['weight_objectives']);
    $d  = max(0, (float)$cfg['weight_deliverables']);
    $sum = ($t + $o + $d) > 0 ? ($t + $o + $d) : 1;
    // Normaliza a proporción del max_score.
    return [
        'tasks'        => $t / $sum * $max,
        'objectives'   => $o / $sum * $max,
        'deliverables' => $d / $sum * $max,
        'max_score'    => $max,
        'cfg'          => $cfg,
    ];
}

/**
 * Calcula el puntaje (0..max_score) de un empleado en un período.
 * $from/$to son fechas 'Y-m-d' (nullable = sin límite).
 * - Tarea lograda: status = 'completada'.
 * - Objetivo: aporta en proporción a su progress (avance parcial).
 * - Entregable aprobado: aporta completo.
 * Ítems sin fecha quedan dentro del período (no se excluyen).
 */
function employee_score($companyId, $employeeId, $from = null, $to = null)
{
    evaluations_ensure_columns();
    $employeeId = (int)$employeeId;
    $companyId  = (int)$companyId;
    $w = scoring_weights($companyId);
    $max = $w['max_score'];

    $scope = '';
    $params = [$companyId, $employeeId];
    if ($from !== null) { $scope .= ' AND (created_at IS NULL OR created_at >= ?)'; $params[] = $from . ' 00:00:00'; }
    if ($to   !== null) { $scope .= ' AND (created_at IS NULL OR created_at <= ?)'; $params[] = $to . ' 23:59:59'; }

    // ---- Tareas ----
    // Cada tarea completada aporta proporcionalmente a la nota con que se
    // califico su entrega (nota 85 -> 85% del aporte de la tarea). Las
    // aprobaciones anteriores sin calificacion conservan el aporte completo.
    deliverables_ensure_review_schema();
    $taskRows = Database::query("SELECT id, status FROM tasks WHERE company_id=? AND assignee_id=? $scope", $params);
    $nTasks   = count($taskRows);
    // Tareas completadas cuya reapertura fue aprobada sin puntos (aportan 0)
    $noPointsTasks = [];
    $npRows = Database::query(
        "SELECT t.id FROM tasks t
         JOIN task_reaperturas rp ON rp.task_id = t.id AND rp.employee_id = t.assignee_id
         WHERE t.company_id = ? AND t.assignee_id = ? AND t.status = 'completada'
           AND rp.status = 'aprobada' AND rp.points = 'quitar' $scope",
        $params
    );
    foreach ($npRows as $np) $noPointsTasks[(int)$np['id']] = true;
    $gradeMap  = deliverable_task_grade_map($companyId, $employeeId);
    $taskUnits = 0;
    $doneTasks = 0;
    foreach ($taskRows as $tr) {
        if ($tr['status'] !== 'completada') continue;
        if (isset($noPointsTasks[(int)$tr['id']])) continue;
        $taskUnits += $gradeMap[(int)$tr['id']] ?? 1.0;
        $doneTasks++;
    }
    $tasksScore = $nTasks > 0 ? $w['tasks'] * ($taskUnits / $nTasks) : 0;

    // ---- Objetivos (reparte por cantidad; aporta según progress) ----
    $objScope = $scope;
    $objParams = $params;
    $objectives = Database::query("SELECT COUNT(*) c, COALESCE(SUM(progress/100),0) done FROM objectives WHERE company_id=? AND responsible_id=? $objScope", $objParams);
    $nObj = (int)($objectives[0]['c'] ?? 0);
    $objDone = (float)($objectives[0]['done'] ?? 0);
    $objectivesScore = $nObj > 0 ? $w['objectives'] * ($objDone / $nObj) : 0;

    // ---- Entregables (aprobados) ----
    // Solo los entregables independientes (sin tarea asociada). Los que son
    // evidencia de una tarea se cuentan una sola vez, en el componente tareas,
    // ponderados por su nota. Asi se evita el doble conteo.
    $delScope = $scope;
    $delScope .= ' AND task_id IS NULL';
    $delivers = Database::query("SELECT COUNT(*) c, SUM(status IN ('aprobado','completada')) done FROM deliverables WHERE company_id=? AND employee_id=? $delScope", $params);
    $nDel = (int)($delivers[0]['c'] ?? 0);
    $doneDel = (int)($delivers[0]['done'] ?? 0);
    $delivScore = $nDel > 0 ? $w['deliverables'] * ($doneDel / $nDel) : 0;

    $total = round($tasksScore + $objectivesScore + $delivScore, 2);
    return [
        'total'        => min($max, $total),
        'max_score'    => $max,
        'tasks'        => round($tasksScore, 2),
        'objectives'   => round($objectivesScore, 2),
        'deliverables' => round($delivScore, 2),
        'items'        => [
            'tasks' => ['total' => $nTasks, 'done' => $doneTasks],
            'objectives' => ['total' => $nObj, 'done' => round($objDone, 2)],
            'deliverables' => ['total' => $nDel, 'done' => $doneDel],
        ],
    ];
}

/**
 * Componente "cumplimiento de asignaciones" para la nota de evaluación.
 * Devuelve el puntaje automático normalizado a 0..100 (qué tanto cumplió
 * el empleado sus tareas, objetivos y entregables) y el % de peso que
 * tiene dentro de la calificación (weight_assignments de la metodología).
 */
function employee_cycle_score($companyId, $employeeId, $assignmentId, $cycleId)
{
    $companyId=(int)$companyId; $employeeId=(int)$employeeId; $assignmentId=(int)$assignmentId; $cycleId=(int)$cycleId;
    $cycle=Database::row('SELECT starts_on,ends_on FROM performance_cycles WHERE id=? AND company_id=?',[$cycleId,$companyId]);
    $assignment=Database::row('SELECT id FROM employee_assignments WHERE id=? AND company_id=? AND employee_id=?',[$assignmentId,$companyId,$employeeId]);
    if(!$cycle || !$assignment) throw new InvalidArgumentException('El ciclo o la asignación de la evaluación no es válido.');
    $from=$cycle['starts_on']; $to=$cycle['ends_on']; $w=scoring_weights($companyId); $max=$w['max_score'];
    deliverables_ensure_review_schema();
    // Un trabajo entra si está ligado a una meta del ciclo o si su creación/plazo
    // pertenece al período. Siempre debe ser de la asignación evaluada.
    $tasks=Database::query("SELECT t.id,t.status FROM tasks t LEFT JOIN objectives o ON o.id=t.objective_id AND o.company_id=t.company_id LEFT JOIN performance_goals g ON g.id=o.performance_goal_id AND g.company_id=o.company_id WHERE t.company_id=? AND t.assignee_id=? AND t.assignment_id=? AND ((g.cycle_id=?) OR (t.created_at>=? AND t.created_at<DATE_ADD(?,INTERVAL 1 DAY)) OR t.due_date BETWEEN ? AND ?)",[$companyId,$employeeId,$assignmentId,$cycleId,$from,$to,$from,$to]);
    $noPoints=[];
    if($tasks) {
        $ids=array_map(static fn($t)=>(int)$t['id'],$tasks);
        $marks=implode(',',array_fill(0,count($ids),'?'));
        $rows=Database::query("SELECT DISTINCT task_id FROM task_reaperturas WHERE company_id=? AND employee_id=? AND status='aprobada' AND points='quitar' AND task_id IN ($marks)",array_merge([$companyId,$employeeId],$ids));
        foreach($rows as $row) $noPoints[(int)$row['task_id']]=true;
    }
    $gradeMap=deliverable_task_grade_map($companyId,$employeeId);
    $taskUnits=0; $doneTasks=0;
    foreach($tasks as $t) {
        if($t['status']!=='completada' || isset($noPoints[(int)$t['id']])) continue;
        $doneTasks++; $taskUnits+=$gradeMap[(int)$t['id']]??1.0;
    }
    $nTasks=count($tasks); $tasksScore=$nTasks ? $w['tasks']*$taskUnits/$nTasks : 0;
    $objectives=Database::query("SELECT o.progress FROM objectives o LEFT JOIN performance_goals g ON g.id=o.performance_goal_id AND g.company_id=o.company_id WHERE o.company_id=? AND o.responsible_id=? AND o.assignment_id=? AND (g.cycle_id=? OR (o.created_at>=? AND o.created_at<DATE_ADD(?,INTERVAL 1 DAY)) OR o.due_date BETWEEN ? AND ?)",[$companyId,$employeeId,$assignmentId,$cycleId,$from,$to,$from,$to]);
    $nObj=count($objectives); $objDone=0;
    foreach($objectives as $o) $objDone+=max(0,min(1,(float)$o['progress']/100));
    $objectivesScore=$nObj ? $w['objectives']*$objDone/$nObj : 0;
    $deliverables=Database::query("SELECT d.status FROM deliverables d LEFT JOIN objectives o ON o.id=d.objective_id AND o.company_id=d.company_id LEFT JOIN performance_goals g ON g.id=o.performance_goal_id AND g.company_id=o.company_id WHERE d.company_id=? AND d.employee_id=? AND d.assignment_id=? AND d.task_id IS NULL AND (g.cycle_id=? OR d.due_date BETWEEN ? AND ? OR d.delivered_at BETWEEN ? AND ?)",[$companyId,$employeeId,$assignmentId,$cycleId,$from,$to,$from,$to]);
    $nDel=count($deliverables); $doneDel=0;
    foreach($deliverables as $d) if(in_array($d['status'],['aprobado','completada'],true)) $doneDel++;
    $delivScore=$nDel ? $w['deliverables']*$doneDel/$nDel : 0;
    $total=round($tasksScore+$objectivesScore+$delivScore,2);
    return ['total'=>min($max,$total),'max_score'=>$max,'tasks'=>round($tasksScore,2),'objectives'=>round($objectivesScore,2),'deliverables'=>round($delivScore,2),'items'=>['tasks'=>['total'=>$nTasks,'done'=>$doneTasks],'objectives'=>['total'=>$nObj,'done'=>round($objDone,2)],'deliverables'=>['total'=>$nDel,'done'=>$doneDel]]];
}

function evaluation_assignment_share($companyId, $employeeId, $cycleId = null, $assignmentId = null)
{
    if ($cycleId && !$assignmentId) throw new InvalidArgumentException('La evaluación del ciclo necesita una asignación organizacional.');
    $s   = $cycleId && $assignmentId
        ? employee_cycle_score($companyId,$employeeId,$assignmentId,$cycleId)
        : employee_score($companyId, $employeeId);
    $max = max(1, (int)$s['max_score']);
    $cfg = scoring_config($companyId);
    $w   = max(0, min(100, (float)($cfg['weight_assignments'] ?? 60.0)));
    return [
        'auto'   => round(min(100, (float)$s['total'] / $max * 100), 1),
        'total'  => (float)$s['total'],
        'max'    => $max,
        'weight' => $w,
        'items'  => [
            'tasks'        => ['pts' => (float)$s['tasks'], 'total' => (int)($s['items']['tasks']['total'] ?? 0), 'done' => $s['items']['tasks']['done'] ?? 0],
            'objectives'   => ['pts' => (float)$s['objectives'], 'total' => (int)($s['items']['objectives']['total'] ?? 0), 'done' => $s['items']['objectives']['done'] ?? 0],
            'deliverables' => ['pts' => (float)$s['deliverables'], 'total' => (int)($s['items']['deliverables']['total'] ?? 0), 'done' => (int)($s['items']['deliverables']['done'] ?? 0)],
        ],
    ];
}

/**
 * Nota final de una evaluación compuesta por dos partes:
 *  - AUTO: cumplimiento de asignaciones medido por el sistema (0..100),
 *          ponderado por weight_assignments de la metodología.
 *  - EVALUADOR: nota que pone el evaluador (0..100), ponderada por el resto.
 * Devuelve la descomposición y el total normalizado a 0..100.
 */
function evaluation_grade($companyId, $employeeId, $evaluatorScore, $cycleId = null, $assignmentId = null)
{
    $share     = evaluation_assignment_share($companyId, $employeeId, $cycleId, $assignmentId);
    $weight    = max(0, min(100, (float)$share['weight']));
    $auto      = max(0, min(100, (float)$share['auto']));
    $evaluator = max(0, min(100, (float)$evaluatorScore));
    $final     = round($auto * ($weight / 100) + $evaluator * ((100 - $weight) / 100), 2);
    $final     = max(0, min(100, $final));
    return [
        'final'      => $final,
        'auto'       => round($auto, 1),
        'evaluator'  => round($evaluator, 1),
        'weight'     => $weight,
        'items'      => $share['items'],
    ];
}

/**
 * Evaluador automático para una evaluación según el departamento:
 *   1) El jefe del departamento (departments.manager_id).
 *   2) RRHH / Recursos Humanos (su jefe o el empleado de mayor nivel del dept.).
 *   3) El empleado de mayor nivel jerárquico de la empresa.
 * Devuelve el employee_id del evaluador, o 0 si no hay ninguno.
 */
function evaluation_default_evaluator_for_dept($companyId, $deptId, $excludeEmployeeId = 0)
{
    $companyId = (int)$companyId;
    $deptId    = (int)$deptId;
    $exclude   = (int)$excludeEmployeeId;

    // 1) Jefe de departamento
    if ($deptId > 0) {
        $mgr = Database::value(
            "SELECT d.manager_id FROM departments d
             WHERE d.id = ? AND d.company_id = ? AND d.manager_id IS NOT NULL",
            [$deptId, $companyId]
        );
        if ($mgr && (int)$mgr !== $exclude) return (int)$mgr;
    }

    // 2) Recursos Humanos ("RRHH" o "Recursos Humanos")
    $hr = Database::row(
        "SELECT id, manager_id FROM departments
         WHERE company_id = ? AND (LOWER(name) = 'rrhh' OR LOWER(name) LIKE '%recursos humanos%')
         ORDER BY (manager_id IS NOT NULL) DESC, id ASC LIMIT 1",
        [$companyId]
    );
    if ($hr) {
        if ((int)$hr['manager_id'] > 0 && (int)$hr['manager_id'] !== $exclude) return (int)$hr['manager_id'];
        $top = Database::row(
            "SELECT e.id FROM employees e
             JOIN users u ON u.id = e.user_id
             LEFT JOIN roles r ON r.id = u.role_id
             WHERE e.company_id = ? AND e.department_id = ? AND (? = 0 OR e.id <> ?)
             ORDER BY r.level DESC, e.id ASC LIMIT 1",
            [$companyId, (int)$hr['id'], $exclude, $exclude]
        );
        if ($top) return (int)$top['id'];
    }

    // 3) Empleado de mayor nivel de la empresa
    $top = Database::row(
        "SELECT e.id FROM employees e
         JOIN users u ON u.id = e.user_id
         LEFT JOIN roles r ON r.id = u.role_id
         WHERE e.company_id = ? AND (? = 0 OR e.id <> ?)
         ORDER BY r.level DESC, e.id ASC LIMIT 1",
        [$companyId, $exclude, $exclude]
    );
    return $top ? (int)$top['id'] : 0;
}

/** Supervisor directo de cada empleado, priorizando su asignación principal activa. */
function direct_supervisor_map($companyId)
{
    static $cache = [];
    $companyId = (int)$companyId;
    if (isset($cache[$companyId])) return $cache[$companyId];
    $rows = Database::query(
        "SELECT e.id, s.id AS supervisor_id, su.name AS supervisor_name
         FROM employees e
         LEFT JOIN departments d ON d.id = e.department_id AND d.company_id = e.company_id
         LEFT JOIN employees s ON s.id = COALESCE(
             (SELECT a.supervisor_id FROM employee_assignments a
              WHERE a.company_id = e.company_id AND a.employee_id = e.id
                AND a.is_primary = 1 AND a.status = 'active'
              ORDER BY a.id DESC LIMIT 1), e.supervisor_id, d.manager_id)
              AND s.company_id = e.company_id AND s.id <> e.id
         LEFT JOIN users su ON su.id = s.user_id
         WHERE e.company_id = ?",
        [$companyId]
    );
    $map = [];
    foreach ($rows as $row) $map[(int)$row['id']] = [
        'id' => (int)($row['supervisor_id'] ?? 0),
        'name' => (string)($row['supervisor_name'] ?? ''),
    ];
    return $cache[$companyId] = $map;
}

/** Evaluador del empleado: supervisor directo, luego jefe del área o RRHH. */
function evaluation_default_evaluator($companyId, $employeeId)
{
    $supervisors = direct_supervisor_map($companyId);
    $direct = (int)($supervisors[(int)$employeeId]['id'] ?? 0);
    if ($direct > 0) return $direct;
    $deptId = (int)Database::value(
        'SELECT department_id FROM employees WHERE id = ? AND company_id = ?',
        [(int)$employeeId, (int)$companyId]
    );
    return evaluation_default_evaluator_for_dept($companyId, $deptId, (int)$employeeId);
}

// ------------------------------------------------------------
// Noticias y comunicados
// ------------------------------------------------------------

/** Convierte un texto en slug URL (solo ASCII y guiones). */
function slugify($text)
{
    $text = strtolower(trim((string)$text));
    $text = strtr($text, [
        'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u',
        'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u', 'Ü' => 'u',
        'ñ' => 'n', 'Ñ' => 'n', 'ç' => 'c', 'Ç' => 'c',
    ]);
    $text = preg_replace('/[^a-z0-9]+/', '-', $text);
    $text = trim($text, '-');
    return $text === '' ? 'noticia-' . time() : $text;
}

/** Genera un slug único agregando el id si es necesario. */
function unique_news_slug($slug, $exceptId = 0)
{
    $base = $slug === '' ? 'noticia' : $slug;
    $candidate = $base;
    $i = 1;
    while (Database::value('SELECT id FROM news WHERE slug = ? AND id <> ?', [$candidate, (int)$exceptId])) {
        $candidate = $base . '-' . (++$i);
    }
    return $candidate;
}

/** Devuelve true si el usuario (o un usuario por su id) está en una empresa con suscripción activa. */
function has_active_subscription($userId)
{
    $user = is_array($userId) ? $userId : Database::row('SELECT id, company_id FROM users WHERE id = ?', [(int)$userId]);
    if (!$user || empty($user['company_id'])) return false;
    return (bool)Database::value(
        "SELECT id FROM subscriptions WHERE company_id = ? AND status = 'active' AND (ends_at IS NULL OR ends_at >= CURDATE()) ORDER BY ends_at DESC LIMIT 1",
        [(int)$user['company_id']]
    );
}

/** Devuelve el tipo de comentarista y su etiqueta: visitante | usuario | suscrito. */
function commenter_info($comment)
{
    $guest = trim((string)($comment['guest_name'] ?? ''));
    if (empty($comment['user_id'])) {
        return ['type' => 'visitante', 'label' => 'VISITANTE', 'name' => $guest !== '' ? $guest : 'Invitado', 'avatar' => ''];
    }
    $user = Database::row('SELECT id, name, avatar FROM users WHERE id = ?', [(int)$comment['user_id']]);
    $name = ($user && trim((string)$user['name']) !== '') ? $user['name'] : ($guest !== '' ? $guest : 'Usuario');
    if (has_active_subscription((int)$comment['user_id'])) {
        return ['type' => 'suscrito', 'label' => 'SUSCRITO', 'name' => $name, 'avatar' => $user['avatar'] ?? ''];
    }
    return ['type' => 'usuario', 'label' => 'USUARIO', 'name' => $name, 'avatar' => $user['avatar'] ?? ''];
}

/** URL pública amigable de una noticia: noticias/{id}-{slug}. */
function news_url($news)
{
    $slug = preg_replace('/[^a-zA-Z0-9\-]/', '', (string)($news['slug'] ?? ''));
    return 'noticias/' . (int)$news['id'] . ($slug !== '' ? '-' . $slug : '');
}

/** Convierte contenido de texto plano a párrafos HTML seguros. */
function nl2p($text)
{
    $html = '';
    foreach (preg_split('/\R{2,}/', trim((string)$text)) as $part) {
        $part = trim($part);
        if ($part === '') continue;
        $html .= '<p>' . nl2br(e($part)) . '</p>';
    }
    return $html !== '' ? $html : '';
}

/** Transforma un texto en un resumen corto y seguro. */
function news_excerpt($text, $max = 160)
{
    $text = trim(preg_replace('/\s+/', ' ', (string)$text));
    if (mb_strlen($text, 'UTF-8') <= $max) return $text;
    $cut = mb_substr($text, 0, $max, 'UTF-8');
    $pos = mb_strrpos($cut, ' ', 0, 'UTF-8');
    if ($pos !== false) $cut = mb_substr($cut, 0, $pos, 'UTF-8');
    return rtrim($cut, ".,;: ") . '…';
}
