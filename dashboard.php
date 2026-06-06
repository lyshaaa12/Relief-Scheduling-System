<?php
include 'db_connect.php';
require_once 'auth_utils.php';
require_once 'ui_components.php';

requireRole(['Teacher']);
$user_id = (int)$_SESSION['user_id'];

$statusCount = function ($status = null) use ($conn, $user_id) {
    if ($status === null) {
        $stmt = $conn->prepare("SELECT COUNT(*) FROM leave_applications WHERE user_id = ?");
        $stmt->bind_param("i", $user_id);
    } else {
        $stmt = $conn->prepare("SELECT COUNT(*) FROM leave_applications WHERE user_id = ? AND status = ?");
        $stmt->bind_param("is", $user_id, $status);
    }
    $stmt->execute();
    return $stmt->get_result()->fetch_row()[0];
};
$total_applied  = $statusCount();
$total_pending  = $statusCount('Pending');
$total_approved = $statusCount('Approved');
$total_rejected = $statusCount('Rejected');

// Merged notifications
$notifications = [];
$leaveStmt = $conn->prepare("SELECT id, status, start_date, created_at, 'leave' as type, NULL as class_name, NULL as period, NULL as relief_date FROM leave_applications WHERE user_id = ?");
$leaveStmt->bind_param("i", $user_id);
$leaveStmt->execute();
$r_leaves = $leaveStmt->get_result();
if ($r_leaves) while ($row = $r_leaves->fetch_assoc()) $notifications[] = $row;

$reliefStmt = $conn->prepare("SELECT id, 'Assigned' as status, created_at, 'relief' as type, class_name, period, date as relief_date FROM relief_assignments WHERE teacher_id = ?");
$reliefStmt->bind_param("i", $user_id);
$reliefStmt->execute();
$r_reliefs = $reliefStmt->get_result();
if ($r_reliefs) while ($row = $r_reliefs->fetch_assoc()) {
    if (empty($row['created_at'])) $row['created_at'] = $row['relief_date'] . ' 00:00:00';
    $notifications[] = $row;
}
usort($notifications, fn($a,$b) => strtotime($b['created_at']) - strtotime($a['created_at']));
$notifications = array_slice($notifications, 0, 5);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?= pageHead('Dashboard') ?>
</head>
<body class="bg-gray-50 font-sans antialiased">

<?php include 'sidebar.php'; ?>

