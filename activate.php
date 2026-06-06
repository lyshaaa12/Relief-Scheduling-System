<?php
require 'db_connect.php';
require_once 'auth_utils.php';
require_once 'email_utils.php';

$token = $_POST['token'] ?? ($_GET['token'] ?? '');
$error = "";
$success = "";
$mailWarning = "";
$validToken = false;
$teacher = null;
$showEmailForm = empty($token);

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['activation_email'])) {
    requireValidCsrf();
    $email = trim($_POST['activation_email']);
    activationDebugLog('Activation resend requested.', [
        'email' => $email,
    ]);

    $stmt = $conn->prepare("SELECT id, full_name, staff_id, email, department, session FROM users WHERE email = ? AND is_activated = 0");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $user = $stmt->get_result()->fetch_assoc();

    if ($user) {
        $newToken = bin2hex(random_bytes(32));
        activationDebugLog('Generated resend activation token before update.', [
            'email' => $user['email'],
            'user_id' => $user['id'],
            'token' => $newToken,
        ]);
        $update = $conn->prepare("UPDATE users SET activation_token = ?, activation_expiry = DATE_ADD(NOW(), INTERVAL 24 HOUR) WHERE id = ?");
        $update->bind_param("si", $newToken, $user['id']);

        if ($update->execute()) {
            $debugStmt = $conn->prepare("SELECT activation_token, activation_expiry, NOW() AS db_now FROM users WHERE id = ? LIMIT 1");
            $debugStmt->bind_param("i", $user['id']);
            $debugStmt->execute();
            $storedActivation = $debugStmt->get_result()->fetch_assoc();
            activationDebugLog('Stored resend activation token after update.', [
                'email' => $user['email'],
                'user_id' => $user['id'],
                'generated_token' => $newToken,
                'stored_token' => $storedActivation['activation_token'] ?? null,
                'activation_expiry' => $storedActivation['activation_expiry'] ?? null,
                'db_now' => $storedActivation['db_now'] ?? null,
            ]);

            $activation_link = activationUrl($newToken);
            activationDebugLog('Generated resend activation email link.', [
                'email' => $user['email'],
                'user_id' => $user['id'],
                'token' => $newToken,
                'activation_link' => $activation_link,
            ]);
            if ($activation_link === '') {
                $mailWarning = "Activation email could not be sent because the system base URL is not configured.";
            } else {
                $subject = "Activate Your Relief Scheduling System Account";
                $body = systemEmailTemplate(
                    'Activation',
                    "Dear " . $user['full_name'] . ",\n\nWe received a request to activate your SMK Kota Masai 2 Relief Scheduling System account.",
                    [
                        'Name' => $user['full_name'],
                        'Teacher ID' => $user['staff_id'] ?? '-',
                        'Email' => $user['email'],
                        'Department' => $user['department'] ?? '-',
                        'Session' => $user['session'] ?? '-',
                        'Link Expiry' => '24 hours',
                        'Activation Link' => $activation_link,
                    ],
                    'Activate Account',
                    $activation_link
                );
                if (!sendSystemEmail($user['email'], $subject, $body)) {
                    $mailWarning = "Activation link could not be sent. Please check mail settings.";
                }
            }
        } else {
            activationDebugLog('Failed to store resend activation token.', [
                'email' => $user['email'],
                'user_id' => $user['id'],
                'db_error' => $conn->error,
            ]);
        }
    } else {
        activationDebugLog('Activation resend skipped because no inactive user matched email.', [
            'email' => $email,
        ]);
    }

    $success = "If the email is registered and not activated, an activation link has been sent.";
    $showEmailForm = true;
}

