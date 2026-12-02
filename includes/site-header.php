<?php
/**
 * Denthub Dental Clinic - Shared public header
 * (top contact bar + main navigation, identical to the homepage design)
 *
 * Optional variables before including:
 *   $site_base          '' for root pages, '../' for pages one level down
 *   $site_patient_base  'patient/' from root pages
 *   $site_on_home       true only on the homepage, so section links stay in-page
 */
$site_base = $site_base ?? '';
$site_patient_base = $site_patient_base ?? 'patient/';
$site_on_home = $site_on_home ?? false;
$site_home = $site_base . 'index.php';
$site_anchor = static function (string $id) use ($site_on_home, $site_home): string {
    return $site_on_home ? '#' . $id : $site_home . '#' . $id;
};
$site_book = $site_base . 'book-appointment.php';
?>

  <!-- =========================================================================
       TOP CONTACT & ANNOUNCEMENT BAR
       ========================================================================= -->
  <aside class="top-bar" aria-label="Quick Clinic Info">
    <div class="container">
      <div class="top-bar-inner">
        <div class="top-bar-left">
          <span class="top-item">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
            Mon – Sun: 10:00 AM – 6:00 PM
          </span>
          <span class="branch-badge">2 Metro Manila Branches</span>
        </div>
        <div class="top-bar-right">
          <a href="tel:09166070999" class="top-item" title="Call Caloocan Branch">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"></path></svg>
            Caloocan: 0916 607 0999
          </a>
          <a href="tel:09166000086" class="top-item" title="Call Tondo Branch">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"></path></svg>
            Tondo: 0916 600 0086
          </a>
        </div>
      </div>
    </div>
  </aside>

  <!-- =========================================================================
       SITE HEADER & RESPONSIVE NAVIGATION
       ========================================================================= -->
  <header class="site-header" id="siteHeader">
    <div class="container">
      <nav class="navbar" aria-label="Main Navigation">
        <!-- Logo & Brand Name -->
        <a href="<?php echo $site_anchor('home'); ?>" class="brand-logo" aria-label="Denthub Home">
          <img src="<?php echo $site_base; ?>assets/images/logo-clean.png" alt="Denthub Dental Clinic Logo" onerror="this.src='<?php echo $site_base; ?>assets/images/logobluetransparent.png'">
          <div class="brand-text">
            <span class="brand-name">Dent<span>hub</span></span>
            <span class="brand-subtitle">Dental Care Center</span>
          </div>
        </a>

        <!-- Navigation Links & Drawer -->
        <ul class="nav-menu" id="navMenu">
          <li><a href="<?php echo $site_anchor('home'); ?>" class="nav-link <?php echo $site_on_home ? 'active' : ''; ?>">Home</a></li>
          <li><a href="<?php echo $site_anchor('about'); ?>" class="nav-link">About Us</a></li>
          <li><a href="<?php echo $site_anchor('services'); ?>" class="nav-link">Services</a></li>
          <li><a href="<?php echo $site_anchor('why-us'); ?>" class="nav-link">Why Choose Us</a></li>
          <li><a href="<?php echo $site_anchor('branches'); ?>" class="nav-link">Branches &amp; Contact</a></li>
          <li><a href="<?php echo $site_anchor('reviews'); ?>" class="nav-link">Reviews</a></li>
          <li><a href="<?php echo $site_anchor('faqs'); ?>" class="nav-link">FAQs</a></li>

          <!-- Mobile Drawer Auth Actions -->
          <?php if (isPatientLoggedIn()): ?>
            <?php
              $patient = getCurrentPatient();
              $patient_first_name = $patient ? htmlspecialchars($patient['first_name']) : htmlspecialchars(explode(' ', trim($_SESSION['patient_name'] ?? 'Patient'))[0]);
            ?>
            <li class="mobile-drawer-cta">
              <a href="<?php echo $site_base . $site_patient_base; ?>dashboard.php" class="btn btn-secondary" style="width: 100%; margin-bottom: 0.5rem; justify-content: center;">
                <i class="bi bi-grid me-2"></i> Dashboard (<?php echo $patient_first_name; ?>)
              </a>
              <a href="<?php echo $site_base; ?>logout.php" class="btn btn-outline" style="width: 100%; color: var(--danger); border-color: var(--danger); justify-content: center;">
                <i class="bi bi-box-arrow-right me-2"></i> Log Out
              </a>
            </li>
          <?php else: ?>
            <li class="mobile-drawer-cta">
              <div style="display: flex; gap: 0.5rem; margin-bottom: 0.75rem;">
                <a href="<?php echo $site_base; ?>login.php" class="btn btn-outline" style="flex: 1; text-align: center; justify-content: center;">Login</a>
                <a href="<?php echo $site_base; ?>register.php" class="btn btn-secondary" style="flex: 1; text-align: center; justify-content: center;">Sign Up</a>
              </div>
            </li>
          <?php endif; ?>

          <li class="mobile-drawer-cta">
            <a href="<?php echo $site_book; ?>" class="btn btn-primary" style="width: 100%; justify-content: center;">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
              Book Appointment
            </a>
          </li>
        </ul>

        <!-- Action CTA & Hamburger -->
        <div class="nav-actions">
          <?php if (isPatientLoggedIn()): ?>
            <?php
              $patient = getCurrentPatient();
              $patient_first_name = $patient ? htmlspecialchars($patient['first_name']) : htmlspecialchars(explode(' ', trim($_SESSION['patient_name'] ?? 'User'))[0]);
            ?>
            <div class="user-profile-menu">
              <button class="user-menu-trigger" id="userMenuBtn" aria-expanded="false" title="Patient Account Menu">
                <span class="user-avatar-circle"><i class="bi bi-person-fill"></i></span>
                <span class="user-name-label d-none d-md-inline"><?php echo $patient_first_name; ?></span>
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"></polyline></svg>
              </button>
              <div class="user-dropdown-panel" id="userDropdownPanel">
                <a href="<?php echo $site_base . $site_patient_base; ?>dashboard.php" class="dropdown-item-link">
                  <i class="bi bi-speedometer2"></i> Dashboard
                </a>
                <a href="<?php echo $site_base . $site_patient_base; ?>profile.php" class="dropdown-item-link">
                  <i class="bi bi-person-gear"></i> My Profile
                </a>
                <hr class="dropdown-divider-line">
                <a href="<?php echo $site_base; ?>logout.php" class="dropdown-item-link text-danger">
                  <i class="bi bi-box-arrow-right"></i> Log Out
                </a>
              </div>
            </div>
          <?php else: ?>
            <a href="<?php echo $site_base; ?>login.php" class="btn btn-outline btn-sm">Login</a>
            <a href="<?php echo $site_base; ?>register.php" class="btn btn-secondary btn-sm">Sign Up</a>
          <?php endif; ?>

          <a href="<?php echo $site_book; ?>" class="btn btn-primary">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
            Book Appointment
          </a>

          <button class="hamburger" id="hamburgerBtn" aria-label="Toggle navigation menu" aria-expanded="false">
            <span class="hamburger-line"></span>
            <span class="hamburger-line"></span>
            <span class="hamburger-line"></span>
          </button>
        </div>
      </nav>
    </div>
  </header>
