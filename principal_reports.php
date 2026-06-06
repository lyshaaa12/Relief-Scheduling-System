<?php
require 'db_connect.php';
require_once 'auth_utils.php';
require_once 'ui_components.php';
require_once 'report_export_utils.php';

requireRole(['Principal']);

$dateFrom = $_GET['dateFrom'] ?? '';
$dateTo = $_GET['dateTo'] ?? '';
$department = trim($_GET['department'] ?? '');
$statusFilter = trim($_GET['status'] ?? '');
$current_page = isset($_GET['page']) && is_numeric($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$items_per_page = 10;

$where = [];
$params = [];
$types = '';
if ($dateFrom !== '' && $dateTo !== '') {
    $where[] = 'la.start_date BETWEEN ? AND ?';
    array_push($params, $dateFrom, $dateTo);
    $types .= 'ss';
}
if ($department !== '') {
    $where[] = 'u.department = ?';
    $params[] = $department;
    $types .= 's';
}
if ($statusFilter !== '') {
    $where[] = 'la.status = ?';
    $params[] = $statusFilter;
    $types .= 's';
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$sql = "SELECT la.id, la.leave_type, la.reason_details, la.start_date, la.end_date,
               la.duration_type, la.start_time, la.end_time, la.status,
               la.principal_comment, la.created_at,
               u.staff_id, u.full_name, u.department
        FROM leave_applications la
        JOIN users u ON la.user_id = u.id
        $whereSql
        ORDER BY la.created_at DESC, la.id DESC";

$stmt = $conn->prepare($sql);
if (!$stmt) {
    error_log('Principal report query preparation failed: ' . $conn->error);
    $allRecords = [];
    $reportError = true;
} else {
    if ($params) $stmt->bind_param($types, ...$params);
    if (!$stmt->execute()) {
        error_log('Principal report query execution failed: ' . $stmt->error);
        $allRecords = [];
        $reportError = true;
    } else {
        $allRecords = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $reportError = false;
    }
}

function principalReportDuration(array $record): string
{
    if (($record['duration_type'] ?? '') === 'Part of Day') {
        $start = !empty($record['start_time']) ? date('g:i A', strtotime($record['start_time'])) : '-';
        $end = !empty($record['end_time']) ? date('g:i A', strtotime($record['end_time'])) : '-';
        return 'Part of Day (' . $start . ' - ' . $end . ')';
    }
    try {
        $start = new DateTimeImmutable($record['start_date']);
        $end = new DateTimeImmutable($record['end_date']);
        $days = $start->diff($end)->days + 1;
    } catch (Throwable $exception) {
        $days = 1;
    }
    return 'Full Day (' . $days . ' day' . ($days === 1 ? '' : 's') . ')';
}

function principalReportRows(array $records): array
{
    $rows = [];
    foreach ($records as $index => $record) {
        $rows[] = [
            'no' => $index + 1,
            'staff_id' => $record['staff_id'] ?: '-',
            'teacher' => $record['full_name'] ?: '-',
            'department' => $record['department'] ?: '-',
            'leave_type' => $record['leave_type'] ?: '-',
            'reason' => $record['reason_details'] ?: '-',
            'start_date' => date('d/m/Y', strtotime($record['start_date'])),
            'end_date' => date('d/m/Y', strtotime($record['end_date'])),
            'duration' => principalReportDuration($record),
            'status' => $record['status'] ?: 'Pending',
            'principal_remark' => $record['principal_comment'] ?: '-',
            'applied_on' => !empty($record['created_at']) ? date('d/m/Y', strtotime($record['created_at'])) : '-',
        ];
    }
    return $rows;
}

$exportRows = principalReportRows($allRecords);
$statusCounts = ['Approved' => 0, 'Rejected' => 0, 'Pending' => 0];
foreach ($allRecords as $record) {
    $status = $record['status'] ?: 'Pending';
    $statusCounts[$status] = ($statusCounts[$status] ?? 0) + 1;
}

$dateRangeLabel = ($dateFrom !== '' && $dateTo !== '')
    ? date('d M Y', strtotime($dateFrom)) . ' to ' . date('d M Y', strtotime($dateTo))
    : 'All available dates';
$principalName = $_SESSION['name'] ?? 'Principal';
$reportConfig = [
    'title' => 'Leave Approval Report',
    'generated_at' => date('d M Y, h:i A'),
    'generated_by' => $principalName . ' (' . ($_SESSION['role'] ?? 'Principal') . ')',
    'filters' => [
        'Date Range' => $dateRangeLabel,
        'Department' => $department !== '' ? $department : 'All Departments',
        'Status' => $statusFilter !== '' ? $statusFilter : 'All Statuses',
    ],
    'summary' => [
        'Total Applications' => count($allRecords),
        'Approved' => $statusCounts['Approved'] ?? 0,
        'Rejected' => $statusCounts['Rejected'] ?? 0,
        'Pending' => $statusCounts['Pending'] ?? 0,
        'Date Range' => $dateRangeLabel,
        'Principal' => $principalName,
    ],
];

$columns = [
    ['key' => 'no', 'label' => 'No.', 'width' => 7, 'align' => 'C', 'excel_width' => 6],
    ['key' => 'staff_id', 'label' => 'Teacher ID', 'width' => 17, 'align' => 'C', 'excel_width' => 14],
    ['key' => 'teacher', 'label' => 'Teacher Name', 'width' => 29, 'excel_width' => 26],
    ['key' => 'department', 'label' => 'Department', 'width' => 27, 'excel_width' => 27],
    ['key' => 'leave_type', 'label' => 'Leave Type', 'width' => 21, 'excel_width' => 21],
    ['key' => 'reason', 'label' => 'Reason', 'width' => 31, 'excel_width' => 31],
    ['key' => 'start_date', 'label' => 'Start Date', 'width' => 18, 'align' => 'C', 'format' => 'date', 'excel_width' => 13],
    ['key' => 'end_date', 'label' => 'End Date', 'width' => 18, 'align' => 'C', 'format' => 'date', 'excel_width' => 13],
    ['key' => 'duration', 'label' => 'Duration', 'width' => 25, 'excel_width' => 22],
    ['key' => 'status', 'label' => 'Status', 'width' => 16, 'align' => 'C', 'excel_width' => 13],
    ['key' => 'principal_remark', 'label' => 'Principal Remark', 'width' => 34, 'excel_width' => 34],
    ['key' => 'applied_on', 'label' => 'Applied On', 'width' => 18, 'align' => 'C', 'format' => 'date', 'excel_width' => 13],
];

if (isset($_GET['export']) && !$reportError) {
    try {
        $timestamp = date('Ymd_Hi');
        if ($_GET['export'] === 'pdf') {
            downloadOfficialPdf("leave_approval_report_{$timestamp}.pdf", $reportConfig, $columns, $exportRows);
            exit;
        }
        if ($_GET['export'] === 'xlsx') {
            downloadOfficialXlsx(
                "leave_approval_report_{$timestamp}.xlsx",
                'Leave Approval Report',
                $reportConfig,
                $columns,
                $exportRows
            );
            exit;
        }
    } catch (Throwable $exception) {
        error_log('Principal report export failed: ' . $exception->getMessage());
        $reportError = true;
    }
}

$total_items = count($allRecords);
$total_pages = (int)ceil($total_items / $items_per_page);
if ($total_pages > 0 && $current_page > $total_pages) $current_page = $total_pages;
$offset = ($current_page - 1) * $items_per_page;
$records = array_slice($allRecords, $offset, $items_per_page);
$departments = ['Jabatan Bahasa', 'Jabatan Sains & Matematik', 'Jabatan Sains Kemasyarakatan', 'Jabatan Teknik & Vokasional'];
$queryBase = ['dateFrom' => $dateFrom, 'dateTo' => $dateTo, 'department' => $department, 'status' => $statusFilter];
?>
<!DOCTYPE html>
<html lang="en">
<head><?= pageHead('Leave Reports') ?></head>
<body class="bg-gray-50 font-sans antialiased">
<?php include 'sidebar_principal.php'; ?>
<div class="md:ml-64 p-4 md:p-8 min-h-screen">
    <header class="flex flex-wrap items-center justify-between gap-3 mb-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">Leave Approval Report</h1>
            <p class="text-sm text-gray-500 mt-0.5">Official teacher leave decisions and approval records.</p>
        </div>
        <div class="flex gap-2">
            <a href="?<?= http_build_query(array_merge($queryBase, ['export' => 'xlsx'])) ?>"
               class="inline-flex items-center gap-2 bg-emerald-600 hover:bg-emerald-700 text-white px-4 py-2 rounded-lg text-sm font-medium">
                <i data-lucide="file-spreadsheet" class="w-4 h-4"></i>Export Excel
            </a>
            <a href="?<?= http_build_query(array_merge($queryBase, ['export' => 'pdf'])) ?>"
               class="inline-flex items-center gap-2 bg-indigo-600 hover:bg-indigo-700 text-white px-4 py-2 rounded-lg text-sm font-medium">
                <i data-lucide="file-text" class="w-4 h-4"></i>Export PDF
            </a>
        </div>
    </header>

    <?php if ($reportError): ?>
        <div class="mb-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
            The report could not be generated completely. Please try again or check the system logs.
        </div>
    <?php endif; ?>

    <form method="GET" class="bg-white border border-gray-200 shadow-sm p-4 mb-5 flex flex-wrap items-end gap-3">
        <input type="hidden" name="page" value="1">
        <div>
            <label class="block text-xs font-semibold text-gray-500 uppercase mb-1.5">From Date</label>
            <input type="date" name="dateFrom" value="<?= htmlspecialchars($dateFrom) ?>" class="h-9 border border-gray-300 rounded-lg px-3 text-sm">
        </div>
        <div>
            <label class="block text-xs font-semibold text-gray-500 uppercase mb-1.5">To Date</label>
            <input type="date" name="dateTo" value="<?= htmlspecialchars($dateTo) ?>" class="h-9 border border-gray-300 rounded-lg px-3 text-sm">
        </div>
        <div>
            <label class="block text-xs font-semibold text-gray-500 uppercase mb-1.5">Department</label>
            <select name="department" class="h-9 border border-gray-300 rounded-lg px-3 text-sm">
                <option value="">All Departments</option>
                <?php foreach ($departments as $item): ?>
                    <option value="<?= htmlspecialchars($item) ?>" <?= $department === $item ? 'selected' : '' ?>><?= htmlspecialchars($item) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="block text-xs font-semibold text-gray-500 uppercase mb-1.5">Status</label>
            <select name="status" class="h-9 border border-gray-300 rounded-lg px-3 text-sm">
                <option value="">All Statuses</option>
                <?php foreach (['Pending', 'Approved', 'Rejected'] as $item): ?>
                    <option value="<?= $item ?>" <?= $statusFilter === $item ? 'selected' : '' ?>><?= $item ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <button class="h-9 bg-indigo-600 hover:bg-indigo-700 text-white px-4 rounded-lg text-sm font-medium">Generate</button>
        <a href="principal_reports.php" class="h-9 inline-flex items-center border border-gray-300 px-4 rounded-lg text-sm text-gray-600">Reset</a>
    </form>

    <div class="grid grid-cols-2 lg:grid-cols-6 gap-3 mb-5">
        <?php foreach ($reportConfig['summary'] as $label => $value): ?>
            <div class="bg-white border border-gray-200 p-3">
                <p class="text-xs text-gray-500"><?= htmlspecialchars($label) ?></p>
                <p class="text-base font-bold text-gray-900 mt-1"><?= htmlspecialchars((string)$value) ?></p>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="bg-white border border-gray-200 shadow-sm overflow-x-auto">
        <table class="w-full text-left min-w-[1350px]">
            <thead><tr class="bg-gray-50 border-b border-gray-200">
                <?php foreach ($columns as $column): ?>
                    <th class="px-3 py-3 text-xs font-semibold text-gray-500 uppercase"><?= htmlspecialchars($column['label']) ?></th>
                <?php endforeach; ?>
            </tr></thead>
            <tbody class="divide-y divide-gray-100">
            <?php if ($records): foreach (principalReportRows($records) as $row): ?>
                <tr class="hover:bg-gray-50">
                    <?php foreach ($columns as $column): ?>
                        <td class="px-3 py-3 text-sm text-gray-700 align-top <?= ($column['align'] ?? '') === 'C' ? 'text-center' : '' ?>">
                            <?php if ($column['key'] === 'status'): ?>
                                <?= statusBadge($row['status']) ?>
                            <?php else: ?>
                                <?= htmlspecialchars((string)$row[$column['key']]) ?>
                            <?php endif; ?>
                        </td>
                    <?php endforeach; ?>
                </tr>
            <?php endforeach; else: ?>
                <tr><td colspan="<?= count($columns) ?>" class="px-5 py-12 text-center text-sm text-gray-500">No records found for the selected filters.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
        <div class="flex items-center justify-between px-5 py-3 border-t border-gray-100">
            <span class="text-sm text-gray-500"><?= $total_items ?> record(s)</span>
            <?= paginationControls($current_page, $total_pages, $queryBase) ?>
        </div>
    </div>
</div>
<script>lucide.createIcons();</script>
</body>
</html>
