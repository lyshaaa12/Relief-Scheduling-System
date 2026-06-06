<?php
require 'db_connect.php';
require_once 'auth_utils.php';
require_once 'ui_components.php';
requireRole(['Principal']);

$total_leaves    = $conn->query("SELECT COUNT(*) FROM leave_applications")->fetch_row()[0];
$pending_leaves  = $conn->query("SELECT COUNT(*) FROM leave_applications WHERE status='Pending'")->fetch_row()[0];
$approved_leaves = $conn->query("SELECT COUNT(*) FROM leave_applications WHERE status='Approved'")->fetch_row()[0];
$rejected_leaves = $conn->query("SELECT COUNT(*) FROM leave_applications WHERE status='Rejected'")->fetch_row()[0];

$decisions = $conn->query("SELECT la.status, la.leave_type, u.full_name, la.start_date
    FROM leave_applications la JOIN users u ON la.user_id = u.id
    WHERE la.status IN ('Approved','Rejected') ORDER BY la.id DESC LIMIT 4");

$app_logs = $conn->query("SELECT la.id, la.status, la.leave_type, la.created_at, u.full_name
    FROM leave_applications la JOIN users u ON la.user_id = u.id ORDER BY la.id DESC LIMIT 5");

$pending_list = $conn->query("SELECT la.id, la.start_date, la.end_date, la.leave_type, u.full_name, u.staff_id
    FROM leave_applications la JOIN users u ON la.user_id = u.id
    WHERE la.status='Pending' ORDER BY la.start_date ASC LIMIT 5");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?= pageHead('Dashboard') ?>
</head>
<body class="bg-gray-50 font-sans antialiased">

<?php include 'sidebar_principal.php'; ?>

<div class="md:ml-64 p-4 md:p-8 min-h-screen">

    <header class="flex items-center justify-between mb-8">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">Dashboard</h1>
            <p class="text-sm text-gray-500 mt-0.5">Welcome back, <?= htmlspecialchars($_SESSION['name'] ?? 'Principal') ?></p>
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
                <p class="text-xs font-semibold text-gray-400 uppercase tracking-wider">Total Applications</p>
                <p class="text-2xl font-bold text-gray-900 mt-0.5"><?= $total_leaves ?></p>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 flex items-center gap-4 hover:shadow-md transition-shadow">
            <div class="w-11 h-11 rounded-xl bg-amber-50 flex items-center justify-center flex-shrink-0">
                <i data-lucide="bell" class="w-5 h-5 text-amber-600"></i>
            </div>
            <div>
                <p class="text-xs font-semibold text-gray-400 uppercase tracking-wider">Pending Review</p>
                <p class="text-2xl font-bold text-amber-600 mt-0.5"><?= $pending_leaves ?></p>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 flex items-center gap-4 hover:shadow-md transition-shadow">
            <div class="w-11 h-11 rounded-xl bg-emerald-50 flex items-center justify-center flex-shrink-0">
                <i data-lucide="check-circle" class="w-5 h-5 text-emerald-600"></i>
            </div>
            <div>
                <p class="text-xs font-semibold text-gray-400 uppercase tracking-wider">Approved</p>
                <p class="text-2xl font-bold text-emerald-600 mt-0.5"><?= $approved_leaves ?></p>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 flex items-center gap-4 hover:shadow-md transition-shadow">
            <div class="w-11 h-11 rounded-xl bg-red-50 flex items-center justify-center flex-shrink-0">
                <i data-lucide="x-circle" class="w-5 h-5 text-red-500"></i>
            </div>
            <div>
                <p class="text-xs font-semibold text-gray-400 uppercase tracking-wider">Rejected</p>
                <p class="text-2xl font-bold text-red-500 mt-0.5"><?= $rejected_leaves ?></p>
            </div>
        </div>
    </div>

    <!-- Quick Actions -->
    <h2 class="text-base font-semibold text-gray-900 mb-3">Quick Actions</h2>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-8">
        <a href="principal_leaves.php?status=Pending" class="group bg-white rounded-xl border border-gray-200 shadow-sm p-6 flex flex-col items-center text-center hover:border-indigo-300 hover:shadow-md transition-all">
            <div class="w-12 h-12 rounded-xl bg-indigo-50 flex items-center justify-center mb-3 group-hover:bg-indigo-600 transition-colors">
                <i data-lucide="file-signature" class="w-6 h-6 text-indigo-600 group-hover:text-white transition-colors"></i>
            </div>
            <p class="font-semibold text-gray-900 text-sm">Review Pending</p>
            <p class="text-xs text-gray-500 mt-1">Approve or reject leave applications</p>
        </a>
        <a href="principal_reports.php" class="group bg-white rounded-xl border border-gray-200 shadow-sm p-6 flex flex-col items-center text-center hover:border-purple-300 hover:shadow-md transition-all">
            <div class="w-12 h-12 rounded-xl bg-purple-50 flex items-center justify-center mb-3 group-hover:bg-purple-600 transition-colors">
                <i data-lucide="bar-chart-3" class="w-6 h-6 text-purple-600 group-hover:text-white transition-colors"></i>
            </div>
            <p class="font-semibold text-gray-900 text-sm">Generate Reports</p>
            <p class="text-xs text-gray-500 mt-1">View attendance analytics</p>
        </a>
    </div>

    <!-- Pending Table + Sidebar Panels -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

        <div class="lg:col-span-2 bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100">
                <h3 class="font-semibold text-gray-900 text-sm">Pending Applications</h3>
                <a href="principal_leaves.php?status=Pending" class="text-xs text-indigo-600 hover:text-indigo-800 font-medium transition-colors">View all -></a>
            </div>
            <table class="w-full text-left">
                <thead>
                    <tr class="border-b border-gray-100 bg-gray-50/60">
                        <th class="px-5 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wide">Applicant</th>
                        <th class="px-5 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wide">Dates</th>
                        <th class="px-5 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wide">Type</th>
                        <th class="px-5 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wide text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <?php if ($pending_list && $pending_list->num_rows > 0):
                        while ($row = $pending_list->fetch_assoc()):
                            $start = fmtDate($row['start_date']); $end = fmtDate($row['end_date']);
                    ?>
                    <tr class="hover:bg-gray-50/60 transition-colors">
                        <td class="px-5 py-4">
                            <p class="text-sm font-medium text-gray-900"><?= htmlspecialchars($row['full_name']) ?></p>
                            <p class="text-xs text-gray-400"><?= htmlspecialchars($row['staff_id']) ?></p>
                        </td>
                        <td class="px-5 py-4 text-sm text-gray-600"><?= $start === $end ? $start : "$start - $end" ?></td>
                        <td class="px-5 py-4">
                            <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-indigo-50 text-indigo-700 border border-indigo-200">
                                <?= htmlspecialchars($row['leave_type']) ?>
                            </span>
                        </td>
                        <td class="px-5 py-4 text-right">
                            <a href="principal_view_leave.php?id=<?= $row['id'] ?>"
                               class="inline-flex items-center gap-1.5 bg-indigo-600 hover:bg-indigo-700 text-white px-3 py-1.5 rounded-lg text-xs font-medium transition-colors">
                                <i data-lucide="clipboard-check" class="w-3 h-3"></i>Review
                            </a>
                        </td>
                    </tr>
                    <?php endwhile; else: ?>
                    <tr>
                        <td colspan="4" class="px-5 py-10 text-center text-gray-400">
                            <i data-lucide="check-circle" class="w-8 h-8 text-emerald-200 mx-auto mb-2"></i>
                            <p class="text-sm">No pending applications.</p>
                        </td>
                    </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="flex flex-col gap-5">

            <!-- Recent Decisions -->
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
                <h3 class="font-semibold text-gray-900 text-sm mb-3 pb-3 border-b border-gray-100">Recent Decisions</h3>
                <ul class="space-y-3">
                    <?php if ($decisions && $decisions->num_rows > 0):
                        while ($dec = $decisions->fetch_assoc()): ?>
                    <li class="flex items-start gap-3">
                        <?php if ($dec['status'] === 'Approved'): ?>
                            <i data-lucide="check-circle-2" class="w-4 h-4 text-emerald-500 mt-0.5 flex-shrink-0"></i>
                        <?php else: ?>
                            <i data-lucide="x-circle" class="w-4 h-4 text-red-500 mt-0.5 flex-shrink-0"></i>
                        <?php endif; ?>
                        <div class="min-w-0">
                            <p class="text-sm text-gray-700">
                                <?= $dec['status'] === 'Approved' ? 'Approved' : 'Rejected' ?>
                                <strong><?= htmlspecialchars(explode(' ', $dec['full_name'])[0]) ?></strong>
                            </p>
                            <p class="text-xs text-gray-400"><?= htmlspecialchars($dec['leave_type']) ?> Â· <?= fmtDate($dec['start_date']) ?></p>
                        </div>
                    </li>
                    <?php endwhile; else: ?>
                    <li class="text-sm text-gray-400 italic">No recent decisions.</li>
                    <?php endif; ?>
                </ul>
            </div>

            <!-- Application History -->
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 flex-1">
                <h3 class="font-semibold text-gray-900 text-sm mb-3 pb-3 border-b border-gray-100">Application History</h3>
                <ul class="space-y-3 relative">
                    <div class="absolute left-[5px] top-1 bottom-1 w-px bg-gray-100"></div>
                    <?php if ($app_logs && $app_logs->num_rows > 0):
                        while ($log = $app_logs->fetch_assoc()):
                            $dot = $log['status'] === 'Approved' ? 'bg-emerald-500' : ($log['status'] === 'Rejected' ? 'bg-red-400' : 'bg-amber-400');
                    ?>
                    <li class="relative pl-5">
                        <div class="absolute left-0 top-1.5 w-3 h-3 rounded-full <?= $dot ?> border-2 border-white ring-1 ring-gray-100 z-10"></div>
                        <p class="text-sm text-gray-700"><strong><?= htmlspecialchars($log['full_name']) ?></strong> applied for <span class="text-indigo-600 font-medium"><?= htmlspecialchars($log['leave_type']) ?></span></p>
                        <p class="text-xs text-gray-400 mt-0.5"><?= fmtDate($log['created_at'], 'd M, g:i A') ?></p>
                    </li>
                    <?php endwhile; else: ?>
                    <li class="pl-5 text-sm text-gray-400">No applications yet.</li>
                    <?php endif; ?>
                </ul>
            </div>

        </div>
    </div>
</div>

<script>lucide.createIcons();</script>
</body>
</html>
