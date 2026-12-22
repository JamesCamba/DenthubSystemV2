<?php
/**
 * Denthub Dental Clinic - Appointment Management (Admin)
 * Admin sees all branches. Uses the shared appointment listing structure.
 */
require_once '../includes/config.php';
require_once '../includes/database.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php';
require_once '../includes/listing-ui.php';

requireRole(['admin', 'staff']);

$db = getDB();

// Auto-update overdue appointments to no_show for consistency
autoUpdateOverdueAppointments();

$adminFilterQuery = function (): array {
    $query = [];
    foreach (['q', 'search', 'status', 'date', 'sort', 'order'] as $key) {
        if (isset($_GET[$key]) && $_GET[$key] !== '') {
            $query[$key] = (string)$_GET[$key];
        }
    }
    if ((int)($_GET['page'] ?? 1) > 1) {
        $query['page'] = (int)$_GET['page'];
    }
    return $query;
};

// Handle status update using centralized rules
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        $query = $adminFilterQuery();
        $query['error'] = 'csrf';
        header('Location: appointments.php?' . http_build_query($query));
        exit;
    }

    $appointment_id = (int)($_POST['appointment_id'] ?? 0);
    $status = sanitize((string)($_POST['status'] ?? ''));

    $checkStmt = $db->prepare('SELECT status FROM appointments WHERE appointment_id = ?');
    $checkStmt->bind_param('i', $appointment_id);
    $checkStmt->execute();
    $target = $checkStmt->get_result()->fetch_assoc();

    $query = $adminFilterQuery();
    if (!$target) {
        $query['error'] = 'invalid_status';
        header('Location: appointments.php?' . http_build_query($query));
        exit;
    }
    if ($status === $target['status']) {
        $query['unchanged'] = '1';
        header('Location: appointments.php?' . http_build_query($query));
        exit;
    }

    if (updateAppointmentStatus($appointment_id, $status, null, $_SESSION['user_id'] ?? null)) {
        $query['updated'] = '1';
    } else {
        $query['error'] = 'invalid_status';
    }
    header('Location: appointments.php?' . http_build_query($query));
    exit;
}

// Get filter parameters
$status_filter = (string)($_GET['status'] ?? '');
if (!in_array($status_filter, ['pending', 'confirmed', 'completed', 'cancelled', 'no_show'], true)) {
    $status_filter = '';
}
$date_filter = (string)($_GET['date'] ?? '');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_filter)) {
    $date_filter = '';
}
$search = trim((string)($_GET['q'] ?? $_GET['search'] ?? ''));
$sort = (string)($_GET['sort'] ?? 'appointment_date');
$order = strtolower((string)($_GET['order'] ?? 'desc'));
if (!in_array($order, ['asc', 'desc'], true)) $order = 'desc';

$allowed_sort = [
    'appointment_number' => 'a.appointment_number',
    'patient' => 'p.last_name',
    'service' => 's.service_name',
    'appointment_date' => 'a.appointment_date',
    'appointment_time' => 'a.appointment_time',
    'dentist' => 'u.full_name',
    'status' => 'a.status',
];
$sort_col = isset($allowed_sort[$sort]) ? $allowed_sort[$sort] : 'a.appointment_date';
$order_sql = $order === 'asc' ? 'ASC' : 'DESC';

// Build query
$where = [];
$params = [];
$types = '';

if ($status_filter !== '') {
    $where[] = "a.status = ?";
    $params[] = $status_filter;
    $types .= 's';
}
if ($date_filter !== '') {
    $where[] = "a.appointment_date = ?";
    $params[] = $date_filter;
    $types .= 's';
}
if ($search !== '') {
    $where[] = "(p.first_name ILIKE ? OR p.last_name ILIKE ? OR (p.first_name || ' ' || p.last_name) ILIKE ? OR p.patient_number ILIKE ? OR a.appointment_number ILIKE ?)";
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like, $like, $like);
    $types .= 'sssss';
}

$where_clause = !empty($where) ? 'WHERE ' . implode(' AND ', $where) : '';

