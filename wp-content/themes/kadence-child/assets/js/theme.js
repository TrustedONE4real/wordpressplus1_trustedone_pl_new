(function () {
  function initTeamProfiles() {
    const members = document.querySelectorAll('[data-team-member]');

    if (!members.length) {
      return;
    }

    function closeMember(member, bio) {
      member.classList.remove('is-expanded');
      member.setAttribute('aria-expanded', 'false');
      if (bio) {
        bio.setAttribute('aria-hidden', 'true');
      }
    }

    members.forEach(member => {
      const closeButton = member.querySelector('.team-close');
      const bio = member.querySelector('[data-team-bio]');
      const bioId = member.dataset.bioId || (bio ? bio.id : '');

      member.setAttribute('role', 'button');
      member.setAttribute('aria-expanded', 'false');
      if (bioId) {
        member.setAttribute('aria-controls', bioId);
      }

      function toggleMember() {
        if (!bio) return;
        const expanded = member.classList.toggle('is-expanded');
        member.setAttribute('aria-expanded', expanded ? 'true' : 'false');
        bio.setAttribute('aria-hidden', expanded ? 'false' : 'true');
      }

      member.addEventListener('click', event => {
        if (event.target.closest('.team-close')) {
          event.preventDefault();
          event.stopPropagation();
          closeMember(member, bio);
          member.focus({ preventScroll: true });
          return;
        }

        if (event.target.closest('.team-bio')) {
          return;
        }

        toggleMember();
      });

      if (closeButton && bio) {
        closeButton.addEventListener('click', event => {
          event.preventDefault();
          event.stopPropagation();
          closeMember(member, bio);
          member.focus({ preventScroll: true });
        });
      }

      member.addEventListener('keydown', event => {
        if (event.key === 'Escape' || event.key === 'Esc') {
          closeMember(member, bio);
          member.focus({ preventScroll: true });
          return;
        }

        if (event.key === 'Enter' || event.key === ' ') {
          event.preventDefault();
          toggleMember();
        }
      });
    });
  }

  function closeLanguageSwitcher(wrapper) {
    if (!wrapper) return;

    const toggle = wrapper.querySelector('[data-language-toggle]');
    const menu = wrapper.querySelector('[data-language-menu]');
    if (!toggle || !menu) return;

    wrapper.classList.remove('is-open');
    toggle.setAttribute('aria-expanded', 'false');
    menu.setAttribute('aria-hidden', 'true');
  }

  function initLanguageSwitcher() {
    const wrapper = document.querySelector('[data-language]');
    if (!wrapper) {
      return;
    }

    const toggle = wrapper.querySelector('[data-language-toggle]');
    const menu = wrapper.querySelector('[data-language-menu]');
    if (!toggle || !menu) {
      return;
    }

    function openLanguage() {
      wrapper.classList.add('is-open');
      toggle.setAttribute('aria-expanded', 'true');
      menu.setAttribute('aria-hidden', 'false');
    }

    function closeLanguage() {
      closeLanguageSwitcher(wrapper);
    }

    toggle.addEventListener('click', event => {
      event.preventDefault();
      const isOpen = wrapper.classList.contains('is-open');
      if (isOpen) {
        closeLanguage();
      } else {
        openLanguage();
      }
    });

    wrapper.addEventListener('keydown', event => {
      if (event.key === 'Escape' || event.key === 'Esc') {
        closeLanguage();
        toggle.focus({ preventScroll: true });
      }
    });

    document.addEventListener('click', event => {
      if (!wrapper.contains(event.target)) {
        closeLanguage();
      }
    });
  }

  function initHeader() {
    const header = document.querySelector('[data-header]');
    const toggle = document.querySelector('[data-header-toggle]');
    const panel = document.querySelector('[data-header-panel]');
    const languageWrapper = document.querySelector('[data-language]');

    function setScrollState() {
      if (!header) return;
      const isScrolled = window.scrollY > 100;
      header.classList.toggle('is-scrolled', isScrolled);
    }

    setScrollState();
    window.addEventListener('scroll', setScrollState, { passive: true });

    if (!toggle || !panel) {
      return;
    }

    const body = document.body;

    function closeMenu() {
      body.classList.remove('is-menu-open');
      panel.classList.remove('is-open');
      toggle.setAttribute('aria-expanded', 'false');
      panel.setAttribute('aria-hidden', 'true');
    }

    function openMenu() {
      body.classList.add('is-menu-open');
      panel.classList.add('is-open');
      toggle.setAttribute('aria-expanded', 'true');
      panel.setAttribute('aria-hidden', 'false');
    }

    toggle.addEventListener('click', () => {
      const isOpen = body.classList.contains('is-menu-open');
      if (isOpen) {
        closeMenu();
      } else {
        openMenu();
      }
    });

    panel.querySelectorAll('a').forEach(link => {
      link.addEventListener('click', () => {
        closeMenu();
      });
    });

    window.addEventListener('keydown', event => {
      if (event.key === 'Escape') {
        closeMenu();
        closeLanguageSwitcher(languageWrapper);
      }
    });

    window.addEventListener('resize', () => {
      if (window.innerWidth > 1024) {
        closeMenu();
      }
    });

    document.addEventListener('click', event => {
      if (languageWrapper && !languageWrapper.contains(event.target)) {
        closeLanguageSwitcher(languageWrapper);
      }

      if (!body.classList.contains('is-menu-open')) {
        return;
      }

      if (!panel.contains(event.target) && !toggle.contains(event.target)) {
        closeMenu();
      }
    });
  }

  function initSmoothScrollFallback() {
    const supportsNative = 'scrollBehavior' in document.documentElement.style;
    if (supportsNative) {
      return;
    }

    const anchors = document.querySelectorAll('a[href^="#"]');
    anchors.forEach(anchor => {
      anchor.addEventListener('click', event => {
        const hash = anchor.getAttribute('href');
        if (!hash || hash.length <= 1) {
          return;
        }

        const target = document.querySelector(hash);
        if (!target) {
          return;
        }

        event.preventDefault();
        target.scrollIntoView({ behavior: 'smooth', block: 'start' });
      });
    });
  }

  function initInsightsCarousel() {
    const swiperEl = document.querySelector('.js-insights-swiper');
    if (!swiperEl || typeof Swiper === 'undefined') {
      return;
    }

    const prevBtn = document.querySelector('.insights-carousel-prev');
    const nextBtn = document.querySelector('.insights-carousel-next');

    new Swiper(swiperEl, {
      slidesPerView: 1,
      spaceBetween: 24,
      loop: false,
      navigation: {
        nextEl: nextBtn,
        prevEl: prevBtn,
      },
      breakpoints: {
        640: {
          slidesPerView: 2,
          spaceBetween: 24,
        },
        1024: {
          slidesPerView: 3,
          spaceBetween: 32,
        },
      },
      a11y: {
        prevSlideMessage: 'Poprzednie artykuły',
        nextSlideMessage: 'Następne artykuły',
      },
    });
  }

  function initTopStoryCarousel() {
    const carousel = document.querySelector('.top-story-carousel.carousel-active');
    if (!carousel) return; // No carousel or only 1 post

    const slides = carousel.querySelectorAll('.top-story-slide');
    const dots = document.querySelectorAll('.carousel-dot');
    let currentSlide = 0;
    let autoplayTimer;

    function showSlide(index) {
      // Hide all slides
      slides.forEach(slide => slide.classList.remove('active'));
      dots.forEach(dot => dot.classList.remove('active'));

      // Show selected slide
      slides[index].classList.add('active');
      if (dots[index]) dots[index].classList.add('active');

      currentSlide = index;
    }

    function nextSlide() {
      let next = (currentSlide + 1) % slides.length;
      showSlide(next);
    }

    function startAutoplay() {
      autoplayTimer = setInterval(nextSlide, 12000); // 12 seconds
    }

    function stopAutoplay() {
      clearInterval(autoplayTimer);
    }

    // Click on dots
    dots.forEach((dot, index) => {
      dot.addEventListener('click', () => {
        stopAutoplay();
        showSlide(index);
        startAutoplay(); // Restart autoplay
      });
    });

    // Pause on hover
    carousel.addEventListener('mouseenter', stopAutoplay);
    carousel.addEventListener('mouseleave', startAutoplay);

    // Start autoplay
    startAutoplay();
  }

  /**
   * Initialize date/time bar with user's local timezone.
   */
  function initDateTimeBar() {
    const el = document.querySelector('[data-datetime]');
    if (!el) return;

    const lang = el.dataset.lang === 'en' ? 'en-GB' : 'pl-PL';

    function update() {
      const now = new Date();
      const dateOpts = { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' };
      const timeOpts = { hour: '2-digit', minute: '2-digit' };

      const dateStr = now.toLocaleDateString(lang, dateOpts);
      const timeStr = now.toLocaleTimeString(lang, timeOpts);

      // Capitalize first letter for Polish
      const capitalizedDate = dateStr.charAt(0).toUpperCase() + dateStr.slice(1);

      el.textContent = capitalizedDate + ' | ' + timeStr;
    }

    update();
    setInterval(update, 60000); // Update every minute
  }

  /**
   * Initialize search overlay functionality.
   */
  function initSearchOverlay() {
    const toggle = document.querySelector('[data-search-toggle]');
    const overlay = document.querySelector('[data-search-overlay]');
    const closeBtn = document.querySelector('[data-search-close]');
    const input = overlay ? overlay.querySelector('input') : null;

    if (!toggle || !overlay) return;

    function openSearch() {
      overlay.classList.add('is-open');
      overlay.setAttribute('aria-hidden', 'false');
      document.body.style.overflow = 'hidden';
      if (input) {
        setTimeout(() => input.focus(), 100);
      }
    }

    function closeSearch() {
      overlay.classList.remove('is-open');
      overlay.setAttribute('aria-hidden', 'true');
      document.body.style.overflow = '';
      if (input) input.value = '';
    }

    toggle.addEventListener('click', event => {
      event.preventDefault();
      openSearch();
    });

    if (closeBtn) {
      closeBtn.addEventListener('click', closeSearch);
    }

    overlay.addEventListener('click', event => {
      if (event.target === overlay) {
        closeSearch();
      }
    });

    document.addEventListener('keydown', event => {
      if (event.key === 'Escape' && overlay.classList.contains('is-open')) {
        closeSearch();
      }
    });
  }

  /**
   * Initialize generic dropdowns (used in news portal header).
   */
  function initDropdowns() {
    const dropdowns = document.querySelectorAll('[data-dropdown]');
    if (!dropdowns.length) return;

    dropdowns.forEach(dropdown => {
      const toggle = dropdown.querySelector('[data-dropdown-toggle]');
      const menu = dropdown.querySelector('[data-dropdown-menu]');
      if (!toggle || !menu) return;

      function open() {
        dropdown.classList.add('is-open');
        toggle.setAttribute('aria-expanded', 'true');
        menu.setAttribute('aria-hidden', 'false');
      }

      function close() {
        dropdown.classList.remove('is-open');
        toggle.setAttribute('aria-expanded', 'false');
        menu.setAttribute('aria-hidden', 'true');
      }

      toggle.addEventListener('click', event => {
        event.preventDefault();
        const isOpen = dropdown.classList.contains('is-open');
        // Close all other dropdowns first
        dropdowns.forEach(d => {
          if (d !== dropdown) {
            d.classList.remove('is-open');
            const t = d.querySelector('[data-dropdown-toggle]');
            const m = d.querySelector('[data-dropdown-menu]');
            if (t) t.setAttribute('aria-expanded', 'false');
            if (m) m.setAttribute('aria-hidden', 'true');
          }
        });
        isOpen ? close() : open();
      });

      dropdown.addEventListener('keydown', event => {
        if (event.key === 'Escape') {
          close();
          toggle.focus({ preventScroll: true });
        }
      });
    });

    // Close dropdowns when clicking outside
    document.addEventListener('click', event => {
      dropdowns.forEach(dropdown => {
        if (!dropdown.contains(event.target)) {
          dropdown.classList.remove('is-open');
          const t = dropdown.querySelector('[data-dropdown-toggle]');
          const m = dropdown.querySelector('[data-dropdown-menu]');
          if (t) t.setAttribute('aria-expanded', 'false');
          if (m) m.setAttribute('aria-hidden', 'true');
        }
      });
    });
  }

  initTeamProfiles();
  initHeader();
  initLanguageSwitcher();
  initDropdowns();
  initDateTimeBar();
  initSearchOverlay();
  initSmoothScrollFallback();
  initInsightsCarousel();
  initTopStoryCarousel();
})();
