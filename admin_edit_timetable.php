<?php
require 'db_connect.php';
require_once 'auth_utils.php';
require_once 'ui_components.php';
requireRole(['Administrator', 'Admin']);

$teacher_id = (int)($_GET['teacher_id'] ?? 0);

$stmt = $conn->prepare("SELECT full_name, department, subject_specialization, session FROM users WHERE id=?");
$stmt->bind_param("i", $teacher_id);
$stmt->execute();
$teacher = $stmt->get_result()->fetch_assoc();
if (!$teacher) {
    header("Location: admin_manage_timetable.php");
    exit();
}

$specialties = array_filter(array_map('trim', explode(',', $teacher['subject_specialization'] ?? '')));

function getClassColor($className) {
    $hash = abs(crc32($className));
    $hue  = $hash % 360;
    return ['bg' => "hsl({$hue},85%,95%)", 'border' => "hsl({$hue},70%,45%)", 'text' => "hsl({$hue},75%,25%)"];
}

$class_result  = $conn->query("SELECT class_name, block_name, level, is_special_room FROM classrooms ORDER BY class_name");
$classrooms_map = []; $form_classes = []; $bilik_khas_list = [];
while ($row = $class_result->fetch_assoc()) {
    $cname = $row['class_name'];
    $loc   = ($row['block_name'] ?? 'N/A') . ", Aras " . ($row['level'] ?? '0');
    $classrooms_map[$cname] = $loc;
    if (!empty($row['is_special_room']) && $row['is_special_room'] == 1) {
        $bilik_khas_list[] = ['name' => $cname, 'location' => "$cname, $loc"];
    } else {
        preg_match('/^\d+/', $cname, $m);
        $form = $m[0] ?? 'Other';
        $form_classes[$form][] = $cname;
    }
}
ksort($form_classes);

$days = ['Monday','Tuesday','Wednesday','Thursday','Friday'];
$t_session   = $teacher['session'] ?? 'Morning';
$is_evening  = stripos($t_session,'Evening') !== false || stripos($t_session,'Petang') !== false;
$current_time = strtotime($is_evening ? '13:30' : '07:30');
$periods = [];
for ($i = 1; $i <= 15; $i++) {
    $end = strtotime('+30 minutes', $current_time);
    $periods[$i] = date('h:i A', $current_time) . ' - ' . date('h:i A', $end);
    $current_time = $end;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf();
    $action = $_POST['action'];
    if ($action === 'add' || $action === 'edit') {
        $day      = $_POST['day'];
        $start_p  = (int)$_POST['period_from'];
        $end_p    = (int)$_POST['period_to'];
        $subject  = $_POST['subject'];
        $class    = $_POST['class'];
        $location = $_POST['location'];
        if ($action === 'edit') {
            $entry_id = (int)$_POST['entry_id'];
            $deleteEntry = $conn->prepare("DELETE FROM timetable_entries WHERE id=? AND user_id=?");
            $deleteEntry->bind_param("ii", $entry_id, $teacher_id);
            $deleteEntry->execute();
        }
        for ($p = $start_p; $p <= $end_p; $p++) {
            $deletePeriod = $conn->prepare("DELETE FROM timetable_entries WHERE user_id=? AND day=? AND period=?");
            $deletePeriod->bind_param("isi", $teacher_id, $day, $p);
            $deletePeriod->execute();
            $s = $conn->prepare("INSERT INTO timetable_entries (user_id, day, period, subject, class_name, classroom_location) VALUES (?,?,?,?,?,?)");
            $s->bind_param("isisss", $teacher_id, $day, $p, $subject, $class, $location);
            $s->execute();
        }
    } elseif ($action === 'delete') {
        $entry_id = (int)$_POST['entry_id'];
        $deleteEntry = $conn->prepare("DELETE FROM timetable_entries WHERE id=? AND user_id=?");
        $deleteEntry->bind_param("ii", $entry_id, $teacher_id);
        $deleteEntry->execute();
    }
    header("Location: admin_edit_timetable.php?teacher_id=$teacher_id"); exit();
}

