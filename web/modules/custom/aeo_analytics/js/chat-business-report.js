/**
 * @file
 * AEO Dashboard - laedt den Business-Bericht beim ersten Aufklappen nach.
 */

((Drupal, drupalSettings, once) => {
  'use strict';

  Drupal.behaviors.aeoChatBusinessReport = {
    attach(context) {
      once('aeo-chat-business-report', '[data-aeo-business-report]', context).forEach(container => {
        const details = container.closest('details');
        const config = drupalSettings.aeoBusinessReport || {};
        let loading = false;
        let loaded = false;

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
          showMessage('aeo-chat-hint aeo-chat-report-spinner', Drupal.t('Bericht wird geladen\u2026'));

          try {
            const response = await fetch(container.dataset.endpoint, {
              method: 'POST',
              headers: { 'X-CSRF-Token': config.csrfToken || '' },
              credentials: 'same-origin',
            });
            if (response.status === 429) {
              const limit = await response.json().catch(() => ({}));
              showMessage('aeo-chat-hint', limit.error || Drupal.t('Zu viele Anfragen, bitte später erneut versuchen.'));
              return;
            }
            if (!response.ok) {
              throw new Error(`API returned HTTP ${response.status}`);
            }
            const data = await response.json();
            // HTML stammt serverseitig gerendert und escaped aus Drupal.
            container.innerHTML = data.html;
            loaded = true;
          } catch (err) {
            showMessage('aeo-chat-hint', Drupal.t('Bericht konnte nicht geladen werden. Zum erneuten Versuch zu- und wieder aufklappen.'));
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
