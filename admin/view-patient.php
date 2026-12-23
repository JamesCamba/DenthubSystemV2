<?php
/**
 * Denthub Dental Clinic - Admin Patient Record (all patients)
 * Uses the same layout as the Receptionist and Dentist patient detail pages.
 */
require_once '../includes/config.php';
require_once '../includes/database.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php';
require_once '../includes/treatment-records.php';
require_once '../includes/treatment-media.php';

requireRole(['admin', 'staff']);

$db = getDB();
$patientId = (int)($_GET['id'] ?? 0);

$stmt = $db->prepare('SELECT * FROM patients WHERE patient_id = ?');
$stmt->bind_param('i', $patientId);
$stmt->execute();
$patient = $stmt->get_result()->fetch_assoc();
if (!$patient) {
    header('Location: patients.php');
    exit;
}

// Admin sees every appointment for the patient.
$stmt = $db->prepare(
    "SELECT a.appointment_id, a.appointment_number, a.appointment_date, a.appointment_time, a.status,
            s.service_name, u.full_name AS dentist_name
     FROM appointments a
     JOIN services s ON s.service_id = a.service_id
     LEFT JOIN dentists d ON d.dentist_id = a.dentist_id
     LEFT JOIN users u ON u.user_id = d.user_id
     WHERE a.patient_id = ?
     ORDER BY a.appointment_date DESC, a.appointment_time DESC
     LIMIT 30"
);
$stmt->bind_param('i', $patientId);
$stmt->execute();
$appointments = [];
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $appointments[] = $row;
}

