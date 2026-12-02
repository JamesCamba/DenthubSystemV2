<?php
/**
 * Denthub Dental Clinic - Receptionist Calendar (branch scoped)
 */
require_once '../includes/config.php';
require_once '../includes/database.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php';

requireRole('receptionist');

$db = getDB();
$branchId = (int)($_SESSION['branch_id'] ?? 0);
$user = getCurrentUser();

$branches = [];
$stmt = $db->prepare('SELECT branch_id, branch_name FROM branches WHERE branch_id = ? AND is_active = TRUE');
$stmt->bind_param('i', $branchId);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $branches[] = $row;
}

$calendarDentists = [];
$stmt = $db->prepare(
    "SELECT d.dentist_id, d.branch_id, u.full_name
     FROM dentists d JOIN users u ON u.user_id = d.user_id
     WHERE d.is_active = TRUE AND u.is_active = TRUE AND d.branch_id = ?
     ORDER BY u.full_name"
);
$stmt->bind_param('i', $branchId);
$stmt->execute();
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $calendarDentists[] = $row;
}

$year = isset($_GET['year']) ? (int)$_GET['year'] : (int)date('Y');
$month = isset($_GET['month']) ? (int)$_GET['month'] : (int)date('n');

$calendarRole = 'receptionist';
$calendarSelectedBranch = $branchId;
$calendarToday = date('Y-m-d');
$calendarInitialDate = (isset($_GET['year']) || isset($_GET['month']))
    ? sprintf('%04d-%02d-01', $year, $month)
    : $calendarToday;
$calendarMinDate = '2026-02-01';
$calendarMaxDate = date('Y-m-t', strtotime('+6 months'));
$calendarOpenUrl = 'view-appointment.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <?php echo denthubFaviconTags(); ?>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Calendar - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/denthub-theme.css">
</head>
<body class="denthub-app admin-app">
    <?php include 'navbar.php'; ?>

    <main class="denthub-main">
        <div class="container-fluid py-4">
            <h1 class="denthub-page-title mb-3"><i class="bi bi-calendar3 me-2"></i>Calendar</h1>
            <?php include '../includes/calendar-appointments-ui.php'; ?>
        </div>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="../assets/js/appointment-calendar.js"></script>
</body>
</html>
