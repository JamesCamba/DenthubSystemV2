<?php
/**
 * API: Dentist branch assignment.
 *
 * A staff account's dedicated branch is assigned when the account is created
 * and cannot be changed afterwards. This endpoint is kept only to reject any
 * stale or crafted request instead of silently modifying the branch.
 */
require_once '../includes/config.php';
require_once '../includes/database.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php';

header('Content-Type: application/json');

requireRole('dentist');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Invalid method']);
    exit;
}

http_response_code(403);
echo json_encode([
    'success' => false,
    'message' => 'Branch assignments are fixed and cannot be changed.',
]);
