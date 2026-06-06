<?php
require 'db_connect.php';
require_once 'auth_utils.php';
require_once 'ui_components.php';
requireRole(['Administrator', 'Admin']);

$total_teachers  = $conn->query("SELECT COUNT(*) FROM users WHERE role='Teacher'")->fetch_row()[0];
$todays_absent   = $conn->query("SELECT COUNT(*) FROM leave_applications WHERE status='Approved' AND CURDATE() BETWEEN start_date AND end_date")->fetch_row()[0];
$total_assigned  = $conn->query("SELECT COUNT(*) FROM relief_assignments")->fetch_row()[0];

$pending_sql = "SELECT COUNT(*) FROM leave_applications la
    WHERE la.status='Approved' AND la.end_date >= CURDATE()
    AND EXISTS (SELECT 1 FROM timetable_entries te WHERE te.user_id = la.user_id)
    AND NOT EXISTS (
        SELECT 1 FROM relief_assignments ra
        JOIN timetable_entries te ON ra.class_name = te.class_name AND ra.period = te.period
        WHERE te.user_id = la.user_id AND ra.date BETWEEN la.start_date AND la.end_date
    )";
$pending_reliefs = $conn->query($pending_sql)->fetch_row()[0];

$logs = $conn->query("
    (SELECT 'relief' as type, ra.created_at as event_date, u.full_name as name, ra.class_name as info
     FROM relief_assignments ra JOIN users u ON ra.teacher_id = u.id ORDER BY ra.id DESC LIMIT 3)
    UNION
    (SELECT 'leave' as type, la.created_at as event_date, u.full_name as name, 'Leave Approved' as info
     FROM leave_applications la JOIN users u ON la.user_id = u.id WHERE la.status='Approved' ORDER BY la.id DESC LIMIT 3)
    ORDER BY event_date DESC LIMIT 5
");

$pending_list = $conn->query("
    SELECT la.id, la.start_date, la.end_date, u.full_name, u.id as teacher_id
    FROM leave_applications la JOIN users u ON la.user_id = u.id
    WHERE la.status='Approved' AND la.end_date >= CURDATE()
    AND EXISTS (SELECT 1 FROM timetable_entries te WHERE te.user_id = la.user_id)
    AND NOT EXISTS (
        SELECT 1 FROM relief_assignments ra
        JOIN timetable_entries te ON ra.class_name = te.class_name AND ra.period = te.period
        WHERE te.user_id = la.user_id AND ra.date BETWEEN la.start_date AND la.end_date
    )
    ORDER BY la.start_date ASC LIMIT 5
");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?= pageHead('Dashboard') ?>
</head>
<body class="bg-gray-50 font-sans antialiased">

<?php include 'sidebar_admin.php'; ?>

<div class="md:ml-64 p-4 md:p-8 min-h-screen">

    <header class="flex items-center justify-between mb-8">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">Dashboard</h1>
            <p class="text-sm text-gray-500 mt-0.5">Welcome back, <?= htmlspecialchars($_SESSION['name'] ?? 'Admin') ?></p>
        </div>
        <div class="text-sm text-gray-500"><?= date("l, d M Y") ?></div>
    </header>

    <!-- Stat Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5 mb-8">
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 flex items-center gap-4 hover:shadow-md transition-shadow">
            <div class="w-11 h-11 rounded-xl bg-indigo-50 flex items-center justify-center flex-shrink-0">
                <i data-lucide="users" class="w-5 h-5 text-indigo-600"></i>
            </div>
            <div>
                <p class="text-xs font-semibold text-gray-400 uppercase tracking-wider">Total Teachers</p>
                <p class="text-2xl font-bold text-gray-900 mt-0.5"><?= $total_teachers ?></p>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 flex items-center gap-4 hover:shadow-md transition-shadow">
            <div class="w-11 h-11 rounded-xl bg-emerald-50 flex items-center justify-center flex-shrink-0">
                <i data-lucide="user-minus" class="w-5 h-5 text-emerald-600"></i>
            </div>
            <div>
                <p class="text-xs font-semibold text-gray-400 uppercase tracking-wider">Absent Today</p>
                <p class="text-2xl font-bold text-emerald-600 mt-0.5"><?= $todays_absent ?></p>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 flex items-center gap-4 hover:shadow-md transition-shadow">
            <div class="w-11 h-11 rounded-xl <?= $pending_reliefs > 0 ? 'bg-amber-50' : 'bg-emerald-50' ?> flex items-center justify-center flex-shrink-0">
                <i data-lucide="<?= $pending_reliefs > 0 ? 'clock' : 'check' ?>" class="w-5 h-5 <?= $pending_reliefs > 0 ? 'text-amber-600' : 'text-emerald-600' ?>"></i>
            </div>
            <div>
                <p class="text-xs font-semibold text-gray-400 uppercase tracking-wider">Pending Reliefs</p>
                <p class="text-2xl font-bold <?= $pending_reliefs > 0 ? 'text-amber-600' : 'text-emerald-600' ?> mt-0.5"><?= $pending_reliefs ?></p>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 flex items-center gap-4 hover:shadow-md transition-shadow">
            <div class="w-11 h-11 rounded-xl bg-purple-50 flex items-center justify-center flex-shrink-0">
                <i data-lucide="file-check" class="w-5 h-5 text-purple-600"></i>
            </div>
            <div>
                <p class="text-xs font-semibold text-gray-400 uppercase tracking-wider">Total Assigned</p>
                <p class="text-2xl font-bold text-purple-600 mt-0.5"><?= $total_assigned ?></p>
            </div>
        </div>
    </div>

    <!-- Quick Actions -->
    <h2 class="text-base font-semibold text-gray-900 mb-3">Quick Actions</h2>
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-8">
        <a href="admin_relief.php" class="group bg-white rounded-xl border border-gray-200 shadow-sm p-6 flex flex-col items-center text-center hover:border-indigo-300 hover:shadow-md transition-all">
            <div class="w-12 h-12 rounded-xl bg-indigo-50 flex items-center justify-center mb-3 group-hover:bg-indigo-600 transition-colors">
                <i data-lucide="calendar-plus" class="w-6 h-6 text-indigo-600 group-hover:text-white transition-colors"></i>
            </div>
            <p class="font-semibold text-gray-900 text-sm">Assign Relief</p>
            <p class="text-xs text-gray-500 mt-1">Manage and assign replacement teachers</p>
        </a>
        <a href="admin_manage_timetable.php" class="group bg-white rounded-xl border border-gray-200 shadow-sm p-6 flex flex-col items-center text-center hover:border-emerald-300 hover:shadow-md transition-all">
            <div class="w-12 h-12 rounded-xl bg-emerald-50 flex items-center justify-center mb-3 group-hover:bg-emerald-600 transition-colors">
                <i data-lucide="table" class="w-6 h-6 text-emerald-600 group-hover:text-white transition-colors"></i>
            </div>
            <p class="font-semibold text-gray-900 text-sm">Manage Timetable</p>
            <p class="text-xs text-gray-500 mt-1">View and edit class schedules</p>
        </a>
        <a href="admin_reports.php" class="group bg-white rounded-xl border border-gray-200 shadow-sm p-6 flex flex-col items-center text-center hover:border-purple-300 hover:shadow-md transition-all">
            <div class="w-12 h-12 rounded-xl bg-purple-50 flex items-center justify-center mb-3 group-hover:bg-purple-600 transition-colors">
                <i data-lucide="bar-chart-3" class="w-6 h-6 text-purple-600 group-hover:text-white transition-colors"></i>
            </div>
            <p class="font-semibold text-gray-900 text-sm">Generate Reports</p>
            <p class="text-xs text-gray-500 mt-1">Download attendance analysis</p>
        </a>
    </div>

    <!-- Pending Table + Activity Log -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

        <div class="lg:col-span-2 bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100">
                <h3 class="font-semibold text-gray-900 text-sm">Pending Relief Assignments</h3>
                <a href="admin_relief.php" class="text-xs text-indigo-600 hover:text-indigo-800 font-medium transition-colors">View all -></a>
            </div>
            <table class="w-full text-left">
                <thead>
                    <tr class="border-b border-gray-100 bg-gray-50/60">
                        <th class="px-5 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wide">Teacher</th>
                        <th class="px-5 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wide">Leave Dates</th>
                        <th class="px-5 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wide">Status</th>
                        <th class="px-5 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wide text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <?php if ($pending_list && $pending_list->num_rows > 0):
                        while ($row = $pending_list->fetch_assoc()): ?>
                    <tr class="hover:bg-gray-50/60 transition-colors">
                        <td class="px-5 py-4 text-sm font-medium text-gray-900"><?= htmlspecialchars($row['full_name']) ?></td>
                        <td class="px-5 py-4 text-sm text-gray-500"><?= fmtDate($row['start_date']) ?></td>
                        <td class="px-5 py-4"><?= statusBadge('Pending') ?></td>
                        <td class="px-5 py-4 text-right">
                            <a href="admin_relief.php?start_date=<?= $row['start_date'] ?>"
                               class="inline-flex items-center gap-1.5 bg-indigo-600 hover:bg-indigo-700 text-white px-3 py-1.5 rounded-lg text-xs font-medium transition-colors">
                                <i data-lucide="calendar-plus" class="w-3 h-3"></i>Assign
                            </a>
                        </td>
                    </tr>
                    <?php endwhile; else: ?>
                    <tr>
                        <td colspan="4" class="px-5 py-10 text-center text-gray-400">
                            <i data-lucide="check-circle" class="w-8 h-8 text-emerald-200 mx-auto mb-2"></i>
                            <p class="text-sm">All reliefs have been assigned!</p>
                        </td>
                    </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
            <h3 class="font-semibold text-gray-900 text-sm mb-4 pb-3 border-b border-gray-100">Recent Activity</h3>
            <ul class="space-y-4">
                <?php if ($logs && $logs->num_rows > 0):
                    while ($log = $logs->fetch_assoc()):
                        $dot = $log['type'] === 'relief' ? 'bg-indigo-500' : 'bg-emerald-500';
                        $text = $log['type'] === 'relief'
                            ? 'Relief assigned to <strong>' . htmlspecialchars(explode(' ', $log['name'])[0]) . '</strong> - ' . htmlspecialchars($log['info'])
                            : 'Leave approved for <strong>' . htmlspecialchars(explode(' ', $log['name'])[0]) . '</strong>';
                ?>
                <li class="flex items-start gap-3">
                    <div class="w-2 h-2 rounded-full <?= $dot ?> mt-2 flex-shrink-0"></div>
                    <div class="min-w-0">
                        <p class="text-sm text-gray-700"><?= $text ?></p>
                        <p class="text-xs text-gray-400 mt-0.5"><?= fmtDate($log['event_date'], 'd M, g:i A') ?></p>
                    </div>
                </li>
                <?php endwhile; else: ?>
                <li class="text-sm text-gray-400 italic">No recent activity.</li>
                <?php endif; ?>
            </ul>
        </div>

    </div>
</div>

<script>lucide.createIcons();</script>
</body>
</html>
