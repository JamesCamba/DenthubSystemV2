<?php
/**
 * Denthub Dental Clinic - Shared public footer
 * (identical to the homepage footer)
 *
 * Optional variables before including:
 *   $site_base     '' for root pages, '../' for pages one level down
 *   $site_on_home  true only on the homepage, so section links stay in-page
 */
$site_base = $site_base ?? '';
$site_on_home = $site_on_home ?? false;
$site_home = $site_base . 'index.php';
$site_anchor = static function (string $id) use ($site_on_home, $site_home): string {
    return $site_on_home ? '#' . $id : $site_home . '#' . $id;
};
$site_book = $site_base . 'book-appointment.php';
?>

  <!-- =========================================================================
       PROFESSIONAL FOOTER
       ========================================================================= -->
  <footer class="site-footer">
    <div class="container">
      <div class="footer-grid">
        <!-- Col 1: Brand & Bio -->
        <div class="footer-brand">
          <a href="<?php echo $site_anchor('home'); ?>" class="brand-logo">
            <img src="<?php echo $site_base; ?>assets/images/logo-clean.png" alt="Denthub Logo" style="filter: brightness(1.2);" onerror="this.src='<?php echo $site_base; ?>assets/images/logobluetransparent.png'">
            <div class="brand-text">
              <span class="brand-name" style="color: #ffffff;">Dent<span style="color: #38bdf8;">hub</span></span>
              <span class="brand-subtitle" style="color: #94a3b8;">Dental Care Center</span>
            </div>
          </a>
          <p>
            Denthub provides comprehensive, gentle, and modern dental healthcare across Metro Manila. Committed to compassionate service, advanced clinical technology, and radiant patient smiles.
          </p>
          <div class="footer-social-links">
            <!-- Facebook link redirected as requested -->
            <a href="https://www.facebook.com/denthubcaloocan" target="_blank" rel="noopener noreferrer" class="social-icon-btn" aria-label="Facebook">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="M18 2h-3a5 5 0 0 0-5 5v3H7v4h3v8h4v-8h3l1-4h-4V7a1 1 0 0 1 1-1h3z"></path></svg>
            </a>
            <a href="mailto:denthubcenter.sdc1@gmail.com" class="social-icon-btn" aria-label="Email">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path><polyline points="22,6 12,13 2,6"></polyline></svg>
            </a>
          </div>
        </div>

        <!-- Col 2: Navigation -->
        <div class="footer-col">
          <h4 class="footer-heading" style="color: #ffffff !important;">Navigation</h4>
          <ul class="footer-links">
            <li><a href="<?php echo $site_anchor('home'); ?>">Home</a></li>
            <li><a href="<?php echo $site_anchor('about'); ?>">About Denthub</a></li>
            <li><a href="<?php echo $site_anchor('services'); ?>">Our Services</a></li>
            <li><a href="<?php echo $site_anchor('why-us'); ?>">Why Choose Us</a></li>
            <li><a href="<?php echo $site_anchor('branches'); ?>">Clinic Branches</a></li>
            <li><a href="<?php echo $site_anchor('reviews'); ?>">Patient Reviews</a></li>
            <li><a href="<?php echo $site_anchor('faqs'); ?>">FAQs</a></li>
            <li><a href="<?php echo $site_book; ?>">Online Booking</a></li>
          </ul>
        </div>

        <!-- Col 3: Key Treatments -->
        <div class="footer-col">
          <h4 class="footer-heading" style="color: #ffffff !important;">Key Treatments</h4>
          <ul class="footer-links">
            <li><a href="<?php echo $site_book; ?>?service=General%20Dentistry">General Dentistry</a></li>
            <li><a href="<?php echo $site_book; ?>?service=Orthodontics%2FBraces">Orthodontics / Braces</a></li>
            <li><a href="<?php echo $site_book; ?>?service=Dental%20Cleaning%20%26%20Checkup">Dental Cleaning &amp; Scaling</a></li>
            <li><a href="<?php echo $site_book; ?>?service=Tooth%20Extraction%20and%20filling">Tooth Restoration &amp; Filling</a></li>
            <li><a href="<?php echo $site_book; ?>?service=Root%20Canal%20Treatment">Root Canal Treatment</a></li>
            <li><a href="<?php echo $site_book; ?>?service=Dentures">Custom Dentures</a></li>
            <li><a href="<?php echo $site_book; ?>?service=Teeth%20Whitening">Laser Teeth Whitening</a></li>
            <li><a href="<?php echo $site_book; ?>?service=Oral%20Surgery">Wisdom Tooth Removal</a></li>
          </ul>
        </div>

        <!-- Col 4: Branch Contacts -->
        <div class="footer-col">
          <h4 class="footer-heading" style="color: #ffffff !important;">Branch Contacts</h4>

          <div class="footer-branch-item">
            <h5 style="color: #ffffff !important;">Caloocan Branch</h5>
            <p style="color: #e2e8f0 !important;">Block 5 Lot 3&amp;4, Sabalo St, Sangandaan, Caloocan, 1400</p>
            <p><a href="tel:09166070999" style="color: #38bdf8;">0916 607 0999</a></p>
            <p><a href="mailto:denthubcenter.sdc1@gmail.com" style="color: #38bdf8;">denthubcenter.sdc1@gmail.com</a></p>
          </div>

          <div class="footer-branch-item" style="margin-top: 1.25rem;">
            <h5 style="color: #ffffff !important;">Tondo Branch</h5>
            <p style="color: #e2e8f0 !important;">1876 Velasquez St, Brgy 92 Zone 8, Tondo, Manila, 1013</p>
            <p><a href="tel:09166000086" style="color: #38bdf8;">0916 600 0086</a></p>
            <p><a href="mailto:denthubcenter.sdc@gmail.com" style="color: #38bdf8;">denthubcenter.sdc@gmail.com</a></p>
          </div>
        </div>
      </div>

      <div class="footer-bottom">
        <p>&copy; <?php echo date('Y'); ?> <?php echo APP_NAME; ?>. All rights reserved. Gentle &amp; Modern Dental Care in Metro Manila.</p>
        <p>
          <a href="<?php echo $site_anchor('home'); ?>">Back to Top ↑</a>
        </p>
      </div>
    </div>
  </footer>

  <!-- =========================================================================
       SCROLL TO TOP BUTTON
       ========================================================================= -->
  <button class="scroll-top-btn" aria-label="Scroll to top of page">
    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="18 15 12 9 6 15"></polyline></svg>
  </button>
