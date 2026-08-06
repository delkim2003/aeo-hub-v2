/**
 * Fade-In (aeo_theme) — IntersectionObserver.
 * Beobachtet .js-fade-in-Elemente und fügt .is-visible hinzu, sobald sie
 * sichtbar werden (threshold 0.1). Beobachtete Elemente werden danach
 * vom Observer entfernt (Stitch Z.360-377).
 * Respektiert prefers-reduced-motion.
 */
(function (Drupal) {
  Drupal.behaviors.aeoAnimations = {
    attach(context) {
      const elements = context.querySelectorAll('.js-fade-in');
      if (!elements.length) return;

      // Reduced Motion: sofort sichtbar, keine Animation.
      if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        elements.forEach((el) => el.classList.add('is-visible'));
        return;
      }

      // Fallback ohne IntersectionObserver.
      if (!('IntersectionObserver' in window)) {
        elements.forEach((el) => el.classList.add('is-visible'));
        return;
      }

      let observer;
      observer = new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
          if (entry.isIntersecting) {
            entry.target.classList.add('is-visible');
            observer.unobserve(entry.target);
          }
        });
      }, { threshold: 0.1 });

      elements.forEach((el) => observer.observe(el));
    },
  };
})(Drupal);
