<?php
// Centralized email helper using PHPMailer over Gmail SMTP.

use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\PHPMailer;

require_once __DIR__ . '/vendor/PHPMailer/src/Exception.php';
require_once __DIR__ . '/vendor/PHPMailer/src/PHPMailer.php';
require_once __DIR__ . '/vendor/PHPMailer/src/SMTP.php';

$mailConfig = require __DIR__ . '/mail_config.php';
$appConfig = file_exists(__DIR__ . '/app_config.php') ? require __DIR__ . '/app_config.php' : [];

define('MAIL_SMTP_HOST', $mailConfig['host']);
define('MAIL_SMTP_PORT', (int)$mailConfig['port']);
define('MAIL_SMTP_USERNAME', $mailConfig['username']);
define('MAIL_SMTP_PASSWORD', $mailConfig['password']);
define('MAIL_FROM_ADDRESS', $mailConfig['from_address']);
define('MAIL_FROM_NAME', $mailConfig['from_name']);
define('MAIL_SYSTEM_TITLE', 'Relief Scheduling System - SMK Kota Masai 2');
define('MAIL_APP_URL', rtrim(($mailConfig['app_url'] ?? '') ?: ($appConfig['base_url'] ?? ''), '/'));

function isValidAppBaseUrl($url) {
    if (!is_string($url) || trim($url) === '') {
        return false;
    }

    $parts = parse_url($url);
    return is_array($parts)
        && in_array($parts['scheme'] ?? '', ['http', 'https'], true)
        && !empty($parts['host'])
        && filter_var($url, FILTER_VALIDATE_URL) !== false;
}

function appBaseUrl() {
    if (isValidAppBaseUrl(MAIL_APP_URL)) {
        return MAIL_APP_URL;
    }

    error_log('APP_BASE_URL is missing. Activation email URL cannot be generated.');
    return '';
}

function appUrl($path, $params = []) {
    $baseUrl = appBaseUrl();
    if ($baseUrl === '') {
        return '';
    }

    $url = rtrim($baseUrl, '/') . '/' . ltrim($path, '/');
    if (!empty($params)) {
        $url .= '?' . http_build_query($params);
    }

    return $url;
}

function localAppBaseUrl() {
    return 'http://localhost/' . rawurlencode(basename(__DIR__));
}

function activationUrl($token) {
    $baseUrl = localAppBaseUrl();
    return rtrim($baseUrl, '/') . '/activate.php?token=' . urlencode((string)$token);
}

function activationDebugLog($message, $context = []) {
    $payload = '';
    if (!empty($context)) {
        $payload = ' ' . json_encode($context, JSON_UNESCAPED_SLASHES);
    }

    error_log('[activation-debug] ' . $message . $payload);
}

