<?php
/**
 * Denthub Dental Clinic - Modern Landing Page
 * Kept all original authentication, database config, and appointment routing logics intact.
 */
require_once 'includes/config.php';
require_once 'includes/auth.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <?php echo denthubFaviconTags(); ?>
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="description" content="Denthub - Premier Dental Clinic & Appointment System in Metro Manila. Expert dental care at our Caloocan & Tondo branches. Book checkups, braces, cleaning, whitening & surgery online.">
  <meta name="keywords" content="dental clinic, Denthub, dental appointment, dentist Caloocan, dentist Tondo, braces, teeth whitening, root canal, dental cleaning, oral surgery">
  <meta name="author" content="Denthub Dental Clinic">

  <!-- Open Graph / Social Meta -->
  <meta property="og:title" content="Denthub - Modern Dental Care & Appointment System">
  <meta property="og:description" content="Gentle, professional dental care in Sangandaan, Caloocan & Tondo, Manila. Book your appointment online today.">
  <meta property="og:type" content="website">
  <meta property="og:image" content="assets/images/logo-badge.png">

  <title>Denthub | Modern Dental Clinic & Online Appointment System</title>

  <!-- Google Fonts -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@300;400;500;600;700&display=swap" rel="stylesheet">

  <!-- Icons -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

  <!-- Modern Landing Stylesheet -->
  <link rel="stylesheet" href="assets/css/landing-modern.css">