if ($token) {
    activationDebugLog('Activation token received by activate.php.', [
        'token' => $token,
    ]);

    $stmt = $conn->prepare("SELECT id, full_name, email, is_activated, activation_token, activation_expiry, NOW() AS db_now FROM users WHERE activation_token = ? LIMIT 1");
    $stmt->bind_param("s", $token);
    $stmt->execute();
    $activationRow = $stmt->get_result()->fetch_assoc();

    if ($activationRow) {
        $isActivated = (int)$activationRow['is_activated'] === 1;
        $expiry = $activationRow['activation_expiry'] ?? '';
        $dbNow = $activationRow['db_now'] ?? '';
        $isExpired = $expiry === '' || strtotime($expiry) <= strtotime($dbNow);

        activationDebugLog('Activation token matched a user record.', [
            'user_id' => $activationRow['id'],
            'email' => $activationRow['email'],
            'token' => $token,
            'stored_token' => $activationRow['activation_token'],
            'is_activated' => $activationRow['is_activated'],
            'activation_expiry' => $expiry,
            'db_now' => $dbNow,
            'is_expired' => $isExpired,
        ]);

        if ($isActivated) {
            activationDebugLog('Activation failed because account is already activated.', [
                'user_id' => $activationRow['id'],
                'email' => $activationRow['email'],
            ]);
            $error = "Invalid or expired activation link. Please contact the administrator for a new link.";
            $showEmailForm = false;
        } elseif ($isExpired) {
            activationDebugLog('Activation failed because token is expired.', [
                'user_id' => $activationRow['id'],
                'email' => $activationRow['email'],
                'activation_expiry' => $expiry,
                'db_now' => $dbNow,
            ]);
            $error = "Invalid or expired activation link. Please contact the administrator for a new link.";
            $showEmailForm = false;
        } else {
            $teacher = [
                'id' => $activationRow['id'],
                'full_name' => $activationRow['full_name'],
                'email' => $activationRow['email'],
            ];
            $validToken = true;
            $showEmailForm = false;
        }
    } else {
        activationDebugLog('Activation failed because token was not found in users.activation_token.', [
            'token' => $token,
        ]);
        $error = "Invalid or expired activation link. Please contact the administrator for a new link.";
        $showEmailForm = false;
    }
}

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['password']) && $validToken) {
    requireValidCsrf();
    $new_password = $_POST['password'];
    $confirm = $_POST['confirm_password'];

    if (strlen($new_password) < 8) {
        $error = "Password must be at least 8 characters.";
    } elseif ($new_password !== $confirm) {
        $error = "Passwords do not match.";
    } else {
        $hashed = password_hash($new_password, PASSWORD_DEFAULT);
        $update = $conn->prepare("UPDATE users SET password = ?, is_activated = 1, activation_token = NULL, activation_expiry = NULL WHERE id = ?");
        $update->bind_param("si", $hashed, $teacher['id']);

        if ($update->execute()) {
            $success = "Account activated. You can log in now.";
            $validToken = false;
        } else {
            $error = "Unable to activate account. Please try again.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Activate Account</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body class="login-layout">

<main class="auth-shell">
    

    <div class="card-custom">
        <div class="auth-brand">
            <h1 class="auth-title">Activate Account</h1>
            <p class="auth-subtitle">
                <?php if ($validToken && $teacher): ?>
                    Set a password for <?= htmlspecialchars($teacher['email']) ?>.
                <?php else: ?>
                    Enter your registered email to receive an activation link.
                <?php endif; ?>
            </p>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-danger auth-alert text-center"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>
        <?php if ($success): ?>
            <div class="alert alert-success auth-alert text-center"><?= htmlspecialchars($success) ?></div>
        <?php endif; ?>
        <?php if ($mailWarning): ?>
            <div class="alert alert-warning auth-alert text-center"><?= htmlspecialchars($mailWarning) ?></div>
        <?php endif; ?>

        <?php if ($showEmailForm): ?>
        <form method="POST">
            <?= csrfInput() ?>
            <div class="mb-4">
                <label class="form-label">Registered Email</label>
                <div class="input-wrap">
                    <input type="email" name="activation_email" class="form-control" placeholder="teacher@email.com" autocomplete="email" required>
                </div>
            </div>

            <button type="submit" class="btn btn-primary">Send Activation Link</button>
        </form>
        <?php endif; ?>

        <?php if ($validToken): ?>
        <form method="POST">
            <?= csrfInput() ?>
            <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">

            <div class="mb-3">
                <label class="form-label">New Password</label>
                <div class="input-wrap has-toggle">
                    <input type="password" name="password" class="form-control js-password" minlength="8" autocomplete="new-password" required>
                    <button class="password-toggle" type="button" aria-label="Show password">
                        Show
                    </button>
                </div>
                <p class="password-hint">Use at least 8 characters.</p>
            </div>

            <div class="mb-4">
                <label class="form-label">Confirm Password</label>
                <div class="input-wrap has-toggle">
                    <input type="password" name="confirm_password" class="form-control js-password" minlength="8" autocomplete="new-password" required>
                    <button class="password-toggle" type="button" aria-label="Show password">
                        Show
                    </button>
                </div>
            </div>

            <button type="submit" class="btn btn-primary">Set Password & Activate</button>
        </form>
        <?php endif; ?>

        <div class="auth-actions">
            <a href="index.php" class="btn-soft">Back to Login</a>
        </div>
    </div>
    <p class="auth-footer-note">Activation links expire after 24 hours.</p>
</main>

<script src="auth.js"></script>
</body>
</html>
