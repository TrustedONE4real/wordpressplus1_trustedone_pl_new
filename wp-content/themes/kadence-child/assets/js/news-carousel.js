/**
 * News Carousel Component
 * Implements Guardian-style masthead carousel with prev/next controls,
 * dot indicators, and touch/swipe support for mobile
 */

(function() {
  'use strict';

  class NewsCarousel {
    constructor(element) {
      this.carousel = element;
      this.track = this.carousel.querySelector('.news-carousel-track');
      this.cards = Array.from(this.track.querySelectorAll('.news-carousel-card'));
      this.prevBtn = this.carousel.querySelector('.news-carousel-arrow--prev');
      this.nextBtn = this.carousel.querySelector('.news-carousel-arrow--next');
      this.dotsContainer = this.carousel.querySelector('.news-carousel-dots');

      this.currentIndex = 0;
      this.cardsPerView = this.getCardsPerView();
      this.autoplayInterval = null;
      this.autoplayDelay = 5000; // 5 seconds

      this.init();
    }

    init() {
      // Create dot indicators
      this.createDots();

      // Set up event listeners
      if (this.prevBtn) {
        this.prevBtn.addEventListener('click', () => this.prev());
      }
      if (this.nextBtn) {
        this.nextBtn.addEventListener('click', () => this.next());
      }

      // Touch/swipe support for mobile
      this.setupTouchEvents();

      // Keyboard navigation
      this.carousel.addEventListener('keydown', (e) => this.handleKeyboard(e));

      // Update on window resize
      let resizeTimer;
      window.addEventListener('resize', () => {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(() => {
          this.cardsPerView = this.getCardsPerView();
          this.updateCarousel();
        }, 150);
      });

      // Start autoplay (optional)
      // this.startAutoplay();

      // Initial update
      this.updateCarousel();
    }

    getCardsPerView() {
      const width = window.innerWidth;
      if (width < 768) return 1;      // Mobile: 1 card
      if (width < 1024) return 2;     // Tablet: 2 cards
      return 3;                        // Desktop: 3 cards
    }

    createDots() {
      if (!this.dotsContainer) return;

      const totalSlides = Math.ceil(this.cards.length / this.cardsPerView);
      this.dotsContainer.innerHTML = '';

      for (let i = 0; i < totalSlides; i++) {
        const dot = document.createElement('button');
        dot.classList.add('news-carousel-dot');
        dot.setAttribute('aria-label', `Go to slide ${i + 1}`);
        dot.addEventListener('click', () => this.goToSlide(i));
        this.dotsContainer.appendChild(dot);
      }
    }

    updateCarousel() {
      // Update dots
      const dots = this.dotsContainer?.querySelectorAll('.news-carousel-dot');
      if (dots) {
        dots.forEach((dot, index) => {
          dot.classList.toggle('active', index === this.currentIndex);
        });
      }

      // Scroll track to current position
      const cardWidth = this.cards[0]?.offsetWidth || 0;
      const gap = 32; // var(--space-lg) = 4rem = 64px / 2 = 32px
      const scrollPosition = (cardWidth + gap) * this.currentIndex * this.cardsPerView;

      this.track.scrollTo({
        left: scrollPosition,
        behavior: 'smooth'
      });

      // Update button states
      const maxIndex = Math.ceil(this.cards.length / this.cardsPerView) - 1;
      if (this.prevBtn) {
        this.prevBtn.disabled = this.currentIndex === 0;
      }
      if (this.nextBtn) {
        this.nextBtn.disabled = this.currentIndex >= maxIndex;
      }
    }

    prev() {
      if (this.currentIndex > 0) {
        this.currentIndex--;
        this.updateCarousel();
        this.resetAutoplay();
      }
    }

    next() {
      const maxIndex = Math.ceil(this.cards.length / this.cardsPerView) - 1;
      if (this.currentIndex < maxIndex) {
        this.currentIndex++;
        this.updateCarousel();
        this.resetAutoplay();
      }
    }

    goToSlide(index) {
      this.currentIndex = index;
      this.updateCarousel();
      this.resetAutoplay();
    }

    setupTouchEvents() {
      let startX = 0;
      let startY = 0;
      let isDragging = false;

      this.track.addEventListener('touchstart', (e) => {
        startX = e.touches[0].clientX;
        startY = e.touches[0].clientY;
        isDragging = true;
        this.track.style.scrollBehavior = 'auto';
      });

      this.track.addEventListener('touchmove', (e) => {
        if (!isDragging) return;

        const currentX = e.touches[0].clientX;
        const currentY = e.touches[0].clientY;
        const diffX = startX - currentX;
        const diffY = startY - currentY;

        // Only handle horizontal swipes (ignore vertical scrolling)
        if (Math.abs(diffX) > Math.abs(diffY)) {
          e.preventDefault();
        }
      });

      this.track.addEventListener('touchend', (e) => {
        if (!isDragging) return;

        const endX = e.changedTouches[0].clientX;
        const diffX = startX - endX;

        this.track.style.scrollBehavior = 'smooth';
        isDragging = false;

        // Swipe threshold: 50px
        if (Math.abs(diffX) > 50) {
          if (diffX > 0) {
            this.next();
          } else {
            this.prev();
          }
        }
      });
    }

    handleKeyboard(e) {
      if (e.key === 'ArrowLeft') {
        e.preventDefault();
        this.prev();
      } else if (e.key === 'ArrowRight') {
        e.preventDefault();
        this.next();
      }
    }

    startAutoplay() {
      this.autoplayInterval = setInterval(() => {
        const maxIndex = Math.ceil(this.cards.length / this.cardsPerView) - 1;
        if (this.currentIndex >= maxIndex) {
          this.currentIndex = 0;
        } else {
          this.currentIndex++;
        }
        this.updateCarousel();
      }, this.autoplayDelay);
    }

    stopAutoplay() {
      if (this.autoplayInterval) {
        clearInterval(this.autoplayInterval);
        this.autoplayInterval = null;
      }
    }

    resetAutoplay() {
      this.stopAutoplay();
      // Uncomment to re-enable autoplay after user interaction
      // this.startAutoplay();
    }
  }

  // Initialize all carousels on page load
  document.addEventListener('DOMContentLoaded', () => {
    const carousels = document.querySelectorAll('.news-carousel');
    carousels.forEach(carousel => new NewsCarousel(carousel));
  });
})();
