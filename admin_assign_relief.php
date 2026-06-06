<?php
require 'db_connect.php';
require_once 'auth_utils.php';
require_once 'ui_components.php';
require_once 'email_utils.php';
require_once 'fuzzy_logic.php';
requireRole(['Administrator', 'Admin']);

function getPeriodTimeRange($period) {
    $times = [
        1=>"07:30 - 08:00", 2=>"08:00 - 08:30",  3=>"08:30 - 09:00",
        4=>"09:00 - 09:30", 5=>"09:30 - 10:00",  6=>"10:00 - 10:30",
        7=>"10:30 - 11:00", 8=>"11:00 - 11:30",  9=>"11:30 - 12:00",
        10=>"12:00 - 12:30",11=>"12:30 - 01:00", 12=>"01:00 - 01:30",
    ];
    return $times[$period] ?? "Unknown";
}

function parseClassroomString($loc) {
    $parsed = parseReliefLocation((string)$loc);
    $block = match ($parsed['building']) {
        'PENTADBIRAN' => 'Blok Pentadbiran',
        'B' => 'Blok Akademik ' . ($parsed['wing'] ?: 'B'),
        'C' => 'Blok Akademik C',
        'D' => 'Blok Akademik D',
        'BARU' => 'Blok Baru',
        'DEWAN' => 'Dewan',
        default => 'Unknown',
    };
    return [$block, $parsed['floor'] ?? 0];
}

function approvedLeaveMatchesAssignment($conn, $leaveId, $absentId, $date) {
    if ($leaveId <= 0 || $absentId <= 0 || $date === '') {
        return false;
    }

    $status = 'Approved';
    $stmt = $conn->prepare("SELECT id FROM leave_applications WHERE id=? AND user_id=? AND status=? AND ? BETWEEN start_date AND end_date LIMIT 1");
    if (!$stmt) {
        error_log('Relief assignment validation failed: unable to prepare leave status query.');
        return false;
    }

    $stmt->bind_param("iiss", $leaveId, $absentId, $status, $date);
    $stmt->execute();
    return $stmt->get_result()->num_rows === 1;
}

function selectedSchoolWeekBounds($date) {
    $selectedDate = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    if (!$selectedDate || $selectedDate->format('Y-m-d') !== $date) {
        return null;
    }

    $dayNumber = (int)$selectedDate->format('N');
    $monday = $selectedDate->modify('-' . ($dayNumber - 1) . ' days');
    $friday = $monday->modify('+4 days');

    return [$monday->format('Y-m-d'), $friday->format('Y-m-d')];
}

