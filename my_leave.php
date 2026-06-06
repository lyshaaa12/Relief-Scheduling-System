<?php
require 'db_connect.php';
require_once 'auth_utils.php';
require_once 'ui_components.php';
requireRole(['Teacher']);
$user_id = (int)$_SESSION['user_id'];

$search        = isset($_GET['search'])    ? trim($_GET['search']) : '';
$status_filter = isset($_GET['status'])    ? trim($_GET['status']) : 'All';
$date_from     = isset($_GET['date_from']) ? $_GET['date_from'] : '';
$date_to       = isset($_GET['date_to'])   ? $_GET['date_to']   : '';
$current_page  = isset($_GET['page']) && is_numeric($_GET['page']) ? (int)$_GET['page'] : 1;
if ($current_page < 1) $current_page = 1;
$items_per_page = 10;
$offset = ($current_page - 1) * $items_per_page;

$where = ["user_id = ?"];
$params = [$user_id];
$types = "i";
if (!empty($search)) { $where[] = "leave_type LIKE ?"; $params[] = "%$search%"; $types .= "s"; }
if (!empty($status_filter) && $status_filter !== 'All') { $where[] = "status = ?"; $params[] = $status_filter; $types .= "s"; }
if (!empty($date_from)) { $where[] = "start_date >= ?"; $params[] = $date_from; $types .= "s"; }
if (!empty($date_to)) { $where[] = "start_date <= ?"; $params[] = $date_to; $types .= "s"; }
$whereSQL = "WHERE " . implode(' AND ', $where);

$countStmt = $conn->prepare("SELECT COUNT(*) FROM leave_applications $whereSQL");
$countStmt->bind_param($types, ...$params);
$countStmt->execute();
$total_items = $countStmt->get_result()->fetch_row()[0];
$total_pages  = (int)ceil($total_items / $items_per_page);
$dataParams = array_merge($params, [$items_per_page, $offset]);
$dataTypes = $types . "ii";
$stmt = $conn->prepare("SELECT * FROM leave_applications $whereSQL ORDER BY created_at DESC LIMIT ? OFFSET ?");
$stmt->bind_param($dataTypes, ...$dataParams);
$stmt->execute();
$result = $stmt->get_result();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?= pageHead('My Leave Applications') ?>
</head>
<body class="bg-gray-50 font-sans antialiased">

<?php include 'sidebar.php'; ?>

