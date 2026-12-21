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
            if (!notificationMarkAllRead($recipient)) {
                http_response_code(500);
                echo json_encode(['success' => false, 'message' => 'Could not update notifications']);
                exit;
            }
        } elseif ($action === 'set_read' || $action === 'set_unread') {
            $id = (int)($_POST['id'] ?? 0);
            if ($id <= 0) {
                http_response_code(422);
                echo json_encode(['success' => false, 'message' => 'Invalid notification']);
                exit;
            }
            if (!notificationMarkRead($id, $recipient, $action === 'set_read')) {
                http_response_code(500);
                echo json_encode(['success' => false, 'message' => 'Could not update the notification']);
                exit;
            }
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
    $items = notificationApplyDisplayFormatting($items);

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

function notificationDisplayRoleLabel(string $role): string
{
    $labels = [
        'admin' => 'Admin',
        'dentist' => 'Dentist',
        'receptionist' => 'Receptionist',
        'staff' => 'Staff',
        'patient' => 'Patient',
    ];
    $key = strtolower(trim($role));
    return $labels[$key] ?? ($key !== '' ? ucfirst(str_replace('_', ' ', $key)) : 'Staff');
}

/** Presentation-only: shorten stored notification text without touching storage. */
function notificationConciseText(string $message): string
{
    $message = trim(preg_replace('/\s+/u', ' ', $message));
    if ($message === '') {
        return '';
    }
    $parts = array_map('trim', explode('·', $message));
    $clean = [];
    foreach ($parts as $index => $part) {
        if ($part === '') {
            continue;
        }
        if (stripos($part, 'Concern:') === 0) {
            continue;
        }
        if ($index === 1 && preg_match('/\d{4}.* at /i', $part)) {
            $part = preg_replace('/ at /i', ' ', $part, 1);
        }
        $clean[] = $part;
    }
    $text = implode(' · ', $clean);
    $limit = 120;
    if (function_exists('mb_strlen') && mb_strlen($text) > $limit) {
        $cut = mb_substr($text, 0, $limit - 1);
        $space = mb_strrpos($cut, ' ');
        if ($space !== false && $space > $limit * 0.6) {
            $cut = mb_substr($cut, 0, $space);
        }
        $text = rtrim($cut, " ·,.;") . '…';
    }
    return $text;
}

/** Presentation-only formatting for notification rows. */
function notificationApplyDisplayFormatting(array $items): array
{
    if (!$items) {
        return $items;
    }

    $recordIds = [];
    foreach ($items as $item) {
        if (!empty($item['treatment_record_id'])) {
            $recordIds[(int)$item['treatment_record_id']] = true;
        }
    }

    $recordMeta = [];
    if ($recordIds) {
        try {
            $ids = array_keys($recordIds);
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $pdo = getDB()->getPDO();
            $stmt = $pdo->prepare(
                "SELECT tr.record_id, tr.service_name, tr.created_at, tr.created_by_role,
                        u.full_name AS creator_name,
                        (SELECT COUNT(*) FROM treatment_record_images tri
                          WHERE tri.record_id = tr.record_id AND tri.is_deleted = FALSE) AS image_count
                 FROM treatment_records tr
                 LEFT JOIN users u ON u.user_id = tr.created_by_user_id
                 WHERE tr.record_id IN ($placeholders)"
            );
            $stmt->execute($ids);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $recordMeta[(int)$row['record_id']] = $row;
            }
        } catch (Throwable $e) {
            error_log('notification display meta failed: ' . $e->getMessage());
        }
    }

    foreach ($items as &$item) {
        $recordId = (int)($item['treatment_record_id'] ?? 0);
        if ($recordId > 0 && isset($recordMeta[$recordId])) {
            $meta = $recordMeta[$recordId];
            $when = formatDateTimeUtcToApp((string)$meta['created_at']);
            $creator = trim((string)($meta['creator_name'] ?? ''));
            if ($creator === '') {
                $creator = 'Staff';
            }
            $actor = $creator . ' (' . notificationDisplayRoleLabel((string)($meta['created_by_role'] ?? '')) . ')';
            $images = (int)($meta['image_count'] ?? 0);
            $item['message'] = $when . ' · ' . $actor . "\n"
                . 'Treatment record #' . $recordId . ' (' . $meta['service_name'] . ') with ' . $images . ' image(s).';
            unset($item['treatment_record_id']);
            continue;
        }
        $item['message'] = notificationConciseText((string)($item['message'] ?? ''));
        unset($item['treatment_record_id']);
    }
    unset($item);

    return $items;
}
