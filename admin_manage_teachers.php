<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require 'db_connect.php';
require_once 'auth_utils.php';
require_once 'ui_components.php';
require_once 'email_utils.php';

requireRole(['Administrator', 'Admin']);

// HANDLE ACTIONS
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    requireValidCsrf();
    if ($_POST['action'] === 'delete' && !empty($_POST['user_id'])) {
        $uid = (int)$_POST['user_id'];
        $stmt = $conn->prepare("DELETE FROM users WHERE id=?");
        $stmt->bind_param("i", $uid);
        if (!$stmt->execute()) {
            error_log('Teacher delete failed for user ID ' . $uid . ': ' . $conn->error);
            header("Location: admin_manage_teachers.php?error=delete_failed"); exit();
        }
        header("Location: admin_manage_teachers.php?success=deleted"); exit();
    }
    if ($_POST['action'] === 'save') {
        $uid  = (int)($_POST['user_id'] ?? 0);
        $sid  = trim($_POST['staff_id']);
        $name = trim($_POST['full_name']);
        $email = trim($_POST['email']);
        $dept  = $_POST['department'];
        $sess  = $_POST['session'];
        $mailWarning = '';

        $dupStmt = $conn->prepare("SELECT id FROM users WHERE (staff_id=? OR email=?) AND id<>? LIMIT 1");
        $dupStmt->bind_param("ssi", $sid, $email, $uid);
        $dupStmt->execute();
        if ($dupStmt->get_result()->num_rows > 0) {
            header("Location: admin_manage_teachers.php?error=duplicate"); exit();
        }

        if ($uid === 0) {
            $placeholder_password = '';
            $subject_specialization = '';
            $activation_token = bin2hex(random_bytes(32));
            activationDebugLog('Generated teacher activation token before insert.', [
                'email' => $email,
                'token' => $activation_token,
            ]);
            $stmt = $conn->prepare("INSERT INTO users (staff_id,full_name,email,department,session,subject_specialization,role,password,is_activated,activation_token,activation_expiry) VALUES (?,?,?,?,?,?,'Teacher',?,0,?,DATE_ADD(NOW(), INTERVAL 24 HOUR))");
            $stmt->bind_param("ssssssss", $sid, $name, $email, $dept, $sess, $subject_specialization, $placeholder_password, $activation_token);
        } else {
            $stmt = $conn->prepare("UPDATE users SET staff_id=?,full_name=?,email=?,department=?,session=? WHERE id=?");
            $stmt->bind_param("sssssi", $sid, $name, $email, $dept, $sess, $uid);
        }
        if (!$stmt->execute()) {
            error_log('Teacher save failed for user ID ' . $uid . ': ' . $conn->error);
            header("Location: admin_manage_teachers.php?error=save_failed"); exit();
        }

        if ($uid === 0 && $stmt->affected_rows > 0) {
            $debugStmt = $conn->prepare("SELECT activation_token, activation_expiry, NOW() AS db_now FROM users WHERE email = ? LIMIT 1");
            $debugStmt->bind_param("s", $email);
            $debugStmt->execute();
            $storedActivation = $debugStmt->get_result()->fetch_assoc();
            activationDebugLog('Stored teacher activation token after insert.', [
                'email' => $email,
                'generated_token' => $activation_token,
                'stored_token' => $storedActivation['activation_token'] ?? null,
                'activation_expiry' => $storedActivation['activation_expiry'] ?? null,
                'db_now' => $storedActivation['db_now'] ?? null,
            ]);

            $activation_link = activationUrl($activation_token);
            activationDebugLog('Generated teacher activation email link.', [
                'email' => $email,
                'token' => $activation_token,
                'activation_link' => $activation_link,
            ]);
            if ($activation_link === '') {
                $mailWarning = 'base_url';
            } else {
                $subject = "Activate Your Relief Scheduling System Account";
                $body = systemEmailTemplate(
                    'Activation',
                    "Dear " . $name . ",\n\nYour SMK Kota Masai 2 Relief Scheduling System account has been created. Please activate your account and set your password.",
                    [
                        'Name' => $name,
                        'Teacher ID' => $sid,
                        'Email' => $email,
                        'Department' => $dept,
                        'Session' => $sess,
                        'Link Expiry' => '24 hours',
                        'Activation Link' => $activation_link,
                    ],
                    'Activate Account',
                    $activation_link
                );

                if (!sendSystemEmail($email, $subject, $body)) {
                    $mailWarning = 'mail';
                }
            }
        }

        $redirect = "admin_manage_teachers.php?success=saved";
        if ($mailWarning !== '') {
            $redirect .= "&mail_warning=" . urlencode($mailWarning);
        }
        header("Location: " . $redirect); exit();
    }
}

