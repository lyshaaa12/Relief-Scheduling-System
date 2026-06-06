<?php
require 'db_connect.php';
require_once 'auth_utils.php';
require_once 'ui_components.php';
requireRole(['Teacher']);
$user_id = (int)$_SESSION['user_id'];

function getPeriodTimeRange($p) {
    $t = [1=>"07:30-08:00",2=>"08:00-08:30",3=>"08:30-09:00",4=>"09:00-09:30",
          5=>"09:30-10:00",6=>"10:00-10:30",7=>"10:30-11:00",8=>"11:00-11:30",
          9=>"11:30-12:00",10=>"12:00-12:30",11=>"12:30-13:00",12=>"13:00-13:30"];
    return $t[$p] ?? "-";
}

$search    = isset($_GET['search'])    ? trim($_GET['search'])    : '';
$date_from = isset($_GET['date_from']) ? $_GET['date_from'] : '';
$date_to   = isset($_GET['date_to'])   ? $_GET['date_to']   : '';
$current_page = isset($_GET['page']) && is_numeric($_GET['page']) ? (int)$_GET['page'] : 1;
if ($current_page < 1) $current_page = 1;
$items_per_page = 10;
$offset = ($current_page - 1) * $items_per_page;

$where = ["r.teacher_id = ?"];
$params = [$user_id];
$types = "i";
if (!empty($date_from)) { $where[] = "r.date >= ?"; $params[] = $date_from; $types .= "s"; }
if (!empty($date_to)) { $where[] = "r.date <= ?"; $params[] = $date_to; $types .= "s"; }
if (!empty($search)) {
    $like = "%$search%";
    $where[] = "(r.class_name LIKE ? OR u_absent.full_name LIKE ? OR te.subject LIKE ?)";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $types .= "sss";
}
$whereSQL = "WHERE " . implode(' AND ', $where);

$count_sql = "SELECT COUNT(*) FROM relief_assignments r
    LEFT JOIN timetable_entries te ON r.class_name=te.class_name AND r.period=te.period AND DAYNAME(r.date)=te.day
    LEFT JOIN users u_absent ON te.user_id=u_absent.id $whereSQL";
$countStmt = $conn->prepare($count_sql);
$countStmt->bind_param($types, ...$params);
$countStmt->execute();
$total_items = $countStmt->get_result()->fetch_row()[0];
$total_pages  = (int)ceil($total_items / $items_per_page);

