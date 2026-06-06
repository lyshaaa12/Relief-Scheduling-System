<?php
require 'db_connect.php';
require_once 'auth_utils.php';
require_once 'ui_components.php';
requireRole(['Administrator', 'Admin']);

if (!isset($_GET['id']) || empty($_GET['id'])) {
    header("Location: admin_relief.php");
    exit();
}

$leave_id = intval($_GET['id']);
$stmt = $conn->prepare("SELECT la.*, u.full_name, u.email, u.phone_number, u.department, u.id as applicant_id
        FROM leave_applications la JOIN users u ON la.user_id = u.id WHERE la.id = ?");
$stmt->bind_param("i", $leave_id);
$stmt->execute();
$result = $stmt->get_result();
if ($result->num_rows == 0) {
    header("Location: admin_relief.php");
    exit();
}
$app = $result->fetch_assoc();

$initial = strtoupper(mb_substr($app['full_name'], 0, 1));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?= pageHead('Leave Application Details') ?>
</head>
<body class="bg-gray-50 font-sans antialiased">

<?php include 'sidebar_admin.php'; ?>

<div class="md:ml-64 p-4 md:p-8 min-h-screen">

    <div class="mb-6">
        <a href="admin_relief.php" class="inline-flex items-center gap-1.5 text-sm text-gray-500 hover:text-gray-700 mb-3 transition-colors">
            <i data-lucide="arrow-left" class="w-4 h-4"></i>Back to Relief Management
        </a>
        <h1 class="text-2xl font-bold text-gray-900">Leave Application Details</h1>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">

        <!-- Teacher card -->
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-6 flex flex-col items-center text-center">
            <div class="w-16 h-16 bg-indigo-600 text-white rounded-xl flex items-center justify-center text-2xl font-bold mb-4">
                <?= $initial ?>
            </div>
            <h2 class="text-base font-bold text-gray-900 mb-0.5"><?= htmlspecialchars($app['full_name']) ?></h2>
            <p class="text-sm text-gray-500 mb-5"><?= htmlspecialchars($app['department'] ?? 'Teacher') ?></p>
            <div class="w-full border-t border-gray-100 pt-5 space-y-4 text-left">
                <div class="flex items-start gap-3">
                    <i data-lucide="mail" class="w-4 h-4 text-gray-400 mt-0.5 flex-shrink-0"></i>
                    <div>
                        <p class="text-xs font-semibold text-gray-400 uppercase tracking-wide">Email</p>
                        <p class="text-sm font-medium text-gray-900"><?= htmlspecialchars($app['email']) ?></p>
                    </div>
                </div>
                <div class="flex items-start gap-3">
                    <i data-lucide="phone" class="w-4 h-4 text-gray-400 mt-0.5 flex-shrink-0"></i>
                    <div>
                        <p class="text-xs font-semibold text-gray-400 uppercase tracking-wide">Phone</p>
                        <p class="text-sm font-medium text-gray-900"><?= htmlspecialchars($app['phone_number'] ?? 'Not provided') ?></p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Leave details -->
        <div class="lg:col-span-2 bg-white rounded-xl border border-gray-200 shadow-sm p-6">
            <div class="flex items-center justify-between mb-5 pb-3 border-b border-gray-100">
                <h3 class="text-sm font-semibold text-gray-900 flex items-center gap-2">
                    <i data-lucide="file-text" class="w-4 h-4 text-gray-500"></i>Leave Details
                </h3>
                <?= statusBadge($app['status']) ?>
            </div>
            <div class="grid grid-cols-2 gap-4 mb-5">
                <div class="bg-gray-50 border border-gray-100 rounded-xl p-4">
                    <p class="text-xs font-semibold text-gray-400 uppercase tracking-wide mb-1">Start Date</p>
                    <p class="text-lg font-bold text-gray-900"><?= fmtDate($app['start_date']) ?></p>
                    <p class="text-xs text-gray-400"><?= date('l', strtotime($app['start_date'])) ?></p>
                </div>
                <div class="bg-gray-50 border border-gray-100 rounded-xl p-4">
                    <p class="text-xs font-semibold text-gray-400 uppercase tracking-wide mb-1">End Date</p>
                    <p class="text-lg font-bold text-gray-900"><?= fmtDate($app['end_date']) ?></p>
                    <p class="text-xs text-gray-400"><?= date('l', strtotime($app['end_date'])) ?></p>
                </div>
            </div>
            <div class="mb-5">
                <p class="text-xs font-semibold text-gray-400 uppercase tracking-wide mb-2">Leave Type</p>
                <div class="bg-gray-50 border border-gray-100 rounded-xl px-4 py-3 text-sm text-gray-700">
                    <?= !empty($app['leave_type']) ? htmlspecialchars($app['leave_type']) : 'Not specified' ?>
                </div>
            </div>
            <div class="flex items-center justify-between pt-4 border-t border-gray-100">
                <div>
                    <p class="text-xs font-semibold text-gray-400 uppercase tracking-wide mb-1">Applied On</p>
                    <p class="text-sm font-medium text-gray-900">
                        <?= isset($app['created_at']) ? date('d M Y, h:i A', strtotime($app['created_at'])) : '-' ?>
                    </p>
                </div>
            </div>
        </div>
    </div>

    <!-- Relief Schedule -->
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-5 py-4 border-b border-gray-100 bg-gray-50/50 flex items-center justify-between">
            <h3 class="text-sm font-semibold text-gray-900 flex items-center gap-2">
                <i data-lucide="calendar-range" class="w-4 h-4 text-gray-500"></i>Relief Schedule
            </h3>
            <span class="text-xs text-gray-400">Classes affected during leave period</span>
        </div>
        <table class="w-full text-left">
            <thead>
                <tr class="border-b border-gray-200 bg-gray-50/80">
                    <th class="px-5 py-3.5 text-xs font-semibold text-gray-500 uppercase tracking-wide">Date</th>
                    <th class="px-5 py-3.5 text-xs font-semibold text-gray-500 uppercase tracking-wide">Class</th>
                    <th class="px-5 py-3.5 text-xs font-semibold text-gray-500 uppercase tracking-wide">Period</th>
                    <th class="px-5 py-3.5 text-xs font-semibold text-gray-500 uppercase tracking-wide">Subject</th>
                    <th class="px-5 py-3.5 text-xs font-semibold text-gray-500 uppercase tracking-wide">Relief Teacher</th>
                    <th class="px-5 py-3.5 text-xs font-semibold text-gray-500 uppercase tracking-wide text-right">Status</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                <?php
                $applicant_id = $app['applicant_id'];
                $start_dt = new DateTime($app['start_date']);
                $end_dt   = new DateTime($app['end_date']);
                $end_dt->modify('+1 day');
                $period_range = new DatePeriod($start_dt, new DateInterval('P1D'), $end_dt);
                $has_classes = false;

                foreach ($period_range as $date) {
                    $current_date = $date->format('Y-m-d');
                    $day_name     = $date->format('l');
                    if ($day_name === 'Saturday' || $day_name === 'Sunday') continue;

                    $tt_stmt = $conn->prepare("SELECT * FROM timetable_entries WHERE user_id=? AND day=? ORDER BY period ASC");
                    $tt_stmt->bind_param("is", $applicant_id, $day_name);
                    $tt_stmt->execute();
                    $tt_res = $tt_stmt->get_result();
                    if ($tt_res && $tt_res->num_rows > 0) {
                        $has_classes = true;
                        while ($cls = $tt_res->fetch_assoc()) {
                            $c_name  = $cls['class_name'];
                            $period  = $cls['period'];
                            $subject = $cls['subject'];
                            $chk_stmt = $conn->prepare("SELECT ra.*, u.full_name as relief_teacher_name FROM relief_assignments ra JOIN users u ON ra.teacher_id=u.id WHERE ra.date=? AND ra.class_name=? AND ra.period=?");
                            $chk_stmt->bind_param("ssi", $current_date, $c_name, $period);
                            $chk_stmt->execute();
                            $chk = $chk_stmt->get_result();
                            $is_assigned  = ($chk->num_rows > 0);
                            $relief_data  = $is_assigned ? $chk->fetch_assoc() : null;
                ?>
                <tr class="hover:bg-gray-50/60 transition-colors">
                    <td class="px-5 py-4">
                        <p class="text-sm font-medium text-gray-900"><?= fmtDate($current_date) ?></p>
                        <p class="text-xs text-gray-400"><?= $day_name ?></p>
                    </td>
                    <td class="px-5 py-4 text-sm font-bold text-indigo-600"><?= htmlspecialchars($c_name) ?></td>
                    <td class="px-5 py-4">
                        <span class="inline-flex items-center px-2 py-0.5 rounded-lg text-xs font-semibold bg-indigo-50 text-indigo-700 border border-indigo-200">
                            P<?= htmlspecialchars($period) ?>
                        </span>
                    </td>
                    <td class="px-5 py-4 text-sm text-gray-700"><?= htmlspecialchars($subject) ?></td>
                    <td class="px-5 py-4 text-sm">
                        <?php if ($is_assigned): ?>
                        <span class="font-medium text-gray-800"><?= htmlspecialchars($relief_data['relief_teacher_name']) ?></span>
                        <?php else: ?>
                        <span class="text-gray-400 text-xs italic">Not assigned yet</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-5 py-4 text-right"><?= statusBadge($is_assigned ? 'Assigned' : 'Pending') ?></td>
                </tr>
                <?php
                        }
                    }
                }
                if (!$has_classes): ?>
                <tr>
                    <td colspan="6" class="px-5 py-12 text-center">
                        <i data-lucide="calendar-off" class="w-8 h-8 text-gray-200 mx-auto mb-2"></i>
                        <p class="text-sm font-medium text-gray-500">No classes found in the timetable for these dates.</p>
                    </td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

</div>

<script>lucide.createIcons();</script>
</body>
</html>
