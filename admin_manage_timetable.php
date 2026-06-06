<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require 'db_connect.php';
require_once 'auth_utils.php';
require_once 'ui_components.php';

requireRole(['Administrator', 'Admin']);

$dept_filter    = $_GET['dept']    ?? '';
$session_filter = $_GET['session'] ?? '';
$search         = trim($_GET['search'] ?? '');
$current_page   = isset($_GET['page']) && is_numeric($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$items_per_page = 10;
$offset         = ($current_page - 1) * $items_per_page;

$where  = ["role = 'Teacher'"];
$params = [];
$types  = '';

if (!empty($dept_filter))    { $where[] = "department = ?"; $params[] = $dept_filter;    $types .= 's'; }
if (!empty($session_filter)) { $where[] = "session = ?";    $params[] = $session_filter; $types .= 's'; }
if (!empty($search))         { $where[] = "full_name LIKE ?"; $params[] = "%$search%";  $types .= 's'; }

$whereSQL = "WHERE " . implode(' AND ', $where);

$count_stmt = $conn->prepare("SELECT COUNT(*) FROM users $whereSQL");
if (!empty($params)) $count_stmt->bind_param($types, ...$params);
$count_stmt->execute();
$total_items = $count_stmt->get_result()->fetch_row()[0];
$total_pages  = (int)ceil($total_items / $items_per_page);

$data_params = array_merge($params, [$items_per_page, $offset]);
$data_stmt = $conn->prepare("SELECT id, full_name, subject_specialization, department, session FROM users $whereSQL ORDER BY full_name ASC LIMIT ? OFFSET ?");
$data_stmt->bind_param($types . 'ii', ...$data_params);
$data_stmt->execute();
$teachers = $data_stmt->get_result();

$depts = ["Jabatan Bahasa", "Jabatan Sains & Matematik", "Jabatan Sains Kemasyarakatan", "Jabatan Teknik & Vokasional"];

function timetableUrl($overrides = []) {
    $base = array_filter([
        'dept'    => $_GET['dept']    ?? '',
        'session' => $_GET['session'] ?? '',
        'search'  => $_GET['search']  ?? '',
        'page'    => $_GET['page']    ?? '',
    ]);
    $merged = array_filter(array_merge($base, $overrides), fn($v) => $v !== '' && $v !== null);
    return '?' . http_build_query($merged);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?= pageHead('Timetable Management') ?>
</head>
<body class="bg-gray-50 font-sans antialiased">

<?php include 'sidebar_admin.php'; ?>

<div class="md:ml-64 p-4 md:p-8 min-h-screen">

    <header class="flex items-center justify-between mb-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">Timetable Management</h1>
            <p class="text-sm text-gray-500 mt-0.5">Manage and assign teacher timetables.</p>
        </div>
    </header>

    <!-- Filter Bar -->
    <form method="GET" class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 mb-5 flex flex-wrap items-end gap-3">
        <?php if (!empty($dept_filter)): ?>
            <input type="hidden" name="dept" value="<?= htmlspecialchars($dept_filter) ?>">
        <?php endif; ?>
        <div class="flex-1 min-w-[180px]">
            <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Search Teacher</label>
            <div class="relative">
                <i data-lucide="search" class="absolute left-3 top-1/2 -translate-y-1/2 w-3.5 h-3.5 text-gray-400"></i>
                <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Teacher name..."
                       class="w-full h-9 pl-8 pr-3 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent bg-white">
            </div>
        </div>
        <div>
            <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Session</label>
            <select name="session" class="h-9 border border-gray-300 rounded-lg px-3 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 bg-white">
                <option value="">All Sessions</option>
                <option value="Morning" <?= $session_filter === 'Morning' ? 'selected' : '' ?>>Morning</option>
                <option value="Evening" <?= $session_filter === 'Evening' ? 'selected' : '' ?>>Evening</option>
            </select>
        </div>
        <div class="flex gap-2">
            <button type="submit" class="h-9 bg-indigo-600 hover:bg-indigo-700 text-white px-4 rounded-lg text-sm font-medium transition-colors">Filter</button>
            <a href="admin_manage_timetable.php" class="h-9 bg-white border border-gray-300 hover:bg-gray-50 text-gray-600 px-4 rounded-lg text-sm font-medium transition-colors inline-flex items-center">Reset</a>
        </div>
    </form>

    <!-- Department Tabs -->
    <div class="flex gap-2 mb-5 overflow-x-auto pb-1">
        <?php
        $allCls = ($dept_filter === '') ? 'bg-indigo-600 text-white shadow-sm' : 'bg-white border border-gray-200 text-gray-600 hover:bg-gray-50';
        echo "<a href='" . timetableUrl(['dept' => '', 'page' => 1]) . "' class='px-4 py-2 rounded-full text-sm font-medium transition-all whitespace-nowrap $allCls'>All</a>";
        foreach ($depts as $d) {
            $cls = ($dept_filter === $d) ? 'bg-indigo-600 text-white shadow-sm' : 'bg-white border border-gray-200 text-gray-600 hover:bg-gray-50';
            echo "<a href='" . timetableUrl(['dept' => $d, 'page' => 1]) . "' class='px-4 py-2 rounded-full text-sm font-medium whitespace-nowrap transition-all $cls'>" . htmlspecialchars($d) . "</a>";
        }
        ?>
    </div>

    <!-- Table -->
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <table class="w-full text-left">
            <thead>
                <tr class="border-b border-gray-200 bg-gray-50/80">
                    <th class="px-5 py-3.5 text-xs font-semibold text-gray-500 uppercase tracking-wide w-12 text-center">No.</th>
                    <th class="px-5 py-3.5 text-xs font-semibold text-gray-500 uppercase tracking-wide">Teacher</th>
                    <th class="px-5 py-3.5 text-xs font-semibold text-gray-500 uppercase tracking-wide">Department</th>
                    <th class="px-5 py-3.5 text-xs font-semibold text-gray-500 uppercase tracking-wide">Session</th>
                    <th class="px-5 py-3.5 text-xs font-semibold text-gray-500 uppercase tracking-wide text-right">Action</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                <?php if ($teachers->num_rows > 0):
                    $no = $offset + 1;
                    while ($t = $teachers->fetch_assoc()): ?>
                <tr class="hover:bg-gray-50/60 transition-colors">
                    <td class="px-5 py-4 text-center text-sm text-gray-400 font-medium"><?= $no++ ?></td>
                    <td class="px-5 py-4">
                        <p class="text-sm font-semibold text-gray-900"><?= htmlspecialchars($t['full_name']) ?></p>
                        <p class="text-xs text-gray-400 mt-0.5"><?= htmlspecialchars($t['subject_specialization'] ?: 'No subjects assigned') ?></p>
                    </td>
                    <td class="px-5 py-4 text-sm text-gray-600"><?= htmlspecialchars($t['department'] ?: '-') ?></td>
                    <td class="px-5 py-4"><?= statusBadge($t['session'] ?: '-') ?></td>
                    <td class="px-5 py-4 text-right">
                        <a href="admin_edit_timetable.php?teacher_id=<?= $t['id'] ?>"
                           class="inline-flex items-center gap-1.5 bg-indigo-600 hover:bg-indigo-700 text-white px-3 py-1.5 rounded-lg text-xs font-medium transition-colors">
                            <i data-lucide="calendar" class="w-3 h-3"></i>Manage
                        </a>
                    </td>
                </tr>
                <?php endwhile; else: ?>
                <tr>
                    <td colspan="5" class="px-5 py-12 text-center">
                        <i data-lucide="inbox" class="w-8 h-8 text-gray-200 mx-auto mb-2"></i>
                        <p class="text-sm font-medium text-gray-500">No teachers found.</p>
                    </td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <!-- Pagination -->
        <div class="flex items-center justify-between px-5 py-3.5 border-t border-gray-100 bg-gray-50/50">
            <span class="text-sm text-gray-500">Showing <strong class="text-gray-700"><?= $total_items > 0 ? min($offset+1,$total_items) : 0 ?>-<?= min($offset+$items_per_page,$total_items) ?></strong> of <strong class="text-gray-700"><?= $total_items ?></strong></span>
            <?= paginationControls($current_page, $total_pages, ['dept' => $dept_filter, 'session' => $session_filter, 'search' => $search]) ?>
        </div>
    </div>

</div>

<script>lucide.createIcons();</script>
</body>
</html>
