/**
 * Navbar (aeo_theme) — Hamburger-Toggle.
 * Öffnet/schließt das Mobile-Panel (.is-open auf der nav) und
 * setzt aria-expanded + aria-label am Button.
 */
(function (Drupal) {
  Drupal.behaviors.aeoNavbar = {
    attach(context) {
      context.querySelectorAll('.navbar__hamburger').forEach((hamburger) => {
        const nav = hamburger.closest('.navbar');
        if (!nav || nav.dataset.aeoNavbarBound === 'true') {
          return;
        }
        nav.dataset.aeoNavbarBound = 'true';
        hamburger.addEventListener('click', () => {
          const isOpen = nav.classList.toggle('is-open');
          hamburger.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
          hamburger.setAttribute('aria-label', isOpen ? 'Menü schließen' : 'Menü öffnen');
        });
      });
    },
  };
})(Drupal);
