<?php
/**
 * API: notification center (list, unread count, mark read/unread, mark all).
 * Session-scoped: a user only ever reads or changes their own notifications.
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/notifications.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');

$recipient = notificationSessionRecipient();
if (!$recipient) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Authentication required']);
    exit;
}

$role = (string)($_SESSION['role'] ?? 'patient');
$base = $role === 'dentist' ? '../dentist/' : ($role === 'receptionist' ? '../receptionist/' : ($role === 'admin' || $role === 'staff' ? '../admin/' : '../patient/'));

try {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = $_POST['action'] ?? '';
        if ($action === 'mark_all_read') {
            notificationMarkAllRead($recipient);
        } elseif ($action === 'set_read' || $action === 'set_unread') {
            $id = (int)($_POST['id'] ?? 0);
            if ($id <= 0) {
                http_response_code(422);
                echo json_encode(['success' => false, 'message' => 'Invalid notification']);
                exit;
            }
            notificationMarkRead($id, $recipient, $action === 'set_read');
        } else {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'Unknown action']);
            exit;
        }
    }

    $filter = $_GET['filter'] ?? 'all';
    $search = trim((string)($_GET['q'] ?? ''));
    $items = notificationList($recipient, $filter, $search, 20);

    foreach ($items as &$item) {
        $url = (string)($item['action_url'] ?? '');
        $item['url'] = $url !== '' ? $base . ltrim($url, '/') : '';
        $item['time_ago'] = notificationTimeAgo((string)$item['created_at']);
        unset($item['action_url']);
    }
    unset($item);

    echo json_encode([
        'success' => true,
        'unread' => notificationUnreadCount($recipient),
        'items' => $items,
    ], JSON_UNESCAPED_UNICODE | (defined('JSON_INVALID_UTF8_SUBSTITUTE') ? JSON_INVALID_UTF8_SUBSTITUTE : 0));
} catch (Throwable $e) {
    error_log('notifications API failed: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Could not load notifications']);
}

function notificationTimeAgo(string $timestamp): string
{
    $timestamp = trim($timestamp);
    if ($timestamp === '') {
        return '';
    }
    try {
        // PostgreSQL TIMESTAMP columns (created_at) store UTC wall-clock values
        // from CURRENT_TIMESTAMP, the same convention used by
        // formatDateTimeUtcToApp(). Parse the value as UTC once, then compare
        // against the real current time; never reinterpret it as local time.
        $utcTs = new DateTimeImmutable($timestamp, new DateTimeZone('UTC'));
        $appTz = new DateTimeZone(defined('TIMEZONE') ? TIMEZONE : 'Asia/Manila');
    } catch (Exception $e) {
        return '';
    }
    $diff = max(0, time() - $utcTs->getTimestamp());
    if ($diff < 60) {
        return 'Just now';
    }
    if ($diff < 3600) {
        return (int)floor($diff / 60) . 'm ago';
    }
    if ($diff < 86400) {
        return (int)floor($diff / 3600) . 'h ago';
    }
    if ($diff < 604800) {
        return (int)floor($diff / 86400) . 'd ago';
    }
    return $utcTs->setTimezone($appTz)->format('M j, Y');
}
