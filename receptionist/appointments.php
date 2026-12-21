<?php
/**
 * Denthub Dental Clinic - Receptionist Appointments (branch scoped)
 */
require_once '../includes/config.php';
require_once '../includes/database.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php';

requireRole('receptionist');

$db = getDB();
$branchId = (int)($_SESSION['branch_id'] ?? 0);
$user = getCurrentUser();

function recFilterQuery(): array
{
    $query = [];
    foreach (['q', 'status', 'date'] as $key) {
        if (isset($_GET[$key]) && $_GET[$key] !== '') {
            $query[$key] = (string)$_GET[$key];
        }
    }
    if ((int)($_GET['page'] ?? 1) > 1) {
        $query['page'] = (int)$_GET['page'];
    }
    return $query;
}

function recPageUrl(array $overrides): string
{
    $base = $_GET;
    unset($base['updated'], $base['error']);
    $query = array_merge($base, $overrides);
    foreach ($query as $key => $value) {
        if ($value === '' || $value === null) {
            unset($query[$key]);
        }
    }
    return '?' . http_build_query($query);
}

// Direct status update from the listing (branch scoped).
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        $query = recFilterQuery();
        $query['error'] = 'csrf';
        header('Location: appointments.php?' . http_build_query($query));
        exit;
    }

    $appointment_id = (int)($_POST['appointment_id'] ?? 0);
    $new_status = (string)($_POST['status'] ?? '');
    $notes = array_key_exists('notes', $_POST) ? sanitize((string)$_POST['notes']) : null;

    $checkStmt = $db->prepare('SELECT appointment_id, status, appointment_date FROM appointments WHERE appointment_id = ? AND branch_id = ?');
    $checkStmt->bind_param('ii', $appointment_id, $branchId);
    $checkStmt->execute();
    $target = $checkStmt->get_result()->fetch_assoc();

    $updated = false;
    $unchanged = false;
    if ($target) {
        if ($new_status === $target['status']) {
            $unchanged = true;
        } else {
            $allowed = array_keys(getAvailableStatusOptions($target['status'], $target['appointment_date']));
            if (in_array($new_status, $allowed, true)) {
                $updated = updateAppointmentStatus($appointment_id, $new_status, $notes, $_SESSION['user_id'] ?? null);
            }
        }
    }

    $query = recFilterQuery();
    if ($unchanged) {
        $query['unchanged'] = '1';
    } elseif ($updated) {
        $query['updated'] = '1';
    } else {
        $query['error'] = 'invalid';
    }
    header('Location: appointments.php?' . http_build_query($query));
    exit;
}

$status = $_GET['status'] ?? '';
if (!in_array($status, ['pending', 'confirmed', 'completed', 'cancelled', 'no_show'], true)) {
    $status = '';
}
$date = (string)($_GET['date'] ?? '');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    $date = '';
}
$search = trim((string)($_GET['q'] ?? ''));
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 12;

$where = ['a.branch_id = ?'];
$params = [$branchId];
$types = 'i';

if ($status !== '') {
    $where[] = 'a.status = ?';
    $params[] = $status;
    $types .= 's';
}
if ($date !== '') {
    $where[] = 'a.appointment_date = ?';
    $params[] = $date;
    $types .= 's';
}
if ($search !== '') {
    $where[] = "(p.first_name ILIKE ? OR p.last_name ILIKE ? OR (p.first_name || ' ' || p.last_name) ILIKE ? OR p.patient_number ILIKE ? OR a.appointment_number ILIKE ?)";
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like, $like, $like);
    $types .= 'sssss';
}
$whereSql = implode(' AND ', $where);

