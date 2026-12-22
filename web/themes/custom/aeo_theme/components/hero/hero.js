/**
 * Hero-Parallax (Stitch Z.351-358).
 * Verschiebt das Hero-Bild langsamer als der Scroll (translateY * 0.4).
 * Drupal 11.5: SDC-JS laedt vor core/drupal.js — auf window.Drupal warten.
 */
(function () {
  function registerHero(Drupal) {
    if (!Drupal || !Drupal.behaviors) return;
    Drupal.behaviors.aeoHeroParallax = {
    attach(context) {
      const hero = context.querySelector('.hero');
      if (!hero || hero.dataset.aeoParallaxBound === 'true') return;
      hero.dataset.aeoParallaxBound = 'true';
      const bg = hero.querySelector('.hero__bg');
      if (!bg) return;
      // Passive Scroll-Listener (Performance)
      window.addEventListener('scroll', () => {
        const scrolled = window.pageYOffset;
        bg.style.transform = `translateY(${scrolled * 0.4}px)`;
      }, { passive: true });
    },
  };
  }

  if (window.Drupal && window.Drupal.behaviors) {
    registerHero(window.Drupal);
  }
  else {
    window.addEventListener('load', function () {
      registerHero(window.Drupal);
      if (window.Drupal && typeof window.Drupal.attachBehaviors === 'function') {
        window.Drupal.attachBehaviors(document, window.Drupal.settings);
      }
    });
  }
})();
