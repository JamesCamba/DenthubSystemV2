<?php
if (!isset($user)) {
    $user = getCurrentUser();
}
$asset_img = '../assets/images';
$current = basename($_SERVER['PHP_SELF']);

// Logged-in admin details for the sticky top bar (existing session/database record)
$admin_name = trim((string)($user['full_name'] ?? ''));
if ($admin_name === '') {
    $admin_name = (string)($user['username'] ?? 'Administrator');
}
$admin_email = (string)($user['email'] ?? '');
$admin_role = !empty($user['role']) ? ucfirst($user['role']) : 'Administrator';
$admin_initials = '';
$admin_name_parts = preg_split('/\s+/', $admin_name, -1, PREG_SPLIT_NO_EMPTY);
if ($admin_name_parts) {
    $admin_initials = strtoupper(substr($admin_name_parts[0], 0, 1));
    if (count($admin_name_parts) > 1) {
        $admin_initials .= strtoupper(substr($admin_name_parts[count($admin_name_parts) - 1], 0, 1));
    }
}
if ($admin_initials === '') {
    $admin_initials = 'A';
}
?>
<!-- Mobile top bar: hamburger + logo (visible only on small screens) -->
<div class="denthub-mobile-topbar">
    <button class="btn btn-outline-light btn-sidebar-toggle" type="button" data-bs-toggle="offcanvas" data-bs-target="#sidebarOffcanvas" aria-label="Toggle menu">
        <i class="bi bi-list" style="font-size: 1.5rem;"></i>
    </button>
    <a href="dashboard.php" class="d-flex align-items-center text-white text-decoration-none brand-img-wrap">
        <img src="<?php echo $asset_img; ?>/logowblue.png" alt="Logo" onerror="this.style.display='none'; this.nextElementSibling.style.display='inline';">
        <span class="d-none"><i class="bi bi-tooth me-1"></i></span>
        <img src="<?php echo $asset_img; ?>/denthubtxt.png" alt="DENTHUB" onerror="this.style.display='none'; this.nextElementSibling.style.display='inline';">
        <!-- <span class="d-none fw-bold ms-1">DENTHUB</span> -->
    </a>
</div>

<!-- Offcanvas sidebar (mobile) -->
<div class="offcanvas offcanvas-start denthub-sidebar-offcanvas d-lg-none" tabindex="-1" id="sidebarOffcanvas">
    <div class="offcanvas-header">
        <div class="sidebar-brand d-flex align-items-center brand-img-wrap">
            <img src="<?php echo $asset_img; ?>/logowblue.png" alt="Logo" onerror="this.style.display='none'">
            <img src="<?php echo $asset_img; ?>/denthubtxt.png" alt="DENTHUB" onerror="this.style.display='none'">
            <!-- <span class="text-white fw-bold ms-2">DENTHUB</span> -->
            <!-- <small class="d-block w-100 text-white opacity-90" style="font-size: 0.65rem;">Center for Smile<br>DENTAL CLINIC</small> -->
        </div>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas" aria-label="Close"></button>
    </div>
    <div class="sidebar-rule" role="separator"></div>
    <div class="offcanvas-body">
        <nav class="sidebar-nav nav flex-column">
            <div class="sidebar-group">
                <span class="sidebar-group-label">Overview</span>
                <a class="nav-link <?php echo $current === 'dashboard.php' ? 'active' : ''; ?>" href="dashboard.php"><i class="bi bi-grid-1x2"></i> Dashboard</a>
            </div>
            <div class="sidebar-group">
                <span class="sidebar-group-label">Clinic operations</span>
                <a class="nav-link <?php echo $current === 'appointments.php' ? 'active' : ''; ?>" href="appointments.php"><i class="bi bi-calendar-check"></i> Appointments</a>
                <a class="nav-link <?php echo $current === 'calendar.php' ? 'active' : ''; ?>" href="calendar.php"><i class="bi bi-calendar3"></i> Calendar</a>
                <a class="nav-link <?php echo $current === 'patients.php' ? 'active' : ''; ?>" href="patients.php"><i class="bi bi-people"></i> Patients</a>
                <?php if (hasRole('admin')): ?>
                <a class="nav-link <?php echo $current === 'schedule.php' ? 'active' : ''; ?>" href="schedule.php"><i class="bi bi-calendar-week"></i> Schedule</a>
                <?php endif; ?>
            </div>
            <?php if (hasRole('admin')): ?>
            <div class="sidebar-group">
                <span class="sidebar-group-label">Reports</span>
                <a class="nav-link <?php echo $current === 'reports.php' ? 'active' : ''; ?>" href="reports.php"><i class="bi bi-graph-up"></i> Reports</a>
            </div>
            <div class="sidebar-group">
                <span class="sidebar-group-label">Administration</span>
                <a class="nav-link <?php echo $current === 'users.php' ? 'active' : ''; ?>" href="users.php"><i class="bi bi-person-gear"></i> Users</a>
                <a class="nav-link <?php echo $current === 'activity-logs.php' ? 'active' : ''; ?>" href="activity-logs.php"><i class="bi bi-journal-text"></i> Activity Logs</a>
                <a class="nav-link <?php echo $current === 'backups.php' ? 'active' : ''; ?>" href="backups.php"><i class="bi bi-database"></i> Backups</a>
            </div>
            <?php endif; ?>
        </nav>
        <div class="sidebar-rule" role="separator"></div>
        <div class="sidebar-user dropup">
            <a class="d-flex align-items-center text-decoration-none text-white dropdown-toggle" href="#" data-bs-toggle="dropdown" aria-expanded="false">
                <i class="bi bi-person-circle"></i>
                <span class="sidebar-user-name"><?php echo htmlspecialchars($user['full_name']); ?></span>
            </a>
            <ul class="dropdown-menu dropdown-menu-dark">
                <li><a class="dropdown-item" href="profile.php"><i class="bi bi-person me-2"></i> Profile</a></li>
                <li><hr class="dropdown-divider"></li>
                <li><a class="dropdown-item" href="../logout.php" data-admin-logout><i class="bi bi-box-arrow-right me-2"></i> Logout</a></li>
            </ul>
        </div>
    </div>