<div class="md:ml-64 p-4 md:p-8 min-h-screen">

    <header class="flex items-center justify-between mb-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">My Leave Applications</h1>
            <p class="text-sm text-gray-500 mt-0.5">Track and manage your leave requests.</p>
        </div>
        <a href="apply_leave.php" class="inline-flex items-center gap-2 bg-indigo-600 hover:bg-indigo-700 text-white px-4 py-2 rounded-lg text-sm font-medium transition-colors shadow-sm">
            <i data-lucide="plus" class="w-4 h-4"></i>Apply New Leave
        </a>
    </header>

    <!-- Status Tabs -->
    <div class="flex items-center gap-1 bg-gray-100 p-1 rounded-xl w-fit mb-5">
        <?php foreach (['All', 'Pending', 'Approved', 'Rejected'] as $st):
            $active = ($status_filter === $st);
            $params = http_build_query(array_filter(array_merge($_GET, ['status' => $st, 'page' => 1])));
        ?>
        <a href="?<?= $params ?>" class="px-4 py-1.5 rounded-lg text-sm font-medium transition-all <?= $active ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-500 hover:text-gray-700' ?>">
            <?= $st ?>
        </a>
        <?php endforeach; ?>
    </div>

    <!-- Filter Bar -->
    <form method="GET" class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 mb-5 flex flex-wrap items-end gap-3">
        <input type="hidden" name="status" value="<?= htmlspecialchars($status_filter) ?>">
        <div class="flex-1 min-w-[180px]">
            <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Search Leave Type</label>
            <div class="relative">
                <i data-lucide="search" class="absolute left-3 top-1/2 -translate-y-1/2 w-3.5 h-3.5 text-gray-400"></i>
                <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="e.g. Medical Leave..."
                       class="w-full h-9 pl-8 pr-3 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent bg-white">
            </div>
        </div>
        <div>
            <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">From</label>
            <input type="date" name="date_from" value="<?= htmlspecialchars($date_from) ?>"
                   class="h-9 border border-gray-300 rounded-lg px-3 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent bg-white">
        </div>
        <div>
            <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">To</label>
            <input type="date" name="date_to" value="<?= htmlspecialchars($date_to) ?>"
                   class="h-9 border border-gray-300 rounded-lg px-3 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent bg-white">
        </div>
        <div class="flex gap-2">
            <button type="submit" class="h-9 bg-indigo-600 hover:bg-indigo-700 text-white px-4 rounded-lg text-sm font-medium transition-colors">Filter</button>
            <a href="my_leave.php" class="h-9 bg-white border border-gray-300 hover:bg-gray-50 text-gray-600 px-4 rounded-lg text-sm font-medium transition-colors inline-flex items-center">Reset</a>
        </div>
    </form>

    <!-- Table -->
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <table class="w-full text-left">
            <thead>
                <tr class="border-b border-gray-200 bg-gray-50/80">
                    <th class="px-5 py-3.5 text-xs font-semibold text-gray-500 uppercase tracking-wide w-12 text-center">No.</th>
                    <th class="px-5 py-3.5 text-xs font-semibold text-gray-500 uppercase tracking-wide">Leave Type</th>
                    <th class="px-5 py-3.5 text-xs font-semibold text-gray-500 uppercase tracking-wide">Start Date</th>
                    <th class="px-5 py-3.5 text-xs font-semibold text-gray-500 uppercase tracking-wide">End Date</th>
                    <th class="px-5 py-3.5 text-xs font-semibold text-gray-500 uppercase tracking-wide">Status</th>
                    <th class="px-5 py-3.5 text-xs font-semibold text-gray-500 uppercase tracking-wide text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                <?php if ($result && $result->num_rows > 0):
                    $counter = $offset + 1;
                    while ($row = $result->fetch_assoc()):
                ?>
                <tr class="hover:bg-gray-50/60 transition-colors">
                    <td class="px-5 py-4 text-center text-sm text-gray-400 font-medium"><?= $counter++ ?></td>
                    <td class="px-5 py-4">
                        <span class="text-sm font-semibold text-gray-900"><?= htmlspecialchars($row['leave_type']) ?></span>
                    </td>
                    <td class="px-5 py-4 text-sm text-gray-600"><?= fmtDate($row['start_date']) ?></td>
                    <td class="px-5 py-4 text-sm text-gray-600"><?= fmtDate($row['end_date']) ?></td>
                    <td class="px-5 py-4"><?= statusBadge($row['status']) ?></td>
                    <td class="px-5 py-4">
                        <div class="flex items-center gap-1 justify-end">
                            <a href="view_leave.php?id=<?= $row['id'] ?>" title="View"
                               class="p-1.5 rounded-lg hover:bg-gray-100 text-gray-400 hover:text-gray-700 transition-colors">
                                <i data-lucide="eye" class="w-4 h-4"></i>
                            </a>
                            <?php if ($row['status'] === 'Pending'): ?>
                            <a href="edit_leave.php?id=<?= $row['id'] ?>" title="Edit"
                               class="p-1.5 rounded-lg hover:bg-indigo-50 text-gray-400 hover:text-indigo-600 transition-colors">
                                <i data-lucide="pencil" class="w-4 h-4"></i>
                            </a>
                            <button type="button" title="Delete" onclick="openDeleteLeaveModal(<?= (int)$row['id'] ?>)"
                               class="p-1.5 rounded-lg hover:bg-red-50 text-gray-400 hover:text-red-500 transition-colors">
                                <i data-lucide="trash-2" class="w-4 h-4"></i>
                            </button>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
                <?php endwhile; else: ?>
                <tr>
                    <td colspan="6" class="px-5 py-12 text-center">
                        <i data-lucide="folder-open" class="w-8 h-8 text-gray-200 mx-auto mb-2"></i>
                        <p class="text-sm font-medium text-gray-500">No records found</p>
                        <p class="text-xs text-gray-400 mt-1">Try adjusting your filters.</p>
                    </td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <!-- Pagination -->
        <?php if ($total_pages > 0):
            $pBase = array_filter(['status' => $status_filter !== 'All' ? $status_filter : '', 'search' => $search, 'date_from' => $date_from, 'date_to' => $date_to]);
        ?>
        <div class="flex items-center justify-between px-5 py-3.5 border-t border-gray-100 bg-gray-50/50">
            <span class="text-sm text-gray-500">Showing <strong class="text-gray-700"><?= $total_items > 0 ? min($offset+1,$total_items) : 0 ?>-<?= min($offset+$items_per_page,$total_items) ?></strong> of <strong class="text-gray-700"><?= $total_items ?></strong></span>
            <?php if ($total_pages > 1): ?>
            <div class="flex items-center gap-1">
                <?php if ($current_page > 1): ?>
                    <a href="?<?= http_build_query(array_merge($pBase, ['page' => $current_page-1])) ?>" class="w-8 h-8 flex items-center justify-center rounded-lg border border-gray-200 hover:bg-white text-gray-500 text-sm transition-colors">&lsaquo;</a>
                <?php endif; ?>
                <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                    <a href="?<?= http_build_query(array_merge($pBase, ['page' => $i])) ?>"
                       class="w-8 h-8 flex items-center justify-center rounded-lg text-xs font-semibold transition-colors <?= $i == $current_page ? 'bg-indigo-600 text-white' : 'border border-gray-200 hover:bg-white text-gray-600' ?>">
                        <?= $i ?>
                    </a>
                <?php endfor; ?>
                <?php if ($current_page < $total_pages): ?>
                    <a href="?<?= http_build_query(array_merge($pBase, ['page' => $current_page+1])) ?>" class="w-8 h-8 flex items-center justify-center rounded-lg border border-gray-200 hover:bg-white text-gray-500 text-sm transition-colors">&rsaquo;</a>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>

