/**
 * DENTHUB - Modern Dental Appointment System & Clinic Website
 * Client-Side JavaScript Logic & Interactions
 */

document.addEventListener('DOMContentLoaded', () => {
  // --- 1. Element References ---
  const header = document.querySelector('.site-header');
  const hamburger = document.querySelector('.hamburger');
  const navMenu = document.querySelector('.nav-menu');
  const mobileOverlay = document.querySelector('.mobile-overlay');
  const drawerCloseBtn = document.getElementById('drawerCloseBtn');
  const navLinks = document.querySelectorAll('.nav-menu .nav-link');
  const filterTabs = document.querySelectorAll('.filter-tab');
  const serviceCards = document.querySelectorAll('.service-card');
  const scrollTopBtn = document.querySelector('.scroll-top-btn');
  const accordionItems = document.querySelectorAll('.accordion-item');
  const userMenuBtn = document.getElementById('userMenuBtn');
  const userDropdownPanel = document.getElementById('userDropdownPanel');

  // --- 2. Sticky Header Scroll Effect ---
  window.addEventListener('scroll', () => {
    if (window.scrollY > 30) {
      header?.classList.add('scrolled');
      if (scrollTopBtn) scrollTopBtn.classList.add('visible');
    } else {
      header?.classList.remove('scrolled');
      if (scrollTopBtn) scrollTopBtn.classList.remove('visible');
    }
    highlightNavOnScroll();
  }, { passive: true });

  // --- 3. Robust Mobile Menu Navigation ---
  function openMobileMenu(e) {
    if (e) {
      e.preventDefault();
      e.stopPropagation();
    }
    hamburger?.classList.add('active');
    navMenu?.classList.add('active');
    mobileOverlay?.classList.add('active');
    document.body.classList.add('menu-open');
  }

  function closeMobileMenu(e) {
    if (e) {
      e.preventDefault();
      e.stopPropagation();
    }
    hamburger?.classList.remove('active');
    navMenu?.classList.remove('active');
    mobileOverlay?.classList.remove('active');
    document.body.classList.remove('menu-open');
  }

  if (hamburger) {
    hamburger.addEventListener('click', (e) => {
      e.preventDefault();
      e.stopPropagation();
      const isOpen = navMenu?.classList.contains('active');
      if (isOpen) {
        closeMobileMenu(e);
      } else {
        openMobileMenu(e);
      }
    });
  }

  if (drawerCloseBtn) {
    drawerCloseBtn.addEventListener('click', (e) => {
      closeMobileMenu(e);
    });
  }

  if (mobileOverlay) {
    mobileOverlay.addEventListener('click', (e) => {
      closeMobileMenu(e);
    });
  }

  // Close when tapping a navigation anchor link
  navLinks.forEach(link => {
    link.addEventListener('click', () => {
      closeMobileMenu();
    });
  });

  // Close on Escape key
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && navMenu?.classList.contains('active')) {
      closeMobileMenu();
    }
  });

  // --- 4. Active Nav Highlight on Scroll ---
  const sections = document.querySelectorAll('section[id]');
  function highlightNavOnScroll() {
    const scrollY = window.pageYOffset;
    sections.forEach(current => {
      const sectionHeight = current.offsetHeight;
      const sectionTop = current.offsetTop - 120;
      const sectionId = current.getAttribute('id');
      const targetLink = document.querySelector(`.nav-menu .nav-link[href*="#${sectionId}"]`);
      if (targetLink) {
        if (scrollY > sectionTop && scrollY <= sectionTop + sectionHeight) {
          targetLink.classList.add('active');
        } else {
          targetLink.classList.remove('active');
        }
      }
    });
  }

  // --- 5. Scroll to Top ---
  if (scrollTopBtn) {
    scrollTopBtn.addEventListener('click', () => {
      window.scrollTo({
        top: 0,
        behavior: 'smooth'
      });
    });
  }

  // --- 6. Services Category Filter ---
  if (filterTabs.length > 0) {
    filterTabs.forEach(tab => {
      tab.addEventListener('click', () => {
        filterTabs.forEach(t => t.classList.remove('active'));
        tab.classList.add('active');
        const filterValue = tab.getAttribute('data-filter');

        serviceCards.forEach(card => {
          const category = card.getAttribute('data-category');
          if (filterValue === 'all' || category === filterValue || category?.includes(filterValue)) {
            card.style.display = 'flex';
          } else {
            card.style.display = 'none';
          }
        });
      });
    });
  }

  // --- 7. FAQ Accordion Logic ---
  accordionItems.forEach(item => {
    const headerBtn = item.querySelector('.accordion-header');
    const bodyContent = item.querySelector('.accordion-body');

    headerBtn?.addEventListener('click', () => {
      const isActive = item.classList.contains('active');

      // Close all other accordions
      accordionItems.forEach(otherItem => {
        otherItem.classList.remove('active');
        const otherBody = otherItem.querySelector('.accordion-body');
        if (otherBody) otherBody.style.maxHeight = null;
      });

      // Toggle clicked accordion
      if (!isActive) {
        item.classList.add('active');
        if (bodyContent) {
          bodyContent.style.maxHeight = bodyContent.scrollHeight + 30 + 'px';
        }
      } else {
        item.classList.remove('active');
        if (bodyContent) {
          bodyContent.style.maxHeight = null;
        }
      }
    });
  });

  // Open first FAQ item by default
  if (accordionItems.length > 0) {
    const firstItem = accordionItems[0];
    const firstBody = firstItem.querySelector('.accordion-body');
    firstItem.classList.add('active');
    if (firstBody) {
      firstBody.style.maxHeight = firstBody.scrollHeight + 30 + 'px';
    }
  }

  // --- 8. Patient Auth Dropdown (Desktop Navbar) ---
  if (userMenuBtn && userDropdownPanel) {
    userMenuBtn.addEventListener('click', (e) => {
      e.stopPropagation();
      const isExpanded = userMenuBtn.getAttribute('aria-expanded') === 'true';
      userMenuBtn.setAttribute('aria-expanded', !isExpanded);
      userDropdownPanel.classList.toggle('show');
    });

    document.addEventListener('click', () => {
      userMenuBtn.setAttribute('aria-expanded', 'false');
      userDropdownPanel.classList.remove('show');
    });
  }

  // --- 9. Verified Facebook Review Embed Toggles ---
  const reviewToggleBtns = document.querySelectorAll('.review-embed-toggle-btn');
  reviewToggleBtns.forEach(btn => {
    btn.addEventListener('click', () => {
      const targetId = btn.getAttribute('data-target');
      const targetContainer = document.getElementById(targetId);
      if (targetContainer) {
        const isOpen = targetContainer.classList.contains('open');
        if (isOpen) {
          targetContainer.classList.remove('open');
          btn.innerHTML = `
            <i class="bi bi-facebook"></i> View Verified Facebook Post
          `;
        } else {
          targetContainer.classList.add('open');
          btn.innerHTML = `
            <i class="bi bi-x-lg"></i> Hide Facebook Embed
          `;
        }
      }
    });
  });
});