// FILTERS + PAGINATION
$dept_filter    = $_GET['dept']    ?? '';
$session_filter = $_GET['session'] ?? '';
$search         = trim($_GET['search'] ?? '');
$current_page   = max(1, (int)($_GET['page'] ?? 1));
$items_per_page = 10;
$offset = ($current_page - 1) * $items_per_page;

$where  = ["role = 'Teacher'"]; $params = []; $types = '';
if (!empty($dept_filter))    { $where[] = "department = ?"; $params[] = $dept_filter;    $types .= 's'; }
if (!empty($session_filter)) { $where[] = "session = ?";    $params[] = $session_filter; $types .= 's'; }
if (!empty($search))         { $where[] = "(full_name LIKE ? OR staff_id LIKE ? OR email LIKE ?)"; $params[] = "%$search%"; $params[] = "%$search%"; $params[] = "%$search%"; $types .= 'sss'; }
$whereSQL = "WHERE " . implode(' AND ', $where);

$cStmt = $conn->prepare("SELECT COUNT(*) FROM users $whereSQL");
if (!empty($params)) $cStmt->bind_param($types, ...$params);
$cStmt->execute();
$total_items = $cStmt->get_result()->fetch_row()[0];
$total_pages  = (int)ceil($total_items / $items_per_page);

$dParams = array_merge($params, [$items_per_page, $offset]);
$dTypes  = $types . 'ii';
$dStmt = $conn->prepare("SELECT * FROM users $whereSQL ORDER BY full_name ASC LIMIT ? OFFSET ?");
$dStmt->bind_param($dTypes, ...$dParams);
$dStmt->execute();
$teachers = $dStmt->get_result();

$depts = ["Jabatan Bahasa","Jabatan Sains & Matematik","Jabatan Sains Kemasyarakatan","Jabatan Teknik & Vokasional"];

