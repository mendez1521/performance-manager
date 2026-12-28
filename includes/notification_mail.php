<?php
require_once __DIR__ . '/notification_presentation.php';
/** Transporte de correo para avisos de la aplicación. */
function pm_notification_mail_ready(): bool {
    if (!defined('MAIL_FROM') || !filter_var(MAIL_FROM, FILTER_VALIDATE_EMAIL)
        || str_ends_with(strtolower(MAIL_FROM), '.invalid')) return false;
    if (defined('SMTP_HOST') && trim((string)SMTP_HOST) !== '') {
        return is_file(__DIR__ . '/../vendor/autoload.php') && extension_loaded('openssl');
    }
    return function_exists('mail');
}

function send_notification_email($recipient, $title, $body) {
    $recipient = (string)$recipient;
    if (!pm_notification_mail_ready() || !filter_var($recipient, FILTER_VALIDATE_EMAIL)
        || str_ends_with(strtolower($recipient), '.pm.local')) return false;
    $subject = trim(preg_replace('/[\r\n]+/', ' ', (string)$title));
    if ($subject === '') return false;
    $message = (string)$title . "\n\n" . (string)$body . "\n\n" . base_url('notifications.php') . "\n";
    try {
        if (defined('SMTP_HOST') && trim((string)SMTP_HOST) !== '') {
            require_once __DIR__ . '/../vendor/autoload.php';
            $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
            $mail->isSMTP();
            $mail->Host = SMTP_HOST;
            $mail->Port = defined('SMTP_PORT') ? (int)SMTP_PORT : 587;
            $security = defined('SMTP_SECURITY') ? strtolower((string)SMTP_SECURITY) : 'tls';
            if (!in_array($security, ['tls','ssl'], true)) return false;
            $mail->SMTPSecure = $security;
            $mail->SMTPAuth = defined('SMTP_USERNAME') && (string)SMTP_USERNAME !== '';
            if ($mail->SMTPAuth) {
                $mail->Username = SMTP_USERNAME;
                $mail->Password = defined('SMTP_PASSWORD') ? SMTP_PASSWORD : '';
            }
            $mail->Timeout = 10;
            $mail->CharSet = 'UTF-8';
            $mail->setFrom(MAIL_FROM, APP_NAME);
            $mail->addAddress($recipient);
            $mail->Subject = $subject . ' - ' . APP_NAME;
            $mail->isHTML(true);
            $mail->Body = pm_notice_email_html((string)$title, (string)$body, base_url('notifications.php'));
            $mail->AltBody = $message;
            return $mail->send();
        }
        $encoded = '=?UTF-8?B?' . base64_encode($subject . ' - ' . APP_NAME) . '?=';
        return @mail($recipient, $encoded, $message, [
            'From' => MAIL_FROM, 'Content-Type' => 'text/plain; charset=UTF-8', 'MIME-Version' => '1.0'
        ]);
    } catch (Throwable $error) {
        error_log('Performance Manager: notification email delivery failed (' . get_class($error) . ')');
        return false;
    }
}
