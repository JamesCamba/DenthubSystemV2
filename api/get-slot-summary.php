<?php
/**
 * API: Slot summary for today and tomorrow.
 * role=admin|dentist|patient
 * branch_id: for admin/patient (0 or empty = all branches for admin)
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/booking-rules.php';

header('Content-Type: application/json');

// Read-only endpoint: release the session lock so parallel requests from the
// same browser are no longer serialized behind each other.
session_write_close();

$role = $_GET['role'] ?? '';
$branch_id = isset($_GET['branch_id']) ? (int)$_GET['branch_id'] : 0;

$now = bookingNow();
$today = $now->format('Y-m-d');
$tomorrow = $now->modify('+1 day')->format('Y-m-d');

try {
    $db = getDB();
    $branches = [];

    if ($role === 'admin' || ($role === '' && hasRole('admin'))) {
        // Admin: see all active branches or a specific one
        $sql = "SELECT branch_id, branch_name FROM branches WHERE is_active = TRUE";
        if ($branch_id > 0) {
            $sql .= " AND branch_id = " . intval($branch_id);
        }
        $sql .= " ORDER BY branch_name";
        $res = $db->query($sql);
        while ($row = $res->fetch_assoc()) {
            $bid = (int)$row['branch_id'];
            // Counts for today + tomorrow come from one query, not one per date.
            $dayCounts = getAvailableSlotCountsForDates([$today, $tomorrow], $bid);
            $branches[] = [
                'branch_id' => $bid,
                'branch_name' => $row['branch_name'],
                'today' => $dayCounts[$today],
                'tomorrow' => $dayCounts[$tomorrow],
            ];
        }
    } elseif ($role === 'dentist') {
        requireRole('dentist');
        // Use dentist's own branch and id
        $stmt = $db->prepare("SELECT d.dentist_id, d.branch_id, u.full_name 
                              FROM dentists d 
                              JOIN users u ON d.user_id = u.user_id 
                              WHERE d.user_id = ?");
        $stmt->bind_param("i", $_SESSION['user_id']);
        $stmt->execute();
        $dent = $stmt->get_result()->fetch_assoc();
        if ($dent) {
            $bid = (int)$dent['branch_id'];
            $did = (int)$dent['dentist_id'];
            // Counts for today + tomorrow come from one query, not one per date.
            $dayCounts = getAvailableSlotCountsForDates([$today, $tomorrow], $bid, $did);
            $branches[] = [
                'branch_id' => $bid,
                'branch_name' => '',
                'today' => $dayCounts[$today],
                'tomorrow' => $dayCounts[$tomorrow],
            ];
        }
    } elseif ($role === 'patient') {
        requirePatientLogin();
        if ($branch_id <= 0) {
            echo json_encode(['success' => false, 'message' => 'branch_id is required for patients']);
            exit;
        }
        $stmt = $db->prepare("SELECT branch_name FROM branches WHERE branch_id = ? AND is_active = TRUE");
        $stmt->bind_param("i", $branch_id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        if ($row) {
            // Counts for today + tomorrow come from one query, not one per date.
            $dayCounts = getAvailableSlotCountsForDates([$today, $tomorrow], $branch_id);
            $branches[] = [
                'branch_id' => $branch_id,
                'branch_name' => $row['branch_name'],
                'today' => $dayCounts[$today],
                'tomorrow' => $dayCounts[$tomorrow],
            ];
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Invalid role']);
        exit;
    }

    echo json_encode(['success' => true, 'today' => $today, 'tomorrow' => $tomorrow, 'branches' => $branches]);
} catch (Throwable $e) {
    error_log('get-slot-summary error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Server error']);
}
