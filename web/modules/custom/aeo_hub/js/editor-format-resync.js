/**
 * @file
 * CKEditor nach Back-Navigation wieder passend zur Format-Auswahl anbinden.
 *
 * Mechanik: pageshow → Mismatch-Check → change → Core-Dialog auto-bestätigen → Verifikation.
 *
 * Nach „Vorschau" + Zurück stellt der Browser die Formularwerte still wieder her,
 * während der CKEditor frisch mit der Seiten-Standard-Konfiguration startet.
 * Dieser pageshow-Handler erkennt den Mismatch zwischen select.value (gewünscht)
 * und data-editor-active-text-format (tatsächlich aktiv), dispatched ein change-
 * Event, wartet auf den von Drupal.Core geöffneten Bestätigungs-Dialog und
 * bestätigt ihn automatisch. Danach wird der Erfolg verifiziert; falls nötig
 * wird der Editor direkt per Drupal.editorDetach/editorAttach umgeschaltet.
 */

(function () {
  'use strict';

  window.addEventListener('pageshow', function () {
    document.querySelectorAll('select[name$="[format]"]').forEach(function (select) {
      var wanted = select.value;
      if (!wanted) {
        return;
      }

      // Das zugehörige Textfeld im selben .text-format-wrapper finden
      var wrapper = select.closest('.text-format-wrapper');
      if (!wrapper) {
        return;
      }
      var field = wrapper.querySelector('textarea[data-editor-active-text-format]');
      if (!field) {
        return;
      }

      var active = field.getAttribute('data-editor-active-text-format');
      // Kein Mismatch – Zustand ist konsistent, nichts tun
      if (!active || active === wanted) {
        return;
      }

      var oldFormat = active;

      // Prüfung und ggf. manuelles Umschalten als Fallback
      function verifyAndFallback() {
        var activeAfter = field.getAttribute('data-editor-active-text-format');
        if (activeAfter === wanted) {
          return;
        }
        var formats = (window.drupalSettings && window.drupalSettings.editor && window.drupalSettings.editor.formats) || {};
        var oldConfig = formats[oldFormat];
        var newConfig = formats[wanted];
        if (oldConfig && newConfig && typeof Drupal.editorDetach === 'function' && typeof Drupal.editorAttach === 'function') {
          Drupal.editorDetach(field, oldConfig);
          Drupal.editorAttach(field, newConfig);
          field.setAttribute('data-editor-active-text-format', wanted);
        }
      }

      // (1) Change-Event dispatchen – Drupal.Core öffnet ggf. den Dialog
      select.dispatchEvent(new Event('change', { bubbles: true }));

      // (2) Kurz auf den Bestätigungs-Dialog warten und automatisch bestätigen
      var pollInterval = 50;
      var maxAttempts = 30; // ~1,5 s

      (function poll(count) {
        if (count >= maxAttempts) {
          // Dialog nicht erschienen – ggf. wurde direkt umgeschaltet (leeres Feld)
          verifyAndFallback();
          return;
        }

        var dialog = document.querySelector('.editor-change-text-format-modal');
        if (!dialog) {
          // Fallback: nur ein Dialog, dessen Text zum Format-Wechsel passt —
          // niemals fremde Dialoge (z. B. Klaro-Consent) anklicken.
          var candidates = document.querySelectorAll('.ui-dialog, [role=dialog]');
          for (var ci = 0; ci < candidates.length; ci++) {
            if (/textformat|text format/i.test(candidates[ci].textContent || '')) {
              dialog = candidates[ci];
              break;
            }
          }
        }
        if (!dialog) {
          window.setTimeout(poll.bind(null, count + 1), pollInterval);
          return;
        }

        var primary = dialog.querySelector('.button--primary');
        if (!primary) {
          // Dialog sichtbar, aber Button noch nicht gerendert – weitermachen
          window.setTimeout(poll.bind(null, count + 1), pollInterval);
          return;
        }

        // Nur klicken, wenn die Auswahl immer noch auf wanted zeigt
        if (select.value !== wanted) {
          return; // Benutzer hat zwischenzeitlich gewechselt – nichts tun
        }

        primary.click();

        // (3) Verifikation – nach kurzer Wartezeit prüfen
        window.setTimeout(verifyAndFallback, 150);
      })(0);
    });
  });
})();