</div>
<div id="deleteLeaveModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-gray-900/50 px-4">
    <div class="w-full max-w-md rounded-xl bg-white border border-gray-200 shadow-xl">
        <div class="p-5 border-b border-gray-100 flex items-start gap-3">
            <div class="w-10 h-10 rounded-xl bg-red-50 flex items-center justify-center flex-shrink-0">
                <i data-lucide="trash-2" class="w-5 h-5 text-red-500"></i>
            </div>
            <div>
                <h3 class="text-base font-bold text-gray-900">Delete Leave Application</h3>
                <p class="text-sm text-gray-500 mt-1">Are you sure you want to delete this leave application?</p>
            </div>
        </div>
        <form method="POST" action="delete_leave.php" class="p-4 flex justify-end gap-3">
            <?= csrfInput() ?>
            <input type="hidden" name="id" id="deleteLeaveId">
            <button type="button" onclick="closeDeleteLeaveModal()" class="px-4 py-2 rounded-lg border border-gray-300 bg-white hover:bg-gray-50 text-sm font-medium text-gray-700 transition-colors">Cancel</button>
            <button type="submit" class="inline-flex items-center gap-2 px-4 py-2 rounded-lg bg-red-500 hover:bg-red-600 text-white text-sm font-semibold transition-colors">
                <i data-lucide="trash-2" class="w-4 h-4"></i>Delete
            </button>
        </form>
    </div>
</div>
<script>
function openDeleteLeaveModal(id) {
    document.getElementById('deleteLeaveId').value = id;
    const modal = document.getElementById('deleteLeaveModal');
    modal.classList.remove('hidden');
    modal.classList.add('flex');
    lucide.createIcons();
}
function closeDeleteLeaveModal() {
    const modal = document.getElementById('deleteLeaveModal');
    modal.classList.add('hidden');
    modal.classList.remove('flex');
}
lucide.createIcons();
</script>
</body>
</html>