$countStmt = $db->prepare("SELECT COUNT(*) AS c FROM appointments a JOIN patients p ON p.patient_id = a.patient_id WHERE $whereSql");
$countStmt->bind_param($types, ...$params);
$countStmt->execute();
$total = (int)($countStmt->get_result()->fetch_assoc()['c'] ?? 0);
$totalPages = max(1, (int)ceil($total / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$sql = "SELECT a.appointment_id, a.appointment_number, a.appointment_date, a.appointment_time, a.status,
               p.first_name, p.last_name, p.patient_number, s.service_name, u.full_name AS dentist_name
        FROM appointments a
        JOIN patients p ON p.patient_id = a.patient_id
        JOIN services s ON s.service_id = a.service_id
        LEFT JOIN dentists d ON d.dentist_id = a.dentist_id
        LEFT JOIN users u ON u.user_id = d.user_id
        WHERE $whereSql
        ORDER BY a.appointment_date DESC, a.appointment_time DESC
        LIMIT $perPage OFFSET $offset";
$stmt = $db->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$rows = [];
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $rows[] = $row;
}

$returnQuery = array_filter([
    'q' => $search,
    'status' => $status,
    'date' => $date,
    'page' => $page > 1 ? $page : null,
], function ($value) {
    return $value !== '' && $value !== null;
});
$returnUrl = 'appointments.php' . ($returnQuery ? '?' . http_build_query($returnQuery) : '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <?php echo denthubFaviconTags(); ?>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Appointments - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/denthub-theme.css">
</head>
<body class="denthub-app admin-app">
    <?php include 'navbar.php'; ?>

    <main class="denthub-main">
    <div class="container-fluid py-4">
        <h1 class="denthub-page-title mb-4"><i class="bi bi-calendar-check me-2"></i>Appointments</h1>

        <?php if (isset($_GET['updated'])): ?>
            <div class="alert alert-success alert-dismissible fade show">
                Appointment status updated successfully.
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        <?php if (isset($_GET['unchanged'])): ?>
            <div class="alert alert-info alert-dismissible fade show">
                No changes were made; the appointment already has this status.
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        <?php if (isset($_GET['error'])): ?>
            <div class="alert alert-danger alert-dismissible fade show">
                <?php echo (($_GET['error'] ?? '') === 'csrf') ? 'Security check failed. Please refresh the page and try again.' : 'That status change is not allowed.'; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <form class="card card-body mb-4 dh-rec-filters" method="GET">
            <div class="row g-2 align-items-end">
                <div class="col-12 col-md-4">
                    <label class="form-label small mb-1" for="q">Search</label>
                    <input type="search" class="form-control" id="q" name="q" value="<?php echo htmlspecialchars($search); ?>" placeholder="Patient, patient # or reference">
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small mb-1" for="status">Status</label>
                    <select class="form-select" id="status" name="status">
                        <option value="">All</option>
                        <?php foreach (['pending', 'confirmed', 'completed', 'cancelled', 'no_show'] as $s): ?>
                            <option value="<?php echo $s; ?>" <?php echo $status === $s ? 'selected' : ''; ?>><?php echo ucfirst(str_replace('_', ' ', $s)); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label small mb-1" for="date">Date</label>
                    <input type="date" class="form-control" id="date" name="date" value="<?php echo htmlspecialchars($date); ?>">
                </div>
                <div class="col-12 col-md-3 d-flex gap-2">
                    <button class="btn btn-primary flex-grow-1">Filter</button>
                    <a href="appointments.php" class="btn btn-outline-secondary">Reset</a>
                </div>
            </div>
        </form>

        <div class="card">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Reference</th><th>Patient</th><th>Schedule</th><th>Service</th><th>Dentist</th><th>Status</th><th></th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php if (!$rows): ?>
                            <tr><td colspan="7" class="text-center text-muted py-4">No appointments match these filters.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($rows as $row): ?>
                            <?php
                            $statusOptions = getAvailableStatusOptions($row['status'], $row['appointment_date']);
                            $isLocked = in_array($row['status'], ['completed', 'cancelled', 'no_show'], true) || count($statusOptions) <= 1;
                            ?>
                            <tr>
                                <td><code><?php echo htmlspecialchars($row['appointment_number']); ?></code></td>
                                <td>
                                    <?php echo htmlspecialchars($row['last_name'] . ', ' . $row['first_name']); ?>
                                    <span class="d-block small text-muted"><?php echo htmlspecialchars($row['patient_number']); ?></span>
                                </td>
                                <td class="text-nowrap"><?php echo formatDate($row['appointment_date']); ?><span class="d-block small text-muted"><?php echo formatTime($row['appointment_time']); ?></span></td>
                                <td><?php echo htmlspecialchars($row['service_name']); ?></td>
                                <td><?php echo htmlspecialchars($row['dentist_name'] ?: 'Any'); ?></td>
                                <td>
                                    <?php if ($isLocked): ?>
                                        <span class="badge bg-<?php echo getStatusBadge($row['status']); ?>"><?php echo ucfirst(str_replace('_', ' ', $row['status'])); ?></span>
                                    <?php else: ?>
                                        <form method="POST" action="<?php echo htmlspecialchars($returnUrl); ?>" class="dh-status-form" data-status-form data-appointment-ref="<?php echo htmlspecialchars($row['appointment_number']); ?>" data-current-status="<?php echo htmlspecialchars($row['status']); ?>" data-patient-name="<?php echo htmlspecialchars(trim($row['first_name'] . ' ' . $row['last_name'])); ?>" data-appointment-schedule="<?php echo htmlspecialchars(formatDate($row['appointment_date']) . ' at ' . formatTime($row['appointment_time'])); ?>">
                                            <input type="hidden" name="appointment_id" value="<?php echo (int)$row['appointment_id']; ?>">
                                            <?php echo csrfField(); ?>
                                            <input type="hidden" name="update_status" value="1">
                                            <select name="status" class="form-select form-select-sm" aria-label="Status for <?php echo htmlspecialchars($row['appointment_number']); ?>">
                                                <?php foreach ($statusOptions as $value => $label): ?>
                                                    <option value="<?php echo htmlspecialchars($value); ?>" <?php echo $row['status'] === $value ? 'selected' : ''; ?>><?php echo htmlspecialchars($label); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </form>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="view-appointment.php?id=<?php echo (int)$row['appointment_id']; ?>">View</a></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php if ($totalPages > 1): ?>
                <div class="card-footer d-flex justify-content-between align-items-center">
                    <span class="small text-muted">Page <?php echo $page; ?> of <?php echo $totalPages; ?> · <?php echo $total; ?> appointments</span>
                    <div class="d-flex gap-2">
                        <?php if ($page > 1): ?><a class="btn btn-sm btn-outline-primary" href="<?php echo htmlspecialchars(recPageUrl(['page' => $page - 1])); ?>">Previous</a><?php endif; ?>
                        <?php if ($page < $totalPages): ?><a class="btn btn-sm btn-outline-primary" href="<?php echo htmlspecialchars(recPageUrl(['page' => $page + 1])); ?>">Next</a><?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <?php include '../includes/status-confirm-modal.php'; ?>
</body>
</html>
