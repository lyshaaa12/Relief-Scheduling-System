<?php
include 'db_connect.php';
require_once 'auth_utils.php';
require_once 'ui_components.php';
require_once 'email_utils.php';
require_once 'leave_validation.php';
require_once 'upload_utils.php';
requireRole(['Teacher']);

$user_id = (int)$_SESSION['user_id'];
$user_stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
$user_stmt->bind_param("i", $user_id);
$user_stmt->execute();
$result_user = $user_stmt->get_result();
$user = $result_user->fetch_assoc();

$message = "";
$email_warning = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    requireValidCsrf();
    $leave_type     = $_POST['reason'];
    $reason_details = $_POST['remarks'] ?? '';
    $start_date     = $_POST['start_date'];
    $end_date       = $_POST['end_date'] ?: $start_date;
    $duration_type  = $_POST['duration'];
    $start_time = $end_time = NULL;

    if ($end_date < $start_date) {
        $message = "error:End date cannot be before start date.";
    } elseif ($start_date != $end_date && $duration_type == 'Part of Day') {
        $message = "error:Part of Day is only allowed for single-day leave.";
    } else {
        if ($duration_type == 'Part of Day') {
            $start_time = $_POST['start_time'];
            $end_time   = $_POST['end_time'];
            if ($start_time < "07:00" || $end_time > "14:00" || $start_time > $end_time) {
                $message = "error:Time must be between 7:00 AM and 2:00 PM.";
            }
        }
        if (empty($message)) {
            if (hasOverlappingLeave($conn, $user_id, $start_date, $end_date, $duration_type, $start_time, $end_time)) {
                $message = "error:You already have a leave application for this date/time/period.";
            }
        }
        if (empty($message)) {
            $document_path = NULL;
            $uploadError = '';
            $uploadedPath = saveLeaveDocumentUpload($_FILES['document'] ?? null, $uploadError);
            if ($uploadedPath === false) {
                $message = "error:" . $uploadError;
            } elseif ($uploadedPath !== null) {
                $document_path = $uploadedPath;
            }

            if (empty($message)) {
                $status = 'Pending';
                $stmt = $conn->prepare("INSERT INTO leave_applications (user_id,leave_type,reason_details,start_date,end_date,duration_type,start_time,end_time,document_path,status) VALUES (?,?,?,?,?,?,?,?,?,?)");
                $stmt->bind_param("isssssssss", $user_id, $leave_type, $reason_details, $start_date, $end_date, $duration_type, $start_time, $end_time, $document_path, $status);
                if ($stmt->execute()) {
                    $leave_id = $stmt->insert_id;
                    $time_details = $duration_type === 'Part of Day' ? (($start_time ?? '-') . " to " . ($end_time ?? '-')) : "-";
                    $document_link = $document_path ? appBaseUrl() . "/" . $document_path : "-";
                    $review_link = appBaseUrl() . "/principal_view_leave.php?id=" . $leave_id;

                    $subject = "New Leave Application Pending Approval - " . ($user['full_name'] ?? 'Teacher');
                    $body = systemEmailTemplate(
                        'Submitted',
                        'A teacher has submitted a leave application for your approval.',
                        [
                            'Status' => 'Pending',
                            'Application ID' => $leave_id,
                            'Teacher' => $user['full_name'] ?? 'Unknown',
                            'Teacher ID' => $user['staff_id'] ?? '-',
                            'Department' => $user['department'] ?? '-',
                            'Leave Type' => $leave_type,
                            'Duration Type' => $duration_type,
                            'Start Date' => $start_date,
                            'End Date' => $end_date,
                            'Time' => $time_details,
                            'Reason / Details' => $reason_details !== '' ? $reason_details : '-',
                            'Supporting Document' => $document_link,
                        ],
                        'Review Leave Application',
                        $review_link
                    );
                    $principalEmailSent = sendRoleEmail($conn, 'Principal', $subject, $body);

                    $teacher_subject = "Leave Application Submitted Successfully - " . $start_date;
                    $teacher_body = systemEmailTemplate(
                        'Submitted',
                        "Dear " . ($user['full_name'] ?? 'Teacher') . ",\n\nYour leave application has been submitted successfully and is now pending principal review.",
                        [
                            'Status' => 'Pending',
                            'Application ID' => $leave_id,
                            'Teacher' => $user['full_name'] ?? 'Unknown',
                            'Teacher ID' => $user['staff_id'] ?? '-',
                            'Leave Type' => $leave_type,
                            'Duration Type' => $duration_type,
                            'Start Date' => $start_date,
                            'End Date' => $end_date,
                            'Time' => $time_details,
                            'Reason / Details' => $reason_details !== '' ? $reason_details : '-',
                            'Supporting Document' => $document_link,
                        ],
                        'View Leave Status',
                        appBaseUrl() . "/my_leave.php"
                    );
                    $teacherEmailSent = sendSystemEmail($user['email'] ?? '', $teacher_subject, $teacher_body);

                    if ($principalEmailSent === 0 || !$teacherEmailSent) {
                        $email_warning = "Action completed, but email notification could not be sent. Please check mail settings.";
                    }

                    $message = "success:Leave application submitted successfully.";
                } else {
                    error_log('Leave application insert failed for user ID ' . $user_id . ': ' . $conn->error);
                    $message = "error:Unable to submit leave application right now. Please try again later.";
                }
            }
        }
    }
}