function evaluateReliefCandidate($conn, array $candidate, $absentId, $targetDay, $date, $periods, $subject, $reliefRoom) {
    $teacherId = (int)($candidate['id'] ?? 0);
    if ($teacherId <= 0 || $teacherId === (int)$absentId || empty($periods)) {
        return null;
    }

    foreach ($periods as $period) {
        $busy_stmt = $conn->prepare("SELECT id FROM timetable_entries WHERE user_id=? AND day=? AND period=? LIMIT 1");
        $busy_stmt->bind_param("isi", $teacherId, $targetDay, $period);
        $busy_stmt->execute();
        if ($busy_stmt->get_result()->num_rows > 0) {
            return null;
        }

        $relief_busy_stmt = $conn->prepare("SELECT id FROM relief_assignments WHERE teacher_id=? AND date=? AND period=? LIMIT 1");
        $relief_busy_stmt->bind_param("isi", $teacherId, $date, $period);
        $relief_busy_stmt->execute();
        if ($relief_busy_stmt->get_result()->num_rows > 0) {
            return null;
        }
    }

    $subjectMatch = reliefSubjectMatch($subject, $candidate['subject_specialization'] ?? '');

    $prev_room = "";
    $prev_period = min($periods) - 1;
    if ($prev_period > 0) {
        $prev_stmt = $conn->prepare("SELECT classroom_location FROM timetable_entries WHERE user_id=? AND day=? AND period=? LIMIT 1");
        $prev_stmt->bind_param("isi", $teacherId, $targetDay, $prev_period);
        $prev_stmt->execute();
        $prev_result = $prev_stmt->get_result();
        if ($prev_result && $row = $prev_result->fetch_assoc()) {
            $prev_room = $row['classroom_location'];
        }
    }

    $teacherLocation = $prev_room !== ''
        ? parseReliefLocation($prev_room)
        : departmentDefaultReliefLocation($candidate['department'] ?? '');
    $targetLocation = parseReliefLocation($reliefRoom);
    $locationDistance = calculateReliefLocationDistance($teacherLocation, $targetLocation);
    $proximity = reliefLocationCategory($locationDistance);
    $weekBounds = selectedSchoolWeekBounds($date);
    if ($weekBounds === null) {
        error_log('Relief candidate evaluation failed: invalid assignment date.');
        return null;
    }
    [$weekMonday, $weekFriday] = $weekBounds;
    $load_stmt = $conn->prepare("SELECT COUNT(*) FROM relief_assignments WHERE teacher_id=? AND date BETWEEN ? AND ?");
    $load_stmt->bind_param("iss", $teacherId, $weekMonday, $weekFriday);
    $load_stmt->execute();
    $load_count = (int)$load_stmt->get_result()->fetch_row()[0];

    $fuzzy = calculateFuzzySuitability(
        100.0,
        $subjectMatch['value'],
        $locationDistance,
        min(10, $load_count)
    );

    return [
        'id' => $teacherId,
        'name' => $candidate['full_name'],
        'email' => $candidate['email'],
        'sub_match' => $subjectMatch['category'],
        'load' => ($load_count <= 2 ? 'Low' : ($load_count <= 6 ? 'Medium' : 'High')),
        'load_val' => $load_count,
        'proximity' => $proximity,
        'location_distance' => $locationDistance,
        'score' => $fuzzy['score'],
        'fuzzy' => $fuzzy,
    ];
}

function selectedReliefCandidate($conn, $teacherId, $absentId, $absentSession, $targetDay, $date, $periods, $subject, $reliefRoom) {
    if ($teacherId <= 0 || $teacherId === $absentId || empty($periods)) {
        return null;
    }

    $candidate_sql = "SELECT * FROM users WHERE id=? AND LOWER(role)='teacher'";
    $candidate_params = [$teacherId];
    $candidate_types = "i";
    if ($absentSession !== '') {
        $candidate_sql .= " AND session=?";
        $candidate_params[] = $absentSession;
        $candidate_types .= "s";
    }

    $candidate_stmt = $conn->prepare($candidate_sql);
    $candidate_stmt->bind_param($candidate_types, ...$candidate_params);
    $candidate_stmt->execute();
    $candidate = $candidate_stmt->get_result()->fetch_assoc();
    if (!$candidate) {
        return null;
    }

    return evaluateReliefCandidate(
        $conn,
        $candidate,
        $absentId,
        $targetDay,
        $date,
        $periods,
        $subject,
        $reliefRoom
    );
}

function reliefSlotAlreadyAssigned($conn, $date, $className, $periods) {
    foreach ($periods as $period) {
        $stmt = $conn->prepare("SELECT id FROM relief_assignments WHERE date=? AND class_name=? AND period=? LIMIT 1");
        $stmt->bind_param("ssi", $date, $className, $period);
        $stmt->execute();
        if ($stmt->get_result()->num_rows > 0) {
            return true;
        }
    }

    return false;
}

$url_date    = $_GET['date']    ?? '';
$url_class   = $_GET['class']   ?? '';
$url_period  = isset($_GET['period'])  ? (int)$_GET['period']                        : 1;
$url_subject = $_GET['subject'] ?? '';
$url_leave_id = isset($_GET['leave_id']) ? (int)$_GET['leave_id'] : 0;
$target_day  = !empty($url_date) ? date('l', strtotime($url_date)) : "";

