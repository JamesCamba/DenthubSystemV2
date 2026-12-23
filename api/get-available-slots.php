<?php
/**
 * API: Get Available Time Slots
 * Requires a specific dentist. Slot filtering is duration-aware and uses the
 * exact 1-hour same-day rule in Asia/Manila.
 */
header('Content-Type: application/json');
require_once '../includes/config.php';
require_once '../includes/functions.php';
require_once '../includes/booking-rules.php';

$date = $_GET['date'] ?? '';
$dentist_id = !empty($_GET['dentist_id']) ? intval($_GET['dentist_id']) : null;
$service_id = !empty($_GET['service_id']) ? intval($_GET['service_id']) : null;
$branch_id = !empty($_GET['branch_id']) ? intval($_GET['branch_id']) : 1;
$exclude_appointment_id = !empty($_GET['exclude_appointment_id']) ? intval($_GET['exclude_appointment_id']) : null;

if (empty($date)) {
    echo json_encode(['success' => false, 'message' => 'Date is required']);
    exit;
}

// Validate date format
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
    echo json_encode(['success' => false, 'message' => 'Invalid date format']);
    exit;
}

if ($dentist_id === null || $dentist_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Please select a dentist.', 'slots' => []]);
    exit;
}

if (!dentistIsAssignedToBranch($dentist_id, $branch_id)) {
    echo json_encode(['success' => false, 'message' => 'That dentist is not available for the selected branch.', 'slots' => []]);
    exit;
}

if ($service_id !== null && $service_id > 0 && !dentistIsEligibleForService($dentist_id, $service_id)) {
    echo json_encode(['success' => false, 'message' => 'That dentist is not qualified for the selected service.', 'slots' => []]);
    exit;
}

// Check if date is in the past (Asia/Manila)
if ($date < bookingNow()->format('Y-m-d')) {
    echo json_encode(['success' => false, 'message' => 'Cannot book appointments in the past']);
    exit;
}

// Check if date is blocked for this branch
if (isDateBlocked($date, $branch_id)) {
    echo json_encode(['success' => false, 'message' => 'Date is blocked', 'slots' => []]);
    exit;
}

$slots = getAvailableTimeSlots($date, $dentist_id, $service_id, $branch_id, $exclude_appointment_id);
$formatted_slots = [];

foreach ($slots as $slot) {
    // Same-day slots are only offered when they are at least 1 hour ahead.
    $normalized = normalizeBookingTime($slot['slot_time']);
    if ($normalized === null || bookingLeadTimeError($date, $normalized) !== null) {
        continue;
    }
    $formatted_slots[] = [
        'slot_id' => $slot['slot_id'],
        'slot_time' => $slot['slot_time'],
        'display_time' => formatTime($slot['slot_time'])
    ];
}

echo json_encode([
    'success' => true,
    'slots' => $formatted_slots
]);
