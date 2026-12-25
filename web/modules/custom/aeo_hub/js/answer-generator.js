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

  function showError(button, message) {
    var box = button.parentNode.querySelector('.aeo-answer-error');
    if (!box) {
      box = document.createElement('div');
      box.className = 'aeo-answer-error';
      box.setAttribute('role', 'alert');
      box.style.cssText = 'margin-top:8px;color:#c62828;font-weight:bold;';
      button.insertAdjacentElement('afterend', box);
    }
    box.textContent = message;
    box.hidden = message === '';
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

          showError(button, '');

          fetch(url, fetchOptions)
            .then(function (response) {
              return response.json().catch(function () {
                return {};
              }).then(function (data) {
                var answer = typeof data.answer === 'string' ? data.answer.trim() : '';
                if (!response.ok || answer === '') {
                  throw new Error(data.error || Drupal.t('Die KI hat keine Antwort geliefert (HTTP @code).', { '@code': response.status }));
                }
                return answer;
              });
            })
            .then(function (answer) {
              textarea.value = answer;
              var realField = context.querySelector('[data-drupal-selector="edit-field-aeo-answer-0-value"]');
              if (realField && (realField.tagName === 'TEXTAREA' || realField.tagName === 'INPUT')) {
                realField.value = answer;
              }
            })
            .catch(function (err) {
              // Vorhandener Text bleibt in beiden Feldern stehen.
              showError(button, Drupal.t('Keine neue Antwort, dein Text bleibt unverändert.') + ' ' + err.message);
            })
            .finally(function () {
              button.disabled = false;
            });
        });
      });
    }
  };
})(Drupal, drupalSettings, once);