function tUrl($overrides = []) {
    $base = array_filter(['dept'=>$_GET['dept']??'','session'=>$_GET['session']??'','search'=>$_GET['search']??'','page'=>$_GET['page']??'']);
    return '?' . http_build_query(array_filter(array_merge($base, $overrides), fn($v) => $v !== '' && $v !== null));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?= pageHead('Manage Teachers') ?>
</head>
<body class="bg-gray-50 font-sans antialiased">

<?php include 'sidebar_admin.php'; ?>

<div class="md:ml-64 p-4 md:p-8 min-h-screen">

    <header class="flex items-center justify-between mb-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">Teacher Management</h1>
            <p class="text-sm text-gray-500 mt-0.5">Manage all registered teachers in the system.</p>
        </div>
        <button onclick="openTeacherModal()"
                class="inline-flex items-center gap-2 bg-indigo-600 hover:bg-indigo-700 text-white px-4 py-2 rounded-lg text-sm font-medium transition-colors shadow-sm">
            <i data-lucide="plus" class="w-4 h-4"></i>Add Teacher
        </button>
    </header>

    <?php if (isset($_GET['success'])): ?>
    <div class="flex items-center gap-3 <?= $_GET['success']==='deleted' ? 'bg-red-50 border-red-200 text-red-800' : 'bg-emerald-50 border-emerald-200 text-emerald-800' ?> border px-4 py-3 rounded-xl text-sm mb-5">
        <i data-lucide="<?= $_GET['success']==='deleted' ? 'trash-2' : 'check-circle' ?>" class="w-4 h-4 flex-shrink-0"></i>
        <?= $_GET['success']==='deleted' ? 'Teacher deleted successfully.' : 'Teacher saved successfully.' ?>
    </div>
    <?php endif; ?>

    <?php if (isset($_GET['mail_warning'])): ?>
    <div class="flex items-center gap-3 bg-amber-50 border border-amber-200 text-amber-800 border px-4 py-3 rounded-xl text-sm mb-5">
        <i data-lucide="alert-triangle" class="w-4 h-4 flex-shrink-0"></i>
        <?= $_GET['mail_warning'] === 'base_url'
            ? 'Activation email could not be sent because the system base URL is not configured.'
            : 'Teacher saved, but activation email could not be sent. Please check mail settings.' ?>
    </div>
    <?php endif; ?>

    <?php if (isset($_GET['error'])): ?>
    <div class="flex items-center gap-3 bg-red-50 border border-red-200 text-red-800 px-4 py-3 rounded-xl text-sm mb-5">
        <i data-lucide="alert-circle" class="w-4 h-4 flex-shrink-0"></i>
        <?php
            echo match ($_GET['error']) {
                'duplicate' => 'A teacher with the same Teacher ID or email already exists.',
                'delete_failed' => 'Unable to delete teacher. Please check related records and try again.',
                default => 'Unable to save teacher. Please check the details and try again.',
            };
        ?>
    </div>
    <?php endif; ?>

    <!-- Filter Bar -->
    <form method="GET" class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 mb-4 flex flex-wrap items-end gap-3">
        <?php if (!empty($dept_filter)): ?>
            <input type="hidden" name="dept" value="<?= htmlspecialchars($dept_filter) ?>">
        <?php endif; ?>
        <div class="flex-1 min-w-[200px]">
            <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Search</label>
            <div class="relative">
                <i data-lucide="search" class="absolute left-3 top-1/2 -translate-y-1/2 w-3.5 h-3.5 text-gray-400"></i>
                <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Name, Teacher ID or Email..."
                       class="w-full h-9 pl-8 pr-3 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent bg-white">
            </div>
        </div>
        <div>
            <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Session</label>
            <select name="session" class="h-9 border border-gray-300 rounded-lg px-3 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 bg-white">
                <option value="">All Sessions</option>
                <option value="Morning" <?= $session_filter==='Morning' ? 'selected':'' ?>>Morning</option>
                <option value="Evening" <?= $session_filter==='Evening' ? 'selected':'' ?>>Evening</option>
            </select>
        </div>
        <div class="flex gap-2">
            <button type="submit" class="h-9 bg-indigo-600 hover:bg-indigo-700 text-white px-4 rounded-lg text-sm font-medium transition-colors">Filter</button>
            <a href="admin_manage_teachers.php" class="h-9 bg-white border border-gray-300 hover:bg-gray-50 text-gray-600 px-4 rounded-lg text-sm font-medium transition-colors inline-flex items-center">Reset</a>
        </div>
    </form>

    <!-- Department Tabs -->
    <div class="flex gap-2 mb-4 overflow-x-auto pb-1 flex-wrap">
        <?php
        $tabs = array_merge(['All' => ''], array_combine($depts, $depts));
        foreach ($tabs as $label => $val):
            $active = ($dept_filter === $val);
        ?>
        <a href="<?= tUrl(['dept' => $val, 'page' => 1]) ?>"
           class="px-4 py-2 rounded-full text-sm font-medium whitespace-nowrap transition-all <?= $active ? 'bg-indigo-600 text-white shadow-sm' : 'bg-white border border-gray-200 text-gray-600 hover:bg-gray-50' ?>">
            <?= $label === 'All' ? 'All Departments' : htmlspecialchars($label) ?>
        </a>
        <?php endforeach; ?>
    </div>

    <!-- Table -->
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <table class="w-full text-left">
            <thead>
                <tr class="border-b border-gray-200 bg-gray-50/80">
                    <th class="px-5 py-3.5 text-xs font-semibold text-gray-500 uppercase tracking-wide w-12 text-center">No.</th>
                    <th class="px-5 py-3.5 text-xs font-semibold text-gray-500 uppercase tracking-wide">Teacher ID</th>
                    <th class="px-5 py-3.5 text-xs font-semibold text-gray-500 uppercase tracking-wide">Name</th>
                    <th class="px-5 py-3.5 text-xs font-semibold text-gray-500 uppercase tracking-wide">Department</th>
                    <th class="px-5 py-3.5 text-xs font-semibold text-gray-500 uppercase tracking-wide">Session</th>
                    <th class="px-5 py-3.5 text-xs font-semibold text-gray-500 uppercase tracking-wide">Account</th>
                    <th class="px-5 py-3.5 text-xs font-semibold text-gray-500 uppercase tracking-wide text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                <?php if ($teachers->num_rows > 0):
                    $no = $offset + 1;
                    while ($t = $teachers->fetch_assoc()):
                ?>
                <tr class="hover:bg-gray-50/60 transition-colors">
                    <td class="px-5 py-4 text-center text-sm text-gray-400"><?= $no++ ?></td>
                    <td class="px-5 py-4 font-mono text-sm text-gray-700"><?= htmlspecialchars($t['staff_id']) ?></td>
                    <td class="px-5 py-4">
                        <p class="text-sm font-semibold text-gray-900"><?= htmlspecialchars($t['full_name']) ?></p>
                        <p class="text-xs text-gray-400 mt-0.5"><?= htmlspecialchars($t['email']) ?></p>
                    </td>
                    <td class="px-5 py-4 text-sm text-gray-600"><?= htmlspecialchars($t['department'] ?: '-') ?></td>
                    <td class="px-5 py-4"><?= $t['session'] ? statusBadge($t['session']) : '<span class="text-gray-400 text-sm">-</span>' ?></td>
                    <td class="px-5 py-4">
                        <?php if ($t['is_activated']): ?>
                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                <i data-lucide="check-circle-2" class="w-3 h-3"></i>Active
                            </span>
                        <?php else: ?>
                            <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-semibold bg-amber-50 text-amber-700 border border-amber-200">
                                <i data-lucide="clock" class="w-3 h-3"></i>Pending
                            </span>
                        <?php endif; ?>
                    </td>
                    <td class="px-5 py-4">
                        <div class="flex items-center gap-1 justify-end">
                            <button onclick='openTeacherModal(<?= json_encode($t) ?>)' title="Edit"
                                    class="p-1.5 rounded-lg hover:bg-indigo-50 text-gray-400 hover:text-indigo-600 transition-colors">
                                <i data-lucide="pencil" class="w-4 h-4"></i>
                            </button>
                            <form method="POST" class="inline js-delete-teacher-form">
                                <?= csrfInput() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="user_id" value="<?= $t['id'] ?>">
                                <button type="submit" title="Delete"
                                        class="p-1.5 rounded-lg hover:bg-red-50 text-gray-400 hover:text-red-500 transition-colors">
                                    <i data-lucide="trash-2" class="w-4 h-4"></i>
                                </button>
                            </form>
                        </div>
                    </td>
                </tr>
                <?php endwhile; else: ?>
                <tr>
                    <td colspan="7" class="px-5 py-12 text-center">
                        <i data-lucide="users" class="w-8 h-8 text-gray-200 mx-auto mb-2"></i>
                        <p class="text-sm text-gray-500">No teachers found matching your filters.</p>
                    </td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <!-- Pagination -->
        <div class="flex items-center justify-between px-5 py-3.5 border-t border-gray-100 bg-gray-50/50">
            <span class="text-sm text-gray-500">Showing <strong class="text-gray-700"><?= $total_items > 0 ? min($offset+1,$total_items) : 0 ?>-<?= min($offset+$items_per_page,$total_items) ?></strong> of <strong class="text-gray-700"><?= $total_items ?></strong></span>
            <?= paginationControls($current_page, $total_pages, ['dept'=>$dept_filter, 'session'=>$session_filter, 'search'=>$search]) ?>
        </div>
    </div>
</div>

<div id="deleteTeacherModal" class="fixed inset-0 z-[120] hidden items-center justify-center bg-gray-900/50 px-4">
    <div class="w-full max-w-md rounded-xl bg-white border border-gray-200 shadow-xl">
        <div class="p-5 border-b border-gray-100 flex items-start gap-3">
            <div class="w-10 h-10 rounded-xl bg-red-50 flex items-center justify-center flex-shrink-0">
                <i data-lucide="trash-2" class="w-5 h-5 text-red-500"></i>
            </div>
            <div>
                <h3 class="text-base font-bold text-gray-900">Delete Teacher</h3>
                <p class="text-sm text-gray-500 mt-1">Are you sure you want to delete this teacher?</p>
            </div>
        </div>
        <div class="p-4 flex justify-end gap-3">
            <button type="button" onclick="closeDeleteTeacherModal()" class="px-4 py-2 rounded-lg border border-gray-300 bg-white hover:bg-gray-50 text-sm font-medium text-gray-700 transition-colors">Cancel</button>
            <button type="button" onclick="submitDeleteTeacher()" class="inline-flex items-center gap-2 px-4 py-2 rounded-lg bg-red-500 hover:bg-red-600 text-white text-sm font-semibold transition-colors">
                <i data-lucide="trash-2" class="w-4 h-4"></i>Delete
            </button>
        </div>
    </div>
</div>

<!-- Add/Edit Teacher Modal -->
<div id="teacherModal" class="fixed inset-0 bg-black/50 hidden items-center justify-center z-[100] p-4">
    <div class="bg-white rounded-2xl w-full max-w-md shadow-2xl">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <h3 id="modalTitle" class="text-base font-bold text-gray-900">Add Teacher</h3>
            <button onclick="closeModal()" class="p-1.5 rounded-lg hover:bg-gray-100 text-gray-400 hover:text-gray-600 transition-colors">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>
        <form method="POST" class="p-6">
            <?= csrfInput() ?>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="user_id" id="userId">
            <div class="space-y-4">
                <div>
                    <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Teacher ID</label>
                    <input type="text" name="staff_id" id="staffId" required
                           class="w-full h-10 border border-gray-300 rounded-lg px-3 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Full Name</label>
                    <input type="text" name="full_name" id="fullName" required
                           class="w-full h-10 border border-gray-300 rounded-lg px-3 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Email</label>
                    <input type="email" name="email" id="email" required
                           class="w-full h-10 border border-gray-300 rounded-lg px-3 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent">
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Department</label>
                        <select name="department" id="deptSelect" required
                                class="w-full h-10 border border-gray-300 rounded-lg px-3 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 bg-white">
                            <option value="">Select...</option>
                            <?php foreach ($depts as $d) echo "<option value='$d'>$d</option>"; ?>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Session</label>
                        <select name="session" id="sessionSelect" required
                                class="w-full h-10 border border-gray-300 rounded-lg px-3 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 bg-white">
                            <option value="Morning">Morning</option>
                            <option value="Evening">Evening</option>
                        </select>
                    </div>
                </div>
            </div>
            <div class="flex gap-3 mt-6 pt-4 border-t border-gray-100">
                <button type="button" onclick="closeModal()"
                        class="flex-1 h-10 bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-lg text-sm font-medium transition-colors">Cancel</button>
                <button type="submit"
                        class="flex-1 h-10 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg text-sm font-bold transition-colors shadow-sm">Save Teacher</button>
            </div>
        </form>
    </div>
</div>

<script>
    lucide.createIcons();
    let pendingDeleteTeacherForm = null;
    document.querySelectorAll('.js-delete-teacher-form').forEach(form => {
        form.addEventListener('submit', function(e) {
            e.preventDefault();
            pendingDeleteTeacherForm = form;
            const modal = document.getElementById('deleteTeacherModal');
            modal.classList.remove('hidden');
            modal.classList.add('flex');
            lucide.createIcons();
        });
    });
    function closeDeleteTeacherModal() {
        const modal = document.getElementById('deleteTeacherModal');
        modal.classList.add('hidden');
        modal.classList.remove('flex');
        pendingDeleteTeacherForm = null;
    }
    function submitDeleteTeacher() {
        if (pendingDeleteTeacherForm) pendingDeleteTeacherForm.submit();
    }
    function openTeacherModal(data = null) {
        const modal = document.getElementById('teacherModal');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        if (data) {
            document.getElementById('modalTitle').innerText = "Edit Teacher";
            document.getElementById('userId').value = data.id;
            document.getElementById('staffId').value = data.staff_id;
            document.getElementById('fullName').value = data.full_name;
            document.getElementById('email').value = data.email;
            document.getElementById('deptSelect').value = data.department || '';
            document.getElementById('sessionSelect').value = data.session || 'Morning';
        } else {
            document.getElementById('modalTitle').innerText = "Add Teacher";
            ['userId','staffId','fullName','email'].forEach(id => document.getElementById(id).value = '');
            document.getElementById('deptSelect').value = '';
            document.getElementById('sessionSelect').value = 'Morning';
        }
    }
    function closeModal() {
        const modal = document.getElementById('teacherModal');
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }
    // Close on backdrop click
    document.getElementById('teacherModal').addEventListener('click', function(e) {
        if (e.target === this) closeModal();
    });
</script>
</body>
</html>
