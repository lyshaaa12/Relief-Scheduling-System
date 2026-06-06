<?php
require 'db_connect.php';
require_once 'auth_utils.php';
require_once 'ui_components.php';
requireRole(['Administrator', 'Admin']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf();
    $action = $_POST['action'];
    if ($action === 'add' || $action === 'edit') {
        $name       = trim($_POST['class_name']);
        $block      = $_POST['block_name'];
        $level      = (int)$_POST['level'];
        $is_special = isset($_POST['is_special_room']) ? 1 : 0;
        $id = (int)($_POST['class_id'] ?? 0);

        $dupStmt = $conn->prepare("SELECT id FROM classrooms WHERE class_name=? AND id<>? LIMIT 1");
        $dupStmt->bind_param("si", $name, $id);
        $dupStmt->execute();
        if ($dupStmt->get_result()->num_rows > 0) {
            header("Location: admin_manage_classes.php?error=duplicate"); exit();
        }

        if ($action === 'add') {
            $stmt = $conn->prepare("INSERT INTO classrooms (class_name, block_name, level, is_special_room) VALUES (?, ?, ?, ?)");
            $stmt->bind_param("ssii", $name, $block, $level, $is_special);
        } else {
            $stmt = $conn->prepare("UPDATE classrooms SET class_name=?, block_name=?, level=?, is_special_room=? WHERE id=?");
            $stmt->bind_param("ssiii", $name, $block, $level, $is_special, $id);
        }
        if (!$stmt->execute()) {
            error_log('Classroom save failed for class ID ' . $id . ': ' . $conn->error);
            header("Location: admin_manage_classes.php?error=save_failed"); exit();
        }
    } elseif ($action === 'delete') {
        $id = (int)$_POST['class_id'];
        $stmt = $conn->prepare("DELETE FROM classrooms WHERE id=?");
        $stmt->bind_param("i", $id);
        if (!$stmt->execute()) {
            error_log('Classroom delete failed for class ID ' . $id . ': ' . $conn->error);
            header("Location: admin_manage_classes.php?error=delete_failed"); exit();
        }
    }
    $redirect = "admin_manage_classes.php";
    if (!empty($_GET['block'])) $redirect .= "?block=" . urlencode($_GET['block']);
    if (!empty($_GET['level'])) $redirect .= ($redirect === 'admin_manage_classes.php' ? '?' : '&') . "level=" . urlencode($_GET['level']);
    if (!empty($_GET['search'])) $redirect .= ($redirect === 'admin_manage_classes.php' ? '?' : '&') . "search=" . urlencode($_GET['search']);
    header("Location: " . $redirect); exit();
}

