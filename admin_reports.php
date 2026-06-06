<?php
require 'db_connect.php';
require_once 'auth_utils.php';
require_once 'ui_components.php';
require_once 'report_export_utils.php';

requireRole(['Administrator', 'Admin']);

$date_from = $_GET['date_from'] ?? date('Y-m-01');
$date_to = $_GET['date_to'] ?? date('Y-m-t');
$search_name = trim($_GET['search_name'] ?? '');
$current_page = isset($_GET['page']) && is_numeric($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$items_per_page = 10;

$where = ['ra.date BETWEEN ? AND ?'];
$params = [$date_from, $date_to];
$types = 'ss';
if ($search_name !== '') {
    $search = '%' . $search_name . '%';
    $where[] = '(u_absent.full_name LIKE ? OR u_relief.full_name LIKE ? OR ra.class_name LIKE ?)';
    array_push($params, $search, $search, $search);
    $types .= 'sss';
}
$whereSql = implode(' AND ', $where);

$sql = "SELECT ra.id, ra.date, ra.period, ra.class_name, ra.status, ra.score, ra.fuzzy_score,
               u_relief.id AS relief_teacher_id, u_relief.full_name AS relief_teacher,
               te.subject, te.classroom_location,
               u_absent.full_name AS absent_teacher
        FROM relief_assignments ra
        LEFT JOIN users u_relief ON ra.teacher_id = u_relief.id
        LEFT JOIN timetable_entries te ON te.id = (
            SELECT MIN(te2.id)
            FROM timetable_entries te2
            WHERE te2.class_name = ra.class_name
              AND te2.period = ra.period
              AND te2.day = DAYNAME(ra.date)
        )
        LEFT JOIN users u_absent ON te.user_id = u_absent.id
        WHERE $whereSql
        ORDER BY ra.date DESC, ra.period ASC, ra.id DESC";

$stmt = $conn->prepare($sql);
if (!$stmt) {
    error_log('Admin report query preparation failed: ' . $conn->error);
    $allRecords = [];
    $reportError = true;
} else {
    $stmt->bind_param($types, ...$params);
    if (!$stmt->execute()) {
        error_log('Admin report query execution failed: ' . $stmt->error);
        $allRecords = [];
        $reportError = true;
    } else {
        $allRecords = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $reportError = false;
    }
}

function adminReportSuitability($score): string
{
    $score = (float)$score;
    if ($score >= 80) return 'Very High';
    if ($score >= 60) return 'High';
    if ($score >= 40) return 'Medium';
    if ($score >= 20) return 'Low';
    return 'Very Low';
}

function adminReportRows(array $records): array
{
    $rows = [];
    foreach ($records as $index => $record) {
        $fuzzyScore = (float)($record['fuzzy_score'] ?? 0);
        if ($fuzzyScore <= 0 && isset($record['score'])) {
            $fuzzyScore = (float)$record['score'];
        }
        $rows[] = [
            'no' => $index + 1,
            'date' => date('d/m/Y', strtotime($record['date'])),
            'period' => 'P' . $record['period'],
            'absent_teacher' => $record['absent_teacher'] ?: 'Not available',
            'relief_teacher' => $record['relief_teacher'] ?: 'Not available',
            'subject' => $record['subject'] ?: 'Not available',
            'class' => $record['class_name'] ?: '-',
            'location' => $record['classroom_location'] ?: 'Not available',
            'fuzzy_score' => round($fuzzyScore, 2),
            'suitability' => adminReportSuitability($fuzzyScore),
            'status' => $record['status'] ?: 'Assigned',
        ];
    }
    return $rows;
}

$exportRows = adminReportRows($allRecords);
$reliefTeachers = [];
$classes = [];
$scores = [];
$statuses = [];
foreach ($allRecords as $record) {
    if (!empty($record['relief_teacher_id'])) $reliefTeachers[$record['relief_teacher_id']] = true;
    if (!empty($record['class_name'])) $classes[$record['class_name']] = true;
    $score = (float)($record['fuzzy_score'] ?? 0);
    if ($score <= 0) $score = (float)($record['score'] ?? 0);
    if ($score > 0) $scores[] = $score;
    $status = $record['status'] ?: 'Assigned';
    $statuses[$status] = ($statuses[$status] ?? 0) + 1;
}

$generatedAt = date('d M Y, h:i A');
$generatedBy = ($_SESSION['name'] ?? 'System User') . ' (' . ($_SESSION['role'] ?? 'Administrator') . ')';
$reportConfig = [
    'title' => 'Relief Assignment Report',
    'generated_at' => $generatedAt,
    'generated_by' => $generatedBy,
    'filters' => [
        'Date Range' => date('d M Y', strtotime($date_from)) . ' to ' . date('d M Y', strtotime($date_to)),
        'Teacher / Class Search' => $search_name !== '' ? $search_name : 'All',
    ],
    'summary' => [
        'Total Assignments' => count($allRecords),
        'Relief Teachers' => count($reliefTeachers),
        'Affected Classes' => count($classes),
        'Highest Score' => $scores ? number_format(max($scores), 2) : 'N/A',
        'Average Score' => $scores ? number_format(array_sum($scores) / count($scores), 2) : 'N/A',
        'Assigned Status' => $statuses['Assigned'] ?? count($allRecords),
    ],
];

$columns = [
    ['key' => 'no', 'label' => 'No.', 'width' => 8, 'align' => 'C', 'excel_width' => 7],
    ['key' => 'date', 'label' => 'Date', 'width' => 19, 'align' => 'C', 'format' => 'date', 'excel_width' => 13],
    ['key' => 'period', 'label' => 'Period', 'width' => 13, 'align' => 'C', 'excel_width' => 9],
    ['key' => 'absent_teacher', 'label' => 'Absent Teacher', 'width' => 34, 'excel_width' => 26],
    ['key' => 'relief_teacher', 'label' => 'Relief Teacher', 'width' => 34, 'excel_width' => 26],
    ['key' => 'subject', 'label' => 'Subject', 'width' => 25, 'excel_width' => 19],
    ['key' => 'class', 'label' => 'Class', 'width' => 19, 'align' => 'C', 'excel_width' => 13],
    ['key' => 'location', 'label' => 'Location', 'width' => 40, 'excel_width' => 34],
    ['key' => 'fuzzy_score', 'label' => 'Fuzzy Score', 'width' => 18, 'align' => 'C', 'format' => 'decimal', 'excel_width' => 13],
    ['key' => 'suitability', 'label' => 'Suitability', 'width' => 21, 'align' => 'C', 'excel_width' => 14],
    ['key' => 'status', 'label' => 'Status', 'width' => 20, 'align' => 'C', 'excel_width' => 13],
];

if (isset($_GET['export']) && !$reportError) {
    try {
        $timestamp = date('Ymd_Hi');
        if ($_GET['export'] === 'pdf') {
            downloadOfficialPdf("relief_assignment_report_{$timestamp}.pdf", $reportConfig, $columns, $exportRows);
            exit;
        }
        if ($_GET['export'] === 'xlsx') {
            downloadOfficialXlsx(
                "relief_assignment_report_{$timestamp}.xlsx",
                'Relief Report',
                $reportConfig,
                $columns,
                $exportRows
            );
            exit;
        }
    } catch (Throwable $exception) {
        error_log('Admin report export failed: ' . $exception->getMessage());
        $reportError = true;
    }
}

$total_items = count($allRecords);
$total_pages = (int)ceil($total_items / $items_per_page);
if ($total_pages > 0 && $current_page > $total_pages) $current_page = $total_pages;
$offset = ($current_page - 1) * $items_per_page;
$records = array_slice($allRecords, $offset, $items_per_page);
$queryBase = [
    'date_from' => $date_from,
    'date_to' => $date_to,
    'search_name' => $search_name,
];
?>
<!DOCTYPE html>
<html lang="en">
<head><?= pageHead('Relief Reports') ?></head>
<body class="bg-gray-50 font-sans antialiased">
<?php include 'sidebar_admin.php'; ?>
<div class="md:ml-64 p-4 md:p-8 min-h-screen">
    <header class="flex flex-wrap items-center justify-between gap-3 mb-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">Relief Assignment Report</h1>
            <p class="text-sm text-gray-500 mt-0.5">Official relief assignment records and fuzzy-ranking results.</p>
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
        <div class="flex-1 min-w-[190px]">
            <label class="block text-xs font-semibold text-gray-500 uppercase mb-1.5">Teacher or Class</label>
            <input type="text" name="search_name" value="<?= htmlspecialchars($search_name) ?>"
                   class="w-full h-9 border border-gray-300 rounded-lg px-3 text-sm" placeholder="Search teacher or class">
        </div>
        <div>
            <label class="block text-xs font-semibold text-gray-500 uppercase mb-1.5">Date From</label>
            <input type="date" name="date_from" value="<?= htmlspecialchars($date_from) ?>" class="h-9 border border-gray-300 rounded-lg px-3 text-sm">
        </div>
        <div>
            <label class="block text-xs font-semibold text-gray-500 uppercase mb-1.5">Date To</label>
            <input type="date" name="date_to" value="<?= htmlspecialchars($date_to) ?>" class="h-9 border border-gray-300 rounded-lg px-3 text-sm">
        </div>
        <button class="h-9 bg-indigo-600 hover:bg-indigo-700 text-white px-4 rounded-lg text-sm font-medium">Apply Filters</button>
    </form>

    <div class="grid grid-cols-2 lg:grid-cols-6 gap-3 mb-5">
        <?php foreach ($reportConfig['summary'] as $label => $value): ?>
            <div class="bg-white border border-gray-200 p-3">
                <p class="text-xs text-gray-500"><?= htmlspecialchars($label) ?></p>
                <p class="text-lg font-bold text-gray-900 mt-1"><?= htmlspecialchars((string)$value) ?></p>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="bg-white border border-gray-200 shadow-sm overflow-x-auto">
        <table class="w-full text-left min-w-[1100px]">
            <thead><tr class="bg-gray-50 border-b border-gray-200">
                <?php foreach ($columns as $column): ?>
                    <th class="px-3 py-3 text-xs font-semibold text-gray-500 uppercase"><?= htmlspecialchars($column['label']) ?></th>
                <?php endforeach; ?>
            </tr></thead>
            <tbody class="divide-y divide-gray-100">
            <?php if ($records): foreach (adminReportRows($records) as $row): ?>
                <tr class="hover:bg-gray-50">
                    <?php foreach ($columns as $column): ?>
                        <td class="px-3 py-3 text-sm text-gray-700 <?= ($column['align'] ?? '') === 'C' ? 'text-center' : '' ?>">
                            <?php if ($column['key'] === 'status'): ?>
                                <?= statusBadge($row['status']) ?>
                            <?php elseif ($column['key'] === 'fuzzy_score'): ?>
                                <?= number_format((float)$row['fuzzy_score'], 2) ?>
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
