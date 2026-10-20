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

        const form = widget.closest('form') || document.querySelector('form');
        if (form) {
          form.addEventListener('input', e => {
            const name = (e.target && e.target.name) || '';
            if (
              name.indexOf('field_faq_items') !== -1 ||
              name.indexOf('field_tags') !== -1 ||
              name.indexOf('field_image') !== -1
            ) {
              scheduleFetch();
            }
          });
          form.addEventListener('change', e => {
            const name = (e.target && e.target.name) || '';
            if (
              name.indexOf('field_faq_items') !== -1 ||
              name.indexOf('field_tags') !== -1 ||
              name.indexOf('field_image') !== -1
            ) {
              scheduleFetch();
            }
          });
        }

        if (titleField && titleField.value.trim()) {
          fetchScore();
        }

        attachCKEditorListeners();

    function getBodyEditor() {
      const editable = document.querySelector('.ck-editor__editable');
      return editable?.ckeditorInstance;
    }

    function collectFaqItems() {
      const items = [];
      // Paragraph-Subform: field_faq_items[N][subform][field_question][0][value].
      const questionInputs = document.querySelectorAll('[name*="[field_question]"]');
      questionInputs.forEach(qInput => {
        const qName = qInput.getAttribute('name') || '';
        if (qName.indexOf('[field_question]') === -1) {
          return;
        }
        const aName = qName.replace('[field_question]', '[field_answer]');
        const aInput = document.querySelector(`[name="${aName}"]`);
        const question = (qInput.value || '').trim();
        if (!question) {
          return;
        }
        const answer = aInput ? ((aInput.value || '').trim()) : '';
        items.push({ question, answer });
      });
      return items;
    }

    function collectTags() {
      const value = document.querySelector('[name="field_tags[target_id]"]')?.value;
      if (value && value.trim() !== '') {
        return value.split(',').map(t => t.trim()).filter(t => t !== '');
      }
      const tags = [];
      document.querySelectorAll('[name^="field_tags"]:checked').forEach(cb => {
        const t = (cb.value || '').trim();
        if (t !== '') {
          tags.push(t);
        }
      });
      return tags;
    }

    function collectImageFlag() {
      const value = document.querySelector('[name="field_image[0][fids]"]')?.value;
      return value && value.trim() !== '' ? 1 : 0;
    }

    function collectImageAlt() {
      return document.querySelector('[name="field_image[0][alt]"]')?.value || '';
    }

    function attachCKEditorListeners() {
          let lastInstance = null;
          let lastImageFlag = collectImageFlag();
          let lastFaqCount = collectFaqItems().length;
          let lastTagCount = collectTags().length;
          editorPoll = setInterval(() => {
            const editor = getBodyEditor();
            if (editor && editor !== lastInstance) {
              lastInstance = editor;
              wireEditors(editor);
            }
            // Upload-Widget/Paragraphs setzen Werte per AJAX ohne Events -> Poll faengt Aenderungen.
            const flag = collectImageFlag();
            const faq = collectFaqItems().length;
            const tags = collectTags().length;
            if (flag !== lastImageFlag || faq !== lastFaqCount || tags !== lastTagCount) {
              lastImageFlag = flag;
              lastFaqCount = faq;
              lastTagCount = tags;
              scheduleFetch();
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
                faq_items: collectFaqItems(),
                tags: collectTags(),
                image: collectImageFlag(),
                image_alt: collectImageAlt(),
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

        function ensureRefreshButton(el) {
          let btn = el.querySelector('.aeo-live-score-refresh');
          if (!btn) {
            btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'aeo-live-score-refresh';
            btn.textContent = 'Score aktualisieren';
            btn.style.cursor = 'pointer';
            btn.addEventListener('click', e => {
              e.preventDefault();
              fetchScore();
            });
          }
          if (el.firstChild) {
            el.insertBefore(btn, el.firstChild);
          } else {
            el.appendChild(btn);
          }
          return btn;
        }

        function renderHint(el, message) {
          el.setAttribute('aria-live', 'polite');
          clearWidget(el);
          const p = document.createElement('p');
          p.className = 'aeo-live-score-hint';
          p.textContent = message;
          el.appendChild(p);
          ensureRefreshButton(el);
        }

        function renderLoading(el) {
          el.setAttribute('aria-live', 'polite');
          clearWidget(el);
          const div = document.createElement('div');
          div.className = 'aeo-live-score-spinner';
          div.textContent = 'Score wird berechnet\u2026';
          el.appendChild(div);
          ensureRefreshButton(el);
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

          const status = typeof data.status === 'string' ? data.status : '';
          let level;
          if (status === 'green') {
            level = 'good';
          } else if (status === 'yellow') {
            level = 'medium';
          } else {
            level = 'poor';
          }
          gauge.classList.add(`aeo-live-score-gauge--${level}`);

          const valueEl = document.createElement('span');
          valueEl.className = 'aeo-live-score-gauge__value';
          valueEl.textContent = `${score} / 100`;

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

          if (Array.isArray(data.suggestions) && data.suggestions.length > 0) {
            const sugSection = document.createElement('div');
            sugSection.className = 'aeo-live-score-suggestions';

            const sugTitle = document.createElement('h4');
            sugTitle.textContent = 'So verbesserst du deinen Beitrag';
            sugSection.appendChild(sugTitle);

            data.suggestions.forEach(suggestion => {
              const card = document.createElement('div');
              card.className = 'aeo-live-score-suggestion-card';

              const factorHead = document.createElement('h5');
              factorHead.textContent = suggestion.factor || '';
              card.appendChild(factorHead);

              const problemLine = document.createElement('p');
              problemLine.className = 'aeo-live-score-suggestion-card__line';
              const problemLabel = document.createElement('strong');
              problemLabel.textContent = 'Problem:';
              problemLine.appendChild(problemLabel);
              problemLine.appendChild(document.createTextNode(' '));
              problemLine.appendChild(document.createTextNode(String(suggestion.problem ?? '')));
              card.appendChild(problemLine);

              const whyLine = document.createElement('p');
              whyLine.className = 'aeo-live-score-suggestion-card__line aeo-live-score-suggestion-card__why';
              const whyLabel = document.createElement('strong');
              whyLabel.textContent = 'Warum das zählt:';
              whyLine.appendChild(whyLabel);
              whyLine.appendChild(document.createTextNode(' '));
              const whyText = document.createElement('em');
              whyText.textContent = String(suggestion.why ?? '');
              whyLine.appendChild(whyText);
              card.appendChild(whyLine);

              const howLine = document.createElement('p');
              howLine.className = 'aeo-live-score-suggestion-card__line aeo-live-score-suggestion-card__how';
              const howLabel = document.createElement('strong');
              howLabel.textContent = "So geht's:";
              howLine.appendChild(howLabel);
              howLine.appendChild(document.createTextNode(' '));
              howLine.appendChild(document.createTextNode(String(suggestion.how ?? '')));
              card.appendChild(howLine);

              sugSection.appendChild(card);
            });

            el.appendChild(sugSection);
          }

          ensureRefreshButton(el);
        }
      });
    },
  };
})(Drupal, once);
