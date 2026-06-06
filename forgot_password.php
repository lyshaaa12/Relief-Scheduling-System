<?php
require 'db_connect.php';
require_once 'auth_utils.php';
require_once 'email_utils.php';
$message = "";
$mailWarning = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    requireValidCsrf();
    $email = trim($_POST['email']);

    $stmt = $conn->prepare("SELECT id, full_name FROM users WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $user = $result->fetch_assoc();
        $token = bin2hex(random_bytes(32));

        $delete = $conn->prepare("DELETE FROM password_resets WHERE email = ?");
        $delete->bind_param("s", $email);
        $delete->execute();

        $insert = $conn->prepare("INSERT INTO password_resets (email, token, expiry) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 1 HOUR))");
        $insert->bind_param("ss", $email, $token);
        if ($insert->execute()) {
            $resetLink = appBaseUrl() . "/reset_password.php?token=" . urlencode($token);

            $subject = "Password Reset Request";
            $body = systemEmailTemplate(
                'Password Reset',
                "Dear " . $user['full_name'] . ",\n\nWe received a request to reset your Relief Scheduling System password.",
                [
                    'Account Email' => $email,
                    'Link Expiry' => '1 hour',
                    'Security Note' => 'If you did not request this, you can ignore this email.',
                ],
                'Reset Password',
                $resetLink
            );

            if (!sendSystemEmail($email, $subject, $body)) {
                $mailWarning = "Password reset email could not be sent. Please check mail settings.";
            }
        }
    }

    $message = "If the email exists in our system, a password reset link has been sent.";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password</title>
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
            <h1 class="auth-title">Forgot Password</h1>
            <p class="auth-subtitle">Enter your email and we will send a reset link.</p>
        </div>

        <?php if ($message): ?>
            <div class="alert alert-success auth-alert text-center"><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>
        <?php if ($mailWarning): ?>
            <div class="alert alert-warning auth-alert text-center"><?= htmlspecialchars($mailWarning) ?></div>
        <?php endif; ?>

        <form action="" method="POST">
            <?= csrfInput() ?>
            <div class="mb-4">
                <label class="form-label">Email Address</label>
                <div class="input-wrap">
                    <input type="email" name="email" class="form-control" placeholder="teacher@email.com" autocomplete="email" required>
                </div>
            </div>

            <button type="submit" class="btn btn-primary">Send Reset Link</button>
            <div class="auth-actions">
                <a href="index.php" class="btn-soft">
                    Back to Login
                </a>
            </div>
        </form>
    </div>
    <p class="auth-footer-note">Remember your password? <a href="index.php">Back to login</a>.</p>
</main>

<script src="auth.js"></script>
</body>
</html>