$next_period  = $url_period + 1;
$check_stmt = $conn->prepare("SELECT id FROM timetable_entries WHERE class_name=? AND day=? AND period=? AND subject=?");
$check_stmt->bind_param("ssis", $url_class, $target_day, $next_period, $url_subject);
$check_stmt->execute();
$check_block = $check_stmt->get_result();
$is_one_hour = ($check_block->num_rows > 0);
$duration     = $is_one_hour ? 60 : 30;
$periods_to_assign = $is_one_hour ? [$url_period, $next_period] : [$url_period];

$absent_stmt = $conn->prepare("SELECT t.classroom_location, u.full_name, u.id, u.email, u.session FROM timetable_entries t JOIN users u ON t.user_id=u.id WHERE t.class_name=? AND t.period=? AND t.day=? LIMIT 1");
$absent_stmt->bind_param("sis", $url_class, $url_period, $target_day);
$absent_stmt->execute();
$absent_res = $absent_stmt->get_result();
$absent_data  = $absent_res->fetch_assoc();
$absent_name  = $absent_data['full_name']  ?? 'Unknown';
$absent_id    = $absent_data['id']         ?? 0;
$absent_email = $absent_data['email']       ?? '';
$absent_session = $absent_data['session']  ?? '';
$relief_room  = $absent_data['classroom_location'] ?? '';

