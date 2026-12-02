<?php
/**
 * Denthub Dental Clinic - Receptionist Dashboard (branch scoped)
 */
require_once '../includes/config.php';
require_once '../includes/database.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php';
require_once '../includes/notifications.php';

requireRole('receptionist');

$db = getDB();
$branchId = (int)($_SESSION['branch_id'] ?? 0);
$user = getCurrentUser();

$branchName = 'Your branch';
$branchStmt = $db->prepare('SELECT branch_name FROM branches WHERE branch_id = ?');
$branchStmt->bind_param('i', $branchId);
$branchStmt->execute();
$branchRow = $branchStmt->get_result()->fetch_assoc();
if ($branchRow) {
    $branchName = $branchRow['branch_name'];
}

// Today's counts by status
$counts = ['pending' => 0, 'confirmed' => 0, 'completed' => 0, 'cancelled' => 0, 'no_show' => 0];
$stmt = $db->prepare('SELECT status, COUNT(*) AS c FROM appointments WHERE branch_id = ? AND appointment_date = CURRENT_DATE GROUP BY status');
$stmt->bind_param('i', $branchId);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $counts[$row['status']] = (int)$row['c'];
}
$todayTotal = array_sum($counts);

// Upcoming 7 days
$stmt = $db->prepare("SELECT COUNT(*) AS c FROM appointments WHERE branch_id = ? AND appointment_date BETWEEN CURRENT_DATE AND CURRENT_DATE + 7 AND status IN ('pending','confirmed')");
$stmt->bind_param('i', $branchId);
$stmt->execute();
$upcoming = (int)($stmt->get_result()->fetch_assoc()['c'] ?? 0);

// Today's appointments
$stmt = $db->prepare(
    "SELECT a.appointment_id, a.appointment_number, a.appointment_time, a.status,
            p.first_name, p.last_name, s.service_name, u.full_name AS dentist_name
     FROM appointments a
     JOIN patients p ON p.patient_id = a.patient_id
     JOIN services s ON s.service_id = a.service_id
     LEFT JOIN dentists d ON d.dentist_id = a.dentist_id
     LEFT JOIN users u ON u.user_id = d.user_id
     WHERE a.branch_id = ? AND a.appointment_date = CURRENT_DATE
     ORDER BY a.appointment_time ASC
     LIMIT 8"
);
$stmt->bind_param('i', $branchId);
$stmt->execute();
$todayAppointments = [];
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $todayAppointments[] = $row;
}

// Recent activity in this branch
$stmt = $db->prepare(
    "SELECT a.appointment_id, a.appointment_number, a.status, a.updated_at, a.appointment_date,
            p.first_name, p.last_name
     FROM appointments a
     JOIN patients p ON p.patient_id = a.patient_id
     WHERE a.branch_id = ?
     ORDER BY a.updated_at DESC NULLS LAST
     LIMIT 6"
);
$stmt->bind_param('i', $branchId);
$stmt->execute();
$recent = [];
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $recent[] = $row;
}

$notifications = notificationList(['user_id' => (int)($_SESSION['user_id'] ?? 0)], 'all', '', 5);
$unread = notificationUnreadCount(['user_id' => (int)($_SESSION['user_id'] ?? 0)]);

