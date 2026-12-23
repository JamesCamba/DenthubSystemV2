<?php
/**
 * Denthub Dental Clinic - Dentist Appointment Management
 */
require_once '../includes/config.php';
require_once '../includes/database.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php';
require_once '../includes/listing-ui.php';

requireRole('dentist');

$db = getDB();
$user = getCurrentUser();

// Get dentist ID
$stmt = $db->prepare("SELECT dentist_id FROM dentists WHERE user_id = ?");
$stmt->bind_param("i", $_SESSION['user_id']);
$stmt->execute();
$dentist = $stmt->get_result()->fetch_assoc();
$dentist_id = (int)($dentist['dentist_id'] ?? 0);


function dentFilterQuery(): array
{
    $query = [];
    foreach (['q', 'status', 'date', 'sort', 'order'] as $key) {
        if (isset($_GET[$key]) && $_GET[$key] !== '') {
            $query[$key] = (string)$_GET[$key];
        }
    }
    if ((int)($_GET['page'] ?? 1) > 1) {
        $query['page'] = (int)$_GET['page'];
    }
    return $query;
}

// Handle status update using centralized rules
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    if (!verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        $query = dentFilterQuery();
        $query['error'] = 'csrf';
        header('Location: appointments.php?' . http_build_query($query));
        exit;
    }

    $appointment_id = (int)($_POST['appointment_id'] ?? 0);
    $new_status = (string)($_POST['status'] ?? '');
    $notes = array_key_exists('notes', $_POST) ? sanitize((string)$_POST['notes']) : null;

    // Verify appointment belongs to this dentist
    $checkStmt = $db->prepare("SELECT appointment_id, status, appointment_date, appointment_time FROM appointments WHERE appointment_id = ? AND dentist_id = ?");
    $checkStmt->bind_param("ii", $appointment_id, $dentist_id);
    $checkStmt->execute();
    $target = $checkStmt->get_result()->fetch_assoc();

    $updated = false;
    $unchanged = false;
    if ($target) {
        if ($new_status === $target['status']) {
            $unchanged = true;
        } else {
            $allowed = array_keys(getAvailableStatusOptions($target['status'], $target['appointment_date'], $target['appointment_time'] ?? null));
            if (in_array($new_status, $allowed, true)) {
                $updated = updateAppointmentStatus($appointment_id, $new_status, $notes, $_SESSION['user_id'] ?? null);
            }
        }
    }

    $query = dentFilterQuery();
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

// Get filter parameters
$status_filter = $_GET['status'] ?? '';
if (!in_array($status_filter, ['pending', 'confirmed', 'completed', 'cancelled', 'no_show'], true)) {
    $status_filter = '';
}
$date_filter = (string)($_GET['date'] ?? '');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date_filter)) {
    $date_filter = '';
}
$search = trim((string)($_GET['q'] ?? ''));
$sort = $_GET['sort'] ?? 'appointment_date';
$order = strtolower((string)($_GET['order'] ?? 'desc'));
if (!in_array($order, ['asc', 'desc'], true)) $order = 'desc';
$allowed_sort = ['appointment_number' => 'a.appointment_number', 'patient' => 'p.last_name', 'service' => 's.service_name', 'appointment_date' => 'a.appointment_date', 'appointment_time' => 'a.appointment_time', 'status' => 'a.status'];
$sort_col = isset($allowed_sort[$sort]) ? $allowed_sort[$sort] : 'a.appointment_date';
$order_sql = $order === 'asc' ? 'ASC' : 'DESC';

// Build query (always scoped to this dentist)
$where = ["a.dentist_id = ?"];
$params = [$dentist_id];
$types = 'i';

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

$where_clause = 'WHERE ' . implode(' AND ', $where);

$page = max(1, (int)($_GET['page'] ?? 1));
$per_page = 10;

$count_sql = "SELECT COUNT(*) as total
        FROM appointments a
        JOIN patients p ON a.patient_id = p.patient_id
        JOIN services s ON a.service_id = s.service_id
        $where_clause";
$count_stmt = $db->prepare($count_sql);
$count_stmt->bind_param($types, ...$params);
$count_stmt->execute();
$total_rows = (int)$count_stmt->get_result()->fetch_assoc()['total'];
$total_pages = max(1, (int)ceil($total_rows / $per_page));
$page = min($page, $total_pages);
$offset = ($page - 1) * $per_page;

