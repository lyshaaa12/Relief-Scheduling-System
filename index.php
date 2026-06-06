<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require 'db_connect.php';
require_once 'auth_utils.php';

$error = "";
if (isset($_GET['timeout'])) {
    $error = "Your session expired due to inactivity. Please log in again.";
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    requireValidCsrf();
    $email = trim($_POST['email']);
    $password = $_POST['password'];

    $stmt = $conn->prepare("SELECT id, full_name, password, role, is_activated FROM users WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 1) {
        $user = $result->fetch_assoc();

        if ($user['is_activated'] == 0) {
            $error = "Account not activated. Please activate your account first.";
        } elseif (password_verify($password, $user['password'])) {
            session_regenerate_id(true);
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['role'] = $user['role'];
            $_SESSION['name'] = $user['full_name'];
            $_SESSION['last_activity'] = time();
            $_SESSION['login_time'] = time();

            if ($user['role'] == 'Teacher') header("Location: dashboard.php");
            elseif ($user['role'] == 'Principal') header("Location: principal_dashboard.php");
            else header("Location: admin_dashboard.php");
            exit();
        } else {
            $error = "Invalid email or password.";
        }
    } else {
        $error = "Invalid email or password.";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - SMK Kota Masai 2</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="style.css">
</head>
<body class="login-layout">

<main class="auth-shell">
    

    <div class="card-custom">
        <div class="auth-brand">
            
            <h1 class="auth-title">Relief Scheduling System</h1>
            <p class="auth-subtitle">for SMK Kota Masai 2</p>
        </div>

        <?php if ($error): ?>
            <div class="alert alert-danger auth-alert text-center"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form action="" method="POST">
            <?= csrfInput() ?>
            <div class="mb-3">
                <label class="form-label">Email</label>
                <div class="input-wrap">
                    <input type="email" name="email" class="form-control" placeholder="teacher@email.com" autocomplete="email" required>
                </div>
            </div>

            <div class="mb-3">
                <div class="password-row">
                    <label class="form-label">Password</label>
                    <a href="forgot_password.php" class="auth-link">Forgot your password?</a>
                </div>
                <div class="input-wrap has-toggle">
                    <input type="password" name="password" class="form-control js-password" placeholder="Enter your password" autocomplete="current-password" required>
                    <button class="password-toggle" type="button" aria-label="Show password">
                        Show
                    </button>
                </div>
            </div>

            <button type="submit" class="btn btn-primary">Login</button>
            <div class="auth-actions">
                <a href="activate.php" class="btn btn-outline-primary">Activate Account</a>
            </div>
        </form>
    </div>
    <p class="auth-footer-note">First time using the system? Use <a href="activate.php">Activate Account</a> to set your password.</p>
</main>

<script src="auth.js"></script>
</body>
</html>
