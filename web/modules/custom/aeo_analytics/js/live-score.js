/**
 * @file
 * AEO Hub — Live AEO Score Widget behavior.
 *
 * Watches node title, CKEditor 5 body field, and Answer First textarea,
 * debounces 500 ms, POSTs to /aeo-api/live-score, and renders a
 * colour-coded gauge with check-list results and suggestions into the
 * sidebar widget.
 *
 * CKEditor 5 instance detection: queries the DOM directly via
 * document.querySelector(".ck-editor__editable")?.ckeditorInstance
 * instead of relying on Drupal.CKEditor5Instances.
 */

((Drupal, once) => {
  'use strict';

  Drupal.behaviors.aeoLiveScore = {
    attach(context) {
      once('aeo-live-score', '#aeo-live-score-widget', context).forEach(widget => {
        const config = drupalSettings.aeoLiveScore || {};
        const endpoint = config.liveScoreEndpoint || '/aeo-api/live-score';
        const debounceMs = config.debounceMs ?? 500;
        const contentType = config.contentType || 'blog';

        let debounceTimer = null;
        let abortController = null;
        let editorPoll = null;

        const titleField = document.getElementById('edit-title-0-value');
        const answerField = document.getElementById('edit-field-aeo-answer-0-value');

        renderHint(widget, 'Titel eingeben, um den AEO Score zu sehen\u2026');

        if (titleField) {
          titleField.addEventListener('input', scheduleFetch);
        }

        if (answerField) {
          answerField.addEventListener('input', scheduleFetch);
        }

        if (titleField && titleField.value.trim()) {
          fetchScore();
        }

        attachCKEditorListeners();

        function getBodyEditor() {
          const editable = document.querySelector('.ck-editor__editable');
          return editable?.ckeditorInstance;
        }

        function attachCKEditorListeners() {
          let lastInstance = null;
          editorPoll = setInterval(() => {
            const editor = getBodyEditor();
            if (editor && editor !== lastInstance) {
              lastInstance = editor;
              wireEditors(editor);
            }
          }, 1000);
        }

        function wireEditors(editor) {
          try {
            editor.model.document.on('change:data', scheduleFetch);
            editor.editing.view.document.on('input', scheduleFetch);
            scheduleFetch();
          } catch (e) {
            // Editor not fully initialised — degrade gracefully.
          }
        }

        function scheduleFetch() {
          clearTimeout(debounceTimer);
          debounceTimer = setTimeout(fetchScore, debounceMs);
        }

        async function fetchScore() {
          const title = (titleField?.value || '').trim();

          if (!title) {
            renderHint(widget, 'Titel eingeben, um den AEO Score zu sehen\u2026');
            return;
          }

          let bodyContent = '';
          try {
            const editor = getBodyEditor();
            if (editor) {
              bodyContent = editor.getData() || '';
            }
          } catch (e) {
            // Degrade gracefully.
          }

          const answerContent = (answerField?.value || '').trim();

          if (abortController) {
            abortController.abort();
          }
          abortController = new AbortController();

          renderLoading(widget);

          try {
            const response = await fetch(endpoint, {
              method: 'POST',
              headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': config.csrfToken || (drupalSettings.aeo_hub?.csrfToken || ''),
              },
              body: JSON.stringify({
                title,
                body: bodyContent,
                answer: answerContent,
                type: contentType,
              }),
              signal: abortController.signal,
            });

            if (!response.ok) {
              throw new Error(`API returned HTTP ${response.status}`);
            }

            const data = await response.json();
            renderScore(widget, data);
          } catch (err) {
            if (err.name === 'AbortError') {
              return;
            }
            renderError(widget, 'AEO Score konnte nicht berechnet werden. Bitte erneut versuchen.');
          }
        }

        function clearWidget(el) {
          while (el.firstChild) {
            el.removeChild(el.firstChild);
          }
        }

        function renderHint(el, message) {
          el.setAttribute('aria-live', 'polite');
          clearWidget(el);
          const p = document.createElement('p');
          p.className = 'aeo-live-score-hint';
          p.textContent = message;
          el.appendChild(p);
        }

        function renderLoading(el) {
          el.setAttribute('aria-live', 'polite');
          clearWidget(el);
          const div = document.createElement('div');
          div.className = 'aeo-live-score-spinner';
          div.textContent = 'Score wird berechnet\u2026';
          el.appendChild(div);
        }

        function renderError(el, message) {
          el.setAttribute('aria-live', 'polite');
          clearWidget(el);
          const div = document.createElement('div');
          div.className = 'aeo-live-score-error';
          div.textContent = message;
          el.appendChild(div);
        }

        function renderScore(el, data) {
          el.setAttribute('aria-live', 'polite');
          clearWidget(el);

          const score = typeof data.score === 'number' ? data.score : 0;

          const gauge = document.createElement('div');
          gauge.className = 'aeo-live-score-gauge';

          let level;
          if (score >= 70) {
            level = 'good';
          } else if (score >= 40) {
            level = 'medium';
          } else {
            level = 'poor';
          }
          gauge.classList.add(`aeo-live-score-gauge--${level}`);

          const valueEl = document.createElement('span');
          valueEl.className = 'aeo-live-score-gauge__value';
          valueEl.textContent = String(score);

          const labelEl = document.createElement('span');
          labelEl.className = 'aeo-live-score-gauge__label';
          labelEl.textContent = 'AEO Score';

          gauge.appendChild(valueEl);
          gauge.appendChild(labelEl);
          el.appendChild(gauge);

          if (Array.isArray(data.checks) && data.checks.length > 0) {
            const checksSection = document.createElement('div');
            checksSection.className = 'aeo-live-score-checks';

            const checksTitle = document.createElement('h4');
            checksTitle.textContent = 'Bewertung';
            checksSection.appendChild(checksTitle);

            data.checks.forEach(check => {
              const bar = document.createElement('div');
              bar.className = 'aeo-live-score-check-bar';
              bar.classList.add(
                check.pass
                  ? 'aeo-live-score-check-bar--pass'
                  : 'aeo-live-score-check-bar--fail',
              );

              const labelSpan = document.createElement('span');
              labelSpan.className = 'aeo-live-score-check-bar__label';
              labelSpan.textContent = check.label || '';

              const pointsSpan = document.createElement('span');
              pointsSpan.className = 'aeo-live-score-check-bar__points';
              pointsSpan.textContent = `${check.points ?? 0}/${check.max ?? 0}`;

              bar.appendChild(labelSpan);
              bar.appendChild(pointsSpan);
              checksSection.appendChild(bar);
            });

            el.appendChild(checksSection);
          }

          if (Array.isArray(data.tips) && data.tips.length > 0) {
            const tipsSection = document.createElement('div');
            tipsSection.className = 'aeo-live-score-tips';

            const tipsTitle = document.createElement('h4');
            tipsTitle.textContent = 'Optimierungs-Tipps';
            tipsSection.appendChild(tipsTitle);

            const table = document.createElement('table');
            table.className = 'aeo-live-score-tips__table';

            const thead = document.createElement('thead');
            const headRow = document.createElement('tr');
            ['Faktor', 'Tipp'].forEach(text => {
              const th = document.createElement('th');
              th.textContent = text;
              headRow.appendChild(th);
            });
            thead.appendChild(headRow);
            table.appendChild(thead);

            const tbody = document.createElement('tbody');
            data.tips.forEach(tipGroup => {
              const messages = Array.isArray(tipGroup.messages) ? tipGroup.messages : [];
              messages.forEach(message => {
                const row = document.createElement('tr');
                const factorCell = document.createElement('td');
                factorCell.className = 'aeo-live-score-tips__factor';
                factorCell.textContent = tipGroup.factor || '';
                const msgCell = document.createElement('td');
                msgCell.className = 'aeo-live-score-tips__message';
                msgCell.textContent = message;
                row.appendChild(factorCell);
                row.appendChild(msgCell);
                tbody.appendChild(row);
              });
            });
            table.appendChild(tbody);

            tipsSection.appendChild(table);
            el.appendChild(tipsSection);
          }

          if (Array.isArray(data.suggestions) && data.suggestions.length > 0) {
            const sugSection = document.createElement('div');
            sugSection.className = 'aeo-live-score-suggestions';

            const sugTitle = document.createElement('h4');
            sugTitle.textContent = 'Tipps';
            sugSection.appendChild(sugTitle);

            data.suggestions.forEach(suggestion => {
              const item = document.createElement('p');
              item.className = 'aeo-live-score-suggestion-item';
              item.textContent = typeof suggestion === 'string' ? suggestion : (suggestion.message || JSON.stringify(suggestion));
              sugSection.appendChild(item);
            });

            el.appendChild(sugSection);
          }
        }
      });
    },
  };
})(Drupal, once);