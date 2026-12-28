<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/notification_presentation.php';

function check_presentation($condition, $message) {
    if (!$condition) throw new RuntimeException($message);
}

$body = pm_notice_with_actor('Job profile approved', 'Open your profile to confirm receipt.', 'Alex Rivera');
[$text, $label, $name] = pm_notice_parts($body);
check_presentation($text === 'Open your profile to confirm receipt.' && $label === 'Approved by' && $name === 'Alex Rivera', 'Approval details');
check_presentation(pm_notice_actor_label('Task submitted for review') === 'Submitted by', 'Submission label');
check_presentation(pm_notice_parts('Existing notice') === ['Existing notice', '', ''], 'Legacy notices');
$html = pm_notice_email_html('<script>alert(1)</script>', pm_notice_with_actor('Task assigned', '<img src=x>', 'A & B'), 'https://example.invalid/notifications.php?a=1&b=2');
check_presentation(!str_contains($html, '<script>') && !str_contains($html, '<img src=x>'), 'HTML escaping');
check_presentation(str_contains($html, 'A &amp; B') && str_contains($html, 'a=1&amp;b=2'), 'Name and URL escaping');
echo "PASS: notification presentation\n";
