/**
 * AEO Hub - Answer Generator Ajax behavior.
 *
 * Handles the "🤖 Antwort generieren" button on blog/article forms.
 * For saved nodes: POSTs to /aeo-api/generate-answer/{nid}.
 * For new nodes: POSTs to /aeo-api/generate-answer-from-form with {title, body}.
 */
(function (Drupal, drupalSettings, once) {
  'use strict';

  function getBodyContent() {
    var editable = document.querySelector('.ck-editor__editable');
    if (editable) {
      return editable.textContent || '';
    }
    var textarea = document.querySelector('[data-drupal-selector="edit-body-0-value"]');
    if (textarea) {
      return textarea.value;
    }
    return '';
  }

  function getTitleValue() {
    var field = document.querySelector('[name="title[0][value]"]');
    return field ? field.value : '';
  }

  Drupal.behaviors.aeoHubAnswerGenerator = {
    attach: function (context, settings) {
      var url = drupalSettings.aeo_hub?.generateAnswerUrl;
      if (!url) {
        return;
      }

      var csrfToken = drupalSettings.aeo_hub?.csrfToken || '';
      var isNew = drupalSettings.aeo_hub?.isNew || false;

      once('aeo-hub-answer-generator', '[data-drupal-selector="edit-generate-button"]', context).forEach(function (button) {
        button.addEventListener('click', function (e) {
          e.preventDefault();

          var textarea = context.querySelector('[data-drupal-selector="edit-generated-answer"]');
          if (!textarea) {
            return;
          }

          button.disabled = true;

          var fetchOptions = {
            method: 'POST',
            headers: {
              'Content-Type': 'application/json',
              'X-CSRF-Token': csrfToken,
            },
          };

          if (isNew) {
            fetchOptions.body = JSON.stringify({
              title: getTitleValue(),
              body: getBodyContent(),
            });
          }

          fetch(url, fetchOptions)
            .then(function (response) {
              if (!response.ok) {
                throw new Error('HTTP ' + response.status);
              }
              return response.json();
            })
            .then(function (data) {
              if (data.answer !== undefined) {
                textarea.value = data.answer;
                var realField = context.querySelector('[data-drupal-selector="edit-field-aeo-answer-0-value"]');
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