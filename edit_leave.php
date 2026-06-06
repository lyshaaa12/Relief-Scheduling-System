<?php
require 'db_connect.php';
require_once 'auth_utils.php';
require_once 'ui_components.php';
require_once 'leave_validation.php';
require_once 'upload_utils.php';

requireRole(['Teacher']);

$error = "";
$user_id = (int)$_SESSION['user_id'];

if (isset($_GET['id'])) {
    $leave_id = (int)$_GET['id'];
    $stmt = $conn->prepare("SELECT la.*, u.full_name, u.staff_id FROM leave_applications la JOIN users u ON la.user_id=u.id WHERE la.id=? AND la.user_id=? AND la.status='Pending'");
    $stmt->bind_param("ii", $leave_id, $user_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result->num_rows == 1) {
        $row = $result->fetch_assoc();
        $current_category = $row['leave_type'];
        $current_details  = $row['reason_details'];
        $current_duration = $row['duration_type'];
        $current_start_time = $row['start_time'];
        $current_end_time   = $row['end_time'];
    } else {
        header("Location: my_leave.php"); exit();
    }
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    requireValidCsrf();
    $id             = (int)$_POST['leave_id'];
    $start_date     = $_POST['start_date'];
    $end_date       = $_POST['end_date'];
    $leave_cat      = $_POST['leave_category_input'] ?? '';
    $reason_details = $_POST['reason_details_input'] ?? '';
    $duration       = $_POST['duration_input'] ?? 'Full Day';
    $start_time     = ($duration == 'Part of Day') ? $_POST['start_time'] : NULL;
    $end_time       = ($duration == 'Part of Day') ? $_POST['end_time']   : NULL;

    if ($end_date < $start_date)                                                        $error = "End date cannot be before start date.";
    elseif ($start_date != $end_date && $duration == 'Part of Day')                     $error = "Part of Day is only allowed for single-day leave.";
    elseif ($duration == 'Part of Day' && ($start_time < "07:00" || $end_time > "14:00" || $start_time > $end_time)) $error = "Time must be between 7:00 AM and 2:00 PM.";
    elseif (empty($leave_cat))                                                          $error = "Please select a reason.";
    elseif ($leave_cat === "Others" && empty(trim($reason_details)))                    $error = "Please specify the details for 'Others'.";
    elseif (hasOverlappingLeave($conn, $user_id, $start_date, $end_date, $duration, $start_time, $end_time, $id)) $error = "You already have a leave application for this date/time/period.";
    else {
        $file_path = $row['document_path'];
        $uploadError = '';
        $uploadedPath = saveLeaveDocumentUpload($_FILES['document'] ?? null, $uploadError);
        if ($uploadedPath === false) {
            $error = $uploadError;
        } elseif ($uploadedPath !== null) {
            $file_path = $uploadedPath;
        }

        if (empty($error)) {
            $stmt = $conn->prepare("UPDATE leave_applications SET start_date=?,end_date=?,leave_type=?,reason_details=?,duration_type=?,start_time=?,end_time=?,document_path=? WHERE id=? AND user_id=? AND status='Pending'");
            $stmt->bind_param("ssssssssii", $start_date, $end_date, $leave_cat, $reason_details, $duration, $start_time, $end_time, $file_path, $id, $user_id);
            if ($stmt->execute()) { header("Location: my_leave.php"); exit(); }
            else $error = "Update failed. Please try again.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?= pageHead('Edit Leave Application') ?>
</head>
<body class="bg-gray-50 font-sans antialiased">

<?php include 'sidebar.php'; ?>

<div class="md:ml-64 p-4 md:p-8 min-h-screen">
    <div class="max-w-2xl mx-auto">

        <div class="mb-6">
            <a href="my_leave.php" class="inline-flex items-center gap-1.5 text-sm text-gray-500 hover:text-gray-700 mb-3 transition-colors">
                <i data-lucide="arrow-left" class="w-4 h-4"></i>Back to My Leave
            </a>
            <h1 class="text-2xl font-bold text-gray-900">Edit Leave Application</h1>
            <p class="text-sm text-gray-500 mt-0.5">Only pending applications can be edited.</p>
        </div>

        <?php if ($error): ?>
        <div class="flex items-center gap-3 bg-red-50 border border-red-200 text-red-800 px-4 py-3 rounded-xl text-sm mb-5">
            <i data-lucide="alert-circle" class="w-4 h-4 text-red-500 flex-shrink-0"></i><?= htmlspecialchars($error) ?>
        </div>
        <?php endif; ?>
        <div id="formValidationMessage" class="hidden items-center gap-3 bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 rounded-xl text-sm mb-5">
            <i data-lucide="alert-triangle" class="w-4 h-4 text-amber-600 flex-shrink-0"></i>
            <span id="formValidationText"></span>
        </div>

        <form action="" method="POST" enctype="multipart/form-data">
            <?= csrfInput() ?>
            <input type="hidden" name="leave_id" value="<?= $row['id'] ?>">

            <!-- Applicant Info -->
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 mb-4">
                <h3 class="text-sm font-semibold text-gray-900 mb-4 pb-3 border-b border-gray-100">Applicant Information</h3>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Teacher Name</label>
                        <input type="text" value="<?= htmlspecialchars($row['full_name']) ?>" readonly
                               class="w-full h-9 border border-gray-200 rounded-lg px-3 text-sm bg-gray-50 text-gray-500 cursor-not-allowed">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Teacher ID</label>
                        <input type="text" value="<?= htmlspecialchars($row['staff_id']) ?>" readonly
                               class="w-full h-9 border border-gray-200 rounded-lg px-3 text-sm bg-gray-50 text-gray-500 cursor-not-allowed">
                    </div>
                </div>
            </div>

            <!-- Leave Details -->
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 mb-4">
                <h3 class="text-sm font-semibold text-gray-900 mb-4 pb-3 border-b border-gray-100">Leave Details</h3>

                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Reason Category <span class="text-red-500">*</span></label>
                    <select id="leave_category_input" name="leave_category_input" required onchange="toggleReasonField()"
                            class="w-full h-10 border border-gray-300 rounded-lg px-3 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent bg-white">
                        <option value="" <?= $current_category=='' ? 'selected':'' ?>>Select reason</option>
                        <option value="Medical Leave"      <?= $current_category=='Medical Leave'      ? 'selected':'' ?>>Medical Leave</option>
                        <option value="Emergency Leave"    <?= $current_category=='Emergency Leave'    ? 'selected':'' ?>>Emergency Leave</option>
                        <option value="Meeting"            <?= $current_category=='Meeting'            ? 'selected':'' ?>>Meeting</option>
                        <option value="Seminar"            <?= $current_category=='Seminar'            ? 'selected':'' ?>>Seminar</option>
                        <option value="MSSD / MSSJ / MSSM" <?= $current_category=='MSSD / MSSJ / MSSM' ? 'selected':'' ?>>MSSD / MSSJ / MSSM</option>
                        <option value="Others"             <?= $current_category=='Others'             ? 'selected':'' ?>>Others</option>
                    </select>
                    <div id="other_reason_container" class="<?= $current_category==='Others' ? 'mt-3' : 'hidden mt-3' ?>">
                        <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Specify Reason</label>
                        <textarea name="reason_details_input" id="reason_details_input" rows="2"
                                  class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 resize-none"
                                  placeholder="Type specific reason..."><?= htmlspecialchars($current_details) ?></textarea>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-4 mb-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1.5">Start Date <span class="text-red-500">*</span></label>
                        <input type="date" id="start_date" name="start_date" required value="<?= $row['start_date'] ?>" onchange="handleDateChange()"
                               class="w-full h-10 border border-gray-300 rounded-lg px-3 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 bg-white">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1.5">End Date <span class="text-red-500">*</span></label>
                        <input type="date" id="end_date" name="end_date" required value="<?= $row['end_date'] ?>" onchange="handleDateChange()"
                               class="w-full h-10 border border-gray-300 rounded-lg px-3 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 bg-white">
                    </div>
                </div>

                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-2">Duration <span class="text-red-500">*</span></label>
                    <div class="flex gap-5">
                        <label class="flex items-center gap-2 cursor-pointer text-sm text-gray-700">
                            <input type="radio" id="fullDayRadio" name="duration_input" value="Full Day" onclick="toggleTime(false)"
                                   class="text-indigo-600 focus:ring-indigo-500" <?= ($current_duration!='Part of Day') ? 'checked':'' ?>>Full Day
                        </label>
                        <label class="flex items-center gap-2 cursor-pointer text-sm text-gray-700">
                            <input type="radio" id="partDayRadio" name="duration_input" value="Part of Day" onclick="toggleTime(true)"
                                   class="text-indigo-600 focus:ring-indigo-500" <?= ($current_duration=='Part of Day') ? 'checked':'' ?>>Part of Day
                        </label>
                    </div>
                    <p id="partDayWarning" class="text-xs text-red-500 mt-1 hidden">Part of Day is not available for multi-day leave.</p>
                </div>

                <div id="timeField" class="<?= $current_duration=='Part of Day' ? 'grid' : 'hidden' ?> grid-cols-2 gap-4 mb-4 bg-amber-50 border border-amber-200 p-4 rounded-xl">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1.5">Start Time <span class="text-red-500">*</span></label>
                        <input type="time" name="start_time" min="07:00" max="14:00" value="<?= $current_start_time ?>" onchange="validateTimeRange(this)"
                               class="w-full h-10 border border-gray-300 rounded-lg px-3 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 bg-white">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1.5">End Time <span class="text-red-500">*</span></label>
                        <input type="time" name="end_time" min="07:00" max="14:00" value="<?= $current_end_time ?>" onchange="validateTimeRange(this)"
                               class="w-full h-10 border border-gray-300 rounded-lg px-3 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 bg-white">
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Upload Document <span class="text-xs text-gray-400">(Optional)</span></label>
                    <?php if (!empty($row['document_path'])): ?>
                    <div class="flex items-center gap-2 text-xs text-indigo-600 bg-indigo-50 border border-indigo-200 px-3 py-2 rounded-lg mb-2 w-fit">
                        <i data-lucide="file-text" class="w-3.5 h-3.5"></i>Current: <?= basename($row['document_path']) ?>
                    </div>
                    <?php endif; ?>
                    <input type="file" name="document"
                           class="block w-full text-sm text-gray-500 file:mr-3 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-medium file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100 cursor-pointer">
                </div>
            </div>

            <!-- Actions -->
            <div class="flex items-center justify-end gap-3">
                <a href="my_leave.php" class="inline-flex items-center gap-2 bg-white border border-gray-300 hover:bg-gray-50 text-gray-700 px-5 py-2.5 rounded-lg text-sm font-medium transition-colors">Cancel</a>
                <button type="submit" class="inline-flex items-center gap-2 bg-indigo-600 hover:bg-indigo-700 text-white px-5 py-2.5 rounded-lg text-sm font-medium transition-colors shadow-sm">
                    <i data-lucide="save" class="w-4 h-4"></i>Save Changes
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    function toggleReasonField() {
        const val = document.getElementById("leave_category_input").value;
        const c   = document.getElementById("other_reason_container");
        const t   = document.getElementById("reason_details_input");
        if (val === "Others") { c.classList.remove("hidden"); t.required = true; }
        else { c.classList.add("hidden"); t.required = false; }
    }
    function handleDateChange() {
        const s = document.getElementById("start_date"), e = document.getElementById("end_date");
        if (s.value) { e.setAttribute('min', s.value); if (e.value && e.value < s.value) e.value = s.value; }
        if (s.value && e.value) {
            const m = s.value !== e.value;
            document.getElementById("partDayRadio").disabled = m;
            document.getElementById("partDayWarning").classList.toggle('hidden', !m);
            if (m) { document.getElementById("fullDayRadio").checked = true; toggleTime(false); }
        }
    }
    function toggleTime(show) {
        const div = document.getElementById('timeField');
        const inputs = div.getElementsByTagName('input');
        if (show) { div.classList.remove('hidden'); div.classList.add('grid'); for (let i of inputs) i.required = true; }
        else { div.classList.add('hidden'); div.classList.remove('grid'); for (let i of inputs) i.required = false; }
    }
    function validateTimeRange(input) {
        if (!input.value) return;
        if (input.value < "07:00" || input.value > "14:00") {
            const box = document.getElementById('formValidationMessage');
            document.getElementById('formValidationText').textContent = "Please choose between 7:00 AM and 2:00 PM.";
            box.classList.remove('hidden');
            box.classList.add('flex');
            input.value = "";
            lucide.createIcons();
        }
    }
    window.onload = function() { toggleReasonField(); handleDateChange(); };
    lucide.createIcons();
</script>
</body>
</html>
