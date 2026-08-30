/**
 * Promotion Slider — Splide.js Initialisierung.
 * Liest die JSON-Config aus dem data-splide-Attribut und initialisiert
 * jeden .promotion-slider__carousel als Splide-Instanz.
 * Respektiert prefers-reduced-motion: Autoplay wird deaktiviert.
 */
(function (Drupal) {
  Drupal.behaviors.aeoPromotionSlider = {
    attach(context) {
      const carousels = context.querySelectorAll(
        '.promotion-slider__carousel[data-splide]:not([data-promotion-slider-bound])'
      );
      if (!carousels.length) return;
      if (typeof window.Splide === 'undefined') return;

      const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

      carousels.forEach(function (carousel) {
        carousel.setAttribute('data-promotion-slider-bound', 'true');

        let config = {};
        try {
          config = JSON.parse(carousel.getAttribute('data-splide')) || {};
        } catch (err) {
          config = {};
        }

        // Reduced Motion: Autoplay deaktivieren, Loop/Speed beibehalten.
        if (reducedMotion) {
          config.autoplay = false;
        }

        // data-splide entfernen, damit Splide die Optionen nicht erneut einliest
        // und den Reduced-Motion-Override überschreibt. Constructor = einzige Quelle.
        carousel.removeAttribute('data-splide');

        try {
          new window.Splide(carousel, config).mount();
        } catch (err) {
          if (window.console && window.console.error) {
            window.console.error('Splide init failed:', err);
          }
        }
      });
    },
  };
})(Drupal);