$msg_type = ''; $msg_text = '';
if ($message) { [$msg_type, $msg_text] = explode(':', $message, 2); }
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?= pageHead('Apply Leave') ?>
</head>
<body class="bg-gray-50 font-sans antialiased">

<?php include 'sidebar.php'; ?>

<div class="md:ml-64 p-4 md:p-8 min-h-screen">

    <div class="max-w-2xl mx-auto">

        <div class="mb-6">
            <a href="my_leave.php" class="inline-flex items-center gap-1.5 text-sm text-gray-500 hover:text-gray-700 mb-3 transition-colors">
                <i data-lucide="arrow-left" class="w-4 h-4"></i>Back to My Leave
            </a>
            <h1 class="text-2xl font-bold text-gray-900">Apply for Leave</h1>
            <p class="text-sm text-gray-500 mt-0.5">Submit a new leave application for review.</p>
        </div>

        <?php if ($msg_type === 'success'): ?>
        <div class="flex items-center gap-3 bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-3 rounded-xl text-sm mb-5">
            <i data-lucide="check-circle" class="w-4 h-4 text-emerald-600 flex-shrink-0"></i><?= htmlspecialchars($msg_text) ?>
        </div>
        <?php elseif ($msg_type === 'error'): ?>
        <div class="flex items-center gap-3 bg-red-50 border border-red-200 text-red-800 px-4 py-3 rounded-xl text-sm mb-5">
            <i data-lucide="alert-circle" class="w-4 h-4 text-red-500 flex-shrink-0"></i><?= htmlspecialchars($msg_text) ?>
        </div>
        <?php endif; ?>

        <?php if ($email_warning): ?>
        <div class="flex items-center gap-3 bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 rounded-xl text-sm mb-5">
            <i data-lucide="alert-triangle" class="w-4 h-4 text-amber-600 flex-shrink-0"></i><?= htmlspecialchars($email_warning) ?>
        </div>
        <?php endif; ?>

        <div id="formValidationMessage" class="hidden items-center gap-3 bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 rounded-xl text-sm mb-5">
            <i data-lucide="alert-triangle" class="w-4 h-4 text-amber-600 flex-shrink-0"></i>
            <span id="formValidationText"></span>
        </div>

        <form id="leaveApplicationForm" method="POST" enctype="multipart/form-data">
            <?= csrfInput() ?>

            <!-- Teacher Info -->
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 mb-4">
                <h3 class="text-sm font-semibold text-gray-900 mb-4 pb-3 border-b border-gray-100">Applicant Information</h3>
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Teacher Name</label>
                        <input type="text" value="<?= htmlspecialchars($user['full_name']) ?>" readonly
                               class="w-full h-9 border border-gray-200 rounded-lg px-3 text-sm bg-gray-50 text-gray-500 cursor-not-allowed">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">Teacher ID</label>
                        <input type="text" value="<?= htmlspecialchars($user['staff_id']) ?>" readonly
                               class="w-full h-9 border border-gray-200 rounded-lg px-3 text-sm bg-gray-50 text-gray-500 cursor-not-allowed">
                    </div>
                </div>
            </div>

            <!-- Leave Details -->
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 mb-4">
                <h3 class="text-sm font-semibold text-gray-900 mb-4 pb-3 border-b border-gray-100">Leave Details</h3>

                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Reason for Absence <span class="text-red-500">*</span></label>
                    <select id="reason" name="reason" required onchange="toggleRemarks()"
                            class="w-full h-10 border border-gray-300 rounded-lg px-3 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent bg-white">
                        <option value="">Select reason...</option>
                        <option value="Medical Leave">Medical Leave</option>
                        <option value="Emergency Leave">Emergency Leave</option>
                        <option value="Meeting">Meeting</option>
                        <option value="Seminar">Seminar</option>
                        <option value="MSSD / MSSJ / MSSM">MSSD / MSSJ / MSSM</option>
                        <option value="Others">Others</option>
                    </select>
                </div>

                <div id="remarksField" class="mb-4 hidden">
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Specify Reason <span class="text-red-500">*</span></label>
                    <textarea name="remarks" id="remarksInput" rows="2"
                              class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent resize-none"></textarea>
                </div>

                <div class="grid grid-cols-2 gap-4 mb-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1.5">Start Date <span class="text-red-500">*</span></label>
                        <input type="date" id="start_date" name="start_date" required onchange="handleDateChange()"
                               class="w-full h-10 border border-gray-300 rounded-lg px-3 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent bg-white">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1.5">End Date <span class="text-red-500">*</span></label>
                        <input type="date" id="end_date" name="end_date" required onchange="handleDateChange()"
                               class="w-full h-10 border border-gray-300 rounded-lg px-3 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent bg-white">
                    </div>
                </div>

                <div class="mb-4">
                    <label class="block text-sm font-medium text-gray-700 mb-2">Duration <span class="text-red-500">*</span></label>
                    <div class="flex gap-5">
                        <label class="flex items-center gap-2 cursor-pointer text-sm text-gray-700">
                            <input type="radio" id="fullDayRadio" name="duration" value="Full Day" checked onclick="toggleTime(false)"
                                   class="text-indigo-600 focus:ring-indigo-500">Full Day
                        </label>
                        <label class="flex items-center gap-2 cursor-pointer text-sm text-gray-700">
                            <input type="radio" id="partDayRadio" name="duration" value="Part of Day" onclick="toggleTime(true)"
                                   class="text-indigo-600 focus:ring-indigo-500">Part of Day
                        </label>
                    </div>
                    <p id="partDayWarning" class="text-xs text-red-500 mt-1 hidden">Part of Day is not available for multi-day leave.</p>
                </div>

                <div id="timeField" class="hidden grid-cols-2 gap-4 mb-4 bg-amber-50 border border-amber-200 p-4 rounded-xl">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1.5">Start Time <span class="text-red-500">*</span> <span class="text-xs text-gray-400">(7am-2pm)</span></label>
                        <input type="time" id="start_time" name="start_time" min="07:00" max="14:00" onchange="validateTimeRange(this)"
                               class="w-full h-10 border border-gray-300 rounded-lg px-3 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 bg-white">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1.5">End Time <span class="text-red-500">*</span> <span class="text-xs text-gray-400">(7am-2pm)</span></label>
                        <input type="time" id="end_time" name="end_time" min="07:00" max="14:00" onchange="validateTimeRange(this)"
                               class="w-full h-10 border border-gray-300 rounded-lg px-3 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 bg-white">
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Upload Document <span class="text-xs text-gray-400">(Optional)</span></label>
                    <input type="file" name="document" accept=".pdf,.jpg,.png"
                           class="block w-full text-sm text-gray-500 file:mr-3 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-sm file:font-medium file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100 cursor-pointer">
                </div>
            </div>

            <!-- Actions -->
            <div class="flex items-center justify-end gap-3">
                <a href="my_leave.php" class="inline-flex items-center gap-2 bg-white border border-gray-300 hover:bg-gray-50 text-gray-700 px-5 py-2.5 rounded-lg text-sm font-medium transition-colors">
                    Cancel
                </a>
                <button type="submit" class="inline-flex items-center gap-2 bg-indigo-600 hover:bg-indigo-700 text-white px-5 py-2.5 rounded-lg text-sm font-medium transition-colors shadow-sm">
                    <i data-lucide="send" class="w-4 h-4"></i>Submit Application
                </button>
            </div>
        </form>
    </div>
