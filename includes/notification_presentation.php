<?php
/** Plain-text details are stored with the notice for compatibility with existing records. */
function pm_notice_actor_label(string $title): string {
    $title = strtolower($title);
    if (str_contains($title, 'approved')) return 'Approved by';
    if (str_contains($title, 'message')) return 'Sent by';
    if (str_contains($title, 'requested') && !str_contains($title, 'changes requested')) return 'Requested by';
    if (str_contains($title, 'submitted') || str_contains($title, 'ready for review') || str_contains($title, 'awaiting senior review')) return 'Submitted by';
    if (str_contains($title, 'assigned')) return 'Assigned by';
    if (str_contains($title, 'updated')) return 'Updated by';
    if (str_contains($title, 'declined') || str_contains($title, 'review') || str_contains($title, 'changes requested')) return 'Reviewed by';
    return 'Action by';
}

function pm_notice_with_actor(string $title, string $body, string $name): string {
    $name = trim((string)preg_replace('/[\r\n\t]+/u', ' ', $name));
    if ($name === '') return $body;
    return rtrim($body) . "\n\n" . pm_notice_actor_label($title) . ': ' . $name;
}

function pm_notice_parts(string $body): array {
    if (preg_match('/\n\n(Approved by|Reviewed by|Submitted by|Assigned by|Updated by|Requested by|Sent by|Action by): ([^\r\n]+)$/u', $body, $match, PREG_OFFSET_CAPTURE)) {
        return [substr($body, 0, $match[0][1]), $match[1][0], $match[2][0]];
    }
    return [$body, '', ''];
}

function pm_notice_email_html(string $title, string $body, string $url): string {
    [$text, $label, $name] = pm_notice_parts($body);
    $escape = static fn($value) => htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $actor = $name === '' ? '' : '<p style="margin:20px 0 0;padding:12px 16px;background:#f1f4f6;border-radius:8px;color:#344552;font-size:14px"><strong>' . $escape($label) . '</strong> · ' . $escape($name) . '</p>';
    return '<!doctype html><html lang="en"><head><meta charset="UTF-8"></head>'
        . '<body style="margin:0;background:#f3f5f7;font-family:Arial,Helvetica,sans-serif;color:#263642">'
        . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f3f5f7"><tr><td align="center" style="padding:28px 12px">'
        . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:560px;background:#ffffff;border:1px solid #dce2e7;border-radius:12px">'
        . '<tr><td style="padding:22px 26px;background:#344552;color:#ffffff;font-size:16px;font-weight:bold">Performance Manager</td></tr>'
        . '<tr><td style="padding:26px"><p style="margin:0 0 8px;color:#596b78;font-size:12px;letter-spacing:1px">ACTIVITY NOTIFICATION</p>'
        . '<h1 style="margin:0 0 14px;font-size:23px;line-height:1.3;color:#263642">' . $escape($title) . '</h1>'
        . '<p style="margin:0;font-size:15px;line-height:1.6;color:#344552">' . nl2br($escape($text)) . '</p>' . $actor
        . '<p style="margin:24px 0 0"><a href="' . $escape($url) . '" style="display:inline-block;background:#344552;color:#ffffff;text-decoration:none;padding:12px 18px;border-radius:7px;font-size:14px;font-weight:bold">Open notifications</a></p></td></tr>'
        . '<tr><td style="padding:15px 26px;border-top:1px solid #dce2e7;color:#596b78;font-size:12px">Performance Manager · Automated notification</td></tr>'
        . '</table></td></tr></table></body></html>';
}
