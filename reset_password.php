<?php
require 'db_connect.php';
require_once 'auth_utils.php';

$token = $_POST['token'] ?? ($_GET['token'] ?? '');
$message = "";
$messageType = "danger";
$validToken = false;
$email = "";

if ($token) {
    $stmt = $conn->prepare("SELECT email FROM password_resets WHERE token = ? AND expiry > NOW()");
    $stmt->bind_param("s", $token);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $validToken = true;
        $row = $result->fetch_assoc();
        $email = $row['email'];
    } else {
        $message = "Invalid or expired token. Please request a new reset link.";
    }
} else {
    $message = "No reset token was provided.";
}

if ($_SERVER["REQUEST_METHOD"] == "POST" && $validToken) {
    requireValidCsrf();
    $new_pass = $_POST['new_password'];
    $confirm_pass = $_POST['confirm_password'];

    if (strlen($new_pass) < 8) {
        $message = "Password must be at least 8 characters.";
    } elseif ($new_pass === $confirm_pass) {
        $hashed = password_hash($new_pass, PASSWORD_DEFAULT);

        $update = $conn->prepare("UPDATE users SET password = ? WHERE email = ?");
        $update->bind_param("ss", $hashed, $email);

        if ($update->execute()) {
            $delete = $conn->prepare("DELETE FROM password_resets WHERE email = ?");
            $delete->bind_param("s", $email);
            $delete->execute();
            $message = "Password updated. You can log in with your new password.";
            $messageType = "success";
            $validToken = false;
        }
    } else {
        $message = "Passwords do not match.";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body class="login-layout">

<main class="auth-shell">
    <a href="index.php" class="auth-top-brand">
        <span class="auth-mark">RS</span>
        SMK Kota Masai 2
    </a>

    <div class="card-custom">
        <div class="auth-brand">
            <h1 class="auth-title">Reset Password</h1>
            <p class="auth-subtitle">Create a new password for your account.</p>
        </div>

        <?php if ($message): ?>
            <div class="alert alert-<?= $messageType ?> auth-alert text-center"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>

        <?php if ($validToken): ?>
            <form action="" method="POST">
                <?= csrfInput() ?>
                <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">
                <div class="mb-3">
                    <label class="form-label">New Password</label>
                    <div class="input-wrap has-toggle">
                        <input type="password" name="new_password" class="form-control js-password" minlength="8" autocomplete="new-password" required>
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

                <button type="submit" class="btn btn-primary">Update Password</button>
            </form>
        <?php endif; ?>

        <div class="auth-actions">
            <a href="<?= $messageType === 'success' ? 'index.php' : 'forgot_password.php' ?>" class="btn-soft">
                <?= $messageType === 'success' ? 'Go to Login' : 'Request New Link' ?>
            </a>
        </div>
    </div>
    <p class="auth-footer-note">For security, reset links expire after 1 hour.</p>
</main>

<script src="auth.js"></script>
</body>
</html>