// Admin sees every non-deleted treatment record and its images.
$stmt = $db->prepare(
    "SELECT tr.*, u.full_name AS created_by_name
     FROM treatment_records tr
     LEFT JOIN users u ON u.user_id = tr.created_by_user_id
     WHERE tr.patient_id = ? AND tr.is_deleted = FALSE
     ORDER BY tr.created_at DESC"
);
$stmt->bind_param('i', $patientId);
$stmt->execute();
$records = [];
$res = $stmt->get_result();
while ($row = $res->fetch_assoc()) {
    $records[] = $row;
}
$imagesByRecord = treatmentImagesForRecords(array_map(function ($r) { return (int)$r['record_id']; }, $records));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <?php echo denthubFaviconTags(); ?>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Patient Record - <?php echo APP_NAME; ?></title>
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
            <h1 class="denthub-page-title mb-0"><?php echo htmlspecialchars($patient['first_name'] . ' ' . $patient['last_name']); ?></h1>
            <div class="d-flex flex-wrap gap-2">
                <a href="add-appointment.php?patient_id=<?php echo (int)$patient['patient_id']; ?>" class="btn btn-primary">
                    <i class="bi bi-plus-circle"></i> New Appointment
                </a>
                <a href="patients.php" class="btn btn-secondary">Back to patients</a>
            </div>
        </div>

        <div class="row g-4">
            <div class="col-lg-4">
                <div class="card">
                    <div class="card-header"><h5 class="mb-0">Patient information</h5></div>
                    <div class="card-body">
                        <dl class="row mb-0 dh-detail-list">
                            <dt class="col-5">Patient #</dt><dd class="col-7"><code><?php echo htmlspecialchars($patient['patient_number']); ?></code></dd>
                            <dt class="col-5">Name</dt><dd class="col-7"><?php echo htmlspecialchars($patient['first_name'] . ' ' . $patient['last_name']); ?></dd>
                            <?php if (!empty($patient['middle_name'])): ?>
                                <dt class="col-5">Middle name</dt><dd class="col-7"><?php echo htmlspecialchars($patient['middle_name']); ?></dd>
                            <?php endif; ?>
                            <dt class="col-5">Phone</dt>
                            <dd class="col-7">
                                <span class="sensitive-value">
                                    <span class="sensitive-masked"><?php echo htmlspecialchars(maskPhone($patient['phone'] ?? '')); ?></span>
                                    <span class="sensitive-full d-none"><?php echo htmlspecialchars($patient['phone'] ?? ''); ?></span>
                                    <button type="button" class="btn btn-sm btn-outline-secondary sensitive-toggle ms-1" aria-label="Show phone">
                                        <i class="bi bi-eye"></i>
                                    </button>
                                </span>
                            </dd>
                            <dt class="col-5">Email</dt>
                            <dd class="col-7">
                                <span class="sensitive-value">
                                    <span class="sensitive-masked"><?php echo htmlspecialchars(maskEmail($patient['email'] ?? '')); ?></span>
                                    <span class="sensitive-full d-none"><?php echo htmlspecialchars($patient['email'] ?? ''); ?></span>
                                    <button type="button" class="btn btn-sm btn-outline-secondary sensitive-toggle ms-1" aria-label="Show email">
                                        <i class="bi bi-eye"></i>
                                    </button>
                                </span>
                            </dd>
                            <dt class="col-5">Birthdate</dt><dd class="col-7"><?php echo $patient['birthdate'] ? formatDate($patient['birthdate']) : '-'; ?></dd>
                            <?php if (!empty($patient['gender'])): ?>
                                <dt class="col-5">Gender</dt><dd class="col-7"><?php echo htmlspecialchars($patient['gender']); ?></dd>
                            <?php endif; ?>
                            <?php if (!empty($patient['address'])): ?>
                                <dt class="col-5">Address</dt><dd class="col-7"><?php echo nl2br(htmlspecialchars($patient['address'])); ?></dd>
                            <?php endif; ?>
                            <dt class="col-5">Registered</dt><dd class="col-7"><?php echo htmlspecialchars(formatDateTimeUtcToApp($patient['created_at'] ?? '')); ?></dd>
                            <dt class="col-5">Allergies</dt><dd class="col-7"><?php echo htmlspecialchars($patient['allergies'] ?: 'None recorded'); ?></dd>
                            <?php if (!empty($patient['medical_history'])): ?>
                                <dt class="col-5">Medical history</dt><dd class="col-7"><?php echo nl2br(htmlspecialchars($patient['medical_history'])); ?></dd>
                            <?php endif; ?>
                        </dl>
                    </div>
                </div>
            </div>

            <div class="col-lg-8">
                <div class="card mb-4">
                    <div class="card-header"><h5 class="mb-0">Appointments</h5></div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead><tr><th>Reference</th><th>Schedule</th><th>Service</th><th>Dentist</th><th>Status</th><th></th></tr></thead>
                                <tbody>
                                <?php if (!$appointments): ?>
                                    <tr><td colspan="6" class="text-center text-muted py-4">No appointments found.</td></tr>
                                <?php endif; ?>
                                <?php foreach ($appointments as $apt): ?>
                                    <tr>
                                        <td><code><?php echo htmlspecialchars($apt['appointment_number']); ?></code></td>
                                        <td class="text-nowrap"><?php echo formatDate($apt['appointment_date']); ?><span class="d-block small text-muted"><?php echo formatTime($apt['appointment_time']); ?></span></td>
                                        <td><?php echo htmlspecialchars($apt['service_name']); ?></td>
                                        <td><?php echo htmlspecialchars($apt['dentist_name'] ?: 'Not assigned'); ?></td>
                                        <td><span class="badge bg-<?php echo getStatusBadge($apt['status']); ?>"><?php echo ucfirst(str_replace('_', ' ', $apt['status'])); ?></span></td>
                                        <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="view-appointment.php?id=<?php echo (int)$apt['appointment_id']; ?>">View</a></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header"><h5 class="mb-0">Treatment records</h5></div>
                    <div class="card-body">
                        <?php if (!$records): ?>
                            <p class="text-muted mb-0">No treatment records found.</p>
                        <?php endif; ?>
                        <?php foreach ($records as $record): ?>
                            <?php $images = $imagesByRecord[(int)$record['record_id']] ?? []; ?>
                            <article class="dh-tr-record">
                                <header class="dh-tr-record-head">
                                    <div>
                                        <strong><?php echo htmlspecialchars($record['service_name']); ?></strong>
                                        <span class="text-muted small d-block"><?php echo htmlspecialchars(formatDateTimeUtcToApp($record['created_at'])); ?> · <?php echo htmlspecialchars(treatmentCreatorLabel($record)); ?></span>
                                    </div>
                                    <?php if (!empty($record['follow_up_date'])): ?>
                                        <span class="badge bg-info text-dark">Follow-up <?php echo formatDate($record['follow_up_date']); ?></span>
                                    <?php endif; ?>
                                </header>
                                <p class="dh-tr-details"><?php echo nl2br(htmlspecialchars($record['treatment_details'])); ?></p>
                                <?php if (!empty($record['notes'])): ?><p class="dh-tr-notes"><strong>Notes:</strong> <?php echo nl2br(htmlspecialchars($record['notes'])); ?></p><?php endif; ?>
                                <?php echo treatmentMediaGallery($images, false, (string)$record['service_name']); ?>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    </main>

    <?php echo treatmentMediaAssets(false); ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('click', function (e) {
            const btn = e.target.closest('.sensitive-toggle');
            if (!btn) return;
            const container = btn.closest('.sensitive-value');
            if (!container) return;
            const masked = container.querySelector('.sensitive-masked');
            const full = container.querySelector('.sensitive-full');
            const icon = btn.querySelector('i');
            const isShowing = full && !full.classList.contains('d-none');
            if (isShowing) {
                if (full) full.classList.add('d-none');
                if (masked) masked.classList.remove('d-none');
                if (icon) {
                    icon.classList.remove('bi-eye-slash');
                    icon.classList.add('bi-eye');
                }
                btn.setAttribute('aria-label', 'Show value');
            } else {
                if (full) full.classList.remove('d-none');
                if (masked) masked.classList.add('d-none');
                if (icon) {
                    icon.classList.remove('bi-eye');
                    icon.classList.add('bi-eye-slash');
                }
                btn.setAttribute('aria-label', 'Hide value');
            }
        });
    </script>
</body>
</html>