$block_filter = $_GET['block'] ?? '';
$level_filter = $_GET['level'] ?? '';
$search = trim($_GET['search'] ?? '');
$current_page = isset($_GET['page']) && is_numeric($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$items_per_page = 10;
$offset = ($current_page - 1) * $items_per_page;

$block_colors = [
    "Blok Pentadbiran"  => "bg-red-50 text-red-700 border-red-200",
    "Blok Akademik B1"  => "bg-blue-50 text-blue-700 border-blue-200",
    "Blok Akademik B2"  => "bg-indigo-50 text-indigo-700 border-indigo-200",
    "Blok Akademik B3"  => "bg-cyan-50 text-cyan-700 border-cyan-200",
    "Blok Akademik C"   => "bg-emerald-50 text-emerald-700 border-emerald-200",
    "Blok Akademik D"   => "bg-amber-50 text-amber-700 border-amber-200",
    "Blok Baru"         => "bg-purple-50 text-purple-700 border-purple-200",
];
$blocks = array_keys($block_colors);

$whereSQL = "WHERE 1=1";
$params = []; $types = "";
if (!empty($block_filter)) { $whereSQL .= " AND block_name = ?"; $params[] = $block_filter; $types .= "s"; }
if (!empty($level_filter)) { $whereSQL .= " AND level = ?";      $params[] = $level_filter; $types .= "i"; }
if ($search !== '') {
    $whereSQL .= " AND (class_name LIKE ? OR block_name LIKE ?)";
    $searchLike = '%' . $search . '%';
    $params[] = $searchLike;
    $params[] = $searchLike;
    $types .= "ss";
}

$count_stmt = $conn->prepare("SELECT COUNT(*) FROM classrooms $whereSQL");
if (!empty($params)) $count_stmt->bind_param($types, ...$params);
$count_stmt->execute();
$total_items = $count_stmt->get_result()->fetch_row()[0];
$total_pages = (int)ceil($total_items / $items_per_page);
if ($total_pages > 0 && $current_page > $total_pages) {
    $current_page = $total_pages;
    $offset = ($current_page - 1) * $items_per_page;
}

$query = "SELECT * FROM classrooms $whereSQL ORDER BY block_name ASC, level ASC, class_name ASC LIMIT ? OFFSET ?";
$data_params = array_merge($params, [$items_per_page, $offset]);
$data_types = $types . "ii";
$stmt = $conn->prepare($query);
$stmt->bind_param($data_types, ...$data_params);
$stmt->execute();
$classes = $stmt->get_result();

function classUrl($overrides = []) {
    $base = [
        'block' => $_GET['block'] ?? '',
        'level' => $_GET['level'] ?? '',
        'search' => $_GET['search'] ?? '',
    ];
    return '?' . http_build_query(array_filter(array_merge($base, $overrides), fn($v) => $v !== '' && $v !== null));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?= pageHead('Classroom Management') ?>
</head>
<body class="bg-gray-50 font-sans antialiased">

<?php include 'sidebar_admin.php'; ?>

<div class="md:ml-64 p-4 md:p-8 min-h-screen">

    <header class="flex items-center justify-between mb-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">Classroom Management</h1>
            <p class="text-sm text-gray-500 mt-0.5">Manage school classrooms and their block assignments.</p>
        </div>
        <button onclick="openClassModal()"
                class="inline-flex items-center gap-2 bg-indigo-600 hover:bg-indigo-700 text-white px-4 py-2 rounded-lg text-sm font-semibold transition-colors shadow-sm">
            <i data-lucide="plus" class="w-4 h-4"></i>Add New Class
        </button>
    </header>

    <?php if (isset($_GET['error'])): ?>
    <div class="flex items-center gap-3 bg-red-50 border border-red-200 text-red-800 px-4 py-3 rounded-xl text-sm mb-5">
        <i data-lucide="alert-circle" class="w-4 h-4 flex-shrink-0"></i>
        <?php
            echo match ($_GET['error']) {
                'duplicate' => 'A classroom with the same name already exists.',
                'delete_failed' => 'Unable to delete classroom. Please check related timetable records and try again.',
                default => 'Unable to save classroom. Please check the details and try again.',
            };
        ?>
    </div>
    <?php endif; ?>

    <!-- Search Bar -->
    <form method="GET" class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 mb-4 flex flex-wrap items-end gap-3">
        <?php if ($block_filter !== ''): ?>
            <input type="hidden" name="block" value="<?= htmlspecialchars($block_filter) ?>">
        <?php endif; ?>
        <?php if ($level_filter !== ''): ?>
            <input type="hidden" name="level" value="<?= htmlspecialchars($level_filter) ?>">
        <?php endif; ?>
        <div class="flex-1 min-w-[220px]">
            <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Search Class</label>
            <div class="relative">
                <i data-lucide="search" class="absolute left-3 top-1/2 -translate-y-1/2 w-3.5 h-3.5 text-gray-400"></i>
                <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Class name or block..."
                       class="w-full h-9 pl-8 pr-3 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 bg-white">
            </div>
        </div>
        <div class="flex gap-2">
            <button type="submit" class="h-9 bg-indigo-600 hover:bg-indigo-700 text-white px-4 rounded-lg text-sm font-medium transition-colors">Search</button>
            <a href="admin_manage_classes.php" class="h-9 bg-white border border-gray-300 hover:bg-gray-50 text-gray-600 px-4 rounded-lg text-sm font-medium transition-colors inline-flex items-center">Reset</a>
        </div>
    </form>

    <!-- Block Tabs -->
    <div class="flex flex-wrap gap-2 mb-4">
        <?php
        $allCls = ($block_filter === '') ? 'bg-indigo-600 text-white shadow-sm' : 'bg-white border border-gray-200 text-gray-600 hover:bg-gray-50';
        echo "<a href='" . classUrl(['block' => '', 'page' => 1]) . "' class='px-4 py-2 rounded-full text-sm font-medium border-0 transition-all whitespace-nowrap $allCls'>All Blocks</a>";
        foreach ($blocks as $b) {
            $cls = ($block_filter === $b) ? 'bg-indigo-600 text-white shadow-sm' : 'bg-white border border-gray-200 text-gray-600 hover:bg-gray-50';
            echo "<a href='" . classUrl(['block' => $b, 'page' => 1]) . "' class='px-4 py-2 rounded-full text-sm font-medium whitespace-nowrap transition-all $cls'>" . htmlspecialchars($b) . "</a>";
        }
        ?>
    </div>

    <!-- Level Filter -->
    <div class="flex items-center gap-3 mb-5 bg-white border border-gray-200 rounded-xl px-4 py-3 shadow-sm">
        <span class="text-xs font-semibold text-gray-400 uppercase tracking-wide">Level:</span>
        <div class="flex gap-2">
            <?php for ($i = 0; $i <= 4; $i++):
                $val    = ($i === 0) ? "" : $i;
                $lbl    = ($i === 0) ? "All" : "Level $i";
                $active = ($level_filter == (string)$val) ? 'bg-indigo-600 text-white' : 'bg-gray-100 text-gray-500 hover:bg-gray-200';
            ?>
            <a href="<?= classUrl(['level' => $val, 'page' => 1]) ?>"
               class="px-3 py-1.5 text-xs rounded-full font-semibold transition-all <?= $active ?>"><?= $lbl ?></a>
            <?php endfor; ?>
        </div>
    </div>

    <!-- Table -->
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <table class="w-full text-left">
            <thead>
                <tr class="border-b border-gray-200 bg-gray-50/80">
                    <th class="px-5 py-3.5 text-xs font-semibold text-gray-500 uppercase tracking-wide w-12 text-center">No.</th>
                    <th class="px-5 py-3.5 text-xs font-semibold text-gray-500 uppercase tracking-wide">Class Name</th>
                    <th class="px-5 py-3.5 text-xs font-semibold text-gray-500 uppercase tracking-wide">Block</th>
                    <th class="px-5 py-3.5 text-xs font-semibold text-gray-500 uppercase tracking-wide">Level</th>
                    <th class="px-5 py-3.5 text-xs font-semibold text-gray-500 uppercase tracking-wide text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                <?php if ($classes->num_rows > 0):
                    $no = $offset + 1;
                    while ($row = $classes->fetch_assoc()):
                    $bName    = $row['block_name'];
                    $rowColor = $block_colors[$bName] ?? "bg-gray-100 text-gray-700 border-gray-200";
                ?>
                <tr class="hover:bg-gray-50/60 transition-colors">
                    <td class="px-5 py-4 text-center text-sm text-gray-400 font-medium"><?= $no++ ?></td>
                    <td class="px-5 py-4">
                        <span class="text-sm font-bold text-gray-900"><?= htmlspecialchars($row['class_name']) ?></span>
                        <?php if ($row['is_special_room']): ?>
                        <span class="ml-2 text-[10px] bg-amber-50 text-amber-700 border border-amber-200 px-2 py-0.5 rounded-full font-semibold uppercase">Bilik Khas</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-5 py-4">
                        <span class="px-2.5 py-1 rounded-full text-xs font-semibold border <?= $rowColor ?>"><?= htmlspecialchars($bName) ?></span>
                    </td>
                    <td class="px-5 py-4 text-sm text-gray-600 font-medium">Aras <?= $row['level'] ?></td>
                    <td class="px-5 py-4 text-right">
                        <button onclick='openClassModal(<?= json_encode($row) ?>)'
                                class="p-1.5 text-gray-400 hover:text-indigo-600 hover:bg-indigo-50 rounded-lg transition-colors mr-1" title="Edit">
                            <i data-lucide="pencil" class="w-3.5 h-3.5"></i>
                        </button>
                        <form method="POST" class="inline js-delete-class-form">
                            <?= csrfInput() ?>
                            <input type="hidden" name="action"   value="delete">
                            <input type="hidden" name="class_id" value="<?= $row['id'] ?>">
                            <button type="submit" class="p-1.5 text-gray-400 hover:text-red-600 hover:bg-red-50 rounded-lg transition-colors" title="Delete">
                                <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                            </button>
                        </form>
                    </td>
                </tr>
                <?php endwhile; else: ?>
                <tr>
                    <td colspan="5" class="px-5 py-12 text-center">
                        <i data-lucide="school" class="w-8 h-8 text-gray-200 mx-auto mb-2"></i>
                        <p class="text-sm font-medium text-gray-500"><?= $search !== '' ? 'No matching class found.' : 'No classrooms found matching your filters.' ?></p>
                    </td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>
        <div class="flex items-center justify-between px-5 py-3.5 border-t border-gray-100 bg-gray-50/50">
            <span class="text-sm text-gray-500">Showing <strong class="text-gray-700"><?= $total_items > 0 ? min($offset + 1, $total_items) : 0 ?>-<?= min($offset + $items_per_page, $total_items) ?></strong> of <strong class="text-gray-700"><?= $total_items ?></strong></span>
            <?= paginationControls($current_page, $total_pages, ['block' => $block_filter, 'level' => $level_filter, 'search' => $search]) ?>
        </div>
    </div>

</div>

<div id="deleteClassModal" class="fixed inset-0 z-[60] hidden items-center justify-center bg-gray-900/50 px-4">
    <div class="w-full max-w-md rounded-xl bg-white border border-gray-200 shadow-xl">
        <div class="p-5 border-b border-gray-100 flex items-start gap-3">
            <div class="w-10 h-10 rounded-xl bg-red-50 flex items-center justify-center flex-shrink-0">
                <i data-lucide="trash-2" class="w-5 h-5 text-red-500"></i>
            </div>
            <div>
                <h3 class="text-base font-bold text-gray-900">Delete Classroom</h3>
                <p class="text-sm text-gray-500 mt-1">Are you sure you want to delete this classroom?</p>
            </div>
        </div>
        <div class="p-4 flex justify-end gap-3">
            <button type="button" onclick="closeDeleteClassModal()" class="px-4 py-2 rounded-lg border border-gray-300 bg-white hover:bg-gray-50 text-sm font-medium text-gray-700 transition-colors">Cancel</button>
            <button type="button" onclick="submitDeleteClass()" class="inline-flex items-center gap-2 px-4 py-2 rounded-lg bg-red-500 hover:bg-red-600 text-white text-sm font-semibold transition-colors">
                <i data-lucide="trash-2" class="w-4 h-4"></i>Delete
            </button>
        </div>
    </div>
</div>

<!-- Modal -->
<div id="classModal" class="fixed inset-0 bg-slate-900/50 hidden items-center justify-center z-50 backdrop-blur-sm"
     onclick="if(event.target===this) closeModal()">
    <div class="bg-white rounded-2xl p-6 w-full max-w-md shadow-2xl mx-4">
        <h3 id="modalTitle" class="text-base font-bold text-gray-900 mb-5">Class Information</h3>
        <form method="POST">
            <?= csrfInput() ?>
            <input type="hidden" name="action"   id="modalAction" value="add">
            <input type="hidden" name="class_id" id="classId">
            <div class="space-y-4">
                <div>
                    <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Class Name</label>
                    <input type="text" name="class_name" id="className" required
                           class="w-full h-10 border border-gray-300 rounded-lg px-3 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 bg-white">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Block</label>
                    <select name="block_name" id="blockName"
                            class="w-full h-10 border border-gray-300 rounded-lg px-3 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 bg-white">
                        <?php foreach ($blocks as $b) echo "<option value='" . htmlspecialchars($b) . "'>" . htmlspecialchars($b) . "</option>"; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Level (Aras)</label>
                    <select name="level" id="level"
                            class="w-full h-10 border border-gray-300 rounded-lg px-3 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 bg-white">
                        <option value="1">1</option><option value="2">2</option><option value="3">3</option><option value="4">4</option>
                    </select>
                </div>
                <label class="flex items-center gap-3 px-3 py-2.5 bg-gray-50 border border-gray-200 rounded-xl cursor-pointer hover:bg-gray-100 transition-colors">
                    <input type="checkbox" name="is_special_room" id="isSpecialRoom" class="w-4 h-4 text-indigo-600 focus:ring-indigo-500 rounded border-gray-300">
                    <span class="text-sm font-medium text-gray-700">Bilik Khas / Makmal</span>
                </label>
            </div>
            <div class="flex gap-3 mt-6">
                <button type="button" onclick="closeModal()"
                        class="flex-1 h-10 border border-gray-300 rounded-lg text-sm font-medium text-gray-600 hover:bg-gray-50 transition-colors">Cancel</button>
                <button type="submit"
                        class="flex-1 h-10 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg text-sm font-semibold transition-colors">Save</button>
            </div>
        </form>
    </div>
</div>

<script>
    lucide.createIcons();
    let pendingDeleteClassForm = null;
    document.querySelectorAll('.js-delete-class-form').forEach(form => {
        form.addEventListener('submit', function(e) {
            e.preventDefault();
            pendingDeleteClassForm = form;
            const modal = document.getElementById('deleteClassModal');
            modal.classList.remove('hidden');
            modal.classList.add('flex');
            lucide.createIcons();
        });
    });
    function closeDeleteClassModal() {
        const modal = document.getElementById('deleteClassModal');
        modal.classList.add('hidden');
        modal.classList.remove('flex');
        pendingDeleteClassForm = null;
    }
    function submitDeleteClass() {
        if (pendingDeleteClassForm) pendingDeleteClassForm.submit();
    }
    function openClassModal(data = null) {
        const modal = document.getElementById('classModal');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        if (data) {
            document.getElementById('modalTitle').innerText = 'Edit Classroom';
            document.getElementById('modalAction').value = 'edit';
            document.getElementById('classId').value = data.id;
            document.getElementById('className').value = data.class_name;
            document.getElementById('blockName').value = data.block_name;
            document.getElementById('level').value = data.level;
            document.getElementById('isSpecialRoom').checked = data.is_special_room == 1;
        } else {
            document.getElementById('modalTitle').innerText = 'Add New Class';
            document.getElementById('modalAction').value = 'add';
            document.getElementById('className').value = '';
            document.getElementById('isSpecialRoom').checked = false;
        }
    }
    function closeModal() {
        const modal = document.getElementById('classModal');
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }
</script>
</body>
</html>
