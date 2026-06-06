<?php
require 'db_connect.php';
require_once 'auth_utils.php';
require_once 'ui_components.php';
requireRole(['Principal']);

$where = [];
$params = [];
$types = "";
if (!empty($_GET['date'])) {
    $date = $_GET['date'];
    $where[] = "? BETWEEN la.start_date AND la.end_date";
    $params[] = $date;
    $types .= "s";
}
if (!empty($_GET['status'])) {
    $where[] = "la.status = ?";
    $params[] = $_GET['status'];
    $types .= "s";
}
if (!empty($_GET['search'])) {
    $s = '%' . $_GET['search'] . '%';
    $where[] = "u.full_name LIKE ?";
    $params[] = $s;
    $types .= "s";
}
if (!empty($_GET['department'])) {
    $where[] = "u.department = ?";
    $params[] = $_GET['department'];
    $types .= "s";
}
if (!empty($_GET['leave_type'])) {
    $where[] = "la.leave_type = ?";
    $params[] = $_GET['leave_type'];
    $types .= "s";
}
$whereSQL = count($where) > 0 ? "WHERE " . implode(' AND ', $where) : "";

$items_per_page = 10;
$current_page   = isset($_GET['page']) && is_numeric($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$offset = ($current_page - 1) * $items_per_page;

$countStmt = $conn->prepare("SELECT COUNT(*) FROM leave_applications la JOIN users u ON la.user_id=u.id $whereSQL");
if (!empty($params)) $countStmt->bind_param($types, ...$params);
$countStmt->execute();
$total_items = $countStmt->get_result()->fetch_row()[0];
$total_pages  = (int)ceil($total_items / $items_per_page);

$dataParams = array_merge($params, [$items_per_page, $offset]);
$dataTypes = $types . "ii";
$stmt = $conn->prepare("SELECT la.*, u.full_name, u.department, u.subject_specialization
    FROM leave_applications la JOIN users u ON la.user_id=u.id
    $whereSQL ORDER BY la.created_at DESC LIMIT ? OFFSET ?");
$stmt->bind_param($dataTypes, ...$dataParams);
$stmt->execute();
$result = $stmt->get_result();

$leave_types = ["Medical Leave","Emergency Leave","Meeting","Seminar","MSSD / MSSJ / MSSM","Others"];
$departments = ["Jabatan Bahasa","Jabatan Sains & Matematik","Jabatan Sains Kemasyarakatan","Jabatan Teknik & Vokasional"];

function pUrl($overrides = []) {
    $base = array_filter([
        'search'     => $_GET['search']     ?? '',
        'department' => $_GET['department'] ?? '',
        'leave_type' => $_GET['leave_type'] ?? '',
        'date'       => $_GET['date']       ?? '',
        'status'     => $_GET['status']     ?? '',
    ]);
    return '?' . http_build_query(array_filter(array_merge($base, $overrides)));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?= pageHead('Leave Management') ?>
</head>
<body class="bg-gray-50 font-sans antialiased">

<?php include 'sidebar_principal.php'; ?>

<div class="md:ml-64 p-4 md:p-8 min-h-screen">

    <header class="flex items-center justify-between mb-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">Leave Management</h1>
            <p class="text-sm text-gray-500 mt-0.5">Review and manage teacher leave applications.</p>
        </div>
    </header>

    <?php if (($_GET['updated'] ?? '') === 'approved'): ?>
    <div class="flex items-center gap-3 bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-3 rounded-xl text-sm mb-5">
        <i data-lucide="check-circle" class="w-4 h-4 text-emerald-600 flex-shrink-0"></i>Leave application approved successfully.
    </div>
    <?php elseif (($_GET['updated'] ?? '') === 'rejected'): ?>
    <div class="flex items-center gap-3 bg-red-50 border border-red-200 text-red-800 px-4 py-3 rounded-xl text-sm mb-5">
        <i data-lucide="x-circle" class="w-4 h-4 text-red-500 flex-shrink-0"></i>Leave application rejected successfully.
    </div>
    <?php endif; ?>

    <?php if (($_GET['mail_warning'] ?? '') === '1'): ?>
    <div class="flex items-center gap-3 bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 rounded-xl text-sm mb-5">
        <i data-lucide="alert-triangle" class="w-4 h-4 text-amber-600 flex-shrink-0"></i>Action completed, but email notification could not be sent. Please check mail settings.
    </div>
    <?php endif; ?>

    <!-- Filter Bar -->
    <form method="GET" class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 mb-5 flex flex-wrap items-end gap-3">
        <div class="flex-1 min-w-[180px]">
            <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Search Teacher</label>
            <div class="relative">
                <i data-lucide="search" class="absolute left-3 top-1/2 -translate-y-1/2 w-3.5 h-3.5 text-gray-400"></i>
                <input type="text" name="search" value="<?= htmlspecialchars($_GET['search'] ?? '') ?>" placeholder="Teacher name..."
                       class="w-full h-9 pl-8 pr-3 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent bg-white">
            </div>
        </div>
        <div>
            <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Department</label>
            <select name="department" class="h-9 border border-gray-300 rounded-lg px-3 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 bg-white">
                <option value="">All Departments</option>
                <?php foreach ($departments as $d): ?>
                <option value="<?= htmlspecialchars($d) ?>" <?= (($_GET['department'] ?? '') === $d) ? 'selected' : '' ?>><?= htmlspecialchars($d) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Leave Type</label>
            <select name="leave_type" class="h-9 border border-gray-300 rounded-lg px-3 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 bg-white">
                <option value="">All Types</option>
                <?php foreach ($leave_types as $lt): ?>
                <option value="<?= htmlspecialchars($lt) ?>" <?= (($_GET['leave_type'] ?? '') === $lt) ? 'selected' : '' ?>><?= htmlspecialchars($lt) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Date</label>
            <input type="date" name="date" value="<?= htmlspecialchars($_GET['date'] ?? '') ?>"
                   class="h-9 border border-gray-300 rounded-lg px-3 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 bg-white">
        </div>
        <div>
            <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Status</label>
            <select name="status" class="h-9 border border-gray-300 rounded-lg px-3 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 bg-white">
                <option value="">All</option>
                <option value="Pending"  <?= (($_GET['status'] ?? '') === 'Pending')  ? 'selected' : '' ?>>Pending</option>
                <option value="Approved" <?= (($_GET['status'] ?? '') === 'Approved') ? 'selected' : '' ?>>Approved</option>
                <option value="Rejected" <?= (($_GET['status'] ?? '') === 'Rejected') ? 'selected' : '' ?>>Rejected</option>
            </select>
        </div>
        <div class="flex gap-2">
            <button type="submit" class="h-9 bg-indigo-600 hover:bg-indigo-700 text-white px-4 rounded-lg text-sm font-medium transition-colors">Filter</button>
            <a href="principal_leaves.php" class="h-9 bg-white border border-gray-300 hover:bg-gray-50 text-gray-600 px-4 rounded-lg text-sm font-medium transition-colors inline-flex items-center">Reset</a>
        </div>
    </form>

    <!-- Table -->
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <table class="w-full text-left">
            <thead>
                <tr class="border-b border-gray-200 bg-gray-50/80">
                    <th class="px-5 py-3.5 text-xs font-semibold text-gray-500 uppercase tracking-wide w-12 text-center">No.</th>
                    <th class="px-5 py-3.5 text-xs font-semibold text-gray-500 uppercase tracking-wide">Teacher</th>
                    <th class="px-5 py-3.5 text-xs font-semibold text-gray-500 uppercase tracking-wide">Department</th>
                    <th class="px-5 py-3.5 text-xs font-semibold text-gray-500 uppercase tracking-wide">Start Date</th>
                    <th class="px-5 py-3.5 text-xs font-semibold text-gray-500 uppercase tracking-wide">End Date</th>
                    <th class="px-5 py-3.5 text-xs font-semibold text-gray-500 uppercase tracking-wide">Leave Type</th>
                    <th class="px-5 py-3.5 text-xs font-semibold text-gray-500 uppercase tracking-wide">Status</th>
                    <th class="px-5 py-3.5 text-xs font-semibold text-gray-500 uppercase tracking-wide text-right">Action</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                <?php if ($result && $result->num_rows > 0):
                    $no = $offset + 1;
                    while ($row = $result->fetch_assoc()):
                ?>
                <tr class="hover:bg-gray-50/60 transition-colors">
                    <td class="px-5 py-4 text-center text-sm text-gray-400 font-medium"><?= $no++ ?></td>
                    <td class="px-5 py-4">
                        <p class="text-sm font-semibold text-gray-900"><?= htmlspecialchars($row['full_name']) ?></p>
                    </td>
                    <td class="px-5 py-4">
                        <p class="text-sm text-gray-700"><?= htmlspecialchars($row['department']) ?></p>
                        <p class="text-xs text-gray-400 mt-0.5"><?= htmlspecialchars($row['subject_specialization'] ?? '') ?></p>
                    </td>
                    <td class="px-5 py-4 text-sm text-gray-600"><?= fmtDate($row['start_date']) ?></td>
                    <td class="px-5 py-4 text-sm text-gray-600"><?= fmtDate($row['end_date']) ?></td>
                    <td class="px-5 py-4">
                        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-indigo-50 text-indigo-700 border border-indigo-200">
                            <?= htmlspecialchars($row['leave_type']) ?>
                        </span>
                    </td>
                    <td class="px-5 py-4"><?= statusBadge($row['status']) ?></td>
                    <td class="px-5 py-4 text-right">
                        <a href="principal_view_leave.php?id=<?= $row['id'] ?>"
                           class="inline-flex items-center gap-1.5 bg-indigo-600 hover:bg-indigo-700 text-white px-3 py-1.5 rounded-lg text-xs font-medium transition-colors">
                            <i data-lucide="clipboard-check" class="w-3 h-3"></i>Review
                        </a>
                    </td>
                </tr>
                <?php endwhile; else: ?>
                <tr>
                    <td colspan="8" class="px-5 py-12 text-center">
                        <i data-lucide="inbox" class="w-8 h-8 text-gray-200 mx-auto mb-2"></i>
                        <p class="text-sm font-medium text-gray-500">No records found.</p>
                    </td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <!-- Pagination -->
        <?php if ($total_pages > 0): ?>
        <div class="flex items-center justify-between px-5 py-3.5 border-t border-gray-100 bg-gray-50/50">
            <span class="text-sm text-gray-500">Showing <strong class="text-gray-700"><?= $total_items > 0 ? min($offset+1,$total_items) : 0 ?>-<?= min($offset+$items_per_page,$total_items) ?></strong> of <strong class="text-gray-700"><?= $total_items ?></strong></span>
            <?php if ($total_pages > 1): ?>
            <div class="flex items-center gap-1">
                <?php if ($current_page > 1): ?>
                    <a href="<?= pUrl(['page'=>$current_page-1]) ?>" class="w-8 h-8 flex items-center justify-center rounded-lg border border-gray-200 hover:bg-white text-gray-500 text-sm transition-colors">&lsaquo;</a>
                <?php endif; ?>
                <?php for ($i=1; $i<=$total_pages; $i++): ?>
                    <a href="<?= pUrl(['page'=>$i]) ?>"
                       class="w-8 h-8 flex items-center justify-center rounded-lg text-xs font-semibold transition-colors <?= $i==$current_page ? 'bg-indigo-600 text-white' : 'border border-gray-200 hover:bg-white text-gray-600' ?>">
                        <?= $i ?>
                    </a>
                <?php endfor; ?>
                <?php if ($current_page < $total_pages): ?>
                    <a href="<?= pUrl(['page'=>$current_page+1]) ?>" class="w-8 h-8 flex items-center justify-center rounded-lg border border-gray-200 hover:bg-white text-gray-500 text-sm transition-colors">&rsaquo;</a>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>

</div>
<script>lucide.createIcons();</script>
</body>
</html>
