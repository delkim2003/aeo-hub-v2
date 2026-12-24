/**
 * @file
 * Autosave bei Serverfehlern erneut versuchen statt sofort abzuschalten.
 *
 * Das Contrib-Modul autosave_form schaltet das Autosave nach dem ersten
 * AJAX-Fehler dauerhaft ab. Diese Datei ersetzt nur dessen Fehlerbehandlung:
 * Wiederholung nach 5, 15 und 45 Sekunden, erst danach Pause mit Hinweis.
 * Bei 401/403 (Sitzung abgelaufen, keine Berechtigung) sofort Pause: ein
 * Retry kann nicht gelingen, und selbst speichern wuerde den Text verlieren.
 *
 * Mechanik: autosave_form setzt ajax.options.error vor jedem Speichern neu.
 * jquery.form kopiert die Optionen und reicht die Kopie an beforeSubmit()
 * weiter; dort wird der Fehler-Handler fuer genau diesen Request ersetzt.
 * Zum Anhalten dient die Klasse is-disabled am Autosave-Button, die
 * autosave_form selbst als Pause auswertet. Waehrend der Wartezeit entfernt
 * retry() die Klasse wieder. Nach der Pause mit Hinweis entfernt sie niemand
 * mehr: das Intervall tickt zwar weiter, sendet aber nichts. Autosave startet
 * dann NICHT von selbst wieder, erst nach dem Neuladen der Seite.
 *
 * Eingebunden ueber aeo_hub_library_info_alter().
 */

((Drupal, $, once) => {
  'use strict';

  const RETRY_DELAYS_MS = [5000, 15000, 45000];
  const BUSY_WAIT_MS = 1000;
  const NOTICE_SERVER =
    'Automatisch speichern pausiert: Der Server hat mehrfach nicht geantwortet. Bitte speichere deinen Beitrag jetzt selbst.';
  const NOTICE_ACCESS =
    'Automatisch speichern pausiert: Sitzung abgelaufen oder keine Berechtigung. Kopiere deinen Text und melde dich in einem neuen Tab an, bevor du speicherst.';

  function showPausedNotice(text) {
    const notice = document.createElement('div');
    notice.className = 'aeo-autosave-paused';
    notice.setAttribute('role', 'alert');
    notice.style.cssText =
      'position:fixed;bottom:5px;right:5px;z-index:9999;max-width:26rem;padding:0.75em 1em;background:#a51b00;color:#fff;';
    notice.textContent = text;
    document.body.appendChild(notice);
  }

  function installRetry(ajax) {
    const $button = $(ajax.element);
    const originalBeforeSubmit = ajax.beforeSubmit;
    let failures = 0;

    function retry() {
      // Formular wurde inzwischen abgeschickt: kein weiterer Entwurf.
      if (!Drupal.autosaveForm.autosaveFormRunning) {
        return;
      }
      // Wie das Intervall von autosave_form: laufende Requests abwarten.
      if (Drupal.ajax.instances.some((instance) => instance && instance.ajaxing === true)) {
        setTimeout(retry, BUSY_WAIT_MS);
        return;
      }
      $button.removeClass('is-disabled');
      $button.trigger(ajax.elementSettings.event);
    }

    function onError(xhr) {
      // Der Handler von autosave_form ersetzt den von Core, der dieses Flag
      // zuruecksetzt. Bliebe es stehen, wuerde Core jeden Retry verwerfen.
      ajax.ajaxing = false;
      $button.addClass('is-disabled');
      if (!Drupal.autosaveForm.autosaveFormRunning) {
        return;
      }
      if (xhr.status === 401 || xhr.status === 403) {
        showPausedNotice(NOTICE_ACCESS);
        return;
      }
      if (failures < RETRY_DELAYS_MS.length) {
        setTimeout(retry, RETRY_DELAYS_MS[failures]);
        failures++;
        return;
      }
      showPausedNotice(NOTICE_SERVER);
    }

    // Core raeumt in error() auf und erzeugt dann einen AjaxError. Schon dessen
    // Konstruktor blendet eine Meldung ueber dem Formular ein und verschiebt es
    // beim Tippen, bei jedem Versuch neu. Fuer diesen Aufruf bleibt der
    // Meldungskanal stumm; Konsole und Pausen-Hinweis genuegen.
    const originalError = ajax.error;
    ajax.error = function (...args) {
      const { messages } = Drupal.AjaxError;
      Drupal.AjaxError.messages = { add() {} };
      try {
        originalError.apply(this, args);
      } catch (e) {
        if (!(e instanceof Drupal.AjaxError)) {
          throw e;
        }
        console.warn(e.message);
      } finally {
        Drupal.AjaxError.messages = messages;
      }
    };

    ajax.beforeSubmit = function (formValues, element, options) {
      const originalSuccess = options.success;
      options.error = onError;
      options.success = function (...args) {
        failures = 0;
        return originalSuccess.apply(this, args);
      };
      return originalBeforeSubmit.call(this, formValues, element, options);
    };
  }

  Drupal.behaviors.aeoAutosaveRetry = {
    attach(context) {
      once('aeo-autosave-retry', '.autosave-form-save', context).forEach((button) => {
        const ajax = Drupal.ajax.instances.find((instance) => instance && instance.element === button);
        if (ajax) {
          installRetry(ajax);
        }
      });
    },
  };
})(Drupal, jQuery, once);
