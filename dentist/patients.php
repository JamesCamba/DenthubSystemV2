<?php
/**
 * Denthub Dental Clinic - Dentist Patients
 * Only patients with appointments assigned to this dentist. Visits count only completed appointments.
 */
require_once '../includes/config.php';
require_once '../includes/database.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php';
require_once '../includes/listing-ui.php';
require_once '../includes/patient-list-shared.php';

requireRole('dentist');

$db = getDB();
$user = getCurrentUser();
$search = trim((string)($_GET['q'] ?? ''));
$page = max(1, (int)($_GET['page'] ?? 1));
$perPage = 12;

$stmt = $db->prepare('SELECT dentist_id FROM dentists WHERE user_id = ?');
$stmt->bind_param('i', $_SESSION['user_id']);
$stmt->execute();
$dentist = $stmt->get_result()->fetch_assoc();
$dentistId = (int)($dentist['dentist_id'] ?? 0);

$rows = [];
$totalRows = 0;
$totalPages = 1;


if ($dentistId > 0) {
    $where = ['a.dentist_id = ?'];
    $params = [$dentistId];
    $types = 'i';
    if ($search !== '') {
        $where[] = "(p.first_name ILIKE ? OR p.last_name ILIKE ? OR (p.first_name || ' ' || p.last_name) ILIKE ? OR (p.last_name || ', ' || p.first_name) ILIKE ? OR p.patient_number ILIKE ? OR p.phone ILIKE ?)";
        $like = '%' . $search . '%';
        array_push($params, $like, $like, $like, $like, $like, $like);
        $types .= 'ssssss';
    }
    $whereSql = implode(' AND ', $where);

    $countStmt = $db->prepare("SELECT COUNT(DISTINCT p.patient_id) AS total
                               FROM patients p
                               JOIN appointments a ON a.patient_id = p.patient_id
                               WHERE $whereSql");
    $countStmt->bind_param($types, ...$params);
    $countStmt->execute();
    $totalRows = (int)($countStmt->get_result()->fetch_assoc()['total'] ?? 0);
    $totalPages = max(1, (int)ceil($totalRows / $perPage));
    $page = min($page, $totalPages);
    $offset = ($page - 1) * $perPage;

    $sql = "SELECT p.patient_id, p.patient_number, p.first_name, p.last_name, p.phone,
                   COUNT(CASE WHEN a.status = 'completed' THEN 1 END) AS visits,
                   MAX(CASE WHEN a.status = 'completed' THEN a.appointment_date END) AS last_visit
            FROM patients p
            JOIN appointments a ON a.patient_id = p.patient_id
            WHERE $whereSql
            GROUP BY p.patient_id, p.patient_number, p.first_name, p.last_name, p.phone
            ORDER BY last_visit DESC NULLS LAST, p.last_name, p.first_name
            LIMIT $perPage OFFSET $offset";
    $stmt = $db->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $rows[] = $row;
    }
}

$paginationQuery = ['q' => $search];
$footerHtml = dhListingPagination($page, $totalPages, $totalRows, $paginationQuery, 'page', '', 'patients', 'card-header dh-pat-pagination');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <?php echo denthubFaviconTags(); ?>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Patients - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/denthub-theme.css">
</head>
<body class="denthub-app">
    <?php require_once 'navbar.php'; ?>

    <main class="denthub-main">
    <div class="container-fluid py-4">
        <h1 class="denthub-page-title mb-4"><i class="bi bi-people me-2"></i>Patients</h1>

        <?php dhPatientsSearchForm($search, 'Search patients you have appointments with', 'Name, patient number or phone'); ?>

        <?php dhPatientsTable($rows, $footerHtml); ?>
    </div>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../assets/js/patient-search.js"></script>
</body>
</html>
