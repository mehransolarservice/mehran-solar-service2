(() => {
  const button = document.querySelector('.mss-menu-toggle');
  const nav = document.querySelector('.mss-nav');
  if (!button || !nav) return;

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
})();
