<?php
/**
 * Shared account top bar: sidebar toggle + profile dropdown.
 *
 * Admin, Dentist and Patient navigation all include this partial so every role
 * shows the same pinned header chrome. The controls are declared as templates
 * and moved into the `.denthub-page-head` built by page-shell.js.
 *
 * Optional variables set before the include:
 *   $topbar_name         Display name of the signed-in account.
 *   $topbar_role         Role label shown under the name and in the menu.
 *   $topbar_email        Email shown in the profile card.
 *   $topbar_profile_href Profile page for the current role (default profile.php).
 */
$topbar_name = trim((string)($topbar_name ?? ''));
if ($topbar_name === '') {
    $topbar_name = 'Account';
}
$topbar_role = trim((string)($topbar_role ?? ''));
$topbar_email = (string)($topbar_email ?? '');
$topbar_profile_href = (string)($topbar_profile_href ?? 'profile.php');

$topbar_initials = '';
$topbar_parts = preg_split('/\s+/', $topbar_name, -1, PREG_SPLIT_NO_EMPTY);
if ($topbar_parts) {
    $topbar_initials = strtoupper(substr($topbar_parts[0], 0, 1));
    if (count($topbar_parts) > 1) {
        $topbar_initials .= strtoupper(substr($topbar_parts[count($topbar_parts) - 1], 0, 1));
    }
}
if ($topbar_initials === '') {
    $topbar_initials = 'A';
}
?>
<!-- ================= App top bar: notification bell + profile control + mobile toggle ================= -->
<?php require_once __DIR__ . '/notification-bell.php'; ?>

<template id="dhAppTopStartTemplate">
    <button class="admin-sidebar-toggle" type="button" data-bs-toggle="offcanvas" data-bs-target="#sidebarOffcanvas" aria-label="Toggle navigation">
        <i class="bi bi-list"></i>
    </button>
</template>

<template id="dhAppTopEndTemplate">
    <div class="dropdown admin-profile">
        <button class="admin-profile-btn dropdown-toggle" type="button" id="appProfileDropdown" data-bs-toggle="dropdown" aria-expanded="false">
            <span class="admin-avatar"><?php echo htmlspecialchars($topbar_initials); ?></span>
            <span class="admin-profile-meta">
                <span class="admin-profile-name"><?php echo htmlspecialchars($topbar_name); ?></span>
                <?php if ($topbar_role !== ''): ?>
                    <span class="admin-profile-role"><?php echo htmlspecialchars($topbar_role); ?></span>
                <?php endif; ?>
            </span>
        </button>
        <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="appProfileDropdown">
            <li>
                <div class="admin-profile-card">
                    <span class="admin-profile-full-name"><?php echo htmlspecialchars($topbar_name); ?></span>
                    <?php if ($topbar_email !== ''): ?>
                        <span class="admin-profile-email"><?php echo htmlspecialchars($topbar_email); ?></span>
                    <?php endif; ?>
                    <?php if ($topbar_role !== ''): ?>
                        <span class="admin-profile-badge"><?php echo htmlspecialchars($topbar_role); ?></span>
                    <?php endif; ?>
                </div>
            </li>
            <li><a class="dropdown-item" href="<?php echo htmlspecialchars($topbar_profile_href); ?>"><i class="bi bi-person me-2"></i> Profile</a></li>
            <li><a class="dropdown-item" href="../logout.php" data-app-logout><i class="bi bi-box-arrow-right me-2"></i> Logout</a></li>
        </ul>
    </div>
</template>

<!-- Logout confirmation (uses the existing logout endpoint) -->
<div class="modal fade" id="denthubLogoutModal" tabindex="-1" aria-labelledby="denthubLogoutModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="denthubLogoutModalLabel"><i class="bi bi-box-arrow-right me-2"></i>Confirm logout</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                Are you sure you want to log out of Denthub?
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <a href="../logout.php" class="btn btn-danger">Logout</a>
            </div>
        </div>
    </div>
</div>

<script>
    /* Move the profile control and mobile menu button into the pinned page header. */
    (function () {
        var startTpl = document.getElementById('dhAppTopStartTemplate');
        var endTpl = document.getElementById('dhAppTopEndTemplate');
        var notifTpl = document.getElementById('dhNotificationTemplate');

        function mount() {
            var main = document.querySelector('main.denthub-main');
            if (!main) return;
            var head = main.querySelector('.denthub-page-head');
            if (!head || head.dataset.dhAppBar === '1') return;
            head.dataset.dhAppBar = '1';
            if (startTpl && startTpl.content && startTpl.content.firstElementChild) {
                head.insertBefore(startTpl.content.firstElementChild.cloneNode(true), head.firstChild);
            }
            if (notifTpl && notifTpl.content && notifTpl.content.firstElementChild) {
                head.appendChild(notifTpl.content.firstElementChild.cloneNode(true));
            }
            if (endTpl && endTpl.content && endTpl.content.firstElementChild) {
                head.appendChild(endTpl.content.firstElementChild.cloneNode(true));
            }
        }

        function watch() {
            var main = document.querySelector('main.denthub-main');
            if (!main) return;
            mount();
            if (window.MutationObserver) {
                var observer = new MutationObserver(mount);
                observer.observe(main, { childList: true });
                window.setTimeout(function () { observer.disconnect(); }, 4000);
            }
        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', watch);
        } else {
            watch();
        }
        window.addEventListener('load', mount);
    })();

    /* Ask before logging out. Without JS the link still logs out directly. */
    document.addEventListener('click', function (e) {
        var trigger = e.target.closest('[data-app-logout]');
        if (!trigger) return;
        e.preventDefault();

        var menu = trigger.closest('.dropdown-menu');
        if (menu && menu.previousElementSibling && window.bootstrap && bootstrap.Dropdown) {
            var dropdown = bootstrap.Dropdown.getInstance(menu.previousElementSibling);
            if (dropdown) dropdown.hide();
        }

        var canvas = document.getElementById('sidebarOffcanvas');
        if (canvas && window.bootstrap && bootstrap.Offcanvas) {
            var offcanvas = bootstrap.Offcanvas.getInstance(canvas);
            if (offcanvas) offcanvas.hide();
        }

        var modalEl = document.getElementById('denthubLogoutModal');
        if (!modalEl || !window.bootstrap) {
            window.location.href = trigger.getAttribute('href');
            return;
        }
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    });
</script>
