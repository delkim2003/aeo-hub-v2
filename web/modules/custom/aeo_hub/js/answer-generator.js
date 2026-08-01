/**
 * AEO Hub - Answer Generator Ajax behavior.
 *
 * Handles the "🤖 Antwort generieren" button on blog/article edit forms.
 * On click, POSTs to /aeo-api/generate-answer/{nid} and fills the textarea.
 */
(function (Drupal, drupalSettings, once) {
  'use strict';

  Drupal.behaviors.aeoHubAnswerGenerator = {
    attach: function (context, settings) {
      const url = drupalSettings.aeo_hub?.generateAnswerUrl;
      if (!url) {
        return;
      }

      once('aeo-hub-answer-generator', '[data-drupal-selector="edit-aeo-generate-answer-generate-button"]', context).forEach(function (button) {
        button.addEventListener('click', function (e) {
          e.preventDefault();

          const textarea = context.querySelector('[data-drupal-selector="edit-aeo-generate-answer-answer-container-generated-answer"]');
          if (!textarea) {
            return;
          }

          const throbber = context.querySelector('.ajax-progress');
          button.disabled = true;

          fetch(url, {
            method: 'POST',
            headers: {
              'Content-Type': 'application/json',
              'X-CSRF-Token': drupalSettings.aeo_hub?.csrfToken || '',
            },
          })
            .then(function (response) {
              return response.json();
            })
            .then(function (data) {
              if (data.answer !== undefined) {
                textarea.value = data.answer;
                // Also set the real field_aeo_answer widget value.
                const realField = context.querySelector('[data-drupal-selector^="edit-field-aeo-answer-"]');
                if (realField && realField.tagName === 'TEXTAREA') {
                  realField.value = data.answer;
                } else if (realField && realField.tagName === 'INPUT') {
                  realField.value = data.answer;
                }
              } else if (data.error) {
                textarea.value = 'Error: ' + data.error;
              }
            })
            .catch(function (err) {
              textarea.value = 'Network error: ' + err.message;
            })
            .finally(function () {
              button.disabled = false;
            });
        });
      });
    }
  };
})(Drupal, drupalSettings, once);