$page = max(1, (int)($_GET['page'] ?? 1));
$per_page = 12;

$count_sql = "SELECT COUNT(*) as total FROM appointments a JOIN patients p ON a.patient_id = p.patient_id $where_clause";
$count_stmt = $db->prepare($count_sql);
if (!empty($params)) {
    $count_stmt->bind_param($types, ...$params);
}
$count_stmt->execute();
$total_rows = (int)$count_stmt->get_result()->fetch_assoc()['total'];
$total_pages = max(1, (int)ceil($total_rows / $per_page));
$page = min($page, $total_pages);
$offset = ($page - 1) * $per_page;

$sql = "SELECT a.*, p.first_name, p.last_name, p.patient_number, p.phone, p.email,
               s.service_name, u.full_name as dentist_name
        FROM appointments a
        JOIN patients p ON a.patient_id = p.patient_id
        JOIN services s ON a.service_id = s.service_id
        LEFT JOIN dentists d ON a.dentist_id = d.dentist_id
        LEFT JOIN users u ON d.user_id = u.user_id
        $where_clause
        ORDER BY $sort_col $order_sql, a.appointment_id DESC
        LIMIT $per_page OFFSET $offset";

$stmt = $db->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$appointments = $stmt->get_result();

$returnQuery = array_filter([
    'q' => $search,
    'status' => $status_filter,
    'date' => $date_filter,
    'sort' => $sort,
    'order' => $order,
    'page' => $page > 1 ? $page : null,
], function ($value) {
    return $value !== '' && $value !== null;
});
$returnUrl = 'appointments.php' . ($returnQuery ? '?' . http_build_query($returnQuery) : '');

