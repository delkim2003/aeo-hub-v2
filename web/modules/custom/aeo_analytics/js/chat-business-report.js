/**
 * @file
 * AEO Dashboard - laedt den Business-Bericht beim ersten Aufklappen nach.
 */

((Drupal, drupalSettings, once) => {
  'use strict';

  // Der Endpunkt ruft kein LLM auf, 30 s sind reichlich.
  const TIMEOUT_MS = 30000;

  Drupal.behaviors.aeoChatBusinessReport = {
    attach(context) {
      once('aeo-chat-business-report', '[data-aeo-business-report]', context).forEach(container => {
        const details = container.closest('details');
        const config = drupalSettings.aeoBusinessReport || {};
        let loading = false;
        let loaded = false;
        let hasReport = false;

        const showMessage = (className, message) => {
          const p = document.createElement('p');
          p.className = className;
          p.textContent = message;
          container.replaceChildren(p);
        };

        const load = async () => {
          if (!details.open || loading || loaded) {
            return;
          }
          loading = true;
          // Beim erneuten Laden bleibt der vorhandene Bericht stehen.
          if (!hasReport) {
            showMessage('aeo-chat-hint aeo-chat-report-spinner', Drupal.t('Bericht wird geladen\u2026'));
          }

          try {
            const response = await fetch(container.dataset.endpoint, {
              method: 'POST',
              headers: { 'X-CSRF-Token': config.csrfToken || '' },
              credentials: 'same-origin',
              signal: AbortSignal.timeout(TIMEOUT_MS),
            });
            if (response.status === 429) {
              const limit = await response.json().catch(() => ({}));
              if (!hasReport) {
                showMessage('aeo-chat-hint', limit.error || Drupal.t('Zu viele Anfragen, bitte später erneut versuchen.'));
              }
              return;
            }
            if (!response.ok) {
              throw new Error(`API returned HTTP ${response.status}`);
            }
            const data = await response.json();
            // HTML stammt serverseitig gerendert und escaped aus Drupal.
            if (typeof data.html !== 'string' || data.html === '') {
              throw new Error('API response without html');
            }
            container.innerHTML = data.html;
            hasReport = true;
            // Vorlaeufige Staende beim naechsten Aufklappen neu holen.
            loaded = !data.is_stale && !data.is_pending;
          } catch (err) {
            if (!hasReport) {
              showMessage('aeo-chat-hint', Drupal.t('Bericht konnte nicht geladen werden. Zum erneuten Versuch zu- und wieder aufklappen.'));
            }
          } finally {
            loading = false;
          }
        };

        details.addEventListener('toggle', load);
        load();
      });
    },
  };
})(Drupal, drupalSettings, once);
