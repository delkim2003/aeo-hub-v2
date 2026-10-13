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
    }
  };

})(Drupal, once);