if (!approvedLeaveMatchesAssignment($conn, $url_leave_id, (int)$absent_id, $url_date)) {
    header("Location: admin_relief.php?error=not_approved");
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['relief_teacher_data'])) {
    requireValidCsrf();
    if (!approvedLeaveMatchesAssignment($conn, $url_leave_id, (int)$absent_id, $url_date)) {
        header("Location: admin_relief.php?error=not_approved");
        exit();
    }

    $emailWarning = false;
    $teacherParts = explode('|', $_POST['relief_teacher_data'], 2);
    $selected_teacher_id = isset($teacherParts[0]) ? (int)$teacherParts[0] : 0;
    $selectedCandidate = selectedReliefCandidate($conn, $selected_teacher_id, (int)$absent_id, $absent_session, $target_day, $url_date, $periods_to_assign, $url_subject, $relief_room);
    if (!$selectedCandidate || reliefSlotAlreadyAssigned($conn, $url_date, $url_class, $periods_to_assign)) {
        header("Location: admin_relief.php?error=invalid_teacher");
        exit();
    }

    $calculated_fuzzy_score = (float)$selectedCandidate['score'];
    $calculated_score = (int)round($calculated_fuzzy_score);
    $conn->begin_transaction();
    $insertOk = true;
    foreach ($periods_to_assign as $p) {
        $slot_stmt = $conn->prepare("SELECT id FROM relief_assignments WHERE date=? AND class_name=? AND period=? LIMIT 1 FOR UPDATE");
        $slot_stmt->bind_param("ssi", $url_date, $url_class, $p);
        $slot_stmt->execute();
        if ($slot_stmt->get_result()->num_rows > 0) {
            $insertOk = false;
            break;
        }

        $stmt = $conn->prepare("INSERT INTO relief_assignments (teacher_id, date, class_name, period, status, score, fuzzy_score) VALUES (?, ?, ?, ?, 'Assigned', ?, ?)");
        $stmt->bind_param("issiid", $selected_teacher_id, $url_date, $url_class, $p, $calculated_score, $calculated_fuzzy_score);
        if (!$stmt->execute()) {
            error_log('Relief assignment insert failed for teacher ID ' . $selected_teacher_id . ': ' . $conn->error);
            $insertOk = false;
            break;
        }
    }

    if (!$insertOk) {
        $conn->rollback();
        header("Location: admin_relief.php?error=invalid_teacher");
        exit();
    }
    $conn->commit();

    if ($selectedCandidate) {
        $ti = ['full_name' => $selectedCandidate['name'], 'email' => $selectedCandidate['email']];
        $time_desc = "P$url_period" . ($is_one_hour ? "-$next_period" : "");
        $time_desc .= " (" . getPeriodTimeRange($url_period) . ($is_one_hour ? " to " . explode(' - ',getPeriodTimeRange($next_period))[1] : "") . ")";

        $email_subject = "New Relief Assignment - " . $url_date . " " . $url_class;
        $email_body = systemEmailTemplate(
            'Relief Assigned',
            "Dear " . $ti['full_name'] . ",\n\nYou have been assigned as a relief teacher.",
            [
                'Status' => 'Assigned',
                'Relief Teacher' => $ti['full_name'],
                'Date' => $url_date,
                'Day' => $target_day,
                'Class' => $url_class,
                'Subject' => $url_subject,
                'Period' => $time_desc,
                'Duration' => $duration . ' minutes',
                'Classroom / Location' => $relief_room !== '' ? $relief_room : '-',
                'Session' => $absent_session !== '' ? $absent_session : '-',
                'Absent Teacher' => $absent_name,
                'Suitability Score' => number_format($calculated_fuzzy_score, 2) . '/100',
            ],
            'View Relief Assignment',
            appBaseUrl() . "/my_relief_assignments.php"
        );
        if (!sendSystemEmail($ti['email'], $email_subject, $email_body)) {
            $emailWarning = true;
        }

        if (!empty($absent_email)) {
            $absent_subject = "Relief Teacher Assigned for Your Class - " . $url_date . " " . $url_class;
            $absent_body = systemEmailTemplate(
                'Relief Assigned',
                "Dear " . $absent_name . ",\n\nA relief teacher has been assigned to cover your class.",
                [
                    'Status' => 'Covered',
                    'Assigned Relief Teacher' => $ti['full_name'],
                    'Date' => $url_date,
                    'Day' => $target_day,
                    'Class' => $url_class,
                    'Subject' => $url_subject,
                    'Period' => $time_desc,
                    'Duration' => $duration . ' minutes',
                    'Classroom / Location' => $relief_room !== '' ? $relief_room : '-',
                    'Session' => $absent_session !== '' ? $absent_session : '-',
                    'Remarks' => 'Your class has been covered by the assigned relief teacher.',
                ],
                'View Leave Status',
                appBaseUrl() . "/my_leave.php"
            );
            if (!sendSystemEmail($absent_email, $absent_subject, $absent_body)) {
                $emailWarning = true;
            }
        } else {
            error_log('Absent teacher relief notification skipped: no email found for absent teacher ID ' . $absent_id . '.');
            $emailWarning = true;
        }
    }
    $redirect = "admin_relief.php?assigned=1";
    if ($emailWarning) {
        $redirect .= "&mail_warning=1";
    }
    header("Location: " . $redirect);
    exit();
}

$candidate_sql = "SELECT * FROM users WHERE LOWER(role)='teacher' AND id != ?";
$candidate_params = [$absent_id];
$candidate_types = "i";
if (!empty($absent_session)) {
    $candidate_sql .= " AND session=?";
    $candidate_params[] = $absent_session;
    $candidate_types .= "s";
}
$candidate_stmt = $conn->prepare($candidate_sql);
$candidate_stmt->bind_param($candidate_types, ...$candidate_params);
$candidate_stmt->execute();
$candidates = $candidate_stmt->get_result();
$ranked_list = [];

