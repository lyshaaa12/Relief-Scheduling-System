<?php
function hasOverlappingLeave($conn, $user_id, $start_date, $end_date, $duration_type, $start_time = null, $end_time = null, $exclude_leave_id = null) {
    $sql = "SELECT id, start_date, end_date, duration_type, start_time, end_time
            FROM leave_applications
            WHERE user_id = ?
              AND status IN ('Pending', 'Approved')
              AND start_date <= ?
              AND end_date >= ?";
    $types = "iss";
    $params = [$user_id, $end_date, $start_date];

    if ($exclude_leave_id !== null) {
        $sql .= " AND id <> ?";
        $types .= "i";
        $params[] = $exclude_leave_id;
    }

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return true;
    }

    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();

    while ($row = $result->fetch_assoc()) {
        return true;
    }

    return false;
}
?>
