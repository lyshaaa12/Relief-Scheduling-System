<?php
require 'db_connect.php';
require_once 'auth_utils.php';
require_once 'ui_components.php';
requireLogin();

$user_id = $_SESSION['user_id'];
$msg   = "";
$error = "";

$dept_data = [
    "Jabatan Bahasa"               => ["Bahasa Melayu","Bahasa Inggeris","Bahasa Cina","Bahasa Tamil","Bahasa Arab"],
    "Jabatan Sains & Matematik"    => ["Matematik","Matematik Tambahan","Sains","Fizik","Kimia","Biologi"],
    "Jabatan Sains Kemasyarakatan" => ["Sejarah","Geografi","Pendidikan Seni Visual","Pendidikan Islam","Pendidikan Quran & Sunnah","Pendidikan Syariah Islamiah","Pendidikan Moral","Pendidikan Jasmani & Kesihatan"],
    "Jabatan Teknik & Vokasional"  => ["Reka Bentuk Teknologi","Prinsip Perakaunan","Grafik Komunikasi Teknikal","Perniagaan"],
];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    requireValidCsrf();
    $full_name  = $_POST['full_name'];
    $staff_id   = $_POST['staff_id'];
    $email      = $_POST['email'];
    $department = $_POST['department'];
    $phone      = $_POST['phone'];
    $subjects   = isset($_POST['subjects']) ? implode(",", $_POST['subjects']) : "";

    $stmt = $conn->prepare("UPDATE users SET full_name=?, staff_id=?, email=?, department=?, phone_number=?, subject_specialization=? WHERE id=?");
    $stmt->bind_param("ssssssi", $full_name, $staff_id, $email, $department, $phone, $subjects, $user_id);
    if ($stmt->execute()) {
        $msg = "Profile updated successfully.";
        $_SESSION['name'] = $full_name;
    } else {
        error_log('Profile update failed for user ID ' . $user_id . ': ' . $conn->error);
        $error = "Unable to update profile right now. Please try again later.";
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

$current_subjects_array = !empty($user['subject_specialization'])
    ? array_map('trim', explode(",", $user['subject_specialization']))
    : [];

$initial = strtoupper(mb_substr($user['full_name'], 0, 1));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?= pageHead('My Profile') ?>
</head>
<body class="bg-gray-50 font-sans antialiased">

<?php
if (($_SESSION['role'] ?? '') === 'Administrator')  include 'sidebar_admin.php';
elseif (($_SESSION['role'] ?? '') === 'Principal')  include 'sidebar_principal.php';
else                                                 include 'sidebar.php';
?>

<div class="md:ml-64 p-4 md:p-8 min-h-screen">
    <div class="max-w-3xl mx-auto">

        <div class="mb-6">
            <h1 class="text-2xl font-bold text-gray-900">My Profile</h1>
            <p class="text-sm text-gray-500 mt-0.5">Update your personal information and password.</p>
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

        <!-- Avatar / Identity -->
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 mb-5 flex items-center gap-4">
            <div class="w-14 h-14 rounded-xl bg-indigo-600 flex items-center justify-center text-white text-xl font-bold flex-shrink-0">
                <?= $initial ?>
            </div>
            <div>
                <p class="text-base font-bold text-gray-900"><?= htmlspecialchars($user['full_name']) ?></p>
                <p class="text-sm text-gray-500"><?= htmlspecialchars($user['role'] ?? '') ?> &bull; <?= htmlspecialchars($user['department'] ?? '-') ?></p>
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
                        <input type="text" name="full_name" value="<?= htmlspecialchars($user['full_name']) ?>" required
                               class="w-full h-10 border border-gray-300 rounded-lg px-3 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent bg-white">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Teacher ID</label>
                        <input type="text" name="staff_id" value="<?= htmlspecialchars($user['staff_id']) ?>"
                               class="w-full h-10 border border-gray-300 rounded-lg px-3 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent bg-white">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Email</label>
                        <input type="email" name="email" value="<?= htmlspecialchars($user['email']) ?>" required
                               class="w-full h-10 border border-gray-300 rounded-lg px-3 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent bg-white">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Phone Number</label>
                        <input type="text" name="phone" value="<?= htmlspecialchars($user['phone_number'] ?? '') ?>" placeholder="+60 12-345 6789"
                               class="w-full h-10 border border-gray-300 rounded-lg px-3 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent bg-white">
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Department</label>
                        <select name="department" id="departmentSelect"
                                class="w-full h-10 border border-gray-300 rounded-lg px-3 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent bg-white">
                            <option value="">Select Department</option>
                            <?php foreach ($dept_data as $dept => $subs): ?>
                            <option value="<?= htmlspecialchars($dept) ?>" <?= $user['department'] === $dept ? 'selected' : '' ?>><?= htmlspecialchars($dept) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="mt-5">
                    <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-2">Teaching Subjects</label>
                    <div id="subjectContainer" class="grid grid-cols-2 md:grid-cols-3 gap-2.5 bg-gray-50 border border-gray-200 rounded-xl p-4 min-h-[80px]">
                        <p class="text-sm text-gray-400 italic col-span-3">Select a department to view subjects.</p>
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

<script>
    const subjectData   = <?= json_encode($dept_data) ?>;
    const savedSubjects = <?= json_encode($current_subjects_array) ?>;
    const deptSelect      = document.getElementById('departmentSelect');
    const subjectContainer = document.getElementById('subjectContainer');

    function updateSubjects() {
        const dept = deptSelect.value;
        subjectContainer.innerHTML = '';
        if (dept && subjectData[dept]) {
            subjectData[dept].forEach(s => {
                const checked = savedSubjects.includes(s) ? 'checked' : '';
                subjectContainer.insertAdjacentHTML('beforeend', `
                    <label class="flex items-center gap-2 cursor-pointer hover:bg-white px-2 py-1.5 rounded-lg transition-colors">
                        <input type="checkbox" name="subjects[]" value="${s}" ${checked}
                               class="rounded text-indigo-600 focus:ring-indigo-500 h-4 w-4 border-gray-300">
                        <span class="text-sm text-gray-700">${s}</span>
                    </label>`);
            });
        } else {
            subjectContainer.innerHTML = '<p class="text-sm text-gray-400 italic col-span-3">Select a department to view subjects.</p>';
        }
    }

    deptSelect.addEventListener('change', function() {
        savedSubjects.length = 0;
        updateSubjects();
    });

    window.onload = function() { updateSubjects(); lucide.createIcons(); };
</script>
</body>
</html>
