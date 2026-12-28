(() => {
  const button = document.querySelector('.mss-menu-toggle');
  const nav = document.querySelector('.mss-nav');

  if (button && nav) {
    const closeMenu = (restoreFocus = false) => {
      button.setAttribute('aria-expanded', 'false');
      nav.classList.remove('is-open');
      document.body.classList.remove('mss-menu-open');
      if (restoreFocus) button.focus();
    };

    button.addEventListener('click', () => {
      const expanded = button.getAttribute('aria-expanded') === 'true';
      if (expanded) {
        closeMenu();
        return;
      }
      button.setAttribute('aria-expanded', 'true');
      nav.classList.add('is-open');
      document.body.classList.add('mss-menu-open');
    });

    nav.querySelectorAll('a').forEach(link => {
      link.addEventListener('click', () => closeMenu());
    });

    document.addEventListener('keydown', event => {
      if (event.key === 'Escape' && button.getAttribute('aria-expanded') === 'true') {
        closeMenu(true);
      }
    });

    document.addEventListener('click', event => {
      if (button.getAttribute('aria-expanded') !== 'true') return;
      if (!nav.contains(event.target) && !button.contains(event.target)) closeMenu();
    });
  }

  // Reveal content as it enters the viewport; content remains visible if JS is unavailable.
  const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  if (reduceMotion || !('IntersectionObserver' in window)) return;

  const selectors = [
    '.mss-hero-copy > *', '.mss-hero-visual', '.mss-section-heading',
    '.mss-service-card', '.mss-process-grid > *', '.mss-steps article',
    '.mss-visit-grid > *', '.mss-gallery img', '.mss-final-cta .mss-container > *',
    '.mss-footer-grid > *', '.mss-post-card', '.mss-page-heading',
    '.mss-page-featured', '.mss-entry-content > *'
  ];
  const elements = [...document.querySelectorAll(selectors.join(','))];
  if (!elements.length) return;

  document.documentElement.classList.add('mss-motion-ready');
  const groups = new Map();
  elements.forEach(element => {
    element.classList.add('mss-reveal');
    const parent = element.parentElement;
    const index = groups.get(parent) || 0;
    groups.set(parent, index + 1);
    element.style.setProperty('--mss-reveal-delay', Math.min(index * 85, 340) + 'ms');
  });

  const observer = new IntersectionObserver(entries => {
    entries.forEach(entry => {
      if (!entry.isIntersecting) return;
      entry.target.classList.add('is-visible');
      observer.unobserve(entry.target);
    });
  }, { threshold: 0.12, rootMargin: '0px 0px -45px 0px' });

  elements.forEach(element => observer.observe(element));
})();