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
  const navLinks = document.querySelectorAll('.nav-link');
  const filterTabs = document.querySelectorAll('.filter-tab');
  const serviceCards = document.querySelectorAll('.service-card');
  const scrollTopBtn = document.querySelector('.scroll-top-btn');
  const accordionItems = document.querySelectorAll('.accordion-item');

  // Modal elements
  const bookingModal = document.getElementById('bookingModal');
  const closeModalBtns = document.querySelectorAll('.close-modal-trigger');
  const openModalBtns = document.querySelectorAll('.open-booking-modal');
  const appointmentForm = document.getElementById('appointmentForm');
  const modalServiceSelect = document.getElementById('modalService');
  const modalBranchSelect = document.getElementById('modalBranch');
  const modalDateInput = document.getElementById('modalDate');

  // Quick action bar in hero
  const quickBranch = document.getElementById('quickBranch');
  const quickService = document.getElementById('quickService');
  const quickDate = document.getElementById('quickDate');
  const quickBookBtn = document.getElementById('quickBookBtn');

  // Toast
  const toastNotification = document.getElementById('toastNotification');
  const toastMessage = document.getElementById('toastMessage');

  // --- 2. Set Minimum Date on Date Inputs (Today) ---
  const today = new Date().toISOString().split('T')[0];
  if (modalDateInput) modalDateInput.min = today;
  if (quickDate) quickDate.min = today;

  // --- 3. Sticky Header Scroll Effect ---
  window.addEventListener('scroll', () => {
    if (window.scrollY > 40) {
      header?.classList.add('scrolled');
      if (scrollTopBtn) scrollTopBtn.classList.add('visible');
    } else {
      header?.classList.remove('scrolled');
      if (scrollTopBtn) scrollTopBtn.classList.remove('visible');
    }
    highlightNavOnScroll();
  });

  // --- 4. Mobile Menu Navigation ---
  function openMobileMenu() {
    hamburger?.classList.add('active');
    navMenu?.classList.add('active');
    mobileOverlay?.classList.add('active');
    document.body.style.overflow = 'hidden';
  }

  function closeMobileMenu() {
    hamburger?.classList.remove('active');
    navMenu?.classList.remove('active');
    mobileOverlay?.classList.remove('active');
    document.body.style.overflow = '';
  }

  if (hamburger) {
    hamburger.addEventListener('click', () => {
      const isOpen = navMenu?.classList.contains('active');
      if (isOpen) {
        closeMobileMenu();
      } else {
        openMobileMenu();
      }
    });
  }

  if (mobileOverlay) {
    mobileOverlay.addEventListener('click', closeMobileMenu);
  }

  navLinks.forEach(link => {
    link.addEventListener('click', () => {
      closeMobileMenu();
    });
  });

  // --- 5. Active Nav Highlight on Scroll ---
  const sections = document.querySelectorAll('section[id]');
  function highlightNavOnScroll() {
    const scrollY = window.pageYOffset;
    sections.forEach(current => {
      const sectionHeight = current.offsetHeight;
      const sectionTop = current.offsetTop - 120;
      const sectionId = current.getAttribute('id');
      const targetLink = document.querySelector(`.nav-link[href*="#${sectionId}"]`);
      if (targetLink) {
        if (scrollY > sectionTop && scrollY <= sectionTop + sectionHeight) {
          targetLink.classList.add('active');
        } else {
          targetLink.classList.remove('active');
        }
      }
    });
  }

  // --- 6. Scroll to Top ---
  if (scrollTopBtn) {
    scrollTopBtn.addEventListener('click', () => {
      window.scrollTo({
        top: 0,
        behavior: 'smooth'
      });
    });
  }

  // --- 7. Services Category Filter ---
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
            card.style.animation = 'fadeIn 0.35s ease';
          } else {
            card.style.display = 'none';
          }
        });
      });
    });
  }

  // --- 8. Appointment Modal Handlers ---
  function openModal(prefillBranch = '', prefillService = '', prefillDate = '') {
    if (!bookingModal) return;

    if (prefillBranch && modalBranchSelect) {
      if (prefillBranch === '2' || (typeof prefillBranch === 'string' && prefillBranch.toLowerCase().includes('tondo'))) {
        modalBranchSelect.value = '2';
      } else {
        modalBranchSelect.value = '1';
      }
    }
    if (prefillService && modalServiceSelect) {
      // Find matching option
      let found = false;
      for (let i = 0; i < modalServiceSelect.options.length; i++) {
        if (modalServiceSelect.options[i].value.toLowerCase().includes(prefillService.toLowerCase()) ||
            prefillService.toLowerCase().includes(modalServiceSelect.options[i].value.toLowerCase())) {
          modalServiceSelect.selectedIndex = i;
          found = true;
          break;
        }
      }
      if (!found) {
        modalServiceSelect.value = prefillService;
      }
    }
    if (prefillDate && modalDateInput) {
      modalDateInput.value = prefillDate;
    }

    bookingModal.classList.add('open');
    document.body.style.overflow = 'hidden';
  }

  function closeModal() {
    if (!bookingModal) return;
    bookingModal.classList.remove('open');
    document.body.style.overflow = '';
  }

  openModalBtns.forEach(btn => {
    btn.addEventListener('click', (e) => {
      // If user holds Ctrl/Cmd or wants standard navigation, allow it
      if (e.metaKey || e.ctrlKey) return;
      e.preventDefault();
      const branch = btn.getAttribute('data-branch') || '';
      const service = btn.getAttribute('data-service') || '';
      openModal(branch, service);
    });
  });

  closeModalBtns.forEach(btn => {
    btn.addEventListener('click', closeModal);
  });

  // Close modal when clicking backdrop
  if (bookingModal) {
    bookingModal.addEventListener('click', (e) => {
      if (e.target === bookingModal) {
        closeModal();
      }
    });
  }

  // Close on Escape key
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && bookingModal?.classList.contains('open')) {
      closeModal();
    }
  });

  // Quick Booking Bar in Hero Trigger
  if (quickBookBtn) {
    quickBookBtn.addEventListener('click', () => {
      const selectedBranch = quickBranch ? quickBranch.value : '1';
      const selectedService = quickService ? quickService.value : '';
      const selectedDate = quickDate ? quickDate.value : '';
      
      // Directly proceed to clinic scheduler with query parameters
      let targetUrl = 'book-appointment.php?branch_id=' + encodeURIComponent(selectedBranch);
      if (selectedService) targetUrl += '&service=' + encodeURIComponent(selectedService);
      if (selectedDate) targetUrl += '&date=' + encodeURIComponent(selectedDate);
      window.location.href = targetUrl;
    });
  }

  // --- 9. Toast Notification Helper ---
  function showToast(message, duration = 4500) {
    if (!toastNotification || !toastMessage) return;
    toastMessage.textContent = message;
    toastNotification.classList.add('show');
    setTimeout(() => {
      toastNotification.classList.remove('show');
    }, duration);
  }

  // --- 10. Appointment Form Submission Handler ---
  if (appointmentForm) {
    appointmentForm.addEventListener('submit', (e) => {
      e.preventDefault();
      const branchVal = modalBranchSelect ? modalBranchSelect.value : '1';
      const serviceVal = modalServiceSelect ? modalServiceSelect.value : '';
      const dateVal = modalDateInput ? modalDateInput.value : '';

      let targetUrl = 'book-appointment.php?branch_id=' + encodeURIComponent(branchVal);
      if (serviceVal) targetUrl += '&service=' + encodeURIComponent(serviceVal);
      if (dateVal) targetUrl += '&date=' + encodeURIComponent(dateVal);
      window.location.href = targetUrl;
    });
  }

  // --- 11. FAQ Accordion Logic ---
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
});


// --- 12. User Profile Dropdown in Navbar ---
document.addEventListener('DOMContentLoaded', () => {
  const userMenuBtn = document.getElementById('userMenuBtn');
  const userDropdownPanel = document.getElementById('userDropdownPanel');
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

  // --- 13. Facebook Review Embed Toggles ---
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
            <svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor"><path d="M18 2h-3a5 5 0 0 0-5 5v3H7v4h3v8h4v-8h3l1-4h-4V7a1 1 0 0 1 1-1h3z"></path></svg>
            View Official Facebook Post
          `;
        } else {
          targetContainer.classList.add('open');
          btn.innerHTML = `
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
            Hide Facebook Embed
          `;
        }
      }
    });
  });
});
