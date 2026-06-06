<?php
require 'db_connect.php';
require_once 'auth_utils.php';
require_once 'ui_components.php';
requireRole(['Administrator', 'Admin']);

// Handle Filter
$dept_filter = isset($_GET['department']) ? $_GET['department'] : '';
$current_page = isset($_GET['page']) && is_numeric($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$items_per_page = 10;
$offset = ($current_page - 1) * $items_per_page;

// 1. Get List of Teachers
$whereSQL = "WHERE role='Teacher'";
$params = [];
$types = "";
if ($dept_filter) {
    $whereSQL .= " AND department = ?";
    $params[] = $dept_filter;
    $types .= "s";
}

$count_stmt = $conn->prepare("SELECT COUNT(*) FROM users $whereSQL");
if (!empty($params)) $count_stmt->bind_param($types, ...$params);
$count_stmt->execute();
$total_items = $count_stmt->get_result()->fetch_row()[0];
$total_pages = (int)ceil($total_items / $items_per_page);
if ($total_pages > 0 && $current_page > $total_pages) {
    $current_page = $total_pages;
    $offset = ($current_page - 1) * $items_per_page;
}

$data_params = array_merge($params, [$items_per_page, $offset]);
$data_types = $types . "ii";
$stmt = $conn->prepare("SELECT * FROM users $whereSQL ORDER BY full_name ASC LIMIT ? OFFSET ?");
$stmt->bind_param($data_types, ...$data_params);
$stmt->execute();
$teachers = $stmt->get_result();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <?= pageHead('Timetable Management') ?>
</head>
<body class="bg-gray-50">
    <?php include 'sidebar_admin.php'; ?>

    <div class="md:ml-64 p-4 md:p-8">
        <header class="mb-6 flex justify-between items-end">
            <div>
                <h1 class="text-2xl font-bold text-gray-800">Teacher Timetables</h1>
                
            </div>
        </header>

        <div class="bg-white p-4 rounded-xl shadow-sm border border-gray-200 mb-6">
            <form method="GET" class="flex gap-4 items-end">
                <input type="hidden" name="page" value="1">
                <div class="w-1/3">
                    <label class="block text-sm font-medium text-gray-700 mb-1">Select Department</label>
                    <select name="department" class="w-full border-gray-300 rounded-lg p-2 border">
                        <option value="">All Departments</option>
                        <option value="Mathematics" <?php if($dept_filter=='Mathematics') echo 'selected'; ?>>Mathematics</option>
                        <option value="Science" <?php if($dept_filter=='Science') echo 'selected'; ?>>Science</option>
                        <option value="Languages" <?php if($dept_filter=='Languages') echo 'selected'; ?>>Languages</option>
                        <option value="Humanities" <?php if($dept_filter=='Humanities') echo 'selected'; ?>>Humanities</option>
                    </select>
                </div>
                <button type="submit" class="bg-blue-600 text-white px-6 py-2 rounded-lg font-medium hover:bg-blue-700 transition">
                    Filter List
                </button>
            </form>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
            <?php if ($teachers->num_rows > 0): while($t = $teachers->fetch_assoc()): ?>
            <div class="bg-white p-6 rounded-xl shadow-sm border border-gray-100 hover:shadow-md transition">
                <div class="flex items-start justify-between">
                    <div>
                        <h3 class="font-bold text-gray-800 text-lg"><?php echo $t['full_name']; ?></h3>
                        <p class="text-sm text-gray-500"><?php echo $t['department']; ?></p>
                        <span class="text-xs bg-blue-50 text-blue-600 px-2 py-1 rounded mt-2 inline-block">
                            <?php echo $t['subject_specialization']; ?>
                        </span>
                    </div>
                    <div class="bg-gray-100 p-2 rounded-full text-gray-600">
                        <i data-lucide="user" class="w-5 h-5"></i>
                    </div>
                </div>
                <div class="mt-4 pt-4 border-t border-gray-100">
                    <a href="admin_edit_timetable.php?user_id=<?php echo $t['id']; ?>" class="block w-full text-center bg-white border border-blue-600 text-blue-600 py-2 rounded-lg font-medium hover:bg-blue-50 transition">
                        Manage Timetable
                    </a>
                </div>
            </div>
            <?php endwhile; else: ?>
            <div class="md:col-span-3 bg-white p-12 rounded-xl shadow-sm border border-gray-100 text-center">
                <i data-lucide="users-x" class="w-8 h-8 text-gray-200 mx-auto mb-2"></i>
                <p class="text-sm font-medium text-gray-500">No teachers found matching your filters.</p>
            </div>
            <?php endif; ?>
        </div>

        <div class="flex items-center justify-between mt-6 bg-white rounded-xl border border-gray-200 shadow-sm px-5 py-3.5">
            <span class="text-sm text-gray-500">Showing <strong class="text-gray-700"><?= $total_items > 0 ? min($offset + 1, $total_items) : 0 ?>-<?= min($offset + $items_per_page, $total_items) ?></strong> of <strong class="text-gray-700"><?= $total_items ?></strong></span>
            <?= paginationControls($current_page, $total_pages, ['department' => $dept_filter]) ?>
        </div>
    </div>
    <script>lucide.createIcons();</script>
</body>
</html>
