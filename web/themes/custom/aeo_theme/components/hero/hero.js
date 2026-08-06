/**
 * Hero-Parallax (Stitch Z.351-358).
 * Verschiebt das Hero-Bild langsamer als der Scroll (translateY * 0.4).
 */
(function (Drupal) {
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
})(Drupal);
