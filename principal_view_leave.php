<?php
require 'db_connect.php';
require_once 'auth_utils.php';
require_once 'ui_components.php';
require_once 'email_utils.php';
requireRole(['Principal']);

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf();
    $status  = $_POST['status'] ?? '';
    $comment = trim($_POST['principal_comment'] ?? '');
    if (!in_array($status, ['Approved', 'Rejected'], true)) {
        header("Location: principal_view_leave.php?id=" . $id . "&error=invalid_status");
        exit();
    }

    $emailWarning = false;
    $pendingStatus = 'Pending';
    $stmt = $conn->prepare("UPDATE leave_applications SET status=?, principal_comment=? WHERE id=? AND status=?");
    $stmt->bind_param("ssis", $status, $comment, $id, $pendingStatus);
    if ($stmt->execute()) {
        if ($stmt->affected_rows === 0) {
            header("Location: principal_view_leave.php?id=" . $id . "&error=already_processed");
            exit();
        }

        $leave_stmt = $conn->prepare("SELECT la.*, u.full_name, u.email, u.staff_id FROM leave_applications la JOIN users u ON la.user_id = u.id WHERE la.id = ?");
        $leave_stmt->bind_param("i", $id);
        $leave_stmt->execute();
        $leave_info = $leave_stmt->get_result()->fetch_assoc();

        if ($leave_info) {
            $time_details = "-";
            if (($leave_info['duration_type'] ?? '') === 'Part of Day') {
                $time_details = ($leave_info['start_time'] ?? '-') . " to " . ($leave_info['end_time'] ?? '-');
            }

            $teacher_subject = "Leave Application " . $status . " - " . $leave_info['start_date'];
            $teacher_body = systemEmailTemplate(
                $status,
                "Dear " . $leave_info['full_name'] . ",\n\nYour leave application has been " . strtolower($status) . ".",
                [
                    'Status' => $status,
                    'Teacher' => $leave_info['full_name'],
                    'Teacher ID' => $leave_info['staff_id'] ?? '-',
                    'Leave Type' => $leave_info['leave_type'] ?? '-',
                    'Duration Type' => $leave_info['duration_type'] ?? '-',
                    'Start Date' => $leave_info['start_date'] ?? '-',
                    'End Date' => $leave_info['end_date'] ?? '-',
                    'Time' => $time_details,
                    'Reason / Details' => ($leave_info['reason_details'] ?? '') !== '' ? $leave_info['reason_details'] : '-',
                    'Supporting Document' => ($leave_info['document_path'] ?? '') !== '' ? appBaseUrl() . "/" . $leave_info['document_path'] : '-',
                    'Principal Remark' => $comment !== '' ? $comment : '-',
                ],
                'View Leave Status',
                appBaseUrl() . "/my_leave.php"
            );
            if (!sendSystemEmail($leave_info['email'], $teacher_subject, $teacher_body)) {
                $emailWarning = true;
            }

            if ($status === 'Approved') {
                $admin_link = appBaseUrl() . "/admin_relief.php?start_date=" . urlencode($leave_info['start_date']) . "&end_date=" . urlencode($leave_info['end_date']) . "&status=pending";
                $admin_subject = "Approved Leave Requires Relief Assignment - " . $leave_info['full_name'];
                $admin_body = systemEmailTemplate(
                    'Approved',
                    'A leave application has been approved. Please assign relief teacher(s) for the absent teacher if there are affected classes.',
                    [
                        'Status' => 'Approved',
                        'Application ID' => $leave_info['id'] ?? $id,
                        'Absent Teacher' => $leave_info['full_name'],
                        'Teacher ID' => $leave_info['staff_id'] ?? '-',
                        'Leave Type' => $leave_info['leave_type'] ?? '-',
                        'Duration Type' => $leave_info['duration_type'] ?? '-',
                        'Start Date' => $leave_info['start_date'] ?? '-',
                        'End Date' => $leave_info['end_date'] ?? '-',
                        'Time' => $time_details,
                        'Reason / Details' => ($leave_info['reason_details'] ?? '') !== '' ? $leave_info['reason_details'] : '-',
                        'Supporting Document' => ($leave_info['document_path'] ?? '') !== '' ? appBaseUrl() . "/" . $leave_info['document_path'] : '-',
                        'Principal Remark' => $comment !== '' ? $comment : '-',
                    ],
                    'Assign Relief Teacher',
                    $admin_link
                );
                if (sendRoleEmail($conn, 'Admin', $admin_subject, $admin_body) === 0) {
                    $emailWarning = true;
                }
            }
        }

        $resultStatus = strtolower($status) === 'approved' ? 'approved' : 'rejected';
        $redirect = "principal_leaves.php?updated=" . $resultStatus;
        if ($emailWarning) {
            $redirect .= "&mail_warning=1";
        }
        header("Location: " . $redirect); exit();
    }
}