</div>

<!-- Desktop fixed sidebar -->
<aside class="denthub-sidebar denthub-sidebar-desktop d-none d-lg-flex">
    <div class="sidebar-brand">
        <div class="brand-img-wrap">
            <img src="<?php echo $asset_img; ?>/logowblue.png" alt="Logo" onerror="this.style.display='none'">
            <img src="<?php echo $asset_img; ?>/denthubtxt.png" alt="DENTHUB" onerror="this.style.display='none'">
        </div>
        <!-- <small>Center for Smile<br>DENTAL CLINIC</small> -->
    </div>
    <div class="sidebar-rule" role="separator"></div>
    <nav class="sidebar-nav nav flex-column">
        <div class="sidebar-group">
            <span class="sidebar-group-label">Overview</span>
            <a class="nav-link <?php echo $current === 'dashboard.php' ? 'active' : ''; ?>" href="dashboard.php"><i class="bi bi-grid-1x2"></i> Dashboard</a>
        </div>
        <div class="sidebar-group">
            <span class="sidebar-group-label">Clinic operations</span>
            <a class="nav-link <?php echo $current === 'appointments.php' ? 'active' : ''; ?>" href="appointments.php"><i class="bi bi-calendar-check"></i> Appointments</a>
            <a class="nav-link <?php echo $current === 'calendar.php' ? 'active' : ''; ?>" href="calendar.php"><i class="bi bi-calendar3"></i> Calendar</a>
            <a class="nav-link <?php echo $current === 'patients.php' ? 'active' : ''; ?>" href="patients.php"><i class="bi bi-people"></i> Patients</a>
            <?php if (hasRole('admin')): ?>
            <a class="nav-link <?php echo $current === 'schedule.php' ? 'active' : ''; ?>" href="schedule.php"><i class="bi bi-calendar-week"></i> Schedule</a>
            <?php endif; ?>
        </div>
        <?php if (hasRole('admin')): ?>
        <div class="sidebar-group">
            <span class="sidebar-group-label">Reports</span>
            <a class="nav-link <?php echo $current === 'reports.php' ? 'active' : ''; ?>" href="reports.php"><i class="bi bi-graph-up"></i> Reports</a>
        </div>
        <div class="sidebar-group">
            <span class="sidebar-group-label">Administration</span>
            <a class="nav-link <?php echo $current === 'users.php' ? 'active' : ''; ?>" href="users.php"><i class="bi bi-person-gear"></i> Users</a>
            <a class="nav-link <?php echo $current === 'activity-logs.php' ? 'active' : ''; ?>" href="activity-logs.php"><i class="bi bi-journal-text"></i> Activity Logs</a>
            <a class="nav-link <?php echo $current === 'backups.php' ? 'active' : ''; ?>" href="backups.php"><i class="bi bi-database"></i> Backups</a>
        </div>
        <?php endif; ?>
    </nav>
    <div class="sidebar-rule" role="separator"></div>
    <div class="sidebar-user dropup">
        <a class="d-flex align-items-center text-decoration-none text-white dropdown-toggle w-100" href="#" id="sidebarUserDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
            <i class="bi bi-person-circle"></i>
            <span class="sidebar-user-name"><?php echo htmlspecialchars($user['full_name']); ?></span>
        </a>
        <ul class="dropdown-menu dropdown-menu-dark">
            <li><a class="dropdown-item" href="profile.php"><i class="bi bi-person me-2"></i> Profile</a></li>
            <li><hr class="dropdown-divider"></li>
            <li><a class="dropdown-item" href="../logout.php" data-admin-logout><i class="bi bi-box-arrow-right me-2"></i> Logout</a></li>
        </ul>
    </div>