$dataParams = array_merge($params, [$items_per_page, $offset]);
$dataTypes = $types . "ii";
$stmt = $conn->prepare("SELECT r.*, te.subject, te.classroom_location, u_absent.full_name AS absent_teacher_name
    FROM relief_assignments r
    LEFT JOIN timetable_entries te ON r.class_name=te.class_name AND r.period=te.period AND DAYNAME(r.date)=te.day
    LEFT JOIN users u_absent ON te.user_id=u_absent.id
    $whereSQL ORDER BY r.date DESC LIMIT ? OFFSET ?");
$stmt->bind_param($dataTypes, ...$dataParams);
$stmt->execute();
$result = $stmt->get_result();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?= pageHead('My Relief Assignments') ?>
</head>
<body class="bg-gray-50 font-sans antialiased">

<?php include 'sidebar.php'; ?>

<div class="md:ml-64 p-4 md:p-8 min-h-screen">

    <header class="flex items-center justify-between mb-6">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">My Relief Assignments</h1>
            <p class="text-sm text-gray-500 mt-0.5">Classes you are scheduled to cover.</p>
        </div>
    </header>

    <!-- Filter Bar -->
    <form method="GET" class="bg-white rounded-xl border border-gray-200 shadow-sm p-4 mb-5 flex flex-wrap items-end gap-3">
        <div class="flex-1 min-w-[200px]">
            <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Search</label>
            <div class="relative">
                <i data-lucide="search" class="absolute left-3 top-1/2 -translate-y-1/2 w-3.5 h-3.5 text-gray-400"></i>
                <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Class, subject or teacher..."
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
            <a href="my_relief_assignments.php" class="h-9 bg-white border border-gray-300 hover:bg-gray-50 text-gray-600 px-4 rounded-lg text-sm font-medium transition-colors inline-flex items-center">Reset</a>
        </div>
    </form>

    <!-- Table -->
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <table class="w-full text-left">
            <thead>
                <tr class="border-b border-gray-200 bg-gray-50/80">
                    <th class="px-5 py-3.5 text-xs font-semibold text-gray-500 uppercase tracking-wide w-12 text-center">No.</th>
                    <th class="px-5 py-3.5 text-xs font-semibold text-gray-500 uppercase tracking-wide">Date</th>
                    <th class="px-5 py-3.5 text-xs font-semibold text-gray-500 uppercase tracking-wide">Period & Time</th>
                    <th class="px-5 py-3.5 text-xs font-semibold text-gray-500 uppercase tracking-wide">Class & Subject</th>
                    <th class="px-5 py-3.5 text-xs font-semibold text-gray-500 uppercase tracking-wide">Location</th>
                    <th class="px-5 py-3.5 text-xs font-semibold text-gray-500 uppercase tracking-wide">Absent Teacher</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                <?php if ($result && $result->num_rows > 0):
                    $counter = $offset + 1;
                    while ($row = $result->fetch_assoc()):
                        $period_num = (int)$row['period'];
                        $time_range = getPeriodTimeRange($period_num);
                ?>
                <tr class="hover:bg-gray-50/60 transition-colors">
                    <td class="px-5 py-4 text-center text-sm text-gray-400 font-medium"><?= $counter++ ?></td>
                    <td class="px-5 py-4">
                        <p class="text-sm font-semibold text-gray-900"><?= fmtDate($row['date']) ?></p>
                        <p class="text-xs text-gray-400 mt-0.5"><?= date('l', strtotime($row['date'])) ?></p>
                    </td>
                    <td class="px-5 py-4">
                        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-indigo-50 text-indigo-700 border border-indigo-200">
                            Period <?= $period_num ?>
                        </span>
                        <p class="text-xs text-gray-500 mt-1 flex items-center gap-1">
                            <i data-lucide="clock" class="w-3 h-3"></i><?= $time_range ?>
                        </p>
                    </td>
                    <td class="px-5 py-4">
                        <p class="text-sm font-bold text-gray-900"><?= htmlspecialchars($row['class_name']) ?></p>
                        <p class="text-xs text-indigo-600 font-medium mt-0.5"><?= htmlspecialchars($row['subject'] ?? '-') ?></p>
                    </td>
                    <td class="px-5 py-4">
                        <?php if (!empty($row['classroom_location'])): ?>
                        <span class="inline-flex items-center gap-1 text-xs bg-gray-100 text-gray-700 px-2 py-1 rounded-lg border border-gray-200">
                            <i data-lucide="map-pin" class="w-3 h-3 text-gray-400"></i>
                            <?= htmlspecialchars($row['classroom_location']) ?>
                        </span>
                        <?php else: ?>
                        <span class="text-xs text-gray-400">-</span>
                        <?php endif; ?>
                    </td>
                    <td class="px-5 py-4 text-sm text-gray-700"><?= htmlspecialchars($row['absent_teacher_name'] ?? '-') ?></td>
                </tr>
                <?php endwhile; else: ?>
                <tr>
                    <td colspan="6" class="px-5 py-12 text-center">
                        <i data-lucide="calendar-off" class="w-8 h-8 text-gray-200 mx-auto mb-2"></i>
                        <p class="text-sm font-medium text-gray-500">No relief assignments found.</p>
                        <?php if (!empty($search) || !empty($date_from) || !empty($date_to)): ?>
                        <p class="text-xs text-gray-400 mt-1">Try adjusting your filters.</p>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <!-- Pagination -->
        <?php if ($total_pages > 0):
            $pBase = array_filter(['search' => $search, 'date_from' => $date_from, 'date_to' => $date_to]);
        ?>
        <div class="flex items-center justify-between px-5 py-3.5 border-t border-gray-100 bg-gray-50/50">
            <span class="text-sm text-gray-500">Showing <strong class="text-gray-700"><?= $total_items > 0 ? min($offset+1,$total_items) : 0 ?>-<?= min($offset+$items_per_page,$total_items) ?></strong> of <strong class="text-gray-700"><?= $total_items ?></strong></span>
            <?php if ($total_pages > 1): ?>
            <div class="flex items-center gap-1">
                <?php if ($current_page > 1): ?>
                    <a href="?<?= http_build_query(array_merge($pBase, ['page'=>$current_page-1])) ?>" class="w-8 h-8 flex items-center justify-center rounded-lg border border-gray-200 hover:bg-white text-gray-500 text-sm transition-colors">&lsaquo;</a>
                <?php endif; ?>
                <?php for ($i=1; $i<=$total_pages; $i++): ?>
                    <a href="?<?= http_build_query(array_merge($pBase, ['page'=>$i])) ?>"
                       class="w-8 h-8 flex items-center justify-center rounded-lg text-xs font-semibold transition-colors <?= $i==$current_page ? 'bg-indigo-600 text-white' : 'border border-gray-200 hover:bg-white text-gray-600' ?>">
                        <?= $i ?>
                    </a>
                <?php endfor; ?>
                <?php if ($current_page < $total_pages): ?>
                    <a href="?<?= http_build_query(array_merge($pBase, ['page'=>$current_page+1])) ?>" class="w-8 h-8 flex items-center justify-center rounded-lg border border-gray-200 hover:bg-white text-gray-500 text-sm transition-colors">&rsaquo;</a>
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
