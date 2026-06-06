<?php
session_start();
include 'db_connect.php';
require_once 'auth_utils.php';
require_once 'ui_components.php';

requireRole(['Principal']);

$user_id = $_SESSION['user_id'];
$msg   = "";
$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    requireValidCsrf();
    $phone = $_POST['phone'];
    $stmt = $conn->prepare("UPDATE users SET phone_number=? WHERE id=?");
    $stmt->bind_param("si", $phone, $user_id);
    if ($stmt->execute()) {
        $msg = "Profile updated successfully.";
    } else {
        $error = "Error updating profile.";
    }

    if (!empty($_POST['new_password']) && !empty($_POST['confirm_password'])) {
        if ($_POST['new_password'] === $_POST['confirm_password']) {
            $hash = password_hash($_POST['new_password'], PASSWORD_DEFAULT);
            $ps = $conn->prepare("UPDATE users SET password=? WHERE id=?");
            $ps->bind_param("si", $hash, $user_id);
            if ($ps->execute()) $msg = "Profile and password updated.";
        } else {
            $error = "Passwords do not match.";
        }
    }
}

$stmt = $conn->prepare("SELECT * FROM users WHERE id=?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

$initial = strtoupper(mb_substr($user['full_name'], 0, 1));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?= pageHead('My Profile') ?>
</head>
<body class="bg-gray-50 font-sans antialiased">

<?php include 'sidebar_principal.php'; ?>

<div class="md:ml-64 p-4 md:p-8 min-h-screen">
    <div class="max-w-3xl mx-auto">

        <div class="mb-6">
            <h1 class="text-2xl font-bold text-gray-900">My Profile</h1>
            <p class="text-sm text-gray-500 mt-0.5">Update your contact information and password.</p>
        </div>

        <?php if ($msg): ?>
        <div class="flex items-center gap-3 bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-3 rounded-xl text-sm mb-5">
            <i data-lucide="check-circle" class="w-4 h-4 text-emerald-500 flex-shrink-0"></i><?= htmlspecialchars($msg) ?>
        </div>
        <?php endif; ?>
        <?php if ($error): ?>
        <div class="flex items-center gap-3 bg-red-50 border border-red-200 text-red-800 px-4 py-3 rounded-xl text-sm mb-5">
            <i data-lucide="alert-circle" class="w-4 h-4 text-red-500 flex-shrink-0"></i><?= htmlspecialchars($error) ?>
        </div>
        <?php endif; ?>

        <!-- Identity Card -->
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 mb-5 flex items-center gap-4">
            <div class="w-14 h-14 rounded-xl bg-indigo-600 flex items-center justify-center text-white text-xl font-bold flex-shrink-0">
                <?= $initial ?>
            </div>
            <div>
                <p class="text-base font-bold text-gray-900"><?= htmlspecialchars($user['full_name']) ?></p>
                <p class="text-sm text-gray-500"><?= htmlspecialchars($user['role'] ?? 'Principal') ?></p>
            </div>
        </div>

        <form method="POST">
            <?= csrfInput() ?>

            <!-- Personal Information -->
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 mb-5">
                <h3 class="text-sm font-semibold text-gray-900 mb-4 pb-3 border-b border-gray-100">Personal Information</h3>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Full Name</label>
                        <input type="text" value="<?= htmlspecialchars($user['full_name']) ?>" readonly
                               class="w-full h-10 border border-gray-200 rounded-lg px-3 text-sm bg-gray-50 text-gray-500 cursor-not-allowed">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Email</label>
                        <input type="text" value="<?= htmlspecialchars($user['email']) ?>" readonly
                               class="w-full h-10 border border-gray-200 rounded-lg px-3 text-sm bg-gray-50 text-gray-500 cursor-not-allowed">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Phone Number</label>
                        <input type="text" name="phone" value="<?= htmlspecialchars($user['phone_number'] ?? '') ?>" placeholder="+60 12-345 6789"
                               class="w-full h-10 border border-gray-300 rounded-lg px-3 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent bg-white">
                    </div>
                </div>
            </div>

            <!-- Change Password -->
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 mb-5">
                <h3 class="text-sm font-semibold text-gray-900 mb-4 pb-3 border-b border-gray-100">Change Password</h3>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">New Password</label>
                        <input type="password" name="new_password"
                               class="w-full h-10 border border-gray-300 rounded-lg px-3 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent bg-white">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Confirm Password</label>
                        <input type="password" name="confirm_password"
                               class="w-full h-10 border border-gray-300 rounded-lg px-3 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent bg-white">
                    </div>
                </div>
                <p class="text-xs text-gray-400 mt-3">Leave blank to keep your current password.</p>
            </div>

            <div class="flex justify-end">
                <button type="submit"
                        class="inline-flex items-center gap-2 bg-indigo-600 hover:bg-indigo-700 text-white px-6 py-2.5 rounded-lg text-sm font-semibold transition-colors shadow-sm">
                    <i data-lucide="save" class="w-4 h-4"></i>Save Changes
                </button>
            </div>
        </form>

    </div>
</div>

<script>lucide.createIcons();</script>
</body>
</html>