$sql = "SELECT a.appointment_id, a.appointment_number, a.appointment_date, a.appointment_time, a.status,
               p.first_name, p.last_name, p.patient_number, s.service_name, u.full_name AS dentist_name
        FROM appointments a
        JOIN patients p ON a.patient_id = p.patient_id
        JOIN services s ON a.service_id = s.service_id
        LEFT JOIN dentists d ON d.dentist_id = a.dentist_id
        LEFT JOIN users u ON u.user_id = d.user_id
        $where_clause
        ORDER BY $sort_col $order_sql, a.appointment_id DESC
        LIMIT $per_page OFFSET $offset";

$stmt = $db->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$appointments_result = $stmt->get_result();
$rows = [];
while ($row = $appointments_result->fetch_assoc()) {
    $rows[] = $row;
}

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
$dentistName = (string)($user['full_name'] ?? '');

$paginationQuery = $_GET;
unset($paginationQuery['updated'], $paginationQuery['error'], $paginationQuery['ajax']);
$pagination_html = dhListingPagination($page, $total_pages, $total_rows, $paginationQuery, 'page', 'appointmentsPagination', 'appointments');

/**
 * Build the appointment table rows (shared by the page and the AJAX filter).
 */
function renderDentistRows(array $rows, string $returnUrl, string $dentistName): string
{
    if (!$rows) {
        return '<tr><td colspan="7" class="text-center text-muted py-4">No appointments match these filters.</td></tr>';
    }
    $html = '';
    foreach ($rows as $row) {
        $statusOptions = getAvailableStatusOptions($row['status'], $row['appointment_date'], $row['appointment_time'] ?? null);
        $isLocked = in_array($row['status'], ['completed', 'cancelled', 'no_show'], true) || count($statusOptions) <= 1;
        $dentistLabel = $row['dentist_name'] ?: ($dentistName ?: 'Not assigned');

        $html .= '<tr>';
        $html .= '<td><code>' . htmlspecialchars($row['appointment_number']) . '</code></td>';
        $html .= '<td>' . htmlspecialchars($row['last_name'] . ', ' . $row['first_name'])
            . '<span class="d-block small text-muted">' . htmlspecialchars($row['patient_number']) . '</span></td>';
        $html .= '<td class="text-nowrap">' . formatDate($row['appointment_date'])
            . '<span class="d-block small text-muted">' . formatTime($row['appointment_time']) . '</span></td>';
        $html .= '<td>' . htmlspecialchars($row['service_name']) . '</td>';
        $html .= '<td>' . htmlspecialchars($dentistLabel) . '</td>';
        $html .= '<td>';
        if ($isLocked) {
            $html .= '<span class="badge bg-' . getStatusBadge($row['status']) . '">'
                . ucfirst(str_replace('_', ' ', $row['status'])) . '</span>';
        } else {
            $optionsHtml = '';
            foreach ($statusOptions as $value => $label) {
                $optionsHtml .= '<option value="' . htmlspecialchars($value) . '"'
                    . ($row['status'] === $value ? ' selected' : '') . '>'
                    . htmlspecialchars($label) . '</option>';
            }
            $ref = htmlspecialchars($row['appointment_number']);
            $current = htmlspecialchars($row['status']);
            $patientName = htmlspecialchars(trim($row['first_name'] . ' ' . $row['last_name']));
            $schedule = htmlspecialchars(formatDate($row['appointment_date']) . ' at ' . formatTime($row['appointment_time']));
            $html .= '<form method="POST" action="' . htmlspecialchars($returnUrl) . '" class="dh-status-form"'
                . ' data-status-form data-appointment-ref="' . $ref . '" data-current-status="' . $current . '"'
                . ' data-patient-name="' . $patientName . '" data-appointment-schedule="' . $schedule . '">'
                . '<input type="hidden" name="appointment_id" value="' . (int)$row['appointment_id'] . '">'
                . csrfField()
                . '<input type="hidden" name="update_status" value="1">'
                . '<select name="status" class="form-select form-select-sm" aria-label="Status for ' . $ref . '">'
                . $optionsHtml . '</select>'
                . '</form>';
        }
        $html .= '</td>';
        $html .= '<td class="text-end"><a class="btn btn-sm btn-outline-primary" href="view-appointment.php?id='
            . (int)$row['appointment_id'] . '">View</a></td>';
        $html .= '</tr>';
    }
    return $html;
}