while ($teacher = $candidates->fetch_assoc()) {
    $evaluation = evaluateReliefCandidate(
        $conn,
        $teacher,
        (int)$absent_id,
        $target_day,
        $url_date,
        $periods_to_assign,
        $url_subject,
        $relief_room
    );
    if ($evaluation !== null) {
        $ranked_list[] = $evaluation;
    }
}
usort($ranked_list, fn($a,$b) => $b['score'] <=> $a['score']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?= pageHead('Assign Relief') ?>
</head>
<body class="bg-gray-50 font-sans antialiased">

<?php include 'sidebar_admin.php'; ?>

<div class="md:ml-64 p-4 md:p-8 min-h-screen">

    <div class="mb-6">
        <a href="admin_relief.php" class="inline-flex items-center gap-1.5 text-sm text-gray-500 hover:text-gray-700 mb-3 transition-colors">
            <i data-lucide="arrow-left" class="w-4 h-4"></i>Back to Relief Management
        </a>
        <h1 class="text-2xl font-bold text-gray-900">Assign Relief Teacher</h1>
    </div>

    <!-- Assignment Context Card -->
    <div class="bg-white rounded-xl border border-indigo-200 shadow-sm p-5 mb-6">
        <div class="flex items-center gap-2 mb-4">
            <i data-lucide="calendar-clock" class="w-4 h-4 text-indigo-600"></i>
            <h3 class="text-sm font-semibold text-gray-900">
                Relief for <?= $is_one_hour ? "1 Hour Block" : "30 Min Period" ?>
            </h3>
            <?= statusBadge($absent_session ?: 'Morning') ?>
        </div>
        <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
            <div class="bg-indigo-50 border border-indigo-100 px-4 py-3 rounded-xl">
                <p class="text-xs font-semibold text-indigo-500 uppercase tracking-wide mb-1">Class & Location</p>
                <p class="text-sm font-semibold text-gray-900"><?= htmlspecialchars($url_class) ?> <span class="text-gray-400 font-normal">(<?= htmlspecialchars($relief_room) ?>)</span></p>
            </div>
            <div class="bg-indigo-50 border border-indigo-100 px-4 py-3 rounded-xl">
                <p class="text-xs font-semibold text-indigo-500 uppercase tracking-wide mb-1">Subject</p>
                <p class="text-sm font-semibold text-gray-900"><?= htmlspecialchars($url_subject) ?></p>
            </div>
            <div class="bg-indigo-50 border border-indigo-100 px-4 py-3 rounded-xl">
                <p class="text-xs font-semibold text-indigo-500 uppercase tracking-wide mb-1">Time / Period</p>
                <p class="text-sm font-semibold text-gray-900">
                    P<?= $url_period . ($is_one_hour ? "-$next_period" : "") ?>
                    <span class="block text-xs text-indigo-600 font-normal mt-0.5">
                        (<?= getPeriodTimeRange($url_period) ?><?= $is_one_hour ? " to " . explode(' - ',getPeriodTimeRange($next_period))[1] : "" ?>)
                    </span>
                </p>
            </div>
            <div class="bg-red-50 border border-red-100 px-4 py-3 rounded-xl">
                <p class="text-xs font-semibold text-red-500 uppercase tracking-wide mb-1">Absent Teacher</p>
                <p class="text-sm font-semibold text-gray-900"><?= htmlspecialchars($absent_name) ?></p>
            </div>
        </div>
    </div>

    <!-- Ranked Candidates -->
    <div class="flex items-center gap-2 mb-4">
        <i data-lucide="sparkles" class="w-4 h-4 text-amber-500"></i>
        <h3 class="text-sm font-semibold text-gray-900">Recommended Relief Teachers <span class="text-gray-400 font-normal">(<?= htmlspecialchars($absent_session) ?> session only)</span></h3>
    </div>

    <form id="assignReliefForm" method="POST">
        <?= csrfInput() ?>
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <table class="w-full text-left">
                <thead>
                    <tr class="border-b border-gray-200 bg-gray-50/80">
                        <th class="px-5 py-3.5 text-xs font-semibold text-gray-500 uppercase tracking-wide w-12 text-center">Pick</th>
                        <th class="px-5 py-3.5 text-xs font-semibold text-gray-500 uppercase tracking-wide">Teacher</th>
                        <th class="px-5 py-3.5 text-xs font-semibold text-gray-500 uppercase tracking-wide text-center">Subject Match</th>
                        <th class="px-5 py-3.5 text-xs font-semibold text-gray-500 uppercase tracking-wide text-center">Relief Load</th>
                        <th class="px-5 py-3.5 text-xs font-semibold text-gray-500 uppercase tracking-wide text-center">Proximity</th>
                        <th class="px-5 py-3.5 text-xs font-semibold text-gray-500 uppercase tracking-wide">Score</th>
                        <th class="px-5 py-3.5 text-xs font-semibold text-gray-500 uppercase tracking-wide">Today's Schedule</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <?php if (empty($ranked_list)): ?>
                    <tr>
                        <td colspan="7" class="px-5 py-12 text-center">
                            <i data-lucide="users-x" class="w-8 h-8 text-gray-200 mx-auto mb-2"></i>
                            <p class="text-sm font-medium text-gray-500">No available teachers found for this session block.</p>
                        </td>
                    </tr>
                    <?php else: foreach ($ranked_list as $can): ?>
                    <tr class="hover:bg-indigo-50/40 transition-colors cursor-pointer" onclick="document.getElementById('radio_<?= $can['id'] ?>').checked=true">
                        <td class="px-5 py-4 text-center">
                            <input type="radio" id="radio_<?= $can['id'] ?>" name="relief_teacher_data" value="<?= $can['id'] ?>" required
                                   class="w-4 h-4 text-indigo-600 focus:ring-indigo-500">
                        </td>
                        <td class="px-5 py-4">
                            <p class="text-sm font-semibold text-gray-900"><?= htmlspecialchars($can['name']) ?></p>
                        </td>
                        <td class="px-5 py-4 text-center">
                            <?php
                                $subCls = match($can['sub_match']) {
                                    'Match'    => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                                    'Related'  => 'bg-indigo-50 text-indigo-700 border-indigo-200',
                                    default    => 'bg-gray-100 text-gray-500 border-gray-200',
                                };
                            ?>
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold border <?= $subCls ?>"><?= $can['sub_match'] ?></span>
                        </td>
                        <td class="px-5 py-4 text-center">
                            <?php $loadCls = match($can['load']) { 'Low' => 'text-emerald-600', 'Medium' => 'text-amber-600', default => 'text-red-600' }; ?>
                            <span class="text-xs font-bold <?= $loadCls ?>"><?= $can['load'] ?> (<?= $can['load_val'] ?>)</span>
                        </td>
                        <td class="px-5 py-4 text-center">
                            <?php $proxCls = match($can['proximity']) { 'Near' => 'bg-emerald-50 text-emerald-700 border-emerald-200', 'Moderate' => 'bg-amber-50 text-amber-700 border-amber-200', default => 'bg-red-50 text-red-700 border-red-200' }; ?>
                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold border <?= $proxCls ?>"><?= $can['proximity'] ?></span>
                        </td>
                        <td class="px-5 py-4">
                            <div class="flex items-center gap-2">
                                <div class="w-16 bg-gray-200 rounded-full h-1.5">
                                    <div class="bg-indigo-600 h-1.5 rounded-full" style="width:<?= max(0, min(100, $can['score'])) ?>%"></div>
                                </div>
                                <span class="text-sm font-bold text-indigo-600"><?= number_format($can['score'], 2) ?></span>
                            </div>
                        </td>
                        <td class="px-5 py-3">
                            <div class="space-y-1 max-h-28 overflow-y-auto pr-1">
                                <?php
                                $sched_stmt = $conn->prepare("SELECT period, class_name, subject, classroom_location FROM timetable_entries WHERE user_id=? AND day=? ORDER BY period");
                                $sched_stmt->bind_param("is", $can['id'], $target_day);
                                $sched_stmt->execute();
                                $sched = $sched_stmt->get_result();
                                if ($sched->num_rows > 0) {
                                    while ($s = $sched->fetch_assoc()) {
                                        [$block, $floor] = parseClassroomString($s['classroom_location']);
                                        echo "<div class='text-[11px] bg-gray-50 border border-gray-200 text-gray-700 px-2 py-1 rounded-lg flex justify-between items-center gap-2'>";
                                        echo "<span><strong>P" . $s['period'] . "</strong> <span class='text-gray-400'>(" . getPeriodTimeRange($s['period']) . ")</span></span>";
                                        echo "<div class='text-right flex-shrink-0'><span class='font-bold text-indigo-600 block'>" . htmlspecialchars($s['class_name']) . "</span><span class='text-[9px] text-gray-400'>" . htmlspecialchars($block) . "</span></div>";
                                        echo "</div>";
                                    }
                                } else {
                                    echo "<span class='text-xs italic text-gray-400'>No classes today</span>";
                                }
                                ?>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>

        <div class="flex items-center justify-end gap-3 mt-6">
            <a href="admin_relief.php" class="text-sm font-medium text-gray-500 hover:text-gray-700 px-4 py-2 transition-colors">Cancel</a>
            <button type="submit"
                    class="inline-flex items-center gap-2 bg-indigo-600 hover:bg-indigo-700 text-white px-8 py-2.5 rounded-xl text-sm font-bold transition-colors shadow-sm">
                <i data-lucide="check" class="w-4 h-4"></i>Confirm & Assign Relief
            </button>
        </div>
    </form>

</div>

<div id="assignConfirmModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-gray-900/50 px-4">
    <div class="w-full max-w-md rounded-xl bg-white border border-gray-200 shadow-xl">
        <div class="p-5 border-b border-gray-100 flex items-start gap-3">
            <div class="w-10 h-10 rounded-xl bg-indigo-50 flex items-center justify-center flex-shrink-0">
                <i data-lucide="user-check" class="w-5 h-5 text-indigo-600"></i>
            </div>
            <div>
                <h3 class="text-base font-bold text-gray-900">Assign Relief Teacher</h3>
                <p class="text-sm text-gray-500 mt-1">Are you sure you want to assign this relief teacher?</p>
            </div>
        </div>
        <div class="p-4 flex justify-end gap-3">
            <button type="button" id="cancelAssignConfirm" class="px-4 py-2 rounded-lg border border-gray-300 bg-white hover:bg-gray-50 text-sm font-medium text-gray-700 transition-colors">Cancel</button>
            <button type="button" id="confirmAssignRelief" class="inline-flex items-center gap-2 px-4 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold transition-colors">
                <i data-lucide="check" class="w-4 h-4"></i>Confirm Assignment
            </button>
        </div>
    </div>
</div>

<script>
    const assignReliefForm = document.getElementById('assignReliefForm');
    const assignConfirmModal = document.getElementById('assignConfirmModal');
    const cancelAssignConfirm = document.getElementById('cancelAssignConfirm');
    const confirmAssignRelief = document.getElementById('confirmAssignRelief');

    function openAssignConfirmModal() {
        assignConfirmModal.classList.remove('hidden');
        assignConfirmModal.classList.add('flex');
    }

    function closeAssignConfirmModal() {
        assignConfirmModal.classList.add('hidden');
        assignConfirmModal.classList.remove('flex');
    }

    assignReliefForm.addEventListener('submit', function (event) {
        if (assignReliefForm.dataset.confirmed === 'true') return;
        event.preventDefault();
        openAssignConfirmModal();
    });

    cancelAssignConfirm.addEventListener('click', closeAssignConfirmModal);
    assignConfirmModal.addEventListener('click', function (event) {
        if (event.target === assignConfirmModal) closeAssignConfirmModal();
    });
    confirmAssignRelief.addEventListener('click', function () {
        assignReliefForm.dataset.confirmed = 'true';
        assignReliefForm.submit();
    });

    lucide.createIcons();
</script>
</body>
</html>
