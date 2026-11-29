/**
 * @file
 * CKEditor nach Back-Navigation wieder passend zur Format-Auswahl anbinden.
 *
 * Nach „Vorschau" + Zurück kann der Browser die Formularwerte still wieder
 * herstellen (bfcache ist durch unload-Handlern blockiert), während der
 * CKEditor neu mit der Seiten-Standard-Konfiguration initialisiert wurde.
 * Auswahl (z. B. basic_html) und Toolbar (full_html) laufen dann auseinander.
 * Ein Change-Event auf jeder Format-Auswahl bringt Drupal dazu, den Editor
 * passend zur gewaehlten Format-ID neu anzubinden.
 */
(function () {
  'use strict';
  window.addEventListener('pageshow', function () {
    window.setTimeout(function () {
      document.querySelectorAll('select[name$="[format]"]').forEach(function (select) {
        select.dispatchEvent(new Event('change', { bubbles: true }));
      });
    }, 100);
  });
})();