</head>
<body>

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
        <a href="#home" class="brand-logo" aria-label="Denthub Home">
          <img src="assets/images/logo-clean.png" alt="Denthub Dental Clinic Logo" onerror="this.src='assets/images/logobluetransparent.png'">
          <div class="brand-text">
            <span class="brand-name">Dent<span>hub</span></span>
            <span class="brand-subtitle">Dental Care Center</span>
          </div>
        </a>

        <!-- Navigation Links -->
        <ul class="nav-menu" id="navMenu">
          <li><a href="#home" class="nav-link active">Home</a></li>
          <li><a href="#about" class="nav-link">About Us</a></li>
          <li><a href="#services" class="nav-link">Services</a></li>
          <li><a href="#why-us" class="nav-link">Why Choose Us</a></li>
          <li><a href="#branches" class="nav-link">Branches & Contact</a></li>
          <li><a href="#reviews" class="nav-link">Reviews</a></li>
          <li><a href="#faqs" class="nav-link">FAQs</a></li>
          
          <!-- Mobile Drawer Auth / Action -->
          <?php if (isPatientLoggedIn()): ?>
            <?php 
              $patient = getCurrentPatient();
              $patient_name = $patient ? htmlspecialchars($patient['first_name'] . ' ' . $patient['last_name']) : htmlspecialchars($_SESSION['patient_name'] ?? 'Patient');
            ?>
            <li class="mobile-drawer-cta">
              <a href="patient/dashboard.php" class="btn btn-secondary" style="width: 100%; margin-bottom: 0.5rem;">
                <i class="bi bi-grid me-2"></i> Patient Dashboard (<?php echo $patient_name; ?>)
              </a>
              <a href="logout.php" class="btn btn-outline" style="width: 100%; color: var(--danger); border-color: var(--danger);">
                <i class="bi bi-box-arrow-right me-2"></i> Log Out
              </a>
            </li>
          <?php else: ?>
            <li class="mobile-drawer-cta">
              <div style="display: flex; gap: 0.5rem; margin-bottom: 0.75rem;">
                <a href="login.php" class="btn btn-outline" style="flex: 1; text-align: center;">Login</a>
                <a href="register.php" class="btn btn-secondary" style="flex: 1; text-align: center;">Sign Up</a>
              </div>
            </li>
          <?php endif; ?>

          <li class="mobile-drawer-cta">
            <a href="book-appointment.php" class="btn btn-primary" style="width: 100%;">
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
              $patient_name = $patient ? htmlspecialchars($patient['first_name'] . ' ' . $patient['last_name']) : htmlspecialchars($_SESSION['patient_name'] ?? 'User');
            ?>
            <div class="user-profile-menu">
              <button class="user-menu-trigger" id="userMenuBtn" aria-expanded="false" title="Patient Account Menu">
                <span class="user-avatar-circle"><i class="bi bi-person-fill"></i></span>
                <span class="user-name-label d-none d-md-inline"><?php echo $patient_name; ?></span>
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"></polyline></svg>
              </button>
              <div class="user-dropdown-panel" id="userDropdownPanel">
                <a href="patient/dashboard.php" class="dropdown-item-link">
                  <i class="bi bi-speedometer2"></i> Dashboard
                </a>
                <a href="patient/profile.php" class="dropdown-item-link">
                  <i class="bi bi-person-gear"></i> My Profile
                </a>
                <hr class="dropdown-divider-line">
                <a href="logout.php" class="dropdown-item-link text-danger">
                  <i class="bi bi-box-arrow-right"></i> Log Out
                </a>
              </div>
            </div>
          <?php else: ?>
            <a href="login.php" class="btn btn-outline btn-sm">Login</a>
            <a href="register.php" class="btn btn-secondary btn-sm">Sign Up</a>
          <?php endif; ?>

          <a href="book-appointment.php" class="btn btn-primary open-booking-modal">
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

  <div class="mobile-overlay" id="mobileOverlay"></div>

  <!-- =========================================================================
       HERO SECTION
       ========================================================================= -->
  <section class="hero-section" id="home">
    <div class="container">
      <div class="hero-grid">
        <!-- Hero Text -->
        <div class="hero-text-content">
          <div class="hero-badge-pill">
            <span class="hero-badge-pulse"></span>
            Metro Manila's Trusted Dental Healthcare Hub
          </div>

          <h1 class="hero-headline">
            Modern, Painless &amp; <span class="highlight">Gentle Dental Care</span> for Your Best Smile.
          </h1>

          <p class="hero-subtext">
            Experience gentle, patient-centered dentistry at <strong>Denthub</strong>. From preventative checkups and pediatric care to orthodontic braces, cosmetic whitening, and oral surgery — we deliver beautiful, healthy smiles with advanced digital technology across our Caloocan and Tondo clinics.
          </p>

          <div class="hero-cta-group">
            <a href="book-appointment.php" class="btn btn-primary open-booking-modal">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
              Book an Appointment
            </a>
            <a href="#services" class="btn btn-secondary">
              Explore Our Services
              <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="9 18 15 12 9 6"></polyline></svg>
            </a>
          </div>

          <!-- Trust Numbers -->
          <div class="hero-trust-indicators">
            <div class="trust-item">
              <span class="trust-number">10k+</span>
              <span class="trust-label">Happy Patients Treated</span>
            </div>
            <div class="trust-item">
              <span class="trust-number">2</span>
              <span class="trust-label">Metro Manila Branches</span>
            </div>
            <div class="trust-item">
              <span class="trust-number">9+</span>
              <span class="trust-label">Dental Specialties</span>
            </div>
            <div class="trust-item">
              <span class="trust-number">100%</span>
              <span class="trust-label">Painless Care Focus</span>
            </div>
          </div>
        </div>

        <!-- Hero Visual Showcase -->
        <div class="hero-visual-wrapper">
          <div class="hero-image-frame">
            <img 
              src="https://images.unsplash.com/photo-1629909615184-74f495363b67?auto=format&fit=crop&w=1000&q=80" 
              alt="Denthub State-of-the-Art Dental Clinic Room" 
              class="hero-main-img"
              loading="eager"
            >
          </div>

          <!-- Floating Rating Badge -->
          <div class="floating-badge floating-badge-top">
            <div class="badge-icon-box gold">
              <svg width="22" height="22" viewBox="0 0 24 24" fill="currentColor"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon></svg>
            </div>
            <div class="badge-content">
              <h4>4.9 / 5.0 Rating</h4>
              <p>1,200+ Verified Patient Reviews</p>
            </div>
          </div>

          <!-- Floating Certification Badge -->
          <div class="floating-badge floating-badge-bottom">
            <div class="badge-icon-box green">
              <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>
            </div>
            <div class="badge-content">
              <h4>Board-Certified Dentists</h4>
              <p>Strict Sterilization &amp; Safe Protocols</p>
            </div>
          </div>
        </div>
      </div>

      <!-- Quick Appointment Bar -->
      <div class="quick-action-strip">
        <div class="quick-bar-grid">
          <div class="quick-field">
            <label class="quick-label" for="quickBranch">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path><circle cx="12" cy="10" r="3"></circle></svg>
              SELECT CLINIC BRANCH
            </label>
            <select id="quickBranch" class="quick-select">
              <option value="1">Denthub Caloocan Branch (Sangandaan)</option>
              <option value="2">Denthub Tondo Branch (Manila)</option>
            </select>
          </div>

          <div class="quick-field">
            <label class="quick-label" for="quickService">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 12h-4l-3 9L9 3l-3 9H2"></path></svg>
              PREFERRED TREATMENT
            </label>
            <select id="quickService" class="quick-select">
              <option value="General Dentistry">General Dentistry &amp; Consultation</option>
              <option value="Orthodontics/Braces">Orthodontics / Braces</option>
              <option value="Dental Cleaning & Checkup">Dental Cleaning &amp; Checkup</option>
              <option value="Tooth Extraction and filling">Tooth Extraction and filling</option>
              <option value="Root Canal Treatment">Root Canal Treatment</option>
              <option value="Dentures">Dentures</option>
              <option value="Teeth Whitening">Teeth Whitening</option>
              <option value="Cosmetic Dentistry">Cosmetic Dentistry</option>
              <option value="Oral Surgery">Oral Surgery</option>
            </select>
          </div>

          <div class="quick-field">
            <label class="quick-label" for="quickDate">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
              TARGET DATE
            </label>
            <input type="date" id="quickDate" class="quick-input">
          </div>

          <button id="quickBookBtn" class="btn btn-primary" style="height: 48px;">
            Book Now
          </button>
        </div>
      </div>
    </div>
  </section>

  <!-- =========================================================================
       ABOUT DENTHUB SECTION
       ========================================================================= -->
  <section class="section-spacing about-section" id="about">
    <div class="container">
      <div class="about-grid">
        <!-- About Collage -->
        <div class="about-image-collage">
          <div class="about-main-card">
            <img 
              src="https://images.unsplash.com/photo-1576091160550-2173dba999ef?auto=format&fit=crop&w=800&q=80" 
              alt="Caring Denthub Dental Specialist Treating Patient"
              loading="lazy"
            >
          </div>
          <div class="about-experience-card">
            <h3>10+ <span>Years</span></h3>
            <p>Combined Dental Mastery &amp; Dedicated Community Care in Metro Manila</p>
          </div>
        </div>

        <!-- About Text -->
        <div class="about-text-content">
          <div class="section-tag">
            <svg viewBox="0 0 24 24"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-2 15l-5-5 1.41-1.41L10 14.17l7.59-7.59L19 8l-9 9z"/></svg>
            About Denthub
          </div>
          <h2>Dedicated to Creating Healthier, Brighter Smiles in Every Neighborhood.</h2>
          <p>
            At <strong>Denthub</strong>, we believe quality dental care should never be intimidating or out of reach. Founded with a vision to redefine the patient clinic experience, we combine gentle clinical expertise, modern sterilization standards, and empathetic care.
          </p>
          <p>
            Whether you are visiting our <strong>Caloocan Branch in Sangandaan</strong> or our <strong>Tondo Branch in Manila</strong>, our board-certified dentists listen closely to your concerns, clearly explain every step, and customize every procedure to ensure total peace of mind.
          </p>

          <div class="about-highlight-list">
            <div class="highlight-box">
              <div class="highlight-icon">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path></svg>
              </div>
              <div>
                <h4>Medical Sterilization</h4>
                <p>Hospital-grade autoclave cycles and individually sealed instruments.</p>
              </div>
            </div>

            <div class="highlight-box">
              <div class="highlight-icon">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"></path></svg>
              </div>
              <div>
                <h4>Digital Precision</h4>
                <p>Digital intraoral scanning and accurate diagnostic technology.</p>
              </div>
            </div>

            <div class="highlight-box">
              <div class="highlight-icon">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"></path></svg>
              </div>
              <div>
                <h4>Painless Philosophy</h4>
                <p>Gentle hands, soothing chairside care, and modern anesthesia.</p>
              </div>
            </div>

            <div class="highlight-box">
              <div class="highlight-icon">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="4" width="22" height="16" rx="2" ry="2"></rect><line x1="1" y1="10" x2="23" y2="10"></line></svg>
              </div>
              <div>
                <h4>Affordable Pricing</h4>
                <p>Honest quotes with no hidden fees and installment options for braces.</p>
              </div>
            </div>
          </div>

          <a href="book-appointment.php" class="btn btn-primary open-booking-modal">
            Schedule a Consultation
          </a>
        </div>
      </div>
    </div>
  </section>

  <!-- =========================================================================
       SERVICES SECTION WITH COMPREHENSIVE CARDS
       ========================================================================= -->
  <section class="section-spacing services-section" id="services">
    <div class="container">
      <div class="section-header">
        <div class="section-tag">
          <svg viewBox="0 0 24 24"><path d="M19 3H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2zm-2 10h-4v4h-2v-4H7v-2h4V7h2v4h4v2z"/></svg>
          Comprehensive Treatments
        </div>
        <h2 class="section-title">World-Class Dental Services Tailored to You</h2>
        <p class="section-desc">
          From preventive hygiene and tooth restorations to complex oral surgery, explore our full spectrum of specialized dental solutions.
        </p>
      </div>

      <!-- Service Filter Tabs -->
      <div class="services-filter-tabs">
        <button class="filter-tab active" data-filter="all">All Services</button>
        <button class="filter-tab" data-filter="preventive">Preventive &amp; Checkup</button>
        <button class="filter-tab" data-filter="restorative">Restorative &amp; Dentures</button>
        <button class="filter-tab" data-filter="cosmetic">Braces &amp; Cosmetic</button>
        <button class="filter-tab" data-filter="surgical">Oral Surgery</button>
      </div>

      <!-- Services Grid (All 9 Services Requested) -->
      <div class="services-grid">

        <!-- 1. General Dentistry -->
        <div class="service-card" data-category="preventive">
          <div class="service-img-wrapper">
            <img 
              src="https://images.unsplash.com/photo-1629909613654-28e377c37b09?auto=format&fit=crop&w=800&q=80" 
              alt="General Dentistry at Denthub" 
              class="service-img"
              loading="lazy"
            >
            <span class="service-badge">Preventive Care</span>
          </div>
          <div class="service-content">
            <h3 class="service-title">General Dentistry</h3>
            <p class="service-desc">
              Comprehensive oral examinations, diagnosis of dental conditions, bite evaluations, and personalized preventive care routines for adults and children.
            </p>
            <div class="service-features-list">
              <div class="service-feature-item">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                Detailed oral health assessment &amp; charting
              </div>
              <div class="service-feature-item">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                Early cavity &amp; gum disease detection
              </div>
              <div class="service-feature-item">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                Customized preventive treatment plans
              </div>
            </div>
            <div class="service-card-footer">
              <a href="book-appointment.php?service=General%20Dentistry" class="btn btn-outline service-btn open-booking-modal" data-service="General Dentistry">
                Book This Service
              </a>
            </div>
          </div>
        </div>

        <!-- 2. Orthodontics / Braces -->
        <div class="service-card" data-category="cosmetic">
          <div class="service-img-wrapper">
            <img 
              src="https://images.unsplash.com/photo-1598256989800-fe5f95da9787?auto=format&fit=crop&w=800&q=80" 
              alt="Orthodontics and Braces at Denthub" 
              class="service-img"
              loading="lazy"
            >
            <span class="service-badge featured">Popular</span>
          </div>
          <div class="service-content">
            <h3 class="service-title">Orthodontics / Braces</h3>
            <p class="service-desc">
              Correct crooked teeth, spacing gaps, overbites, and underbites with traditional metal braces, discreet ceramic brackets, or clear aligner solutions.
            </p>
            <div class="service-features-list">
              <div class="service-feature-item">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                Traditional metal &amp; aesthetic ceramic braces
              </div>
              <div class="service-feature-item">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                Affordable downpayment &amp; flexible monthly installments
              </div>
              <div class="service-feature-item">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                Free initial orthodontic evaluation &amp; bite alignment
              </div>
            </div>
            <div class="service-card-footer">
              <a href="book-appointment.php?service=Orthodontics/Braces" class="btn btn-outline service-btn open-booking-modal" data-service="Orthodontics/Braces">
                Book This Service
              </a>
            </div>
          </div>
        </div>

        <!-- 3. Dental Cleaning & Checkup -->
        <div class="service-card" data-category="preventive">
          <div class="service-img-wrapper">
            <img 
              src="https://images.unsplash.com/photo-1588776814546-1ffcf47267a5?auto=format&fit=crop&w=800&q=80" 
              alt="Dental Cleaning and Oral Prophylaxis" 
              class="service-img"
              loading="lazy"
            >
            <span class="service-badge">Routine Care</span>
          </div>
          <div class="service-content">
            <h3 class="service-title">Dental Cleaning &amp; Checkup</h3>
            <p class="service-desc">
              Professional ultrasonic oral prophylaxis to eliminate hardened tartar, sticky plaque deposits, and stubborn superficial stains while protecting gum tissues.
            </p>
            <div class="service-features-list">
              <div class="service-feature-item">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                Gentle ultrasonic scaling with zero enamel damage
              </div>
              <div class="service-feature-item">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                Polishing to remove coffee, tea &amp; smoking stains
              </div>
              <div class="service-feature-item">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                Comprehensive periodontal health examination
              </div>
            </div>
            <div class="service-card-footer">
              <a href="book-appointment.php?service=Dental%20Cleaning%20%26%20Checkup" class="btn btn-outline service-btn open-booking-modal" data-service="Dental Cleaning & Checkup">
                Book This Service
              </a>
            </div>
          </div>
        </div>

        <!-- 4. Tooth Extraction and filling (Provided Image) -->
        <div class="service-card" data-category="restorative">
          <div class="service-img-wrapper">
            <img 
              src="assets/images/services/ToothRestoration.jpg" 
              alt="Tooth Extraction and Filling at Denthub" 
              class="service-img"
              onerror="this.src='https://images.unsplash.com/photo-1606811841689-23dfddce3e95?auto=format&fit=crop&w=800&q=80'"
              loading="lazy"
            >
            <span class="service-badge">Restoration</span>
          </div>
          <div class="service-content">
            <h3 class="service-title">Tooth Extraction and filling</h3>
            <p class="service-desc">
              Painless, gentle tooth extractions for severely damaged teeth, coupled with aesthetic tooth-colored composite pasta fillings that seamlessly restore decayed teeth.
            </p>
            <div class="service-features-list">
              <div class="service-feature-item">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                Direct tooth-colored composite resin fillings
              </div>
              <div class="service-feature-item">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                Painless, low-trauma tooth extractions
              </div>
              <div class="service-feature-item">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                Immediate structural restoration in one single visit
              </div>
            </div>
            <div class="service-card-footer">
              <a href="book-appointment.php?service=Tooth%20Extraction%20and%20filling" class="btn btn-outline service-btn open-booking-modal" data-service="Tooth Extraction and filling">
                Book This Service
              </a>
            </div>
          </div>
        </div>

        <!-- 5. Root Canal Treatment -->
        <div class="service-card" data-category="restorative">
          <div class="service-img-wrapper">
            <img 
              src="https://images.unsplash.com/photo-1606811841689-23dfddce3e95?auto=format&fit=crop&w=800&q=80" 
              alt="Root Canal Treatment Endodontics" 
              class="service-img"
              loading="lazy"
            >
            <span class="service-badge">Tooth Saving</span>
          </div>
          <div class="service-content">
            <h3 class="service-title">Root Canal Treatment</h3>
            <p class="service-desc">
              Advanced endodontic procedure to clean and sterilize severely infected or inflamed pulp chambers, eliminating severe toothache while saving your natural tooth.
            </p>
            <div class="service-features-list">
              <div class="service-feature-item">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                Immediate relief from deep nerve toothache
              </div>
              <div class="service-feature-item">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                Prevents tooth extraction &amp; preserves bone structure
              </div>
              <div class="service-feature-item">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                Biocompatible canal sealing &amp; crown protection
              </div>
            </div>
            <div class="service-card-footer">
              <a href="book-appointment.php?service=Root%20Canal%20Treatment" class="btn btn-outline service-btn open-booking-modal" data-service="Root Canal Treatment">
                Book This Service
              </a>
            </div>
          </div>
        </div>

        <!-- 6. Dentures (Provided Image) -->
        <div class="service-card" data-category="restorative">
          <div class="service-img-wrapper">
            <img 
              src="assets/images/services/Denture.jpg" 
              alt="Dentures Prosthetics at Denthub" 
              class="service-img"
              onerror="this.src='https://images.unsplash.com/photo-1588776814546-1ffcf47267a5?auto=format&fit=crop&w=800&q=80'"
              loading="lazy"
            >
            <span class="service-badge">Prosthodontics</span>
          </div>
          <div class="service-content">
            <h3 class="service-title">Dentures</h3>
            <p class="service-desc">
              Custom-crafted full, partial, and flexible Valplast dentures designed for a snug fit, natural gum look, renewed chewing confidence, and youthful facial support.
            </p>
            <div class="service-features-list">
              <div class="service-feature-item">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                Full acrylic dentures &amp; flexible partial dentures
              </div>
              <div class="service-feature-item">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                Precision impression molding for maximum comfort
              </div>
              <div class="service-feature-item">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                Restores speech, smile aesthetics &amp; functional bite
              </div>
            </div>
            <div class="service-card-footer">
              <a href="book-appointment.php?service=Dentures" class="btn btn-outline service-btn open-booking-modal" data-service="Dentures">
                Book This Service
              </a>
            </div>
          </div>
        </div>

        <!-- 7. Teeth Whitening -->
        <div class="service-card" data-category="cosmetic">
          <div class="service-img-wrapper">
            <img 
              src="https://images.unsplash.com/photo-1579684385127-1ef15d508118?auto=format&fit=crop&w=800&q=80" 
              alt="Laser Teeth Whitening at Denthub" 
              class="service-img"
              loading="lazy"
            >
            <span class="service-badge featured">Bright Smile</span>
          </div>
          <div class="service-content">
            <h3 class="service-title">Teeth Whitening</h3>
            <p class="service-desc">
              Clinical-grade chairside laser whitening treatment that gently lifts deep discoloration from coffee, tea, smoking, and age to give you up to 8 shades whiter teeth.
            </p>
            <div class="service-features-list">
              <div class="service-feature-item">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                Fast 45-minute in-clinic laser treatment
              </div>
              <div class="service-feature-item">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                Enamel-safe desensitizing formulation
              </div>
              <div class="service-feature-item">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                Dramatic, long-lasting whitening results
              </div>
            </div>
            <div class="service-card-footer">
              <a href="book-appointment.php?service=Teeth%20Whitening" class="btn btn-outline service-btn open-booking-modal" data-service="Teeth Whitening">
                Book This Service
              </a>
            </div>
          </div>
        </div>

        <!-- 8. Cosmetic Dentistry (Provided Image FixedBridgePorcelain) -->
        <div class="service-card" data-category="cosmetic">
          <div class="service-img-wrapper">
            <img 
              src="assets/images/services/FixedBridgePorcelain.jpg" 
              alt="Fixed Bridge Porcelain and Cosmetic Dentistry" 
              class="service-img"
              onerror="this.src='https://images.unsplash.com/photo-1576091160550-2173dba999ef?auto=format&fit=crop&w=800&q=80'"
              loading="lazy"
            >
            <span class="service-badge">Aesthetic</span>
          </div>
          <div class="service-content">
            <h3 class="service-title">Cosmetic Dentistry</h3>
            <p class="service-desc">
              Customized smile makeovers using Fixed Porcelain Bridges, Maryland Bridges, porcelain veneers, and direct bonding to achieve symmetrical, radiant perfection.
            </p>
            <div class="service-features-list">
              <div class="service-feature-item">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                Fixed Porcelain Bridges &amp; Maryland Bridges
              </div>
              <div class="service-feature-item">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                Porcelain veneers &amp; cosmetic composite bonding
              </div>
              <div class="service-feature-item">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                Natural translucency matched to your facial features
              </div>
            </div>
            <div class="service-card-footer">
              <a href="book-appointment.php?service=Cosmetic%20Dentistry" class="btn btn-outline service-btn open-booking-modal" data-service="Cosmetic Dentistry">
                Book This Service
              </a>
            </div>
          </div>
        </div>

        <!-- 9. Oral Surgery (Provided Image WisdomToothRemoval) -->
        <div class="service-card" data-category="surgical">
          <div class="service-img-wrapper">
            <img 
              src="assets/images/services/WisdomToothRemoval.jpg" 
              alt="Wisdom Tooth Removal and Oral Surgery" 
              class="service-img"
              onerror="this.src='https://images.unsplash.com/photo-1629909615184-74f495363b67?auto=format&fit=crop&w=800&q=80'"
              loading="lazy"
            >
            <span class="service-badge">Specialist</span>
          </div>
          <div class="service-content">
            <h3 class="service-title">Oral Surgery</h3>
            <p class="service-desc">
              Specialized surgical procedures including gentle impacted wisdom tooth removal (odontectomy), frenectomy, and minor oral surgery performed with minimal discomfort.
            </p>
            <div class="service-features-list">
              <div class="service-feature-item">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                Surgical removal of impacted wisdom teeth
              </div>
              <div class="service-feature-item">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                Low-trauma odontectomy with fast recovery
              </div>
              <div class="service-feature-item">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"></polyline></svg>
                Comprehensive pre- and post-operative guidance
              </div>
            </div>
            <div class="service-card-footer">
              <a href="book-appointment.php?service=Oral%20Surgery" class="btn btn-outline service-btn open-booking-modal" data-service="Oral Surgery">
                Book This Service
              </a>
            </div>
          </div>
        </div>

      </div>
    </div>
  </section>

  <!-- =========================================================================
       WHY CHOOSE US SECTION
       ========================================================================= -->
  <section class="section-spacing why-us-section" id="why-us">
    <div class="container">
      <div class="section-header">
        <div class="section-tag">
          <svg viewBox="0 0 24 24"><path d="M12 1L3 5v6c0 5.55 3.84 10.74 9 12 5.16-1.26 9-6.45 9-12V5l-9-4zm-2 16l-4-4 1.41-1.41L10 14.17l6.59-6.59L18 9l-8 8z"/></svg>
          The Denthub Standard
        </div>
        <h2 class="section-title">Why Patients Choose Denthub</h2>
        <p class="section-desc">
          We combine medical excellence with a warm, caring ambiance to make dental visits comfortable, transparent, and stress-free.
        </p>
      </div>

      <div class="features-grid">
        <!-- Feature 1 -->
        <div class="feature-box">
          <div class="feature-icon-wrapper">
            <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path></svg>
          </div>
          <h3>Board-Certified Dentists</h3>
          <p>
            Our dental professionals hold extensive specialty training in orthodontics, endodontics, prosthetics, and surgery, constantly updating their clinical skills.
          </p>
        </div>

        <!-- Feature 2 -->
        <div class="feature-box">
          <div class="feature-icon-wrapper">
            <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"></path></svg>
          </div>
          <h3>Gentle, Pain-Free Approach</h3>
          <p>
            Dental anxiety is common, which is why we specialize in soothing techniques, compassionate pacing, and pain-free local anesthesia for every patient.
          </p>
        </div>

        <!-- Feature 3 -->
        <div class="feature-box">
          <div class="feature-icon-wrapper">
            <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path><circle cx="12" cy="10" r="3"></circle></svg>
          </div>
          <h3>Two Accessible Metro Branches</h3>
          <p>
            Conveniently located in Sangandaan, Caloocan and Tondo, Manila — easily accessible by public transit, with nearby parking and clear directions.
          </p>
        </div>

        <!-- Feature 4 -->
        <div class="feature-box">
          <div class="feature-icon-wrapper">
            <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"></path></svg>
          </div>
          <h3>Fair &amp; Transparent Pricing</h3>
          <p>
            High-quality dental care should be accessible. We provide honest upfront pricing with zero hidden surcharges and flexible payment plans for orthodontic work.
          </p>
        </div>

        <!-- Feature 5 -->
        <div class="feature-box">
          <div class="feature-icon-wrapper">
            <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path></svg>
          </div>
          <h3>Strict 7-Step Sterilization</h3>
          <p>
            Your safety is our top priority. We implement hospital-grade autoclaving, single-use barriers, and air-purification sanitization across all operatories.
          </p>
        </div>

        <!-- Feature 6 -->
        <div class="feature-box">
          <div class="feature-icon-wrapper">
            <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
          </div>
          <h3>Easy Online Appointments</h3>
          <p>
            No long waiting queues! Select your preferred branch, dental treatment, and date directly through our responsive appointment portal in seconds.
          </p>
        </div>
      </div>
    </div>
  </section>

  <!-- =========================================================================
       BRANCH LOCATIONS & CONTACT DETAILS
       ========================================================================= -->
  <section class="section-spacing branches-section" id="branches">
    <div class="container">
      <div class="section-header">
        <div class="section-tag">
          <svg viewBox="0 0 24 24"><path d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7zm0 9.5c-1.38 0-2.5-1.12-2.5-2.5s1.12-2.5 2.5-2.5 2.5 1.12 2.5 2.5-1.12 2.5-2.5 2.5z"/></svg>
          Visit Our Clinics
        </div>
        <h2 class="section-title">Our Branches in Caloocan &amp; Tondo</h2>
        <p class="section-desc">
          Conveniently situated in Metro Manila. Drop by during operating hours or book your preferred slot online.
        </p>
      </div>

      <div class="branches-grid">
        <!-- Branch 1: Caloocan -->
        <div class="branch-card">
          <div class="branch-card-header">
            <span class="branch-tag-pill">Caloocan Branch</span>
            <h3 class="branch-title">Denthub Caloocan</h3>
            <span class="branch-status-dot">Open Mon – Sun: 10:00 AM – 6:00 PM</span>
          </div>

          <div class="branch-card-body">
            <div class="branch-info-row">
              <div class="branch-info-icon">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path><circle cx="12" cy="10" r="3"></circle></svg>
              </div>
              <div class="branch-info-text">
                <h5>Complete Address</h5>
                <p>Block 5 Lot 3&amp;4, Sabalo St, Sangandaan, Caloocan, Philippines, 1400</p>
              </div>
            </div>

            <div class="branch-info-row">
              <div class="branch-info-icon">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"></path></svg>
              </div>
              <div class="branch-info-text">
                <h5>Contact Number</h5>
                <p><a href="tel:09166070999">0916 607 0999</a></p>
              </div>
            </div>

            <div class="branch-info-row">
              <div class="branch-info-icon">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path><polyline points="22,6 12,13 2,6"></polyline></svg>
              </div>
              <div class="branch-info-text">
                <h5>Email Address</h5>
                <p><a href="mailto:denthubcenter.sdc1@gmail.com">denthubcenter.sdc1@gmail.com</a></p>
              </div>
            </div>

            <div class="branch-actions">
              <a href="tel:09166070999" class="btn btn-secondary btn-sm">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"></path></svg>
                Call Branch
              </a>
              <a href="book-appointment.php?branch_id=1" class="btn btn-primary btn-sm open-booking-modal" data-branch="1">
                Book Caloocan
              </a>
            </div>
          </div>
        </div>

        <!-- Branch 2: Tondo -->
        <div class="branch-card">
          <div class="branch-card-header">
            <span class="branch-tag-pill">Tondo Branch</span>
            <h3 class="branch-title">Denthub Tondo</h3>
            <span class="branch-status-dot">Open Mon – Sun: 10:00 AM – 6:00 PM</span>
          </div>

          <div class="branch-card-body">
            <div class="branch-info-row">
              <div class="branch-info-icon">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"></path><circle cx="12" cy="10" r="3"></circle></svg>
              </div>
              <div class="branch-info-text">
                <h5>Complete Address</h5>
                <p>1876 Velasquez Street Barangay 92 Zone 8 Tondo, Manila, Philippines, 1013</p>
              </div>
            </div>

            <div class="branch-info-row">
              <div class="branch-info-icon">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"></path></svg>
              </div>
              <div class="branch-info-text">
                <h5>Contact Number</h5>
                <p><a href="tel:09166000086">0916 600 0086</a></p>
              </div>
            </div>

            <div class="branch-info-row">
              <div class="branch-info-icon">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path><polyline points="22,6 12,13 2,6"></polyline></svg>
              </div>
              <div class="branch-info-text">
                <h5>Email Address</h5>
                <p><a href="mailto:denthubcenter.sdc@gmail.com">denthubcenter.sdc@gmail.com</a></p>
              </div>
            </div>

            <div class="branch-actions">
              <a href="tel:09166000086" class="btn btn-secondary btn-sm">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"></path></svg>
                Call Branch
              </a>
              <a href="book-appointment.php?branch_id=2" class="btn btn-primary btn-sm open-booking-modal" data-branch="2">
                Book Tondo
              </a>
            </div>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- =========================================================================
       PATIENT REVIEWS & LEGIT FACEBOOK TESTIMONIES
       ========================================================================= -->
  <section class="section-spacing reviews-section" id="reviews">
    <div class="container">
      <div class="section-header">
        <div class="section-tag">
          <svg viewBox="0 0 24 24"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon></svg>
          Patient Smiles
        </div>
        <h2 class="section-title">What Our Patients Say</h2>
        <p class="section-desc">
          Real feedback from patients who entrusted their smiles to our dental specialists at Caloocan and Tondo.
        </p>
      </div>

      <div class="reviews-grid">
        <!-- Review 1: Jhen Araullo -->
        <div class="review-card">
          <div class="review-header-top">
            <div class="review-stars">★★★★★</div>
            <span class="fb-verified-badge">
              <i class="bi bi-facebook"></i> Verified Review
            </span>
          </div>
          <div class="review-date-badge mb-2">
            <i class="bi bi-calendar3 me-1"></i> January 7, 2024
          </div>
          <p class="review-text">
            “Super duper bait ni doc ever since naging patient nia ako way back yr 2022.APAKABAIT. BIBIGYAN KA NG MARAMING OPTION NA BABAGAY SAU AT SA BUDGET MO. KUMPLETO PA SA PAALALA. MAALIWALAS AT APAKABANGO AT MALINIS ANG CLINIC. VERY RECOMMENDABLE.”
          </p>
          <div class="review-author">
            <div class="author-avatar">JA</div>
            <div class="author-info">
              <h4>Jhen Araullo</h4>
              <span>Caloocan Branch Patient • Verified Review</span>
            </div>
          </div>

          <button type="button" class="review-embed-toggle-btn" data-target="fbEmbed1">
            <i class="bi bi-facebook"></i> View Verified Facebook Post
          </button>
          <div class="review-fb-iframe-container" id="fbEmbed1">
            <iframe src="https://www.facebook.com/plugins/post.php?href=https%3A%2F%2Fwww.facebook.com%2Fjhenmilk%2Fposts%2Fpfbid035CeMxEUYQ1QsXfsYM12TqNhKfhUZ1bvRRGguvvWuv9By8ktqvh1L7irNR5uv4wrxl&show_text=true&width=500" width="100%" height="227" style="border:none;overflow:hidden" scrolling="no" frameborder="0" allowfullscreen="true" allow="autoplay; clipboard-write; encrypted-media; picture-in-picture; web-share"></iframe>
          </div>
        </div>

        <!-- Review 2: Mary Ahnne Nicolas -->
        <div class="review-card">
          <div class="review-header-top">
            <div class="review-stars">★★★★★</div>
            <span class="fb-verified-badge">
              <i class="bi bi-facebook"></i> Verified Review
            </span>
          </div>
          <div class="review-date-badge mb-2">
            <i class="bi bi-calendar3 me-1"></i> November 21, 2023
          </div>
          <p class="review-text">
            “Highly recommended, ang bait ni Doc at mga staff...Dami nag asked sa akin saan daw ako nag paayos ng ngipin ang ganda daw...kaya nire-recommend ko lagi ang ang Dentalhub...🥰”
          </p>
          <div class="review-author">
            <div class="author-avatar">MN</div>
            <div class="author-info">
              <h4>Mary Ahnne Nicolas</h4>
              <span>Verified Denthub Patient • Teeth Aesthetics</span>
            </div>
          </div>

          <button type="button" class="review-embed-toggle-btn" data-target="fbEmbed2">
            <i class="bi bi-facebook"></i> View Verified Facebook Post
          </button>
          <div class="review-fb-iframe-container" id="fbEmbed2">
            <iframe src="https://www.facebook.com/plugins/post.php?href=https%3A%2F%2Fwww.facebook.com%2Fmaryanntnicolas%2Fposts%2Fpfbid0363a6tGEg9VDzfCEExbHs2yyh6FZnyRSi9cf778rxvJ2T1FZ8RMxDKMYBJ5pPbFZ6l&show_text=true&width=500" width="100%" height="188" style="border:none;overflow:hidden" scrolling="no" frameborder="0" allowfullscreen="true" allow="autoplay; clipboard-write; encrypted-media; picture-in-picture; web-share"></iframe>
          </div>
        </div>

        <!-- Review 3: Charmhaine Hicks -->
        <div class="review-card">
          <div class="review-header-top">
            <div class="review-stars">★★★★★</div>
            <span class="fb-verified-badge">
              <i class="bi bi-facebook"></i> Verified Review
            </span>
          </div>
          <div class="review-date-badge mb-2">
            <i class="bi bi-calendar3 me-1"></i> July 19, 2025
          </div>
          <p class="review-text">
            “Highly recommended Denthub Center for smile Dental Clinic especially Dr.Patrick and his staff.very accomodating and detailed to explain your case &amp; procedures clearly and they provides aftercare instructions.”
          </p>
          <div class="review-author">
            <div class="author-avatar">CH</div>
            <div class="author-info">
              <h4>Charmhaine Hicks</h4>
              <span>Verified Denthub Patient • Dr. Patrick</span>
            </div>
          </div>

          <button type="button" class="review-embed-toggle-btn" data-target="fbEmbed3">
            <i class="bi bi-facebook"></i> View Verified Facebook Post
          </button>
          <div class="review-fb-iframe-container" id="fbEmbed3">
            <iframe src="https://www.facebook.com/plugins/post.php?href=https%3A%2F%2Fwww.facebook.com%2Fcharmhaine.medilo%2Fposts%2Fpfbid02hWmEF95VGsXF8o3PiLDSsGnktmxyqkmgFLyxkYbxNZbLUvUWDtPEvJVLxtSPvGgul&show_text=true&width=500" width="100%" height="465" style="border:none;overflow:hidden" scrolling="no" frameborder="0" allowfullscreen="true" allow="autoplay; clipboard-write; encrypted-media; picture-in-picture; web-share"></iframe>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- =========================================================================
       FREQUENTLY ASKED QUESTIONS (FAQS)
       ========================================================================= -->
  <section class="section-spacing faqs-section" id="faqs">
    <div class="container">
      <div class="section-header">
        <div class="section-tag">
          <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"></circle><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"></path><line x1="12" y1="17" x2="12.01" y2="17"></line></svg>
          Patient Help Desk
        </div>
        <h2 class="section-title">Frequently Asked Questions</h2>
        <p class="section-desc">
          Quick answers to common questions about dental visits, appointments, and procedures.
        </p>
      </div>

      <div class="accordion-container">
        <!-- FAQ 1 -->
        <div class="accordion-item">
          <button class="accordion-header" type="button">
            <span>How do I book an appointment at Denthub?</span>
            <div class="accordion-icon">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"></polyline></svg>
            </div>
          </button>
          <div class="accordion-body">
            You can book directly through our online appointment system by clicking any "Book Appointment" button on this website. Simply pick your preferred branch (Caloocan or Tondo), choose the dental service, and select a convenient date and time. Our clinic coordinator will contact you via SMS or call to confirm your slot.
          </div>
        </div>

        <!-- FAQ 2 -->
        <div class="accordion-item">
          <button class="accordion-header" type="button">
            <span>Do you accept walk-in patients?</span>
            <div class="accordion-icon">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"></polyline></svg>
            </div>
          </button>
          <div class="accordion-body">
            Yes, walk-ins are welcome at both our Caloocan and Tondo branches during clinic operating hours (Monday to Sunday, 10:00 AM to 6:00 PM). However, scheduled appointments are given priority to minimize your waiting time.
          </div>
        </div>

        <!-- FAQ 3 -->
        <div class="accordion-item">
          <button class="accordion-header" type="button">
            <span>Are payment installment plans available for braces?</span>
            <div class="accordion-icon">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"></polyline></svg>
            </div>
          </button>
          <div class="accordion-body">
            Yes! We offer flexible, interest-free monthly installment plans for traditional metal and ceramic orthodontic braces. You only need to pay an affordable initial downpayment on bonding day, followed by manageable monthly payments during your routine brace adjustments.
          </div>
        </div>

        <!-- FAQ 4 -->
        <div class="accordion-item">
          <button class="accordion-header" type="button">
            <span>Will tooth extraction or root canal hurt?</span>
            <div class="accordion-icon">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"></polyline></svg>
            </div>
          </button>
          <div class="accordion-body">
            Not at all. We utilize modern topical numbing gels prior to administering local anesthesia, ensuring the target tooth and surrounding tissue are fully desensitized before any procedure begins. Our dentists practice gentle techniques to guarantee a comfortable, pain-free experience.
          </div>
        </div>

        <!-- FAQ 5 -->
        <div class="accordion-item">
          <button class="accordion-header" type="button">
            <span>What safety and sterilization measures do you follow?</span>
            <div class="accordion-icon">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"></polyline></svg>
            </div>
          </button>
          <div class="accordion-body">
            Denthub adheres to strict international dental sterilization standards. All non-disposable instruments undergo multi-step ultrasonic enzymatic cleaning, medical pouch sealing, and high-pressure autoclave sterilization. Single-use disposable barriers are renewed for every single patient.
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- =========================================================================
       CALL TO ACTION BANNER
       ========================================================================= -->
  <section class="cta-banner-section">
    <div class="container">
      <div class="cta-banner-content">
        <h2>Ready for a Healthier, More Confident Smile?</h2>
        <p>
          Book your consultation today with Denthub's caring dentists. Enjoy modern, gentle dental care at affordable rates in Caloocan and Tondo.
        </p>
        <div class="cta-banner-buttons">
          <a href="book-appointment.php" class="btn btn-primary open-booking-modal" style="background: #ffffff; color: var(--secondary);">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
            Book Your Appointment Now
          </a>
          <a href="tel:09166070999" class="btn btn-outline" style="color: #ffffff; border-color: rgba(255,255,255,0.4);">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"></path></svg>
            Call Us Directly
          </a>
        </div>
      </div>
    </div>
  </section>

  <!-- =========================================================================
       PROFESSIONAL FOOTER
       ========================================================================= -->
  <footer class="site-footer">
    <div class="container">
      <div class="footer-grid">
        <!-- Col 1: Brand & Bio -->
        <div class="footer-brand">
          <a href="#home" class="brand-logo">
            <img src="assets/images/logo-clean.png" alt="Denthub Logo" style="filter: brightness(1.2);" onerror="this.src='assets/images/logobluetransparent.png'">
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
          <h4 class="footer-heading">Navigation</h4>
          <ul class="footer-links">
            <li><a href="#home">Home</a></li>
            <li><a href="#about">About Denthub</a></li>
            <li><a href="#services">Our Services</a></li>
            <li><a href="#why-us">Why Choose Us</a></li>
            <li><a href="#branches">Clinic Branches</a></li>
            <li><a href="#reviews">Patient Reviews</a></li>
            <li><a href="#faqs">FAQs</a></li>
            <li><a href="book-appointment.php">Online Booking</a></li>
          </ul>
        </div>

        <!-- Col 3: Key Treatments -->
        <div class="footer-col">
          <h4 class="footer-heading">Key Treatments</h4>
          <ul class="footer-links">
            <li><a href="book-appointment.php?service=General%20Dentistry">General Dentistry</a></li>
            <li><a href="book-appointment.php?service=Orthodontics/Braces">Orthodontics / Braces</a></li>
            <li><a href="book-appointment.php?service=Dental%20Cleaning%20%26%20Checkup">Dental Cleaning &amp; Scaling</a></li>
            <li><a href="book-appointment.php?service=Tooth%20Extraction%20and%20filling">Tooth Restoration &amp; Filling</a></li>
            <li><a href="book-appointment.php?service=Root%20Canal%20Treatment">Root Canal Treatment</a></li>
            <li><a href="book-appointment.php?service=Dentures">Custom Dentures</a></li>
            <li><a href="book-appointment.php?service=Teeth%20Whitening">Laser Teeth Whitening</a></li>
            <li><a href="book-appointment.php?service=Oral%20Surgery">Wisdom Tooth Removal</a></li>
          </ul>
        </div>

        <!-- Col 4: Branch Contacts -->
        <div class="footer-col">
          <h4 class="footer-heading">Branch Contacts</h4>

          <div class="footer-branch-item">
            <h5>Caloocan Branch</h5>
            <p>Block 5 Lot 3&amp;4, Sabalo St, Sangandaan, Caloocan, 1400</p>
            <p><a href="tel:09166070999" style="color: #38bdf8;">0916 607 0999</a></p>
            <p><a href="mailto:denthubcenter.sdc1@gmail.com">denthubcenter.sdc1@gmail.com</a></p>
          </div>

          <div class="footer-branch-item" style="margin-top: 1.25rem;">
            <h5>Tondo Branch</h5>
            <p>1876 Velasquez St, Brgy 92 Zone 8, Tondo, Manila, 1013</p>
            <p><a href="tel:09166000086" style="color: #38bdf8;">0916 600 0086</a></p>
            <p><a href="mailto:denthubcenter.sdc@gmail.com">denthubcenter.sdc@gmail.com</a></p>
          </div>
        </div>
      </div>

      <div class="footer-bottom">
        <p>&copy; <?php echo date('Y'); ?> <?php echo APP_NAME; ?>. All rights reserved. Gentle &amp; Modern Dental Care in Metro Manila.</p>
        <p>
          <a href="#home">Back to Top ↑</a>
        </p>
      </div>
    </div>
  </footer>

  <!-- =========================================================================
       BOOKING MODAL (QUICK ACTION)
       ========================================================================= -->
  <div class="modal-backdrop" id="bookingModal" role="dialog" aria-modal="true" aria-labelledby="modalTitle">
    <div class="modal-card">
      <div class="modal-header">
        <h3 id="modalTitle">Book Your Dental Appointment</h3>
        <button type="button" class="close-modal close-modal-trigger" aria-label="Close booking modal">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
        </button>
      </div>

      <form id="appointmentForm" action="book-appointment.php" method="GET">
        <div class="modal-body">
          <p class="modal-intro">
            Reserve your preferred schedule below or continue to our comprehensive live scheduler.
          </p>

          <div class="form-grid">
            <!-- Clinic Branch -->
            <div class="form-group full-width">
              <label class="form-label" for="modalBranch">Preferred Clinic Branch *</label>
              <select id="modalBranch" name="branch_id" class="form-select" required>
                <option value="1">Denthub Caloocan Branch (Sangandaan)</option>
                <option value="2">Denthub Tondo Branch (Manila)</option>
              </select>
            </div>

            <!-- Treatment / Service -->
            <div class="form-group full-width">
              <label class="form-label" for="modalService">Dental Treatment / Service *</label>
              <select id="modalService" name="service" class="form-select" required>
                <option value="General Dentistry">General Dentistry &amp; Consultation</option>
                <option value="Orthodontics/Braces">Orthodontics / Braces</option>
                <option value="Dental Cleaning & Checkup">Dental Cleaning &amp; Oral Prophylaxis</option>
                <option value="Tooth Extraction and filling">Tooth Extraction &amp; Filling</option>
                <option value="Root Canal Treatment">Root Canal Treatment</option>
                <option value="Dentures">Dentures (Full/Partial)</option>
                <option value="Teeth Whitening">Teeth Whitening</option>
                <option value="Cosmetic Dentistry">Cosmetic Dentistry (Bridges/Veneers)</option>
                <option value="Oral Surgery">Oral Surgery (Wisdom Tooth Removal)</option>
              </select>
            </div>

            <!-- Appointment Date -->
            <div class="form-group full-width">
              <label class="form-label" for="modalDate">Target Date</label>
              <input type="date" id="modalDate" name="date" class="form-input">
            </div>
          </div>
        </div>

        <div class="modal-footer" style="display: flex; gap: 0.75rem; justify-content: flex-end;">
          <button type="button" class="btn btn-secondary close-modal-trigger">Close</button>
          <button type="submit" class="btn btn-primary">
            Proceed to Appointment Scheduler
          </button>
        </div>
      </form>
    </div>
  </div>

  <!-- =========================================================================
       FLOATING MOBILE BOTTOM ACTION BAR
       ========================================================================= -->
  <aside class="mobile-sticky-bar" aria-label="Quick Mobile Actions">
    <div class="mobile-sticky-inner">
      <a href="tel:09166070999" class="btn btn-secondary">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"></path></svg>
        Call Us
      </a>
      <a href="book-appointment.php" class="btn btn-primary open-booking-modal">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
        Book Now
      </a>
    </div>
  </aside>

  <!-- =========================================================================
       SCROLL TO TOP BUTTON
       ========================================================================= -->
  <button class="scroll-top-btn" aria-label="Scroll to top of page">
    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="18 15 12 9 6 15"></polyline></svg>
  </button>

  <!-- JavaScript Interaction Scripts -->
  <script src="assets/js/landing-modern.js"></script>
</body>
</html>
