<?php
require 'db_connect.php';
require_once 'auth_utils.php';
requireRole(['Teacher']);

$user_id = (int)$_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: my_leave.php");
    exit();
}

requireValidCsrf();

if (isset($_POST['id'])) {
    $leave_id = (int)$_POST['id'];

    $check = $conn->prepare("SELECT id FROM leave_applications WHERE id = ? AND user_id = ? AND status = 'Pending'");
    $check->bind_param("ii", $leave_id, $user_id);
    $check->execute();
    $check_result = $check->get_result();

    if ($check_result->num_rows > 0) {
        $delete = $conn->prepare("DELETE FROM leave_applications WHERE id = ? AND user_id = ? AND status = 'Pending'");
        $delete->bind_param("ii", $leave_id, $user_id);
        if ($delete->execute()) {
            header("Location: my_leave.php?msg=deleted");
            exit();
        } else {
            header("Location: my_leave.php?msg=delete_failed");
            exit();
        }
    } else {
        header("Location: my_leave.php?msg=delete_not_allowed");
        exit();
    }
} else {
    header("Location: my_leave.php");
    exit();
}
?>