$entries = [];
$entry_stmt = $conn->prepare("SELECT * FROM timetable_entries WHERE user_id=?");
$entry_stmt->bind_param("i", $teacher_id);
$entry_stmt->execute();
$result = $entry_stmt->get_result();
while ($row = $result->fetch_assoc()) $entries[$row['day']][$row['period']] = $row;

$spans = []; $skip = [];
foreach ($days as $day) {
    for ($p = 1; $p <= 15; $p++) {
        if (isset($skip[$day][$p])) continue;
        if (isset($entries[$day][$p])) {
            $cur = $entries[$day][$p]; $rs = 1;
            for ($np = $p+1; $np <= 15; $np++) {
                if (isset($entries[$day][$np]) &&
                    $entries[$day][$np]['subject']            === $cur['subject'] &&
                    $entries[$day][$np]['class_name']         === $cur['class_name'] &&
                    $entries[$day][$np]['classroom_location'] === $cur['classroom_location']) {
                    $rs++; $skip[$day][$np] = true;
                } else break;
            }
            $spans[$day][$p] = $rs;
        }
    }
}

$initial = strtoupper(mb_substr($teacher['full_name'], 0, 1));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?= pageHead('Edit Timetable') ?>
    <style>
        .admin-timetable-scroll {
            overflow-x: auto;
        }

        .admin-timetable-grid {
            table-layout: fixed;
            width: 100%;
            min-width: 980px;
        }

        .admin-timetable-grid col.period-col {
            width: 144px;
        }

        .admin-timetable-grid col.day-col {
            width: 170px;
        }

        .admin-timetable-grid th {
            height: 56px;
        }

        .admin-timetable-grid tbody tr {
            height: 96px;
        }

        .admin-timetable-grid td {
            overflow: hidden;
        }

        .admin-period-cell {
            height: 96px;
        }

        .admin-timetable-entry,
        .admin-empty-slot {
            overflow: hidden;
        }

        .admin-timetable-text {
            max-width: 100%;
            overflow: hidden;
            text-overflow: ellipsis;
            overflow-wrap: anywhere;
        }

        .admin-line-1 {
            white-space: nowrap;
        }

        .admin-line-2 {
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
        }

        @media print {
            @page {
                size: landscape;
                margin: 10mm;
            }

            .admin-timetable-scroll {
                overflow: visible;
            }

            .admin-timetable-grid {
                min-width: 0;
                width: 100%;
            }

            .admin-timetable-grid tbody tr,
            .admin-period-cell {
                height: 84px;
            }
        }
    </style>
</head>
<body class="bg-gray-50 font-sans antialiased">

<?php include 'sidebar_admin.php'; ?>

