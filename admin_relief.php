<?php
require 'db_connect.php';
require_once 'auth_utils.php';
require_once 'ui_components.php';
requireRole(['Administrator', 'Admin']);

$filter_start  = $_GET['start_date'] ?? '';
$filter_end    = $_GET['end_date']   ?? '';
$filter_status = $_GET['status']     ?? '';
$search         = trim($_GET['search'] ?? '');

$items_per_page = 10;
$current_page   = isset($_GET['page']) && is_numeric($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset         = ($current_page - 1) * $items_per_page;

$all_relief_items = [];

$approvedStatus = 'Approved';
$leave_where = ["la.status = ?"];
$leave_params = [$approvedStatus];
$leave_types = "s";
if ($search !== '') {
    $leave_where[] = "(u.full_name LIKE ? OR u.staff_id LIKE ?)";
    $searchLike = '%' . $search . '%';
    $leave_params[] = $searchLike;
    $leave_params[] = $searchLike;
    $leave_types .= "ss";
}
$leave_where_sql = implode(' AND ', $leave_where);
$leaves_stmt = $conn->prepare("SELECT la.id as leave_id, la.start_date, la.end_date, la.user_id, u.full_name, u.staff_id FROM leave_applications la JOIN users u ON la.user_id=u.id WHERE $leave_where_sql ORDER BY la.id DESC");
$leaves_stmt->bind_param($leave_types, ...$leave_params);
$leaves_stmt->execute();
$leaves_result = $leaves_stmt->get_result();

if ($leaves_result && $leaves_result->num_rows > 0) {
    while ($leave = $leaves_result->fetch_assoc()) {
        $teacher_id     = $leave['user_id'];
        $start          = new DateTime($leave['start_date']);
        $end            = new DateTime($leave['end_date']);
        $display_duration = $start->format('d M') . ' - ' . $end->format('d M Y');

        $loop_end = clone $end;
        $loop_end->modify('+1 day');
        $daterange = new DatePeriod($start, new DateInterval('P1D'), $loop_end);

        foreach ($daterange as $date) {
            $current_date_str = $date->format('Y-m-d');
            $day_name         = $date->format('l');
            if (!empty($filter_start) && $current_date_str < $filter_start) continue;
            if (!empty($filter_end)   && $current_date_str > $filter_end)   continue;
            if ($day_name === 'Saturday' || $day_name === 'Sunday') continue;

            $classes_stmt = $conn->prepare("SELECT * FROM timetable_entries WHERE user_id=? AND day=? ORDER BY period ASC");
            $classes_stmt->bind_param("is", $teacher_id, $day_name);
            $classes_stmt->execute();
            $classes_res = $classes_stmt->get_result();

            if ($classes_res && $classes_res->num_rows > 0) {
                $day_classes = [];
                while ($r = $classes_res->fetch_assoc()) $day_classes[] = $r;

                $i = 0;
                while ($i < count($day_classes)) {
                    $start_cls      = $day_classes[$i];
                    $current_periods = [$start_cls['period']];
                    $j = $i + 1;
                    while ($j < count($day_classes) &&
                           $day_classes[$j]['class_name'] == $start_cls['class_name'] &&
                           $day_classes[$j]['subject']    == $start_cls['subject'] &&
                           $day_classes[$j]['period']     == (max($current_periods) + 1)) {
                        $current_periods[] = $day_classes[$j]['period'];
                        $j++;
                    }
                    $is_merged      = (count($current_periods) > 1);
                    $period_display = $is_merged ? min($current_periods) . " - " . max($current_periods) : $start_cls['period'];
                    $duration_label = $is_merged ? " (" . (count($current_periods) * 30) . " mins)" : "";

                    $p_check = $start_cls['period'];
                    $c_name  = $start_cls['class_name'];
                    $chk_stmt = $conn->prepare("SELECT ra.*, u.full_name as relief_name FROM relief_assignments ra JOIN users u ON ra.teacher_id=u.id WHERE ra.date=? AND ra.class_name=? AND ra.period=?");
                    $chk_stmt->bind_param("ssi", $current_date_str, $c_name, $p_check);
                    $chk_stmt->execute();
                    $chk_result = $chk_stmt->get_result();
                    $assignment_data = $chk_result ? $chk_result->fetch_assoc() : null;
                    $current_status  = $assignment_data ? 'assigned' : 'pending';

                    if (!empty($filter_status) && $filter_status !== $current_status) { $i = $j; continue; }

                    $all_relief_items[] = [
                        'leave_id'          => $leave['leave_id'],
                        'type'              => 'class',
                        'teacher_full_name' => htmlspecialchars($leave['full_name']),
                        'teacher_staff_id'  => htmlspecialchars($leave['staff_id'] ?? ''),
                        'display_duration'  => $display_duration,
                        'date_str'          => $current_date_str,
                        'formatted_date'    => $date->format('d M Y'),
                        'day_name'          => $day_name,
                        'class_name'        => htmlspecialchars($start_cls['class_name']),
                        'subject'           => htmlspecialchars($start_cls['subject']),
                        'period_text'       => "Period " . $period_display . $duration_label,
                        'assignment'        => $assignment_data,
                        'assign_url'        => "admin_assign_relief.php?leave_id=" . urlencode($leave['leave_id']) . "&date=$current_date_str&class=" . urlencode($start_cls['class_name']) . "&period=" . implode(',', $current_periods) . "&subject=" . urlencode($start_cls['subject']) . "&absent_teacher=" . urlencode($leave['full_name']),
                    ];
                    $i = $j;
                }
            } else {
                if (empty($filter_status)) {
                    $all_relief_items[] = [
                        'leave_id'          => $leave['leave_id'],
                        'type'              => 'no_class',
                        'teacher_full_name' => htmlspecialchars($leave['full_name']),
                        'teacher_staff_id'  => htmlspecialchars($leave['staff_id'] ?? ''),
                        'display_duration'  => $display_duration,
                        'date_str'          => $current_date_str,
                        'formatted_date'    => $date->format('d M Y'),
                        'day_name'          => $day_name,
                    ];
                }
            }
        }
    }
}

usort($all_relief_items, function ($a, $b) {
    if ($a['leave_id'] !== $b['leave_id']) return $b['leave_id'] <=> $a['leave_id'];
    return strcmp($b['date_str'], $a['date_str']);
});

$total_items    = count($all_relief_items);
$total_pages    = (int)ceil($total_items / $items_per_page);
$items_to_display = array_slice($all_relief_items, $offset, $items_per_page);

function reliefUrl($overrides = []) {
    $base = array_filter([
        'start_date' => $_GET['start_date'] ?? '',
        'end_date'   => $_GET['end_date']   ?? '',
        'status'     => $_GET['status']     ?? '',
        'search'     => $_GET['search']     ?? '',
        'page'       => $_GET['page']       ?? '',
    ]);
    $merged = array_filter(array_merge($base, $overrides), fn($v) => $v !== '' && $v !== null);
    return '?' . http_build_query($merged);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?= pageHead('Relief Management') ?>
</head>
<body class="bg-gray-50 font-sans antialiased">

<?php include 'sidebar_admin.php'; ?>

<div class="md:ml-64 p-4 md:p-8 min-h-screen">

    <header class="flex items-center justify-between mb-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">Relief Management</h1>
            <p class="text-sm text-gray-500 mt-0.5">Manage and assign relief teachers for approved leave applications.</p>
        </div>
    </header>

    <?php if (($_GET['assigned'] ?? '') === '1'): ?>
    <div class="flex items-center gap-3 bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-3 rounded-xl text-sm mb-5">
        <i data-lucide="check-circle" class="w-4 h-4 text-emerald-600 flex-shrink-0"></i>Relief teacher assigned successfully.
    </div>
    <?php endif; ?>

    <?php if (($_GET['mail_warning'] ?? '') === '1'): ?>
    <div class="flex items-center gap-3 bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 rounded-xl text-sm mb-5">
        <i data-lucide="alert-triangle" class="w-4 h-4 text-amber-600 flex-shrink-0"></i>Action completed, but email notification could not be sent. Please check mail settings.
    </div>
    <?php endif; ?>

    <?php if (($_GET['error'] ?? '') === 'not_approved'): ?>
    <div class="flex items-center gap-3 bg-red-50 border border-red-200 text-red-800 px-4 py-3 rounded-xl text-sm mb-5">
        <i data-lucide="alert-circle" class="w-4 h-4 text-red-500 flex-shrink-0"></i>Relief teacher can only be assigned for approved leave applications.
    </div>
    <?php elseif (($_GET['error'] ?? '') === 'invalid_teacher'): ?>
    <div class="flex items-center gap-3 bg-red-50 border border-red-200 text-red-800 px-4 py-3 rounded-xl text-sm mb-5">
        <i data-lucide="alert-circle" class="w-4 h-4 text-red-500 flex-shrink-0"></i>Invalid relief teacher selection. Please choose a valid available teacher from the list.
    </div>
    <?php endif; ?>

    <!-- Filter Bar -->
    <form method="GET" class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 mb-5 flex flex-wrap items-end gap-3">
        <div class="flex-1 min-w-[220px]">
            <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Search Teacher</label>
            <div class="relative">
                <i data-lucide="search" class="absolute left-3 top-1/2 -translate-y-1/2 w-3.5 h-3.5 text-gray-400"></i>
                <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Name or Teacher ID..."
                       class="w-full h-9 pl-8 pr-3 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 bg-white">
            </div>
        </div>
        <div>
            <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">From Date</label>
            <input type="date" name="start_date" value="<?= htmlspecialchars($filter_start) ?>"
                   class="h-9 border border-gray-300 rounded-lg px-3 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 bg-white">
        </div>
        <div>
            <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">To Date</label>
            <input type="date" name="end_date" value="<?= htmlspecialchars($filter_end) ?>"
                   class="h-9 border border-gray-300 rounded-lg px-3 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 bg-white">
        </div>
        <div>
            <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Status</label>
            <select name="status" class="h-9 border border-gray-300 rounded-lg px-3 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 bg-white">
                <option value="">All Status</option>
                <option value="pending"  <?= $filter_status === 'pending'  ? 'selected' : '' ?>>Pending</option>
                <option value="assigned" <?= $filter_status === 'assigned' ? 'selected' : '' ?>>Assigned</option>
            </select>
        </div>
        <div class="flex gap-2">
            <button type="submit" class="h-9 bg-indigo-600 hover:bg-indigo-700 text-white px-4 rounded-lg text-sm font-medium transition-colors">Search</button>
            <a href="admin_relief.php" class="h-9 bg-white border border-gray-300 hover:bg-gray-50 text-gray-600 px-4 rounded-lg text-sm font-medium transition-colors inline-flex items-center">Reset</a>
        </div>
    </form>

    <!-- Table -->
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <table class="w-full text-left">
            <thead>
                <tr class="border-b border-gray-200 bg-gray-50/80">
                    <th class="px-5 py-3.5 text-xs font-semibold text-gray-500 uppercase tracking-wide w-12 text-center">No.</th>
                    <th class="px-5 py-3.5 text-xs font-semibold text-gray-500 uppercase tracking-wide">Absent Teacher</th>
                    <th class="px-5 py-3.5 text-xs font-semibold text-gray-500 uppercase tracking-wide">Relief Date</th>
                    <th class="px-5 py-3.5 text-xs font-semibold text-gray-500 uppercase tracking-wide">Affected Class & Period</th>
                    <th class="px-5 py-3.5 text-xs font-semibold text-gray-500 uppercase tracking-wide">Status</th>
                    <th class="px-5 py-3.5 text-xs font-semibold text-gray-500 uppercase tracking-wide text-right">Action</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                <?php if (count($items_to_display) > 0):
                    $counter = $offset + 1;
                    foreach ($items_to_display as $item): ?>
                <tr class="hover:bg-gray-50/60 transition-colors">
                    <td class="px-5 py-4 text-center text-sm text-gray-400 font-medium"><?= $counter++ ?></td>
                    <td class="px-5 py-4">
                        <p class="text-sm font-semibold text-gray-900"><?= $item['teacher_full_name'] ?></p>
                        <?php if (!empty($item['teacher_staff_id'])): ?>
                        <p class="text-xs text-gray-400 mt-0.5"><?= $item['teacher_staff_id'] ?></p>
                        <?php endif; ?>
                        <p class="text-xs text-indigo-500 mt-0.5"><?= $item['display_duration'] ?></p>
                    </td>
                    <td class="px-5 py-4">
                        <p class="text-sm font-medium text-gray-700"><?= $item['formatted_date'] ?></p>
                        <p class="text-xs text-gray-400"><?= $item['day_name'] ?></p>
                    </td>

                    <?php if ($item['type'] === 'class'): ?>
                    <td class="px-5 py-4">
                        <div class="flex items-center gap-2 flex-wrap">
                            <span class="text-sm font-bold text-gray-900"><?= $item['class_name'] ?></span>
                            <span class="text-gray-300">|</span>
                            <span class="text-sm text-gray-600"><?= $item['subject'] ?></span>
                        </div>
                        <p class="text-xs text-gray-400 mt-0.5"><?= $item['period_text'] ?></p>
                    </td>
                    <td class="px-5 py-4">
                        <?php if ($item['assignment']): ?>
                        <div class="flex flex-col gap-0.5">
                            <?= statusBadge('Assigned') ?>
                            <span class="text-xs text-gray-500 mt-1">-> <?= htmlspecialchars($item['assignment']['relief_name']) ?></span>
                        </div>
                        <?php else: ?>
                        <?= statusBadge('Pending') ?>
                        <?php endif; ?>
                    </td>
                    <td class="px-5 py-4 text-right">
                        <?php if (!$item['assignment']): ?>
                        <a href="<?= $item['assign_url'] ?>"
                           class="inline-flex items-center gap-1.5 bg-indigo-600 hover:bg-indigo-700 text-white px-3 py-1.5 rounded-lg text-xs font-medium transition-colors">
                            <i data-lucide="user-check" class="w-3 h-3"></i>Assign
                        </a>
                        <?php else: ?>
                        <span class="text-xs font-semibold text-emerald-600 flex items-center gap-1 justify-end">
                            <i data-lucide="check-circle-2" class="w-3.5 h-3.5"></i>Done
                        </span>
                        <?php endif; ?>
                    </td>
                    <?php else: ?>
                    <td colspan="3" class="px-5 py-4 text-sm text-gray-400 italic">No classes scheduled for this day.</td>
                    <?php endif; ?>
                </tr>
                <?php endforeach; else: ?>
                <tr>
                    <td colspan="6" class="px-5 py-12 text-center">
                        <i data-lucide="inbox" class="w-8 h-8 text-gray-200 mx-auto mb-2"></i>
                        <p class="text-sm font-medium text-gray-500"><?= $search !== '' ? 'No matching teacher found.' : 'No records found.' ?></p>
                    </td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <!-- Pagination -->
        <div class="flex items-center justify-between px-5 py-3.5 border-t border-gray-100 bg-gray-50/50">
            <span class="text-sm text-gray-500">Showing <strong class="text-gray-700"><?= $total_items > 0 ? min($offset+1,$total_items) : 0 ?>-<?= min($offset+$items_per_page,$total_items) ?></strong> of <strong class="text-gray-700"><?= $total_items ?></strong></span>
            <?= paginationControls($current_page, $total_pages, ['status' => $filter_status, 'start_date' => $filter_start, 'end_date' => $filter_end, 'search' => $search]) ?>
        </div>
    </div>

</div>

<script>lucide.createIcons();</script>
</body>
</html>