<div class="md:ml-64 p-4 md:p-8 min-h-screen">

    <header class="flex items-center justify-between mb-8">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">Dashboard</h1>
            <p class="text-sm text-gray-500 mt-0.5">Welcome back, <?= htmlspecialchars($_SESSION['name'] ?? 'Teacher') ?></p>
        </div>
        <div class="text-sm text-gray-500"><?= date("l, d M Y") ?></div>
    </header>

    <!-- Stat Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5 mb-8">
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 flex items-center gap-4 hover:shadow-md transition-shadow">
            <div class="w-11 h-11 rounded-xl bg-indigo-50 flex items-center justify-center flex-shrink-0">
                <i data-lucide="folder-open" class="w-5 h-5 text-indigo-600"></i>
            </div>
            <div>
                <p class="text-xs font-semibold text-gray-400 uppercase tracking-wider">Total Leaves</p>
                <p class="text-2xl font-bold text-gray-900 mt-0.5"><?= $total_applied ?></p>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 flex items-center gap-4 hover:shadow-md transition-shadow">
            <div class="w-11 h-11 rounded-xl bg-amber-50 flex items-center justify-center flex-shrink-0">
                <i data-lucide="clock" class="w-5 h-5 text-amber-600"></i>
            </div>
            <div>
                <p class="text-xs font-semibold text-gray-400 uppercase tracking-wider">Pending</p>
                <p class="text-2xl font-bold text-amber-600 mt-0.5"><?= $total_pending ?></p>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 flex items-center gap-4 hover:shadow-md transition-shadow">
            <div class="w-11 h-11 rounded-xl bg-emerald-50 flex items-center justify-center flex-shrink-0">
                <i data-lucide="check-circle" class="w-5 h-5 text-emerald-600"></i>
            </div>
            <div>
                <p class="text-xs font-semibold text-gray-400 uppercase tracking-wider">Approved</p>
                <p class="text-2xl font-bold text-emerald-600 mt-0.5"><?= $total_approved ?></p>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 flex items-center gap-4 hover:shadow-md transition-shadow">
            <div class="w-11 h-11 rounded-xl bg-red-50 flex items-center justify-center flex-shrink-0">
                <i data-lucide="x-circle" class="w-5 h-5 text-red-500"></i>
            </div>
            <div>
                <p class="text-xs font-semibold text-gray-400 uppercase tracking-wider">Rejected</p>
                <p class="text-2xl font-bold text-red-500 mt-0.5"><?= $total_rejected ?></p>
            </div>
        </div>
    </div>

    <!-- Quick Actions -->
    <h2 class="text-base font-semibold text-gray-900 mb-3">Quick Actions</h2>
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-8">
        <a href="apply_leave.php" class="group bg-white rounded-xl border border-gray-200 shadow-sm p-6 flex flex-col items-center text-center hover:border-indigo-300 hover:shadow-md transition-all">
            <div class="w-12 h-12 rounded-xl bg-indigo-50 flex items-center justify-center mb-3 group-hover:bg-indigo-600 transition-colors">
                <i data-lucide="plus" class="w-6 h-6 text-indigo-600 group-hover:text-white transition-colors"></i>
            </div>
            <p class="font-semibold text-gray-900 text-sm">Apply New Leave</p>
            <p class="text-xs text-gray-500 mt-1">Request medical or emergency leave</p>
        </a>
        <a href="my_leave.php" class="group bg-white rounded-xl border border-gray-200 shadow-sm p-6 flex flex-col items-center text-center hover:border-emerald-300 hover:shadow-md transition-all">
            <div class="w-12 h-12 rounded-xl bg-emerald-50 flex items-center justify-center mb-3 group-hover:bg-emerald-600 transition-colors">
                <i data-lucide="search" class="w-6 h-6 text-emerald-600 group-hover:text-white transition-colors"></i>
            </div>
            <p class="font-semibold text-gray-900 text-sm">Check Status</p>
            <p class="text-xs text-gray-500 mt-1">View your leave applications</p>
        </a>
        <a href="teacher_timetable.php" class="group bg-white rounded-xl border border-gray-200 shadow-sm p-6 flex flex-col items-center text-center hover:border-purple-300 hover:shadow-md transition-all">
            <div class="w-12 h-12 rounded-xl bg-purple-50 flex items-center justify-center mb-3 group-hover:bg-purple-600 transition-colors">
                <i data-lucide="calendar" class="w-6 h-6 text-purple-600 group-hover:text-white transition-colors"></i>
            </div>
            <p class="font-semibold text-gray-900 text-sm">My Timetable</p>
            <p class="text-xs text-gray-500 mt-1">View your teaching schedule</p>
        </a>
    </div>

    <!-- Recent Notifications -->
    <h2 class="text-base font-semibold text-gray-900 mb-3">Recent Notifications</h2>
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <?php if (count($notifications) > 0): ?>
            <?php foreach ($notifications as $row):
                if ($row['type'] === 'relief') {
                    $iconCls = 'bg-indigo-50 text-indigo-600'; $icon = 'bell';
                    $title = 'Relief Assignment';
                    $msg = 'You have been assigned relief for <strong>' . htmlspecialchars($row['class_name']) . '</strong> on ' . fmtDate($row['relief_date']) . ', Period ' . $row['period'];
                } elseif ($row['status'] === 'Approved') {
                    $iconCls = 'bg-emerald-50 text-emerald-600'; $icon = 'check-circle';
                    $title = 'Leave Approved';
                    $msg = 'Your leave application starting <strong>' . fmtDate($row['start_date']) . '</strong> has been approved.';
                } elseif ($row['status'] === 'Rejected') {
                    $iconCls = 'bg-red-50 text-red-500'; $icon = 'x-circle';
                    $title = 'Leave Rejected';
                    $msg = 'Your leave application starting <strong>' . fmtDate($row['start_date']) . '</strong> was rejected.';
                } else {
                    $iconCls = 'bg-amber-50 text-amber-600'; $icon = 'clock';
                    $title = 'Leave Pending';
                    $msg = 'Your leave application starting <strong>' . fmtDate($row['start_date']) . '</strong> is awaiting review.';
                }
            ?>
            <div class="flex items-start gap-4 p-4 border-b border-gray-100 last:border-0 hover:bg-gray-50/60 transition-colors">
                <div class="w-9 h-9 rounded-xl <?= $iconCls ?> flex items-center justify-center flex-shrink-0 mt-0.5">
                    <i data-lucide="<?= $icon ?>" class="w-4 h-4"></i>
                </div>
                <div class="flex-1 min-w-0">
                    <p class="text-sm font-semibold text-gray-900"><?= $title ?></p>
                    <p class="text-sm text-gray-600 mt-0.5"><?= $msg ?></p>
                    <p class="text-xs text-gray-400 mt-1"><?= fmtDate($row['created_at'], 'd M Y, g:i A') ?></p>
                </div>
            </div>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="flex flex-col items-center py-12 text-gray-400">
                <i data-lucide="bell-off" class="w-8 h-8 mb-2 text-gray-300"></i>
                <p class="text-sm">No recent notifications.</p>
            </div>
        <?php endif; ?>
    </div>

</div>
<script>lucide.createIcons();</script>
</body>
</html>