$view_stmt = $conn->prepare("SELECT la.*, u.full_name, u.email, u.staff_id, u.department, u.subject_specialization
        FROM leave_applications la JOIN users u ON la.user_id=u.id WHERE la.id=?");
$view_stmt->bind_param("i", $id);
$view_stmt->execute();
$row = $view_stmt->get_result()->fetch_assoc();
if (!$row) {
    header("Location: principal_leaves.php");
    exit();
}

$initial = strtoupper(mb_substr($row['full_name'], 0, 1));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?= pageHead('Review Leave Application') ?>
</head>
<body class="bg-gray-50 font-sans antialiased">

<?php include 'sidebar_principal.php'; ?>

<div class="md:ml-64 p-4 md:p-8 min-h-screen">

    <div class="max-w-3xl mx-auto">

        <div class="mb-6">
            <a href="javascript:history.back()" class="inline-flex items-center gap-1.5 text-sm text-gray-500 hover:text-gray-700 mb-3 transition-colors">
                <i data-lucide="arrow-left" class="w-4 h-4"></i>Back to List
            </a>
            <h1 class="text-2xl font-bold text-gray-900">Review Leave Application</h1>
        </div>

        <?php if (($_GET['error'] ?? '') === 'invalid_status'): ?>
        <div class="flex items-center gap-3 bg-red-50 border border-red-200 text-red-800 px-4 py-3 rounded-xl text-sm mb-5">
            <i data-lucide="alert-circle" class="w-4 h-4 text-red-500 flex-shrink-0"></i>Invalid leave status.
        </div>
        <?php elseif (($_GET['error'] ?? '') === 'already_processed'): ?>
        <div class="flex items-center gap-3 bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 rounded-xl text-sm mb-5">
            <i data-lucide="alert-triangle" class="w-4 h-4 text-amber-600 flex-shrink-0"></i>This leave application has already been processed.
        </div>
        <?php endif; ?>

        <!-- Teacher Header Card -->
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 mb-5 flex items-center justify-between gap-4 flex-wrap">
            <div class="flex items-center gap-4">
                <div class="w-12 h-12 rounded-xl bg-indigo-600 flex items-center justify-center text-white text-lg font-bold flex-shrink-0">
                    <?= $initial ?>
                </div>
                <div>
                    <h2 class="text-base font-bold text-gray-900"><?= htmlspecialchars($row['full_name']) ?></h2>
                    <p class="text-sm text-gray-500"><?= htmlspecialchars($row['department']) ?> &bull; Teacher ID: <?= htmlspecialchars($row['staff_id']) ?></p>
                </div>
            </div>
            <?= statusBadge($row['status']) ?>
        </div>

        <!-- Leave Details -->
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5 mb-5">
            <h3 class="text-sm font-semibold text-gray-900 mb-4 pb-3 border-b border-gray-100">Leave Information</h3>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                <div>
                    <p class="text-xs font-semibold text-gray-400 uppercase tracking-wide mb-1">Leave Type</p>
                    <p class="text-sm font-medium text-gray-900"><?= htmlspecialchars($row['leave_type']) ?></p>
                </div>
                <div>
                    <p class="text-xs font-semibold text-gray-400 uppercase tracking-wide mb-1">Duration Type</p>
                    <p class="text-sm font-medium text-gray-900"><?= htmlspecialchars($row['duration_type'] ?? '-') ?></p>
                </div>
                <div>
                    <p class="text-xs font-semibold text-gray-400 uppercase tracking-wide mb-1">Start Date</p>
                    <p class="text-sm font-medium text-gray-900"><?= fmtDate($row['start_date']) ?></p>
                </div>
                <div>
                    <p class="text-xs font-semibold text-gray-400 uppercase tracking-wide mb-1">End Date</p>
                    <p class="text-sm font-medium text-gray-900"><?= fmtDate($row['end_date']) ?></p>
                </div>
                <?php if ($row['leave_type'] === 'Others' && !empty($row['reason_details'])): ?>
                <div class="md:col-span-2">
                    <p class="text-xs font-semibold text-gray-400 uppercase tracking-wide mb-1">Reason for Absence</p>
                    <div class="text-sm text-gray-700 bg-gray-50 px-3 py-2.5 rounded-xl border border-gray-100">
                        <?= nl2br(htmlspecialchars($row['reason_details'])) ?>
                    </div>
                </div>
                <?php endif; ?>
                <div class="md:col-span-2">
                    <p class="text-xs font-semibold text-gray-400 uppercase tracking-wide mb-2">Supporting Document</p>
                    <?php if (!empty($row['document_path'])): ?>
                    <a href="<?= htmlspecialchars($row['document_path']) ?>" target="_blank"
                       class="inline-flex items-center gap-3 px-4 py-2.5 rounded-xl border border-gray-200 hover:border-indigo-300 hover:bg-indigo-50 transition-all group">
                        <div class="w-8 h-8 bg-red-50 rounded-lg flex items-center justify-center flex-shrink-0">
                            <i data-lucide="file-text" class="w-4 h-4 text-red-500"></i>
                        </div>
                        <div>
                            <p class="text-sm font-medium text-gray-800 group-hover:text-indigo-700 transition-colors">Attached Document</p>
                            <p class="text-xs text-gray-400">Click to view file</p>
                        </div>
                    </a>
                    <?php else: ?>
                    <p class="text-sm text-gray-400 italic flex items-center gap-1.5">
                        <i data-lucide="file-x" class="w-4 h-4"></i>No document attached.
                    </p>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Principal Action / Already Processed -->
        <?php if ($row['status'] === 'Pending'): ?>
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
            <h3 class="text-sm font-semibold text-gray-900 mb-4 pb-3 border-b border-gray-100 flex items-center gap-2">
                <i data-lucide="pen-line" class="w-4 h-4 text-gray-500"></i>Principal's Action
            </h3>
            <form id="principalActionForm" method="POST">
                <?= csrfInput() ?>
                <div class="mb-5">
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Remarks <span class="text-xs text-gray-400">(Optional)</span></label>
                    <textarea name="principal_comment" rows="3" placeholder="Enter reason for approval or rejection..."
                              class="w-full border border-gray-300 rounded-xl px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:border-transparent resize-none"></textarea>
                </div>
                <div class="flex gap-3">
                    <button type="submit" name="status" value="Approved" data-confirm-message="Are you sure you want to approve this leave application?"
                            class="flex-1 inline-flex items-center justify-center gap-2 bg-emerald-600 hover:bg-emerald-700 text-white py-2.5 rounded-xl text-sm font-semibold transition-colors shadow-sm">
                        <i data-lucide="check" class="w-4 h-4"></i>Approve Application
                    </button>
                    <button type="submit" name="status" value="Rejected" data-confirm-message="Are you sure you want to reject this leave application?"
                            class="flex-1 inline-flex items-center justify-center gap-2 bg-red-500 hover:bg-red-600 text-white py-2.5 rounded-xl text-sm font-semibold transition-colors shadow-sm">
                        <i data-lucide="x" class="w-4 h-4"></i>Reject Application
                    </button>
                </div>
            </form>
        </div>
        <?php else: ?>
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-5">
            <div class="flex items-start gap-4">
                <div class="w-9 h-9 rounded-xl bg-indigo-50 flex items-center justify-center flex-shrink-0">
                    <i data-lucide="info" class="w-4 h-4 text-indigo-600"></i>
                </div>
                <div>
                    <p class="text-sm font-semibold text-gray-900">Application Processed</p>
                    <p class="text-sm text-gray-500 mt-0.5">This application has been <strong><?= strtolower($row['status']) ?></strong>.</p>
                    <?php if (!empty($row['principal_comment'])): ?>
                    <div class="mt-3 bg-gray-50 border border-gray-200 rounded-xl px-3 py-2.5">
                        <p class="text-xs font-semibold text-gray-400 uppercase tracking-wide mb-1">Principal's Remark</p>
                        <p class="text-sm text-gray-700"><?= htmlspecialchars($row['principal_comment']) ?></p>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php endif; ?>

    </div>
</div>

<div id="principalConfirmModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-gray-900/50 px-4">
    <div class="w-full max-w-md rounded-xl bg-white border border-gray-200 shadow-xl">
        <div class="p-5 border-b border-gray-100 flex items-start gap-3">
            <div id="principalConfirmIcon" class="w-10 h-10 rounded-xl bg-indigo-50 flex items-center justify-center flex-shrink-0">
                <i data-lucide="clipboard-check" class="w-5 h-5 text-indigo-600"></i>
            </div>
            <div>
                <h3 id="principalConfirmTitle" class="text-base font-bold text-gray-900">Confirm Action</h3>
                <p id="principalConfirmText" class="text-sm text-gray-500 mt-1"></p>
            </div>
        </div>
        <div class="p-4 flex justify-end gap-3">
            <button type="button" id="cancelPrincipalConfirm" class="px-4 py-2 rounded-lg border border-gray-300 bg-white hover:bg-gray-50 text-sm font-medium text-gray-700 transition-colors">Cancel</button>
            <button type="button" id="confirmPrincipalAction" class="inline-flex items-center gap-2 px-4 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold transition-colors">
                <i data-lucide="check" class="w-4 h-4"></i>Confirm
            </button>
        </div>
    </div>
</div>

<script>
    const principalActionForm = document.getElementById('principalActionForm');
    const principalConfirmModal = document.getElementById('principalConfirmModal');
    const principalConfirmText = document.getElementById('principalConfirmText');
    const principalConfirmTitle = document.getElementById('principalConfirmTitle');
    const confirmPrincipalAction = document.getElementById('confirmPrincipalAction');
    const cancelPrincipalConfirm = document.getElementById('cancelPrincipalConfirm');
    let selectedPrincipalAction = null;

    function openPrincipalConfirm(button) {
        selectedPrincipalAction = button;
        const isApproval = button.value === 'Approved';
        principalConfirmTitle.textContent = isApproval ? 'Approve Leave Application' : 'Reject Leave Application';
        principalConfirmText.textContent = button.dataset.confirmMessage;
        confirmPrincipalAction.className = 'inline-flex items-center gap-2 px-4 py-2 rounded-lg text-white text-sm font-semibold transition-colors ' + (isApproval ? 'bg-emerald-600 hover:bg-emerald-700' : 'bg-red-500 hover:bg-red-600');
        confirmPrincipalAction.innerHTML = '<i data-lucide="check" class="w-4 h-4"></i>' + (isApproval ? 'Confirm Approval' : 'Confirm Rejection');
        principalConfirmModal.classList.remove('hidden');
        principalConfirmModal.classList.add('flex');
        lucide.createIcons();
    }

    function closePrincipalConfirm() {
        principalConfirmModal.classList.add('hidden');
        principalConfirmModal.classList.remove('flex');
        selectedPrincipalAction = null;
    }

    if (principalActionForm) {
        principalActionForm.querySelectorAll('button[name="status"]').forEach((button) => {
            button.addEventListener('click', function (event) {
                if (principalActionForm.dataset.confirmed === 'true') return;
                event.preventDefault();
                openPrincipalConfirm(button);
            });
        });
    }

    cancelPrincipalConfirm.addEventListener('click', closePrincipalConfirm);
    principalConfirmModal.addEventListener('click', function (event) {
        if (event.target === principalConfirmModal) closePrincipalConfirm();
    });
    confirmPrincipalAction.addEventListener('click', function () {
        if (!selectedPrincipalAction) return;
        principalActionForm.dataset.confirmed = 'true';
        const statusInput = document.createElement('input');
        statusInput.type = 'hidden';
        statusInput.name = 'status';
        statusInput.value = selectedPrincipalAction.value;
        principalActionForm.appendChild(statusInput);
        principalActionForm.submit();
    });

    lucide.createIcons();
</script>
</body>
</html>