<div class="md:ml-64 p-4 md:p-8 min-h-screen">

    <div class="mb-6">
        <a href="admin_manage_timetable.php" class="inline-flex items-center gap-1.5 text-sm text-gray-500 hover:text-gray-700 mb-3 transition-colors">
            <i data-lucide="arrow-left" class="w-4 h-4"></i>Back to Teacher List
        </a>
        <div class="flex items-center justify-between">
            <h1 class="text-2xl font-bold text-gray-900">Edit Timetable</h1>
            <button onclick="openModal('add')"
                    class="inline-flex items-center gap-2 bg-indigo-600 hover:bg-indigo-700 text-white px-4 py-2 rounded-lg text-sm font-semibold transition-colors shadow-sm">
                <i data-lucide="plus" class="w-4 h-4"></i>Add Class Block
            </button>
        </div>
    </div>

    <!-- Teacher Info Card -->
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 mb-6 flex items-center gap-4">
        <div class="w-12 h-12 bg-indigo-600 text-white rounded-xl flex items-center justify-center text-lg font-bold flex-shrink-0">
            <?= $initial ?>
        </div>
        <div>
            <h2 class="text-base font-bold text-gray-900"><?= htmlspecialchars($teacher['full_name']) ?></h2>
            <div class="flex flex-wrap gap-2 mt-1.5">
                <span class="inline-flex items-center gap-1.5 text-xs text-gray-600 bg-gray-100 px-2.5 py-1 rounded-full">
                    <i data-lucide="book-open" class="w-3 h-3"></i><?= htmlspecialchars(implode(', ', $specialties) ?: '-') ?>
                </span>
                <span class="inline-flex items-center gap-1.5 text-xs px-2.5 py-1 rounded-full <?= $is_evening ? 'bg-indigo-50 text-indigo-700' : 'bg-amber-50 text-amber-700' ?>">
                    <i data-lucide="<?= $is_evening ? 'moon' : 'sun' ?>" class="w-3 h-3"></i><?= htmlspecialchars($t_session) ?>
                </span>
            </div>
        </div>
    </div>

    <!-- Timetable Grid -->
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm admin-timetable-scroll">
        <table class="admin-timetable-grid text-sm text-left border-collapse">
            <colgroup>
                <col class="period-col">
                <?php foreach ($days as $day): ?>
                <col class="day-col">
                <?php endforeach; ?>
            </colgroup>
            <thead class="bg-gray-50/80 border-b border-gray-200">
                <tr>
                    <th class="border-r border-gray-200 p-4 w-36 text-xs font-semibold text-gray-500 uppercase tracking-wide text-center">Period & Time</th>
                    <?php foreach ($days as $day): ?>
                    <th class="border-r border-gray-200 p-4 text-xs font-semibold text-gray-500 uppercase tracking-wide text-center last:border-r-0"><?= $day ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($periods as $p_num => $time_str): ?>
                <tr class="border-b border-gray-100">
                    <td class="border-r border-gray-200 p-0 text-center bg-gray-50/30">
                        <div class="admin-period-cell flex flex-col items-center justify-center px-3">
                            <div class="text-sm font-bold text-gray-700">P<?= $p_num ?></div>
                            <div class="text-[10px] text-gray-400 mt-0.5 whitespace-nowrap"><?= $time_str ?></div>
                        </div>
                    </td>
                    <?php foreach ($days as $d):
                        if (isset($skip[$d][$p_num])) continue;
                        $data    = $entries[$d][$p_num] ?? null;
                        $rowspan = $spans[$d][$p_num]  ?? 1;
                        $colors  = $data ? getClassColor($data['class_name']) : null;
                    ?>
                    <td class="border-r border-gray-100 last:border-r-0 p-0 align-middle relative" rowspan="<?= $rowspan ?>">
                        <?php if ($data): ?>
                        <div onclick='openModal("edit", <?= json_encode($data) ?>, "<?= $d ?>", <?= $p_num ?>, <?= $p_num + $rowspan - 1 ?>)'
                             class="admin-timetable-entry w-full p-3 cursor-pointer transition-all hover:brightness-95 flex flex-col justify-center"
                             style="background-color:<?= $colors['bg'] ?>;border-left:4px solid <?= $colors['border'] ?>;height:<?= $rowspan*96 ?>px;max-height:<?= $rowspan*96 ?>px">
                            <div class="admin-timetable-text admin-line-2 font-bold leading-tight text-sm" style="color:<?= $colors['text'] ?>"><?= htmlspecialchars($data['subject']) ?></div>
                            <div class="admin-timetable-text admin-line-1 text-sm font-medium mt-1 opacity-90" style="color:<?= $colors['text'] ?>"><?= htmlspecialchars($data['class_name']) ?></div>
                            <div class="text-[11px] mt-2 flex items-start opacity-70 gap-1 max-w-full" style="color:<?= $colors['text'] ?>">
                                <i data-lucide="map-pin" class="w-3 h-3 mt-0.5 flex-shrink-0"></i>
                                <span class="admin-timetable-text admin-line-2"><?= htmlspecialchars($data['classroom_location']) ?></span>
                            </div>
                        </div>
                        <?php else: ?>
                        <div onclick='openModal("add", null, "<?= $d ?>", <?= $p_num ?>)'
                             class="admin-empty-slot w-full hover:bg-indigo-50/40 cursor-pointer group flex items-center justify-center transition-colors"
                             style="height:96px;max-height:96px">
                            <span class="text-gray-300 opacity-0 group-hover:opacity-100 text-xs font-medium transition-opacity">+ Add</span>
                        </div>
                        <?php endif; ?>
                    </td>
                    <?php endforeach; ?>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