// If this is an AJAX request, return only the table body HTML and pagination
if (isset($_GET['ajax']) && $_GET['ajax'] === '1') {
    header('Content-Type: application/json');
    echo json_encode([
        'html' => renderDentistRows($rows, $returnUrl, $dentistName),
        'pagination' => $pagination_html,
    ]);
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <?php echo denthubFaviconTags(); ?>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Appointments - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/denthub-theme.css">
</head>
<body class="denthub-app">
    <?php require_once 'navbar.php'; ?>

    <main class="denthub-main">
    <div class="container-fluid py-4">
        <h1 class="denthub-page-title mb-4"><i class="bi bi-calendar-check me-2"></i>My Appointments</h1>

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
                    <button class="btn btn-primary flex-grow-1">Filter</button>
                    <a href="appointments.php" class="btn btn-outline-secondary">Reset</a>
                </div>
            </div>
            <input type="hidden" name="sort" value="<?php echo htmlspecialchars($sort); ?>">
            <input type="hidden" name="order" value="<?php echo htmlspecialchars($order); ?>">
        </form>

        <div class="card">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0" id="appointmentsTable">
                        <thead>
                            <tr>
                                <?php
                                $base = $paginationQuery;
                                $link = function ($col) use ($base, $sort, $order) {
                                    $base['sort'] = $col;
                                    $base['order'] = ($sort === $col && $order === 'asc') ? 'desc' : 'asc';
                                    unset($base['page']);
                                    return '?' . http_build_query($base);
                                };
                                ?>
                                <th><a href="<?php echo htmlspecialchars($link('appointment_number')); ?>" class="text-decoration-none">Reference</a> <?php if ($sort === 'appointment_number') echo $order === 'asc' ? '↑' : '↓'; ?></th>
                                <th><a href="<?php echo htmlspecialchars($link('patient')); ?>" class="text-decoration-none">Patient</a> <?php if ($sort === 'patient') echo $order === 'asc' ? '↑' : '↓'; ?></th>
                                <th><a href="<?php echo htmlspecialchars($link('appointment_date')); ?>" class="text-decoration-none">Schedule</a> <?php if ($sort === 'appointment_date') echo $order === 'asc' ? '↑' : '↓'; ?></th>
                                <th><a href="<?php echo htmlspecialchars($link('service')); ?>" class="text-decoration-none">Service</a> <?php if ($sort === 'service') echo $order === 'asc' ? '↑' : '↓'; ?></th>
                                <th>Dentist</th>
                                <th><a href="<?php echo htmlspecialchars($link('status')); ?>" class="text-decoration-none">Status</a> <?php if ($sort === 'status') echo $order === 'asc' ? '↑' : '↓'; ?></th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php echo renderDentistRows($rows, $returnUrl, $dentistName); ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php echo $pagination_html; ?>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <?php include '../includes/status-confirm-modal.php'; ?>
    <script>
        // Realtime filter for search/status/date with debounce using AJAX
        (function() {
            const form = document.getElementById('filterForm');
            const tableBody = document.querySelector('#appointmentsTable tbody');
            if (!form || !tableBody) return;

            const statusInput = form.querySelector('select[name="status"]');
            const dateInput = form.querySelector('input[name="date"]');
            const searchInput = form.querySelector('input[name="q"]');
            const sortInput = form.querySelector('input[name="sort"]');
            const orderInput = form.querySelector('input[name="order"]');
            let searchTimeout;

            function fetchAppointmentsRealtime() {
                const params = new URLSearchParams(window.location.search);
                params.delete('page');
                params.delete('ajax');
                params.delete('updated');
                params.delete('error');
                params.set('page', '1');
                if (statusInput.value) params.set('status', statusInput.value); else params.delete('status');
                if (dateInput.value) params.set('date', dateInput.value); else params.delete('date');
                if (searchInput.value.trim()) params.set('q', searchInput.value.trim()); else params.delete('q');
                if (sortInput && sortInput.value) params.set('sort', sortInput.value);
                if (orderInput && orderInput.value) params.set('order', orderInput.value);
                params.set('ajax', '1');

                fetch('appointments.php?' + params.toString(), {
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                })
                    .then(res => res.json())
                    .then(data => {
                        tableBody.innerHTML = data.html;
                        const pag = document.getElementById('appointmentsPagination');
                        if (pag && data.pagination) {
                            pag.outerHTML = data.pagination;
                        }
                    })
                    .catch(err => console.error('Error loading appointments:', err));
            }

            function scheduleFetch() {
                if (searchTimeout) {
                    clearTimeout(searchTimeout);
                }
                searchTimeout = setTimeout(fetchAppointmentsRealtime, 500);
            }

            statusInput.addEventListener('change', scheduleFetch);
            dateInput.addEventListener('change', scheduleFetch);
            searchInput.addEventListener('input', scheduleFetch);
            form.addEventListener('submit', function() {
                if (searchTimeout) clearTimeout(searchTimeout);
            });
        })();
    </script>
    </main>
</body>
</html>