$paginationQuery = $returnQuery;
$footerHtml = dhListingPagination($page, $total_pages, $total_rows, $paginationQuery, 'page', '', 'appointments');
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
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
            <h1 class="denthub-page-title mb-0"><i class="bi bi-calendar-check me-2"></i> Appointment Management</h1>
            <a href="add-appointment.php" class="btn btn-primary">
                <i class="bi bi-plus-circle"></i> Add New Appointment
            </a>
        </div>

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

        <form class="card card-body mb-4 dh-rec-filters" method="GET" action="appointments.php" id="filterForm">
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
                            <option value="<?php echo $s; ?>" <?php echo $status_filter === $s ? 'selected' : ''; ?>><?php echo ucfirst(str_replace('_', ' ', $s)); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label small mb-1" for="date">Date</label>
                    <input type="date" class="form-control" id="date" name="date" value="<?php echo htmlspecialchars($date_filter); ?>">
                </div>
                <div class="col-12 col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-primary flex-grow-1">Filter</button>
                    <a href="appointments.php" class="btn btn-outline-secondary">Reset</a>
                </div>
            </div>
            <input type="hidden" name="sort" value="<?php echo htmlspecialchars($sort); ?>">
            <input type="hidden" name="order" value="<?php echo htmlspecialchars($order); ?>">
        </form>

        <div class="card denthub-card-rounded">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <?php
                                $base = $returnQuery;
                                unset($base['page']);
                                $link = function ($col) use ($base, $sort, $order) {
                                    $base['sort'] = $col;
                                    $base['order'] = ($sort === $col && $order === 'asc') ? 'desc' : 'asc';
                                    return '?' . http_build_query($base);
                                };
                                ?>
                                <th><a href="<?php echo htmlspecialchars($link('appointment_number')); ?>" class="text-decoration-none">Reference #</a> <?php if ($sort === 'appointment_number') echo $order === 'asc' ? '↑' : '↓'; ?></th>
                                <th><a href="<?php echo htmlspecialchars($link('patient')); ?>" class="text-decoration-none">Patient</a> <?php if ($sort === 'patient') echo $order === 'asc' ? '↑' : '↓'; ?></th>
                                <th><a href="<?php echo htmlspecialchars($link('appointment_date')); ?>" class="text-decoration-none">Schedule</a> <?php if ($sort === 'appointment_date') echo $order === 'asc' ? '↑' : '↓'; ?></th>
                                <th><a href="<?php echo htmlspecialchars($link('service')); ?>" class="text-decoration-none">Service</a> <?php if ($sort === 'service') echo $order === 'asc' ? '↑' : '↓'; ?></th>
                                <th><a href="<?php echo htmlspecialchars($link('dentist')); ?>" class="text-decoration-none">Dentist</a> <?php if ($sort === 'dentist') echo $order === 'asc' ? '↑' : '↓'; ?></th>
                                <th><a href="<?php echo htmlspecialchars($link('status')); ?>" class="text-decoration-none">Status</a> <?php if ($sort === 'status') echo $order === 'asc' ? '↑' : '↓'; ?></th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($appointments->num_rows > 0): ?>
                                <?php while ($apt = $appointments->fetch_assoc()): ?>
                                    <?php
                                    $statusOptions = getAvailableStatusOptions($apt['status'], $apt['appointment_date']);
                                    $isLocked = in_array($apt['status'], ['completed', 'cancelled', 'no_show'], true) || count($statusOptions) <= 1;
                                    ?>
                                    <tr>
                                        <td><code><?php echo htmlspecialchars($apt['appointment_number']); ?></code></td>
                                        <td>
                                            <?php echo htmlspecialchars($apt['last_name'] . ', ' . $apt['first_name']); ?>
                                            <span class="d-block small text-muted"><?php echo htmlspecialchars($apt['patient_number']); ?></span>
                                        </td>
                                        <td class="text-nowrap">
                                            <?php echo formatDate($apt['appointment_date']); ?>
                                            <span class="d-block small text-muted"><?php echo formatTime($apt['appointment_time']); ?></span>
                                        </td>
                                        <td><?php echo htmlspecialchars($apt['service_name']); ?></td>
                                        <td><?php echo $apt['dentist_name'] ? htmlspecialchars($apt['dentist_name']) : 'Any'; ?></td>
                                        <td>
                                            <?php if ($isLocked): ?>
                                                <span class="badge bg-<?php echo getStatusBadge($apt['status']); ?>">
                                                    <?php echo ucfirst(str_replace('_', ' ', $apt['status'])); ?>
                                                </span>
                                            <?php else: ?>
                                                <form method="POST" action="<?php echo htmlspecialchars($returnUrl); ?>" class="dh-status-form" id="statusForm<?php echo (int)$apt['appointment_id']; ?>"
                                                      data-status-form
                                                      data-appointment-ref="<?php echo htmlspecialchars($apt['appointment_number']); ?>"
                                                      data-current-status="<?php echo htmlspecialchars($apt['status']); ?>"
                                                      data-patient-name="<?php echo htmlspecialchars(trim($apt['first_name'] . ' ' . $apt['last_name'])); ?>"
                                                      data-appointment-schedule="<?php echo htmlspecialchars(formatDate($apt['appointment_date']) . ' at ' . formatTime($apt['appointment_time'])); ?>">
                                                    <input type="hidden" name="appointment_id" value="<?php echo (int)$apt['appointment_id']; ?>">
                                                    <?php echo csrfField(); ?>
                                                    <input type="hidden" name="update_status" value="1">
                                                    <select name="status" class="form-select form-select-sm" aria-label="Status for <?php echo htmlspecialchars($apt['appointment_number']); ?>">
                                                        <?php foreach ($statusOptions as $value => $label): ?>
                                                            <option value="<?php echo htmlspecialchars($value); ?>" <?php echo $apt['status'] === $value ? 'selected' : ''; ?>>
                                                                <?php echo htmlspecialchars($label); ?>
                                                            </option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                </form>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end">
                                            <a href="view-appointment.php?id=<?php echo (int)$apt['appointment_id']; ?>" class="btn btn-sm btn-outline-primary">View</a>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="7" class="text-center text-muted py-4">No appointments match these filters.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php echo $footerHtml; ?>
        </div>
    </div>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <?php include '../includes/status-confirm-modal.php'; ?>
</body>
</html>