function emailHtml($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function emailDetailRows($details) {
    $rows = '';
    foreach ($details as $label => $value) {
        if ($value === null || $value === '') {
            $value = '-';
        }

        $rows .= '<tr>'
            . '<td style="padding:10px 12px;border-bottom:1px solid #e5e7eb;background:#f9fafb;color:#4b5563;font-size:13px;font-weight:600;width:38%;">' . emailHtml($label) . '</td>'
            . '<td style="padding:10px 12px;border-bottom:1px solid #e5e7eb;color:#111827;font-size:13px;">' . nl2br(emailHtml($value)) . '</td>'
            . '</tr>';
    }

    return $rows;
}

function systemEmailTemplate($status, $intro, $details, $buttonText = '', $buttonUrl = '') {
    $statusStyles = [
        'Submitted' => ['#2563eb', '#dbeafe', '#1d4ed8'],
        'Approved' => ['#059669', '#d1fae5', '#047857'],
        'Rejected' => ['#dc2626', '#fee2e2', '#b91c1c'],
        'Relief Assigned' => ['#7c3aed', '#ede9fe', '#6d28d9'],
        'Activation' => ['#2563eb', '#dbeafe', '#1d4ed8'],
        'Password Reset' => ['#f97316', '#ffedd5', '#c2410c'],
    ];
    [$buttonColor, $badgeBg, $badgeText] = $statusStyles[$status] ?? ['#2563eb', '#dbeafe', '#1d4ed8'];

    $button = '';
    if ($buttonText !== '' && $buttonUrl !== '') {
        if (!isValidAppBaseUrl($buttonUrl)) {
            error_log('Invalid email button URL was not rendered: ' . $buttonUrl);
            $buttonUrl = '';
        }
    }

    if ($buttonText !== '' && $buttonUrl !== '') {
        $button = '<tr><td style="padding:22px 28px 6px;text-align:center;">'
            . '<a href="' . emailHtml($buttonUrl) . '" style="display:inline-block;background:' . $buttonColor . ';color:#ffffff;text-decoration:none;font-size:14px;font-weight:700;padding:12px 20px;border-radius:8px;">' . emailHtml($buttonText) . '</a>'
            . '<p style="font-size:12px;line-height:1.5;color:#6b7280;margin:14px 0 0;">If the button does not work, copy this link:<br>'
            . '<a href="' . emailHtml($buttonUrl) . '" style="color:#2563eb;text-decoration:underline;word-break:break-all;">' . emailHtml($buttonUrl) . '</a></p>'
            . '</td></tr>';
    }

    return '<!doctype html>'
        . '<html><body style="margin:0;padding:0;background:#f3f4f6;font-family:Arial,Helvetica,sans-serif;color:#111827;">'
        . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f3f4f6;margin:0;padding:28px 12px;">'
        . '<tr><td align="center">'
        . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:640px;background:#ffffff;border:1px solid #e5e7eb;border-radius:14px;overflow:hidden;">'
        . '<tr><td style="background:#1d4ed8;color:#ffffff;padding:22px 28px;">'
        . '<div style="font-size:20px;font-weight:700;line-height:1.3;">' . emailHtml(MAIL_SYSTEM_TITLE) . '</div>'
        . '<div style="font-size:13px;opacity:.9;margin-top:4px;">Official notification</div>'
        . '</td></tr>'
        . '<tr><td style="padding:26px 28px 10px;">'
        . '<span style="display:inline-block;background:' . $badgeBg . ';color:' . $badgeText . ';border:1px solid ' . $badgeText . ';border-radius:999px;padding:6px 12px;font-size:12px;font-weight:700;text-transform:uppercase;letter-spacing:.02em;">' . emailHtml($status) . '</span>'
        . '<p style="font-size:15px;line-height:1.6;color:#374151;margin:18px 0 0;">' . nl2br(emailHtml($intro)) . '</p>'
        . '</td></tr>'
        . '<tr><td style="padding:14px 28px 0;">'
        . '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border:1px solid #e5e7eb;border-radius:10px;overflow:hidden;border-collapse:separate;border-spacing:0;">'
        . emailDetailRows($details)
        . '</table>'
        . '</td></tr>'
        . $button
        . '<tr><td style="padding:22px 28px 26px;">'
        . '<p style="font-size:12px;line-height:1.5;color:#6b7280;margin:0;text-align:center;">This is an automated email from ' . emailHtml(MAIL_SYSTEM_TITLE) . '.</p>'
        . '</td></tr>'
        . '</table>'
        . '</td></tr>'
        . '</table>'
        . '</body></html>';
}

function emailPlainTextFallback($subject, $body) {
    return $subject . "\n\n" . trim(strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $body)));
}

function sendSystemEmail($to, $subject, $body) {
    $to = trim((string)$to);
    if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        error_log('Email send skipped: invalid recipient for subject "' . $subject . '".');
        return false;
    }

    $mail = new PHPMailer(true);

    try {
        $mail->isSMTP();
        $mail->Host = MAIL_SMTP_HOST;
        $mail->SMTPAuth = true;
        $mail->Username = MAIL_SMTP_USERNAME;
        $mail->Password = MAIL_SMTP_PASSWORD;
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port = MAIL_SMTP_PORT;
        $mail->CharSet = 'UTF-8';

        $mail->setFrom(MAIL_FROM_ADDRESS, MAIL_FROM_NAME);
        $mail->addReplyTo(MAIL_FROM_ADDRESS, MAIL_FROM_NAME);
        $mail->addAddress($to);

        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body = $body;
        $mail->AltBody = emailPlainTextFallback($subject, $body);

        return $mail->send();
    } catch (Exception $e) {
        error_log('Email send failed to ' . $to . ' for subject "' . $subject . '": ' . $mail->ErrorInfo);
        return false;
    }
}

function sendRoleEmail($conn, $role, $subject, $body) {
    $roles = [$role];
    if ($role === 'Admin') {
        $roles[] = 'Administrator';
    }

    $placeholders = implode(',', array_fill(0, count($roles), '?'));
    $stmt = $conn->prepare("SELECT email FROM users WHERE role IN ($placeholders) AND email IS NOT NULL AND email <> ''");
    if (!$stmt) {
        error_log('Role email failed: unable to prepare recipient query for role "' . $role . '".');
        return 0;
    }

    $types = str_repeat('s', count($roles));
    $stmt->bind_param($types, ...$roles);
    $stmt->execute();
    $result = $stmt->get_result();

    $sent = 0;
    $recipientCount = 0;
    while ($row = $result->fetch_assoc()) {
        $recipientCount++;
        if (sendSystemEmail($row['email'], $subject, $body)) {
            $sent++;
        }
    }

    if ($recipientCount === 0) {
        error_log('No users found for role "' . $role . '". Email notification was not sent.');
    } elseif ($sent === 0) {
        error_log('Role email failed: no emails were sent for role "' . $role . '" and subject "' . $subject . '".');
    } elseif ($sent < $recipientCount) {
        error_log('Role email partial failure: sent ' . $sent . ' of ' . $recipientCount . ' emails for role "' . $role . '" and subject "' . $subject . '".');
    }

    return $sent;
}
?>
