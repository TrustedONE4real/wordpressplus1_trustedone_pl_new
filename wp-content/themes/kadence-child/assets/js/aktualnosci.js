/**
 * Aktualności Carousel
 *
 * Carousel navigation system for news articles with:
 * - Responsive breakpoints (5 cards desktop, 3 tablet, 1 mobile)
 * - Touch/swipe gestures
 * - Keyboard navigation
 * - Auto-play with pause on hover
 * - Lazy loading images
 * - Full accessibility (ARIA labels, focus management)
 *
 * @version 1.0.0
 */

(function () {
  'use strict';

  /**
   * Carousel configuration
   */
  const CONFIG = {
    autoPlayInterval: 5000, // 5 seconds
    animationDuration: 300, // 0.3s
    swipeThreshold: 50, // minimum px to trigger swipe
    breakpoints: {
      mobile: { max: 767, slidesPerView: 1, gap: 16 },
      tablet: { min: 768, max: 1023, slidesPerView: 3, gap: 24 },
      desktop: { min: 1024, slidesPerView: 5, gap: 32 }
    }
  };

  /**
   * Debounce helper for resize/scroll handlers
   */
  function debounce(fn, delay) {
    let timeoutId;
    return function (...args) {
      clearTimeout(timeoutId);
      timeoutId = setTimeout(() => fn.apply(this, args), delay);
    };
  }

  /**
   * Get current breakpoint config
   */
  function getCurrentBreakpoint() {
    const width = window.innerWidth;
    if (width <= CONFIG.breakpoints.mobile.max) return CONFIG.breakpoints.mobile;
    if (width <= CONFIG.breakpoints.tablet.max) return CONFIG.breakpoints.tablet;
    return CONFIG.breakpoints.desktop;
  }

  /**
   * Carousel Class
   */
  class AktualnosciCarousel {
    constructor(container) {
      this.container = container;
      this.track = container.querySelector('[data-carousel-track]');
      this.slides = Array.from(this.track.querySelectorAll('[data-carousel-slide]'));
      this.prevBtn = container.querySelector('[data-carousel-prev]');
      this.nextBtn = container.querySelector('[data-carousel-next]');
      this.dotsContainer = container.querySelector('[data-carousel-dots]');

      // State
      this.currentIndex = 0;
      this.autoPlayTimer = null;
      this.isAnimating = false;
      this.touchStartX = 0;
      this.touchEndX = 0;

      // Breakpoint state
      this.breakpoint = getCurrentBreakpoint();
      this.slidesPerView = this.breakpoint.slidesPerView;
      this.gap = this.breakpoint.gap;

      // Initialize
      this.init();
    }

    init() {
      if (this.slides.length === 0) return;

      // Create dots
      this.createDots();

      // Set initial state
      this.updateCarousel();

      // Event listeners
      this.attachEvents();

      // Initialize lazy loading
      this.initLazyLoading();

      // Start autoplay
      this.startAutoPlay();

      // Announce to screen readers
      this.announceToScreenReader(`Carousel with ${this.slides.length} articles. Use arrow keys to navigate.`);
    }

    createDots() {
      if (!this.dotsContainer) return;

      this.dotsContainer.innerHTML = '';
      const totalPages = Math.ceil(this.slides.length / this.slidesPerView);

      for (let i = 0; i < totalPages; i++) {
        const dot = document.createElement('button');
        dot.classList.add('carousel-dot');
        dot.setAttribute('type', 'button');
        dot.setAttribute('aria-label', `Go to slide ${i + 1}`);
        dot.dataset.index = i;

        if (i === 0) {
          dot.classList.add('is-active');
          dot.setAttribute('aria-current', 'true');
        }

        dot.addEventListener('click', () => this.goToSlide(i));
        this.dotsContainer.appendChild(dot);
      }
    }

    attachEvents() {
      // Button clicks
      if (this.prevBtn) {
        this.prevBtn.addEventListener('click', () => this.prev());
      }

      if (this.nextBtn) {
        this.nextBtn.addEventListener('click', () => this.next());
      }

      // Keyboard navigation
      this.container.addEventListener('keydown', (e) => this.handleKeyboard(e));

      // Touch/swipe gestures
      this.track.addEventListener('touchstart', (e) => this.handleTouchStart(e), { passive: true });
      this.track.addEventListener('touchmove', (e) => this.handleTouchMove(e), { passive: true });
      this.track.addEventListener('touchend', () => this.handleTouchEnd());

      // Pause autoplay on hover/focus
      this.container.addEventListener('mouseenter', () => this.stopAutoPlay());
      this.container.addEventListener('mouseleave', () => this.startAutoPlay());
      this.container.addEventListener('focusin', () => this.stopAutoPlay());
      this.container.addEventListener('focusout', () => this.startAutoPlay());

      // Responsive: recalculate on window resize
      window.addEventListener('resize', debounce(() => this.handleResize(), 200));
    }

    handleKeyboard(e) {
      // Only handle if carousel is focused
      if (!this.container.contains(document.activeElement)) return;

      switch (e.key) {
        case 'ArrowLeft':
          e.preventDefault();
          this.prev();
          break;
        case 'ArrowRight':
          e.preventDefault();
          this.next();
          break;
        case 'Home':
          e.preventDefault();
          this.goToSlide(0);
          break;
        case 'End':
          e.preventDefault();
          this.goToSlide(Math.ceil(this.slides.length / this.slidesPerView) - 1);
          break;
      }
    }

    handleTouchStart(e) {
      this.touchStartX = e.changedTouches[0].screenX;
    }

    handleTouchMove(e) {
      this.touchEndX = e.changedTouches[0].screenX;
    }

    handleTouchEnd() {
      const swipeDistance = this.touchStartX - this.touchEndX;

      if (Math.abs(swipeDistance) > CONFIG.swipeThreshold) {
        if (swipeDistance > 0) {
          this.next(); // Swipe left = next
        } else {
          this.prev(); // Swipe right = prev
        }
      }

      this.touchStartX = 0;
      this.touchEndX = 0;
    }

    handleResize() {
      const newBreakpoint = getCurrentBreakpoint();

      // Only update if breakpoint changed
      if (newBreakpoint.slidesPerView !== this.slidesPerView) {
        this.breakpoint = newBreakpoint;
        this.slidesPerView = this.breakpoint.slidesPerView;
        this.gap = this.breakpoint.gap;

        // Recalculate current index to prevent jumping
        this.currentIndex = Math.min(
          this.currentIndex,
          Math.ceil(this.slides.length / this.slidesPerView) - 1
        );

        // Recreate dots for new page count
        this.createDots();

        // Update carousel
        this.updateCarousel();
      }
    }

    prev() {
      if (this.isAnimating) return;

      const totalPages = Math.ceil(this.slides.length / this.slidesPerView);
      this.currentIndex = (this.currentIndex - 1 + totalPages) % totalPages;
      this.updateCarousel();
    }

    next() {
      if (this.isAnimating) return;

      const totalPages = Math.ceil(this.slides.length / this.slidesPerView);
      this.currentIndex = (this.currentIndex + 1) % totalPages;
      this.updateCarousel();
    }

    goToSlide(index) {
      if (this.isAnimating || index === this.currentIndex) return;

      this.currentIndex = index;
      this.updateCarousel();
    }

    updateCarousel() {
      this.isAnimating = true;

      // Calculate transform
      const slideWidth = this.track.offsetWidth / this.slidesPerView;
      const offset = -(this.currentIndex * slideWidth * this.slidesPerView);

      // Apply transform
      this.track.style.transform = `translateX(${offset}px)`;

      // Update dots
      this.updateDots();

      // Update buttons state
      this.updateButtons();

      // Update ARIA
      this.updateARIA();

      // Preload next/prev images
      this.preloadAdjacentImages();

      // Reset animation lock
      setTimeout(() => {
        this.isAnimating = false;
      }, CONFIG.animationDuration);
    }

    updateDots() {
      if (!this.dotsContainer) return;

      const dots = this.dotsContainer.querySelectorAll('.carousel-dot');
      dots.forEach((dot, i) => {
        if (i === this.currentIndex) {
          dot.classList.add('is-active');
          dot.setAttribute('aria-current', 'true');
        } else {
          dot.classList.remove('is-active');
          dot.removeAttribute('aria-current');
        }
      });
    }

    updateButtons() {
      const totalPages = Math.ceil(this.slides.length / this.slidesPerView);

      // Disable prev on first page
      if (this.prevBtn) {
        if (this.currentIndex === 0) {
          this.prevBtn.setAttribute('disabled', '');
          this.prevBtn.setAttribute('aria-disabled', 'true');
        } else {
          this.prevBtn.removeAttribute('disabled');
          this.prevBtn.setAttribute('aria-disabled', 'false');
        }
      }

      // Disable next on last page
      if (this.nextBtn) {
        if (this.currentIndex === totalPages - 1) {
          this.nextBtn.setAttribute('disabled', '');
          this.nextBtn.setAttribute('aria-disabled', 'true');
        } else {
          this.nextBtn.removeAttribute('disabled');
          this.nextBtn.setAttribute('aria-disabled', 'false');
        }
      }
    }

    updateARIA() {
      const visibleStart = this.currentIndex * this.slidesPerView;
      const visibleEnd = visibleStart + this.slidesPerView;

      this.slides.forEach((slide, i) => {
        if (i >= visibleStart && i < visibleEnd) {
          slide.setAttribute('aria-hidden', 'false');
          slide.removeAttribute('inert');
        } else {
          slide.setAttribute('aria-hidden', 'true');
          slide.setAttribute('inert', ''); // Prevent focus on hidden slides
        }
      });
    }

    initLazyLoading() {
      // Use Intersection Observer for lazy loading images
      if (!('IntersectionObserver' in window)) {
        // Fallback: load all images immediately
        this.loadAllImages();
        return;
      }

      const imageObserver = new IntersectionObserver((entries) => {
        entries.forEach(entry => {
          if (entry.isIntersecting) {
            const img = entry.target;
            if (img.dataset.src) {
              img.src = img.dataset.src;
              img.removeAttribute('data-src');
              imageObserver.unobserve(img);
            }
          }
        });
      }, {
        rootMargin: '50px' // Start loading 50px before visible
      });

      // Observe all images with data-src
      this.slides.forEach(slide => {
        const images = slide.querySelectorAll('img[data-src]');
        images.forEach(img => imageObserver.observe(img));
      });
    }

    loadAllImages() {
      this.slides.forEach(slide => {
        const images = slide.querySelectorAll('img[data-src]');
        images.forEach(img => {
          img.src = img.dataset.src;
          img.removeAttribute('data-src');
        });
      });
    }

    preloadAdjacentImages() {
      const prevIndex = (this.currentIndex - 1 + Math.ceil(this.slides.length / this.slidesPerView)) % Math.ceil(this.slides.length / this.slidesPerView);
      const nextIndex = (this.currentIndex + 1) % Math.ceil(this.slides.length / this.slidesPerView);

      [prevIndex, nextIndex].forEach(pageIndex => {
        const startSlide = pageIndex * this.slidesPerView;
        const endSlide = startSlide + this.slidesPerView;

        for (let i = startSlide; i < endSlide && i < this.slides.length; i++) {
          const slide = this.slides[i];
          const images = slide.querySelectorAll('img[data-src]');
          images.forEach(img => {
            if (img.dataset.src) {
              const preloadLink = document.createElement('link');
              preloadLink.rel = 'preload';
              preloadLink.as = 'image';
              preloadLink.href = img.dataset.src;
              document.head.appendChild(preloadLink);
            }
          });
        }
      });
    }

    startAutoPlay() {
      this.stopAutoPlay(); // Clear any existing timer

      this.autoPlayTimer = setInterval(() => {
        this.next();
      }, CONFIG.autoPlayInterval);
    }

    stopAutoPlay() {
      if (this.autoPlayTimer) {
        clearInterval(this.autoPlayTimer);
        this.autoPlayTimer = null;
      }
    }

    announceToScreenReader(message) {
      const liveRegion = document.createElement('div');
      liveRegion.setAttribute('aria-live', 'polite');
      liveRegion.setAttribute('aria-atomic', 'true');
      liveRegion.classList.add('sr-only');
      liveRegion.textContent = message;

      document.body.appendChild(liveRegion);

      setTimeout(() => {
        document.body.removeChild(liveRegion);
      }, 1000);
    }

    destroy() {
      this.stopAutoPlay();
      // Remove event listeners would go here if needed
    }
  }

  /**
   * Initialize all carousels on page load
   */
  function initCarousels() {
    const carousels = document.querySelectorAll('[data-carousel]');

    if (carousels.length === 0) return;

    carousels.forEach(container => {
      new AktualnosciCarousel(container);
    });
  }

  // Wait for DOM ready
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initCarousels);
  } else {
    initCarousels();
  }

})();
