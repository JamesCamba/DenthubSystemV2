<?php
/**
 * Denthub Dental Clinic - Patient Records
 *
 * Lists only the signed-in patient's own appointments. Every row opens the
 * existing appointment details page, which also checks patient ownership and
 * shows treatment records and Before/After images read-only.
 */
require_once '../includes/config.php';
require_once '../includes/database.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php';

requirePatientLogin();

$db = getDB();
$patient_id = (int)$_SESSION['patient_id'];

$stmt = $db->prepare("SELECT a.appointment_id, a.appointment_number, a.appointment_date, a.appointment_time,
                             a.status, s.service_name, u.full_name AS dentist_name, b.branch_name
                      FROM appointments a
                      JOIN services s ON a.service_id = s.service_id
                      LEFT JOIN dentists d ON a.dentist_id = d.dentist_id
                      LEFT JOIN users u ON d.user_id = u.user_id
                      JOIN branches b ON a.branch_id = b.branch_id
                      WHERE a.patient_id = ?
                      ORDER BY a.appointment_date DESC, a.appointment_time DESC");
$stmt->bind_param("i", $patient_id);
$stmt->execute();
$appointments = $stmt->get_result();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <?php echo denthubFaviconTags(); ?>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Records - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/denthub-theme.css">
</head>
<body class="denthub-app">
    <?php require_once '../includes/patient-sidebar.php'; ?>

    <main class="denthub-main">
    <div class="container py-5">
        <div class="row mb-4">
            <div class="col">
                <h2 class="denthub-page-title mb-1">My Records</h2>
                <p class="text-muted mb-0">View your appointments and treatment records.</p>
            </div>
        </div>

        <div class="card">
            <div class="card-header denthub-card-header denthub-header-green">
                <h5 class="mb-0"><i class="bi bi-file-earmark-medical me-2"></i>Appointment Records</h5>
            </div>
            <div class="card-body">
                <?php if ($appointments->num_rows > 0): ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Reference #</th>
                                    <th>Service</th>
                                    <th>Date</th>
                                    <th>Time</th>
                                    <th>Dentist</th>
                                    <th>Branch</th>
                                    <th>Status</th>
                                    <th>Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while ($apt = $appointments->fetch_assoc()): ?>
                                    <tr>
                                        <td><span class="ref-number"><?php echo htmlspecialchars($apt['appointment_number']); ?></span></td>
                                        <td><?php echo htmlspecialchars($apt['service_name']); ?></td>
                                        <td><?php echo formatDate($apt['appointment_date']); ?></td>
                                        <td><?php echo formatTime($apt['appointment_time']); ?></td>
                                        <td><?php echo $apt['dentist_name'] ? htmlspecialchars($apt['dentist_name']) : 'N/A'; ?></td>
                                        <td><?php echo htmlspecialchars($apt['branch_name'] ?? ''); ?></td>
                                        <td>
                                            <span class="badge bg-<?php echo getStatusBadge($apt['status']); ?>">
                                                <?php echo ucfirst(str_replace('_', ' ', $apt['status'])); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <a href="view-appointment.php?id=<?php echo (int)$apt['appointment_id']; ?>" class="btn btn-sm btn-outline-primary">
                                                View
                                            </a>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="dh-empty-state text-center py-4">
                        <i class="bi bi-calendar-x d-block mb-2" style="font-size: 2rem; opacity: 0.65;"></i>
                        <p class="text-muted mb-3">You have no appointment records yet.</p>
                        <a href="../book-appointment.php" class="btn btn-primary"><i class="bi bi-calendar-plus me-1"></i>Book Appointment</a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