</div>

<!-- Modal -->
<div id="entryModal" class="fixed inset-0 bg-slate-900/50 hidden items-center justify-center z-50 backdrop-blur-sm"
     onclick="if(event.target===this) closeModal()">
    <div class="bg-white rounded-2xl p-6 w-full max-w-md shadow-2xl mx-4">
        <h3 id="modalTitle" class="text-base font-bold text-gray-900 mb-5">Add Class Block</h3>
        <form method="POST" id="timetableForm">
            <?= csrfInput() ?>
            <input type="hidden" name="action"   id="formAction" value="add">
            <input type="hidden" name="entry_id" id="entryId">
            <input type="hidden" name="location" id="finalLocation">

            <div class="mb-4">
                <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Day</label>
                <select name="day" id="inputDay" class="w-full h-10 border border-gray-300 rounded-lg px-3 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 bg-white">
                    <?php foreach ($days as $day) echo "<option value='$day'>$day</option>"; ?>
                </select>
            </div>

            <div class="grid grid-cols-2 gap-3 mb-4">
                <div>
                    <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">From Period</label>
                    <select name="period_from" id="inputPeriodFrom" class="w-full h-10 border border-gray-300 rounded-lg px-3 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 bg-white">
                        <?php foreach ($periods as $num => $time) echo "<option value='$num'>Period $num</option>"; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">To Period</label>
                    <select name="period_to" id="inputPeriodTo" class="w-full h-10 border border-gray-300 rounded-lg px-3 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 bg-white">
                        <?php foreach ($periods as $num => $time) echo "<option value='$num'>Period $num</option>"; ?>
                    </select>
                </div>
            </div>

            <div class="mb-4">
                <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Subject</label>
                <select name="subject" id="inputSubject" required class="w-full h-10 border border-gray-300 rounded-lg px-3 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 bg-white">
                    <option value="">- Select Subject -</option>
                    <?php foreach ($specialties as $subj) echo "<option value='" . htmlspecialchars($subj) . "'>" . htmlspecialchars($subj) . "</option>"; ?>
                </select>
            </div>

            <div class="grid grid-cols-2 gap-3 mb-4">
                <div>
                    <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Form</label>
                    <select id="inputForm" onchange="updateClassDropdown()" class="w-full h-10 border border-gray-300 rounded-lg px-3 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 bg-white">
                        <option value="">- Form -</option>
                        <?php foreach (array_keys($form_classes) as $f):
                            if ($is_evening) { if ($f == '1' || $f == '2') echo "<option value='$f'>Form $f</option>"; }
                            else { if ($f == '3' || $f == '4' || $f == '5') echo "<option value='$f'>Form $f</option>"; }
                        endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Class</label>
                    <select name="class" id="inputClass" required onchange="updateLocation()" class="w-full h-10 border border-gray-300 rounded-lg px-3 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 bg-white"></select>
                </div>
            </div>

            <div class="mb-6 bg-gray-50 border border-gray-200 rounded-xl p-4">
                <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-2">Location</label>
                <input type="text" id="inputLocationText" readonly placeholder="Auto-filled from class selection"
                       class="w-full h-9 border border-gray-200 rounded-lg px-3 text-sm bg-gray-100 text-gray-600 mb-3">
                <select id="inputLocationSelect" class="w-full h-9 border border-indigo-300 rounded-lg px-3 text-sm bg-white hidden mb-3 focus:outline-none focus:ring-2 focus:ring-indigo-500">
                    <option value="">- Select Lab/Facility -</option>
                    <?php foreach ($bilik_khas_list as $bk) echo "<option value='" . htmlspecialchars($bk['location']) . "'>" . htmlspecialchars($bk['location']) . "</option>"; ?>
                </select>
                <label class="flex items-center gap-2 cursor-pointer text-sm text-gray-600">
                    <input type="checkbox" id="altLocationToggle" onchange="toggleAltLocation()" class="w-4 h-4 text-indigo-600 focus:ring-indigo-500 rounded border-gray-300">
                    Bilik Khas / Makmal
                </label>
            </div>

            <div class="flex items-center justify-between">
                <button type="button" onclick="document.getElementById('deleteForm').submit()" id="deleteBtn" class="text-sm font-medium text-red-500 hover:text-red-700 hidden">Delete Entry</button>
                <div id="deleteSpacer"></div>
                <div class="flex gap-3">
                    <button type="button" onclick="closeModal()"
                            class="h-9 px-4 border border-gray-300 rounded-lg text-sm font-medium text-gray-600 hover:bg-gray-50 transition-colors">Cancel</button>
                    <button type="submit"
                            class="h-9 px-5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg text-sm font-semibold transition-colors">Save</button>
                </div>
            </div>
        </form>
        <form method="POST" id="deleteForm" class="hidden">
            <?= csrfInput() ?>
            <input type="hidden" name="action"   value="delete">
            <input type="hidden" name="entry_id" id="deleteEntryId">
        </form>
    </div>