$pendingRequests = $db->prepare(
    "SELECT COUNT(*) AS c FROM deletion_requests dr
     LEFT JOIN treatment_records tr ON dr.record_type = 'treatment_record' AND tr.record_id = dr.record_id
     LEFT JOIN treatment_record_images tri ON dr.record_type = 'treatment_image' AND tri.image_id = dr.record_id
     LEFT JOIN treatment_records tri_tr ON tri_tr.record_id = tri.record_id
     WHERE dr.status = 'pending' AND COALESCE(tr.branch_id, tri_tr.branch_id) = ?"
);
$pendingRequests->bind_param('i', $branchId);
$pendingRequests->execute();
$requestCount = (int)($pendingRequests->get_result()->fetch_assoc()['c'] ?? 0);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <?php echo denthubFaviconTags(); ?>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Receptionist Dashboard - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/denthub-theme.css">
</head>
<body class="denthub-app admin-app">
    <?php include 'navbar.php'; ?>

    <main class="denthub-main">
    <div class="container-fluid py-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
            <div>
                <h1 class="denthub-page-title mb-1">Front desk dashboard</h1>
                <p class="text-muted mb-0"><i class="bi bi-geo-alt me-1"></i><?php echo htmlspecialchars($branchName); ?> · <?php echo date('F d, Y'); ?></p>
            </div>
            <a href="appointments.php" class="btn btn-primary"><i class="bi bi-calendar-check me-1"></i>All appointments</a>
        </div>

        <div class="row g-3 mb-4 dh-rec-stats">
            <div class="col-6 col-lg-3">
                <div class="card h-100"><div class="card-body">
                    <span class="text-muted small">Today</span>
                    <h2 class="mb-0"><?php echo $todayTotal; ?></h2>
                    <span class="small text-muted">appointments</span>
                </div></div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="card h-100"><div class="card-body">
                    <span class="text-muted small">Upcoming (7 days)</span>
                    <h2 class="mb-0"><?php echo $upcoming; ?></h2>
                    <span class="small text-muted">pending or confirmed</span>
                </div></div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="card h-100"><div class="card-body">
                    <span class="text-muted small">Waiting for confirmation</span>
                    <h2 class="mb-0"><?php echo $counts['pending']; ?></h2>
                    <span class="small text-muted">today</span>
                </div></div>
            </div>
            <div class="col-6 col-lg-3">
                <div class="card h-100"><div class="card-body">
                    <span class="text-muted small">Unread notifications</span>
                    <h2 class="mb-0"><?php echo $unread; ?></h2>
                    <span class="small text-muted"><?php echo $requestCount; ?> deletion request<?php echo $requestCount === 1 ? '' : 's'; ?></span>
                </div></div>
            </div>
        </div>

        <div class="row g-4">
            <div class="col-lg-8">
                <div class="card mb-4">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="mb-0">Today's appointments</h5>
                        <span class="badge bg-secondary"><?php echo $todayTotal; ?></span>
                    </div>
                    <div class="card-body p-0">
                        <?php if (!$todayAppointments): ?>
                            <p class="text-muted p-4 mb-0">No appointments scheduled for today.</p>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0">
                                    <thead><tr><th>Time</th><th>Patient</th><th>Service</th><th>Dentist</th><th>Status</th><th></th></tr></thead>
                                    <tbody>
                                    <?php foreach ($todayAppointments as $apt): ?>
                                        <tr>
                                            <td class="text-nowrap"><?php echo formatTime($apt['appointment_time']); ?></td>
                                            <td><?php echo htmlspecialchars($apt['last_name'] . ', ' . $apt['first_name']); ?></td>
                                            <td><?php echo htmlspecialchars($apt['service_name']); ?></td>
                                            <td><?php echo htmlspecialchars($apt['dentist_name'] ?: 'Any'); ?></td>
                                            <td><span class="badge bg-<?php echo getStatusBadge($apt['status']); ?>"><?php echo ucfirst(str_replace('_', ' ', $apt['status'])); ?></span></td>
                                            <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="view-appointment.php?id=<?php echo (int)$apt['appointment_id']; ?>">View</a></td>
                                        </tr>
                                    <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header"><h5 class="mb-0">Recent appointment activity</h5></div>
                    <div class="card-body">
                        <?php if (!$recent): ?>
                            <p class="text-muted mb-0">No appointment activity yet.</p>
                        <?php else: ?>
                            <ul class="list-unstyled dh-rec-activity mb-0">
                                <?php foreach ($recent as $item): ?>
                                    <li>
                                        <a href="view-appointment.php?id=<?php echo (int)$item['appointment_id']; ?>">
                                            <strong><?php echo htmlspecialchars($item['appointment_number']); ?></strong>
                                            <?php echo htmlspecialchars($item['last_name'] . ', ' . $item['first_name']); ?>
                                        </a>
                                        <span class="badge bg-<?php echo getStatusBadge($item['status']); ?>"><?php echo ucfirst(str_replace('_', ' ', $item['status'])); ?></span>
                                        <span class="text-muted small"><?php echo htmlspecialchars(formatDateTimeUtcToApp($item['updated_at'] ?? '')); ?></span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h5 class="mb-0">Notifications</h5>
                        <a href="#" class="small" onclick="document.getElementById('dhNotifButton').click(); return false;">Open center</a>
                    </div>
                    <div class="card-body">
                        <?php if (!$notifications): ?>
                            <p class="text-muted mb-0">No notifications yet.</p>
                        <?php else: ?>
                            <ul class="list-unstyled dh-rec-notifs mb-0">
                                <?php foreach ($notifications as $note): ?>
                                    <li>
                                        <strong><?php echo htmlspecialchars($note['title']); ?></strong>
                                        <span class="d-block small text-muted"><?php echo htmlspecialchars($note['message']); ?></span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
