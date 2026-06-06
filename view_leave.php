<?php
require 'db_connect.php';
require_once 'auth_utils.php';
require_once 'ui_components.php';
requireLogin();

if (!isset($_GET['id'])) { header("Location: my_leave.php"); exit(); }

$leave_id = (int)$_GET['id'];
$user_id = (int)$_SESSION['user_id'];
$role = $_SESSION['role'] ?? '';

if ($role === 'Teacher') {
    $stmt = $conn->prepare("SELECT l.*, u.full_name, u.department FROM leave_applications l JOIN users u ON l.user_id=u.id WHERE l.id=? AND l.user_id=?");
    $stmt->bind_param("ii", $leave_id, $user_id);
} else {
    $stmt = $conn->prepare("SELECT l.*, u.full_name, u.department FROM leave_applications l JOIN users u ON l.user_id=u.id WHERE l.id=?");
    $stmt->bind_param("i", $leave_id);
}
$stmt->execute();
$result = $stmt->get_result();
if ($result->num_rows === 0) {
    header("Location: my_leave.php");
    exit();
}
$row = $result->fetch_assoc();

// Build affected classes
$affected_classes = [];
$current = strtotime($row['start_date']);
$last    = strtotime($row['end_date']);
while ($current <= $last) {
    $date     = date('Y-m-d', $current);
    $day_name = date('l', $current);
    $teacherForClasses = (int)$row['user_id'];
    $classStmt = $conn->prepare("SELECT * FROM timetable_entries WHERE user_id=? AND day=? ORDER BY period ASC");
    $classStmt->bind_param("is", $teacherForClasses, $day_name);
    $classStmt->execute();
    $res = $classStmt->get_result();
    if ($res) while ($cls = $res->fetch_assoc()) { $cls['date_of_class'] = $date; $affected_classes[] = $cls; }
    $current = strtotime('+1 day', $current);
}