</div>

<script>
    lucide.createIcons();
    const classroomLocations = <?= json_encode($classrooms_map) ?>;
    const formClasses        = <?= json_encode($form_classes) ?>;

    function updateClassDropdown(selectedClass = '') {
        const form = document.getElementById('inputForm').value;
        const sel  = document.getElementById('inputClass');
        sel.innerHTML = '<option value="">- Select Class -</option>';
        if (form && formClasses[form]) {
            formClasses[form].forEach(c => {
                sel.innerHTML += `<option value="${c}" ${c===selectedClass?'selected':''}>${c}</option>`;
            });
        }
        updateLocation();
    }

    function updateLocation() {
        if (document.getElementById('altLocationToggle').checked) return;
        document.getElementById('inputLocationText').value = classroomLocations[document.getElementById('inputClass').value] || '';
    }

    function toggleAltLocation() {
        const on = document.getElementById('altLocationToggle').checked;
        document.getElementById('inputLocationText').classList.toggle('hidden', on);
        document.getElementById('inputLocationSelect').classList.toggle('hidden', !on);
        updateLocation();
    }

    function openModal(type, data = null, day = '', period = '', periodTo = '') {
        const modal = document.getElementById('entryModal');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        if (type === 'edit' && data) {
            document.getElementById('modalTitle').innerText = 'Edit Class Block';
            document.getElementById('formAction').value = 'edit';
            document.getElementById('entryId').value = data.id;
            document.getElementById('deleteEntryId').value = data.id;
            document.getElementById('inputDay').value = data.day;
            document.getElementById('inputPeriodFrom').value = data.period;
            document.getElementById('inputPeriodTo').value = periodTo || data.period;
            document.getElementById('inputSubject').value = data.subject;
            const match = data.class_name.match(/^\d+/);
            document.getElementById('inputForm').value = match ? match[0] : 'Other';
            updateClassDropdown(data.class_name);
            document.getElementById('deleteBtn').classList.remove('hidden');
            document.getElementById('deleteSpacer').classList.add('hidden');
        } else {
            document.getElementById('modalTitle').innerText = 'Add Class Block';
            document.getElementById('formAction').value = 'add';
            document.getElementById('inputDay').value = day || 'Monday';
            document.getElementById('inputPeriodFrom').value = period || '1';
            document.getElementById('inputPeriodTo').value = period || '1';
            document.getElementById('inputSubject').value = '';
            document.getElementById('deleteBtn').classList.add('hidden');
            document.getElementById('deleteSpacer').classList.remove('hidden');
        }
    }

    function closeModal() {
        const modal = document.getElementById('entryModal');
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }

    document.getElementById('timetableForm').addEventListener('submit', function() {
        const isAlt = document.getElementById('altLocationToggle').checked;
        document.getElementById('finalLocation').value = isAlt
            ? document.getElementById('inputLocationSelect').value
            : document.getElementById('inputLocationText').value;
    });
</script>
</body>
</html>
