<?php
/**
 * Denthub Dental Clinic - Dentist Schedule Management
 */
require_once '../includes/config.php';
require_once '../includes/database.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php';

requireRole('dentist');

$db = getDB();
$user = getCurrentUser();

// Get dentist ID
$stmt = $db->prepare("SELECT dentist_id FROM dentists WHERE user_id = ?");
$stmt->bind_param("i", $_SESSION['user_id']);
$stmt->execute();
$dentist = $stmt->get_result()->fetch_assoc();

if (!$dentist) {
    die('Dentist record not found.');
}

$dentist_id = $dentist['dentist_id'];
$error = '';
$success = '';

// Load existing schedules
$schedules = [];
$sStmt = $db->prepare("SELECT day_of_week, start_time, end_time FROM dentist_schedules WHERE dentist_id = ? AND is_available = TRUE");
$sStmt->bind_param("i", $dentist_id);
$sStmt->execute();
$res = $sStmt->get_result();
while ($row = $res->fetch_assoc()) {
    $schedules[(int)$row['day_of_week']] = $row;
}

$dayNames = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $available = $_POST['available'] ?? [];
    $start_times = $_POST['start_time'] ?? [];
    $end_times = $_POST['end_time'] ?? [];

    // Basic validation
    foreach ($available as $day => $val) {
        $start = $start_times[$day] ?? '';
        $end = $end_times[$day] ?? '';
        if ($start && $end && $start >= $end) {
            $error = 'End time must be later than start time for ' . $dayNames[$day] . '.';
            break;
        }
        if ($start && $end && ($start < '10:00' || $end > '18:00')) {
            $error = 'Schedule must stay within clinic hours, 10:00 AM to 6:00 PM, for ' . $dayNames[$day] . '.';
            break;
        }
    }

    if (!$error) {
        // Clear existing schedule and recreate from form
        $delStmt = $db->prepare("DELETE FROM dentist_schedules WHERE dentist_id = ?");
        $delStmt->bind_param("i", $dentist_id);
        $delStmt->execute();

        $insStmt = $db->prepare("INSERT INTO dentist_schedules (dentist_id, day_of_week, start_time, end_time, is_available) 
                                 VALUES (?, ?, ?, ?, TRUE)");

        foreach ($available as $day => $val) {
            $day = (int)$day;
            $start = $start_times[$day] ?? '';
            $end = $end_times[$day] ?? '';
            if (!$start || !$end) {
                continue;
            }
            $insStmt->bind_param("iiss", $dentist_id, $day, $start, $end);
            $insStmt->execute();
        }

        $success = 'Schedule updated successfully.';

        // Reload schedules for display
        $schedules = [];
        $sStmt->execute();
        $res = $sStmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $schedules[(int)$row['day_of_week']] = $row;
        }
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <?php echo denthubFaviconTags(); ?>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Schedule - <?php echo APP_NAME; ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link rel="stylesheet" href="../assets/css/style.css">
    <link rel="stylesheet" href="../assets/css/denthub-theme.css">
</head>
<body class="denthub-app">
    <?php require_once 'navbar.php'; ?>

    <main class="denthub-main">
    <div class="container-fluid py-4">
        <h1 class="denthub-page-title mb-4">My Weekly Schedule</h1>

        <?php if ($error): ?>
            <div class="alert alert-danger"><?php echo $error; ?></div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="alert alert-success"><?php echo $success; ?></div>
        <?php endif; ?>

        <div class="card denthub-card-rounded shadow-sm">
            <div class="denthub-card-header text-white">
                <h5 class="mb-0"><i class="bi bi-calendar-week me-2"></i> Configure your availability</h5>
            </div>
            <div class="card-body">
                <form method="POST" action="">
                    <p class="text-muted">
                        Configure the days and times you are available for appointments. Clinic hours are Monday to Sunday, 10:00 AM to 6:00 PM. The last bookable slot is 5:30 PM.
                    </p>
                    <div class="table-responsive">
                        <table class="table table-bordered align-middle">
                            <thead class="table-light">
                                <tr>
                                    <th style="width: 20%;">Day</th>
                                    <th style="width: 10%;">Available</th>
                                    <th style="width: 35%;">Start Time</th>
                                    <th style="width: 35%;">End Time</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php for ($day = 0; $day <= 6; $day++): 
                                    $hasSchedule = isset($schedules[$day]);
                                    $startValue = $hasSchedule ? $schedules[$day]['start_time'] : '10:00:00';
                                    $endValue = $hasSchedule ? $schedules[$day]['end_time'] : '18:00:00';
                                ?>
                                <tr>
                                    <td><strong><?php echo $dayNames[$day]; ?></strong></td>
                                    <td class="text-center">
                                        <input type="checkbox" class="form-check-input" name="available[<?php echo $day; ?>]"
                                               <?php echo $hasSchedule ? 'checked' : ''; ?>>
                                    </td>
                                    <td>
                                        <input type="time" class="form-control" name="start_time[<?php echo $day; ?>]"
                                               min="10:00" max="17:30" step="1800"
                                               value="<?php echo substr($startValue, 0, 5); ?>">
                                    </td>
                                    <td>
                                        <input type="time" class="form-control" name="end_time[<?php echo $day; ?>]"
                                               min="10:30" max="18:00" step="1800"
                                               value="<?php echo substr($endValue, 0, 5); ?>">
                                    </td>
                                </tr>
                                <?php endfor; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="d-grid gap-2 d-md-flex justify-content-md-end mt-3">
                        <button type="submit" class="btn btn-primary">Save Schedule</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

