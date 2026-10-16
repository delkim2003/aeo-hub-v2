/**
 * AEO Hub - Recheck (proofreading) behavior.
 *
 * Adds a "✍️ Rechtschreibung prüfen" button to blog/article forms that
 * queries the LanguageTool API and shows spelling/grammar suggestions
 * as a diff list below the button.
 *
 * Each suggestion can be accepted individually — no auto-pilot.
 */
(function (Drupal, drupalSettings, once) {
  'use strict';

  Drupal.behaviors.aeoHubRecheck = {
    attach: function (context, settings) {
      once('aeo-hub-recheck', '[data-drupal-selector="edit-recheck"]', context).forEach(function (button) {
        var resultsContainer = context.querySelector('[data-drupal-selector="edit-recheck-results"]');
        if (!resultsContainer) {
          return;
        }

        button.addEventListener('click', function (e) {
          e.preventDefault();

          // Read the body field value.
          var bodyField = context.querySelector('[data-drupal-selector="edit-body-0-value"]');
          var text = bodyField ? bodyField.value : '';

          if (text.trim() === '') {
            resultsContainer.innerHTML = '<div style="color:#666;padding:8px;">Kein Text zum Prüfen.</div>';
            return;
          }

          button.disabled = true;
          button.value = '✍️ Prüfe…';
          resultsContainer.innerHTML = '<div style="color:#666;padding:8px;">Prüfe Rechtschreibung…</div>';

          fetch('/aeo-api/recheck-text', {
            method: 'POST',
            headers: {
              'Content-Type': 'application/json',
              'X-CSRF-Token': drupalSettings.aeo_hub.recheckToken || '',
            },
            body: JSON.stringify({ text: text }),
          })
            .then(function (response) {
              if (!response.ok) {
                throw new Error('HTTP ' + response.status);
              }
              return response.json();
            })
            .then(function (data) {
              if (data.error) {
                resultsContainer.innerHTML = '<div style="color:#d32f2f;padding:8px;">' + escapeHtml(data.error) + '</div>';
                return;
              }

              var matches = data.matches || [];
              if (matches.length === 0) {
                resultsContainer.innerHTML = '<div style="color:#2e7d32;padding:8px;">✓ Keine Rechtschreib- oder Grammatikfehler gefunden.</div>';
                return;
              }

              var html = '<div style="margin-top:8px;font-weight:bold;">' + matches.length + ' Fundstellen:</div><ul style="margin:4px 0;padding-left:16px;">';

              for (var i = 0; i < matches.length; i++) {
                var m = matches[i];
                var msg = m.message || m.shortMessage || 'Unbekannter Fehler';
                var snippet = text.substr(m.offset, m.length);
                var suggs = m.replacements || [];

                html += '<li style="margin-bottom:8px;line-height:1.4;">';
                html += '<span style="color:#d32f2f;">"' + escapeHtml(snippet) + '"</span> — ' + escapeHtml(msg);

                if (suggs.length > 0) {
                  html += '<br><span style="color:#555;font-size:0.9em;">Ersetzen durch:</span> ';
                  for (var j = 0; j < suggs.length; j++) {
                    html += '<button type="button" class="recheck-replace-btn" data-offset="' + m.offset + '" data-length="' + m.length + '" data-replacement="' + escapeAttr(suggs[j]) + '" style="margin:2px 4px;padding:2px 6px;font-size:0.85em;cursor:pointer;border:1px solid #ccc;border-radius:3px;background:#f8f9fa;">' + escapeHtml(suggs[j]) + '</button> ';
                  }
                }

                html += '</li>';
              }

              html += '</ul>';

              resultsContainer.innerHTML = html;

              // Attach replacement click handlers.
              var replaceBtns = resultsContainer.querySelectorAll('.recheck-replace-btn');
              for (var k = 0; k < replaceBtns.length; k++) {
                replaceBtns[k].addEventListener('click', function (evt) {
                  evt.preventDefault();
                  var btn = evt.currentTarget;
                  var offset = parseInt(btn.getAttribute('data-offset'), 10);
                  var length = parseInt(btn.getAttribute('data-length'), 10);
                  var replacement = btn.getAttribute('data-replacement');

                  if (!bodyField) {
                    return;
                  }

                  var before = text.substring(0, offset);
                  var after = text.substring(offset + length);
                  var newText = before + replacement + after;

                  bodyField.value = newText;
                  text = newText;  // update local copy for subsequent replacements

                  // Mark this suggestion as accepted.
                  btn.style.textDecoration = 'line-through';
                  btn.style.opacity = '0.5';
                  btn.disabled = true;
                });
              }
            })
            .catch(function (err) {
              resultsContainer.innerHTML = '<div style="color:#d32f2f;padding:8px;">Netzwerkfehler: ' + escapeHtml(err.message) + '</div>';
            })
            .finally(function () {
              button.disabled = false;
              button.value = '✍️ Rechtschreibung prüfen';
            });
        });
      });
    }
  };

  function escapeHtml(str) {
    return (str || '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  function escapeAttr(str) {
    return (str || '')
      .replace(/&/g, '&amp;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;');
  }
})(Drupal, drupalSettings, once);