</aside>
<!-- ================= Admin top bar: profile control + mobile toggle ================= -->
<template id="dhAdminTopStartTemplate">
    <button class="admin-sidebar-toggle" type="button" data-bs-toggle="offcanvas" data-bs-target="#sidebarOffcanvas" aria-label="Toggle navigation">
        <i class="bi bi-list"></i>
    </button>
</template>

<template id="dhAdminTopEndTemplate">
    <div class="dropdown admin-profile">
        <button class="admin-profile-btn dropdown-toggle" type="button" id="adminProfileDropdown" data-bs-toggle="dropdown" aria-expanded="false">
            <span class="admin-avatar"><?php echo htmlspecialchars($admin_initials); ?></span>
            <span class="admin-profile-meta">
                <span class="admin-profile-name"><?php echo htmlspecialchars($admin_name); ?></span>
                <span class="admin-profile-role"><?php echo htmlspecialchars($admin_role); ?></span>
            </span>
        </button>
        <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="adminProfileDropdown">
            <li>
                <div class="admin-profile-card">
                    <span class="admin-profile-full-name"><?php echo htmlspecialchars($admin_name); ?></span>
                    <?php if ($admin_email !== ''): ?>
                        <span class="admin-profile-email"><?php echo htmlspecialchars($admin_email); ?></span>
                    <?php endif; ?>
                    <span class="admin-profile-badge"><?php echo htmlspecialchars($admin_role); ?></span>
                </div>
            </li>
            <li><a class="dropdown-item" href="profile.php"><i class="bi bi-person me-2"></i> Profile</a></li>
            <li><a class="dropdown-item" href="../logout.php" data-admin-logout><i class="bi bi-box-arrow-right me-2"></i> Logout</a></li>
        </ul>
    </div>
</template>

<!-- Logout confirmation (uses the existing logout endpoint) -->
<div class="modal fade" id="adminLogoutModal" tabindex="-1" aria-labelledby="adminLogoutModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="adminLogoutModalLabel"><i class="bi bi-box-arrow-right me-2"></i>Confirm logout</h5>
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
        var startTpl = document.getElementById('dhAdminTopStartTemplate');
        var endTpl = document.getElementById('dhAdminTopEndTemplate');

        function mount() {
            var main = document.querySelector('main.denthub-main');
            if (!main) return;
            var head = main.querySelector('.denthub-page-head');
            if (!head || head.dataset.dhAdminBar === '1') return;
            head.dataset.dhAdminBar = '1';
            if (startTpl && startTpl.content && startTpl.content.firstElementChild) {
                head.insertBefore(startTpl.content.firstElementChild.cloneNode(true), head.firstChild);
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
        var trigger = e.target.closest('[data-admin-logout]');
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

        var modalEl = document.getElementById('adminLogoutModal');
        if (!modalEl || !window.bootstrap) {
            window.location.href = trigger.getAttribute('href');
            return;
        }
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    });
</script>
<script src="../assets/js/page-shell.js" defer></script>