$principal_remark = $row['principal_comment'] ?? $row['principal_remarks'] ?? '';
if (empty($principal_remark) && isset($row['remarks']) && $row['remarks'] !== ($row['reason_details'] ?? ''))
    $principal_remark = $row['remarks'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?= pageHead('Leave Details') ?>
</head>
<body class="bg-gray-50 font-sans antialiased">

<?php include 'sidebar.php'; ?>

<div class="md:ml-64 p-4 md:p-8 min-h-screen">

    <div class="mb-6">
        <a href="my_leave.php" class="inline-flex items-center gap-1.5 text-sm text-gray-500 hover:text-gray-700 mb-3 transition-colors">
            <i data-lucide="arrow-left" class="w-4 h-4"></i>Back to My Leave
        </a>
        <h1 class="text-2xl font-bold text-gray-900">Leave Application Details</h1>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

        <!-- Left: Main Info -->
        <div class="lg:col-span-2 space-y-5">

            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
                <h2 class="text-sm font-semibold text-gray-900 mb-4 pb-3 border-b border-gray-100">General Information</h2>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                    <div>
                        <p class="text-xs font-semibold text-gray-400 uppercase tracking-wide mb-1">Teacher Name</p>
                        <p class="text-sm font-medium text-gray-900"><?= htmlspecialchars($row['full_name']) ?></p>
                    </div>
                    <div>
                        <p class="text-xs font-semibold text-gray-400 uppercase tracking-wide mb-1">Department</p>
                        <p class="text-sm font-medium text-gray-900"><?= htmlspecialchars($row['department'] ?? '-') ?></p>
                    </div>
                    <div>
                        <p class="text-xs font-semibold text-gray-400 uppercase tracking-wide mb-1">Leave Type</p>
                        <p class="text-sm font-medium text-gray-900"><?= htmlspecialchars($row['leave_type']) ?></p>
                    </div>
                    <div>
                        <p class="text-xs font-semibold text-gray-400 uppercase tracking-wide mb-1">Duration</p>
                        <div class="flex items-center gap-2 flex-wrap">
                            <span class="text-sm font-semibold text-gray-800 bg-gray-100 px-2 py-1 rounded-lg"><?= fmtDate($row['start_date']) ?></span>
                            <span class="text-xs text-gray-400">to</span>
                            <span class="text-sm font-semibold text-gray-800 bg-gray-100 px-2 py-1 rounded-lg"><?= fmtDate($row['end_date']) ?></span>
                        </div>
                    </div>
                    <?php if (!empty($row['reason_details'])): ?>
                    <div class="md:col-span-2">
                        <p class="text-xs font-semibold text-gray-400 uppercase tracking-wide mb-1">
                            <?= $row['leave_type'] === 'Others' ? 'Reason for Absence' : 'Remarks' ?>
                        </p>
                        <div class="text-sm text-gray-700 bg-gray-50 px-3 py-2.5 rounded-xl border border-gray-100 italic">
                            "<?= nl2br(htmlspecialchars($row['reason_details'])) ?>"
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
                <h2 class="text-sm font-semibold text-gray-900 mb-4 pb-3 border-b border-gray-100">
                    Affected Classes <span class="text-gray-400 font-normal">(<?= count($affected_classes) ?>)</span>
                </h2>
                <?php if (count($affected_classes) > 0): ?>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    <?php foreach ($affected_classes as $cls): ?>
                    <div class="border border-gray-200 rounded-xl p-4 hover:border-indigo-200 hover:shadow-sm transition-all bg-white">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <p class="font-bold text-gray-900"><?= htmlspecialchars($cls['class_name']) ?></p>
                                <p class="text-sm text-gray-600 font-medium mt-0.5"><?= htmlspecialchars($cls['subject']) ?></p>
                                <div class="flex items-center gap-2 mt-2 flex-wrap">
                                    <span class="text-xs text-gray-500 flex items-center gap-1">
                                        <i data-lucide="calendar" class="w-3 h-3"></i>
                                        <?= date('D, d M', strtotime($cls['date_of_class'])) ?>
                                    </span>
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold bg-indigo-50 text-indigo-700 border border-indigo-200">
                                        Period <?= htmlspecialchars($cls['period']) ?>
                                    </span>
                                </div>
                            </div>
                            <?php if (!empty($cls['classroom_location'])): ?>
                            <span class="inline-flex items-center gap-1 px-2 py-1 rounded-lg text-xs bg-gray-100 text-gray-600 border border-gray-200 whitespace-nowrap flex-shrink-0">
                                <i data-lucide="map-pin" class="w-3 h-3"></i><?= htmlspecialchars($cls['classroom_location']) ?>
                            </span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php else: ?>
                <div class="flex flex-col items-center py-8 border-2 border-dashed border-gray-200 rounded-xl text-gray-400">
                    <i data-lucide="calendar-off" class="w-7 h-7 mb-2 text-gray-300"></i>
                    <p class="text-sm">No timetable entries for these dates.</p>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Right: Status + Attachments -->
        <div class="space-y-5">

            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
                <h2 class="text-xs font-semibold text-gray-400 uppercase tracking-wide mb-3">Application Status</h2>
                <?php
                    $status = $row['status'];
                    $statusMap = [
                        'Approved' => ['bg-emerald-50 text-emerald-700 border-emerald-200', 'check-circle'],
                        'Rejected' => ['bg-red-50 text-red-700 border-red-200', 'x-circle'],
                        'Pending'  => ['bg-amber-50 text-amber-700 border-amber-200', 'clock'],
                    ];
                    [$sCls, $sIcon] = $statusMap[$status] ?? ['bg-gray-50 text-gray-700 border-gray-200', 'circle'];
                ?>
                <div class="flex items-center gap-3 px-4 py-3 rounded-xl border <?= $sCls ?>">
                    <i data-lucide="<?= $sIcon ?>" class="w-5 h-5"></i>
                    <span class="text-base font-bold"><?= $status ?></span>
                </div>

                <?php if (!empty($principal_remark)): ?>
                <div class="mt-4 pt-4 border-t border-gray-100">
                    <p class="text-xs font-semibold text-gray-400 uppercase tracking-wide mb-2 flex items-center gap-1">
                        <i data-lucide="message-square" class="w-3 h-3"></i>Principal's Remarks
                    </p>
                    <div class="bg-indigo-50 border border-indigo-200 rounded-xl px-3 py-2.5">
                        <p class="text-sm text-indigo-900 font-medium"><?= htmlspecialchars($principal_remark) ?></p>
                    </div>
                </div>
                <?php endif; ?>
            </div>

            <?php if (!empty($row['document_path'])): ?>
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
                <h2 class="text-xs font-semibold text-gray-400 uppercase tracking-wide mb-3">Attachment</h2>
                <a href="<?= htmlspecialchars($row['document_path']) ?>" target="_blank"
                   class="flex items-center gap-3 p-3 rounded-xl border border-gray-200 hover:border-indigo-300 hover:bg-indigo-50 transition-all group">
                    <div class="w-9 h-9 bg-indigo-50 rounded-lg flex items-center justify-center flex-shrink-0 group-hover:bg-indigo-100 transition-colors">
                        <i data-lucide="file-text" class="w-4 h-4 text-indigo-600"></i>
                    </div>
                    <div>
                        <p class="text-sm font-medium text-gray-800 group-hover:text-indigo-700 transition-colors">View Document</p>
                        <p class="text-xs text-gray-400">Click to open</p>
                    </div>
                </a>
            </div>
            <?php endif; ?>

        </div>
    </div>
</div>

<script>lucide.createIcons();</script>
</body>
</html>
