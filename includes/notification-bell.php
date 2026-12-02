<?php
/**
 * Notification bell + dropdown panel. Included by the shared app top bar for
 * every dashboard role. Rendered as a template and mounted beside the profile
 * control, so it appears immediately before the profile button.
 */
require_once __DIR__ . '/notifications.php';

$dhRecipient = notificationSessionRecipient();
$dhUnread = $dhRecipient ? notificationUnreadCount($dhRecipient) : 0;
?>
<template id="dhNotificationTemplate">
    <div class="dh-notif" id="dhNotificationCenter" data-notif-endpoint="../api/notifications.php">
        <button type="button" class="dh-notif-btn" id="dhNotifButton" aria-label="Notifications"
                aria-haspopup="true" aria-expanded="false">
            <i class="bi bi-bell"></i>
            <span class="dh-notif-dot" id="dhNotifDot" <?php echo $dhUnread > 0 ? '' : 'hidden'; ?>></span>
        </button>
        <div class="dh-notif-panel" id="dhNotifPanel" role="dialog" aria-label="Notifications" hidden>
            <div class="dh-notif-head">
                <strong>Notifications</strong>
                <button type="button" class="dh-notif-link" id="dhNotifMarkAll">Mark all read</button>
            </div>
            <div class="dh-notif-tools">
                <div class="dh-notif-search">
                    <i class="bi bi-search" aria-hidden="true"></i>
                    <input type="search" id="dhNotifSearch" placeholder="Search notifications" aria-label="Search notifications" autocomplete="off">
                </div>
                <div class="dh-notif-filters" role="group" aria-label="Filter notifications">
                    <button type="button" class="dh-notif-filter is-active" data-filter="all">All</button>
                    <button type="button" class="dh-notif-filter" data-filter="unread">Unread</button>
                    <button type="button" class="dh-notif-filter" data-filter="read">Read</button>
                </div>
            </div>
            <div class="dh-notif-list" id="dhNotifList" aria-live="polite">
                <p class="dh-notif-empty">Loading…</p>
            </div>
        </div>
    </div>
</template>
<script src="../assets/js/notifications.js" defer></script>
