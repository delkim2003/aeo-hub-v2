/**
 * Navbar (aeo_theme) — Hamburger-Toggle + Such-Overlay.
 * Hamburger: öffnet/schließt das Mobile-Panel (.is-open auf der nav) und
 * setzt aria-expanded + aria-label am Button.
 * Suche: Icon-Button togglet das Overlay-Panel, Fokus ins Feld,
 * Escape / Klick-außerhalb schließt. Formular wird nativ submittet.
 *
 * WICHTIG (Drupal 11.5): SDC-JS wird VOR core/drupal.js geladen — das alte
 * IIFE (function (Drupal) {...})(Drupal) bekam undefined und registrierte
 * das Behavior nie (Dropdown/Suche tot). Jetzt wird auf window.Drupal gewartet.
 */
(function () {
  'use strict';

  var searchEscapeBound = false;

  function registerNavbar(Drupal) {
    if (!Drupal || !Drupal.behaviors) {
      return;
    }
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

      context.querySelectorAll('.navbar__search').forEach((searchBtn) => {
        const nav = searchBtn.closest('.navbar');
        if (!nav || nav.dataset.aeoSearchBound === 'true') {
          return;
        }
        nav.dataset.aeoSearchBound = 'true';
        const overlay = nav.querySelector('.navbar__search-overlay');
        if (!overlay) {
          return;
        }
        const input = overlay.querySelector('input[type="search"]');

        const openSearch = () => {
          overlay.hidden = false;
          searchBtn.setAttribute('aria-expanded', 'true');
          searchBtn.setAttribute('aria-label', 'Suche schließen');
          if (input) {
            input.focus();
          }
        };

        const closeSearch = () => {
          overlay.hidden = true;
          searchBtn.setAttribute('aria-expanded', 'false');
          searchBtn.setAttribute('aria-label', 'Suche öffnen');
        };

        searchBtn.addEventListener('click', (event) => {
          event.stopPropagation();
          if (overlay.hidden) {
            openSearch();
          }
          else {
            closeSearch();
          }
        });

        overlay.addEventListener('click', (event) => {
          event.stopPropagation();
        });

        if (!searchEscapeBound) {
          searchEscapeBound = true;
          document.addEventListener('keydown', (event) => {
            if (event.key !== 'Escape') {
              return;
            }
            document.querySelectorAll('.navbar__search-overlay').forEach((panel) => {
              if (!panel.hidden) {
                panel.hidden = true;
                const btn = panel.closest('.navbar') && panel.closest('.navbar').querySelector('.navbar__search');
                if (btn) {
                  btn.setAttribute('aria-expanded', 'false');
                  btn.setAttribute('aria-label', 'Suche öffnen');
                  btn.focus();
                }
              }
            });
          });
          document.addEventListener('click', (event) => {
            document.querySelectorAll('.navbar__search-overlay').forEach((panel) => {
              if (panel.hidden) {
                return;
              }
              const btn = panel.closest('.navbar') && panel.closest('.navbar').querySelector('.navbar__search');
              const inOverlay = panel.contains(event.target);
              const onButton = btn && (event.target === btn || btn.contains(event.target));
              if (!inOverlay && !onButton) {
                panel.hidden = true;
                if (btn) {
                  btn.setAttribute('aria-expanded', 'false');
                  btn.setAttribute('aria-label', 'Suche öffnen');
                }
              }
            });
          });
        }
      });

      context.querySelectorAll('.navbar__hub-switcher').forEach((wrapper) => {
        if (wrapper.dataset.aeoHubSwitcherBound === 'true') {
          return;
        }
        wrapper.dataset.aeoHubSwitcherBound = 'true';
        const button = wrapper.querySelector('.navbar__hub-button');
        const menu = wrapper.querySelector('.navbar__hub-menu');
        if (!button || !menu) {
          return;
        }

        const openMenu = () => {
          wrapper.classList.add('is-open');
          button.setAttribute('aria-expanded', 'true');
          menu.hidden = false;
        };

        const closeMenu = () => {
          wrapper.classList.remove('is-open');
          button.setAttribute('aria-expanded', 'false');
          menu.hidden = true;
        };

        button.addEventListener('click', (event) => {
          event.stopPropagation();
          if (wrapper.classList.contains('is-open')) {
            closeMenu();
          }
          else {
            openMenu();
          }
        });

        menu.addEventListener('click', (event) => {
          event.stopPropagation();
        });

        if (!document.documentElement.dataset.aeoHubEscapeBound) {
          document.documentElement.dataset.aeoHubEscapeBound = 'true';
          document.addEventListener('keydown', (event) => {
            if (event.key !== 'Escape') {
              return;
            }
            document.querySelectorAll('.navbar__hub-switcher.is-open').forEach((openWrapper) => {
              const btn = openWrapper.querySelector('.navbar__hub-button');
              const m = openWrapper.querySelector('.navbar__hub-menu');
              openWrapper.classList.remove('is-open');
              if (btn) {
                btn.setAttribute('aria-expanded', 'false');
                btn.focus();
              }
              if (m) {
                m.hidden = true;
              }
            });
          });
          document.addEventListener('click', (event) => {
            document.querySelectorAll('.navbar__hub-switcher.is-open').forEach((openWrapper) => {
              const btn = openWrapper.querySelector('.navbar__hub-button');
              const m = openWrapper.querySelector('.navbar__hub-menu');
              const inWrapper = openWrapper.contains(event.target);
              const onButton = btn && (event.target === btn || btn.contains(event.target));
              if (!inWrapper && !onButton && m) {
                openWrapper.classList.remove('is-open');
                if (btn) {
                  btn.setAttribute('aria-expanded', 'false');
                }
                m.hidden = true;
              }
            });
          });
        }
      });
    },
    };
  }

  if (window.Drupal && window.Drupal.behaviors) {
    registerNavbar(window.Drupal);
  }
  else {
    // Drupal noch nicht geladen (SDC-JS vor core/drupal.js) — warten.
    window.addEventListener('load', function () {
      registerNavbar(window.Drupal);
      // Behavior kam nach der Initialisierung: attach explizit nachholen.
      if (window.Drupal && typeof window.Drupal.attachBehaviors === 'function') {
        window.Drupal.attachBehaviors(document, window.Drupal.settings);
      }
    });
  }
})();