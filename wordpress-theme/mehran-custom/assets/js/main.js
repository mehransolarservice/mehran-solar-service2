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
      if (button.getAttribute('aria-expanded') === 'true') return closeMenu();
      button.setAttribute('aria-expanded', 'true');
      nav.classList.add('is-open');
      document.body.classList.add('mss-menu-open');
    });
    nav.querySelectorAll('a').forEach(link => link.addEventListener('click', () => closeMenu()));
    document.addEventListener('keydown', event => {
      if (event.key === 'Escape' && button.getAttribute('aria-expanded') === 'true') closeMenu(true);
    });
    document.addEventListener('click', event => {
      if (button.getAttribute('aria-expanded') === 'true' && !nav.contains(event.target) && !button.contains(event.target)) closeMenu();
    });
  }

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
  elements.forEach((element, index) => {
    element.classList.add('mss-reveal');
    const parent = element.parentElement;
    const groupIndex = groups.get(parent) || 0;
    groups.set(parent, groupIndex + 1);
    element.style.setProperty('--mss-reveal-delay', Math.min(groupIndex * 115, 575) + 'ms');
    if (element.matches('.mss-service-card,.mss-post-card,.mss-gallery img')) {
      element.classList.add(groupIndex % 2 ? 'mss-reveal--right' : 'mss-reveal--left');
    } else if (element.matches('.mss-hero-visual,.mss-page-featured')) {
      element.classList.add('mss-reveal--zoom');
    } else if (element.matches('.mss-process-grid > *,.mss-visit-grid > *')) {
      element.classList.add(groupIndex % 2 ? 'mss-reveal--right' : 'mss-reveal--left');
    }
  });
  const observer = new IntersectionObserver(entries => {
    entries.forEach(entry => {
      if (!entry.isIntersecting) return;
      entry.target.classList.add('is-visible');
      observer.unobserve(entry.target);
    });
  }, { threshold: 0.14, rootMargin: '0px 0px -55px 0px' });
  elements.forEach(element => observer.observe(element));

  // Subtle 3D card response on pointer devices only.
  if (window.matchMedia('(hover:hover) and (pointer:fine)').matches) {
    document.querySelectorAll('.mss-service-card,.mss-post-card').forEach(card => {
      card.addEventListener('pointermove', event => {
        if (!card.classList.contains('is-visible')) return;
        const rect = card.getBoundingClientRect();
        const x = (event.clientX - rect.left) / rect.width - .5;
        const y = (event.clientY - rect.top) / rect.height - .5;
        card.style.transform = 'perspective(850px) rotateX(' + (-y * 5).toFixed(2) + 'deg) rotateY(' + (x * 6).toFixed(2) + 'deg) translateY(-7px)';
      });
      card.addEventListener('pointerleave', () => { card.style.transform = ''; });
    });
  }
})();