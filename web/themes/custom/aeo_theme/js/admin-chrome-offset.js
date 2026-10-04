/**
 * Claro-Admin-Chrome (fixed Bar 40px + offenes Tray) verdeckt die fixierte
 * Navbar (Befund 02.10.: Bar+Tray bedeckten 0–81px, alle Navbar-Klicks
 * landeten im Admin-Tray). Misst die sichtbaren Vollbreite-Top-Panels und
 * schiebt die Navbar per CSS-Var --aeo-admin-chrome-h darunter.
 */
(function (Drupal) {
  Drupal.behaviors.aeoAdminChromeOffset = {
    attach() {
      const apply = () => {
        const panels = [document.querySelector('#toolbar-bar')].concat(
          Array.from(document.querySelectorAll('.toolbar-tray'))
        );
        let h = 0;
        panels.forEach((el) => {
          if (!el) {
            return;
          }
          const r = el.getBoundingClientRect();
          if (r.width >= window.innerWidth * 0.9 && r.bottom > h) {
            h = r.bottom;
          }
        });
        document.documentElement.style.setProperty('--aeo-admin-chrome-h', `${Math.round(h)}px`);
      };
      apply();
      window.addEventListener('resize', apply);
      window.addEventListener('load', apply);
      // Mobile: Toolbar/Layout wachsen nach attach nach (Fonts, Icon-Sizes) und
      // lösen weder resize noch body-Klassenwechsel aus — einmalig nachmessen.
      setTimeout(apply, 750);
      new MutationObserver(apply).observe(document.body, { attributes: true, attributeFilter: ['class'] });
    },
  };
})(Drupal);
