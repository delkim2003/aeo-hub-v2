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
            button.disabled = true;
          }
        });
      });
    }
  };

})(Drupal, once);