</div>

<div id="submitConfirmModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-gray-900/50 px-4">
    <div class="w-full max-w-md rounded-xl bg-white border border-gray-200 shadow-xl">
        <div class="p-5 border-b border-gray-100 flex items-start gap-3">
            <div class="w-10 h-10 rounded-xl bg-indigo-50 flex items-center justify-center flex-shrink-0">
                <i data-lucide="send" class="w-5 h-5 text-indigo-600"></i>
            </div>
            <div>
                <h3 class="text-base font-bold text-gray-900">Submit Leave Application</h3>
                <p class="text-sm text-gray-500 mt-1">Are you sure you want to submit this leave application?</p>
            </div>
        </div>
        <div class="p-4 flex justify-end gap-3">
            <button type="button" id="cancelSubmitConfirm" class="px-4 py-2 rounded-lg border border-gray-300 bg-white hover:bg-gray-50 text-sm font-medium text-gray-700 transition-colors">Cancel</button>
            <button type="button" id="confirmSubmitLeave" class="inline-flex items-center gap-2 px-4 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold transition-colors">
                <i data-lucide="check" class="w-4 h-4"></i>Confirm Submit
            </button>
        </div>
    </div>
</div>

<script>
    const leaveApplicationForm = document.getElementById('leaveApplicationForm');
    const submitConfirmModal = document.getElementById('submitConfirmModal');
    const cancelSubmitConfirm = document.getElementById('cancelSubmitConfirm');
    const confirmSubmitLeave = document.getElementById('confirmSubmitLeave');

    function openSubmitConfirmModal() {
        submitConfirmModal.classList.remove('hidden');
        submitConfirmModal.classList.add('flex');
    }

    function closeSubmitConfirmModal() {
        submitConfirmModal.classList.add('hidden');
        submitConfirmModal.classList.remove('flex');
    }

    leaveApplicationForm.addEventListener('submit', function (event) {
        if (leaveApplicationForm.dataset.confirmed === 'true') return;
        event.preventDefault();
        openSubmitConfirmModal();
    });

    cancelSubmitConfirm.addEventListener('click', closeSubmitConfirmModal);
    submitConfirmModal.addEventListener('click', function (event) {
        if (event.target === submitConfirmModal) closeSubmitConfirmModal();
    });
    confirmSubmitLeave.addEventListener('click', function () {
        leaveApplicationForm.dataset.confirmed = 'true';
        leaveApplicationForm.submit();
    });

    const today = new Date().toISOString().split('T')[0];
    document.getElementById("start_date").setAttribute('min', today);
    document.getElementById("end_date").setAttribute('min', today);

    function showValidationMessage(message) {
        const box = document.getElementById('formValidationMessage');
        document.getElementById('formValidationText').textContent = message;
        box.classList.remove('hidden');
        box.classList.add('flex');
        lucide.createIcons();
    }

    function toggleRemarks() {
        const reason = document.getElementById('reason').value;
        const div = document.getElementById('remarksField');
        const input = document.getElementById('remarksInput');
        if (reason === 'Others') { div.classList.remove('hidden'); input.required = true; }
        else { div.classList.add('hidden'); input.required = false; }
    }

    function handleDateChange() {
        const s = document.getElementById("start_date");
        const e = document.getElementById("end_date");
        if (s.value) {
            e.setAttribute('min', s.value);
            if (e.value && e.value < s.value) e.value = s.value;
        }
        if (s.value && e.value) {
            const multiday = s.value !== e.value;
            document.getElementById("partDayRadio").disabled = multiday;
            document.getElementById("partDayWarning").classList.toggle('hidden', !multiday);
            if (multiday) { document.getElementById("fullDayRadio").checked = true; toggleTime(false); }
        }
        [s, e].forEach(inp => {
            if (!inp.value) return;
            const d = new Date(inp.value).getDay();
            if (d === 0 || d === 6) {
                showValidationMessage("Weekends are not allowed. Please choose a weekday.");
                inp.value = "";
            }
        });
    }

    function toggleTime(show) {
        const div = document.getElementById('timeField');
        const inputs = div.getElementsByTagName('input');
        if (show) { div.classList.remove('hidden'); div.classList.add('grid'); for (let i of inputs) i.required = true; }
        else { div.classList.add('hidden'); div.classList.remove('grid'); for (let i of inputs) { i.required = false; i.value = ''; } }
    }

    function validateTimeRange(input) {
        if (!input.value) return;
        if (input.value < "07:00" || input.value > "14:00") {
            showValidationMessage("Please choose a time between 7:00 AM and 2:00 PM.");
            input.value = "";
        }
    }

    lucide.createIcons();
</script>
</body>
</html>
