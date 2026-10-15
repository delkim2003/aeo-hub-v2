/**
 * @file
 * Disables the social submission button after the first click.
 */
(function (Drupal, once) {
  'use strict';

  Drupal.behaviors.aeoChallengesSocialSubmitOnce = {
    attach: function (context) {
      once('aeo-challenges-social-submit-once', '.social-submit-form', context).forEach(function (form) {
        form.addEventListener('submit', function () {
          var button = form.querySelector('.social-submit-button');
          if (button) {
            // Erst NACHDEM der Browser die Request-Daten gebildet hat disablen.
            // Ein synchrones disabled = true hier entfernt "op" aus dem POST,
            // Drupal faellt dann auf den ersten Button (Upload, AJAX) zurueck
            // und fuehrt submitForm() nie aus (kein Save, keine Meldung).
            window.setTimeout(function () {
              button.disabled = true;
            }, 0);
          }
        });
      });

      // PATCH-2026-10-15-026: "Auswahl entfernen" NATIV absenden lassen.
      // Der Core-Ajax-Flow haengt per $(el).on('click', false) einen
      // return-false-Handler an den Button (Ajax soll ueber mousedown feuern);
      // der Insert des uploadAjaxCallback trifft wegen der pro Ajax-Render
      // zufaelligen Wrapper-IDs (Html::getUniqueId) nicht zuverlaessig im DOM.
      // Capture-Phase laeuft VOR dem jQuery-Bubbel-Handler: explizit ueber
      // requestSubmit(button) absenden — deterministisch, ohne Ajax.
      once('aeo-challenges-social-remove-native', 'input[name$="_remove_button"]', context).forEach(function (el) {
        // Mousedown-Progress-Ajax (Core) ebenfalls abblocken: sonst laufen
        // Ajax-POST und nativer POST parallel auf dieselbe form_build_id.
        el.addEventListener('mousedown', function (event) {
          event.stopImmediatePropagation();
        }, true);
        el.addEventListener('click', function (event) {
          event.preventDefault();
          event.stopImmediatePropagation();
          if (el.form && typeof el.form.requestSubmit === 'function') {
            el.form.requestSubmit(el);
          } else if (el.form) {
            el.form.submit();
          }
        }, true);
      });
    }
  };

})(Drupal, once);
