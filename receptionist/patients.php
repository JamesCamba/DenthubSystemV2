<?php
/**
 * Denthub Dental Clinic - Receptionist Patients (patients with appointments at this branch)
 */
require_once '../includes/config.php';
require_once '../includes/database.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php';

requireRole('receptionist');

$db = getDB();
$branchId = (int)($_SESSION['branch_id'] ?? 0);
$user = getCurrentUser();
$search = trim((string)($_GET['q'] ?? ''));

$where = ['a.branch_id = ?'];
$params = [$branchId];
$types = 'i';
if ($search !== '') {
    $where[] = '(p.first_name ILIKE ? OR p.last_name ILIKE ? OR p.patient_number ILIKE ? OR p.phone ILIKE ?)';
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like, $like);
    $types .= 'ssss';
}

$sql = "SELECT p.patient_id, p.patient_number, p.first_name, p.last_name, p.phone, p.email, p.birthdate,
               COUNT(a.appointment_id) AS visits, MAX(a.appointment_date) AS last_visit
        FROM patients p
        JOIN appointments a ON a.patient_id = p.patient_id
        WHERE " . implode(' AND ', $where) . "
        GROUP BY p.patient_id, p.patient_number, p.first_name, p.last_name, p.phone, p.email, p.birthdate
        ORDER BY last_visit DESC, p.last_name
        LIMIT 100";
$stmt = $db->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$rows = [];
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $rows[] = $row;
}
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
<body class="denthub-app admin-app">
    <?php include 'navbar.php'; ?>

    <main class="denthub-main">
    <div class="container-fluid py-4">
        <h1 class="denthub-page-title mb-4"><i class="bi bi-people me-2"></i>Patients</h1>

        <form class="card card-body mb-4" method="GET">
            <div class="row g-2 align-items-end">
                <div class="col-12 col-md-8">
                    <label class="form-label small mb-1" for="q">Search patients seen at this branch</label>
                    <input type="search" class="form-control" id="q" name="q" value="<?php echo htmlspecialchars($search); ?>" placeholder="Name, patient number or phone">
                </div>
                <div class="col-12 col-md-4 d-flex gap-2">
                    <button class="btn btn-primary flex-grow-1">Search</button>
                    <a href="patients.php" class="btn btn-outline-secondary">Reset</a>
                </div>
            </div>
        </form>

        <div class="card">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead><tr><th>Patient</th><th>Patient #</th><th>Phone</th><th>Visits</th><th>Last visit</th><th></th></tr></thead>
                        <tbody>
                        <?php if (!$rows): ?>
                            <tr><td colspan="6" class="text-center text-muted py-4">No patients found for this branch.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($rows as $row): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($row['last_name'] . ', ' . $row['first_name']); ?></td>
                                <td><code><?php echo htmlspecialchars($row['patient_number']); ?></code></td>
                                <td><?php echo htmlspecialchars(maskPhone($row['phone'] ?? '')); ?></td>
                                <td><?php echo (int)$row['visits']; ?></td>
                                <td><?php echo $row['last_visit'] ? formatDate($row['last_visit']) : '-'; ?></td>
                                <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="view-patient.php?id=<?php echo (int)$row['patient_id']; ?>">View</a></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
