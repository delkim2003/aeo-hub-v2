/**
 * Teamer-Termine — Termin-Modal (Zeilen-Klick).
 *
 * Zeilen mit data-modal-id oeffnen das zugehoerige Modal
 * (id=termin-modal-{id}) mit Overlay + Dialog (aria-modal, X).
 * Escape / Overlay-Klick / X schliessen; maximal ein Modal offen.
 * Formulare innerhalb von Zeile/Modal werden nativ submittet.
 */
(function (Drupal) {
  'use strict';

  var escapeBound = false;
  var lastTrigger = null;

  function closeModal(modal) {
    modal.hidden = true;
    if (lastTrigger && typeof lastTrigger.focus === 'function') {
      lastTrigger.focus();
    }
    lastTrigger = null;
  }

  function closeAllModals() {
    document.querySelectorAll('.teamer-termin-modal').forEach(function (modal) {
      if (!modal.hidden) {
        modal.hidden = true;
      }
    });
  }

  function openModal(modal, trigger) {
    closeAllModals();
    lastTrigger = trigger || null;
    modal.hidden = false;
    var closeBtn = modal.querySelector('.teamer-termin-modal__close');
    if (closeBtn) {
      closeBtn.focus();
    }
  }

  function modalForRow(row) {
    return document.getElementById('termin-modal-' + row.getAttribute('data-modal-id'));
  }

  Drupal.behaviors.aeoTeamerTermine = {
    attach: function (context) {
      context.querySelectorAll('[data-modal-id]').forEach(function (row) {
        if (row.dataset.aeoModalRowBound === 'true') {
          return;
        }
        row.dataset.aeoModalRowBound = 'true';

        row.addEventListener('click', function (event) {
          // Klicks auf Links/Buttons/Formular-Elemente bleiben nativ.
          if (event.target.closest('a, button, input, select, textarea, form, label')) {
            return;
          }
          var modal = modalForRow(row);
          if (modal) {
            openModal(modal, row);
          }
        });

        row.addEventListener('keydown', function (event) {
          if (event.key !== 'Enter' && event.key !== ' ') {
            return;
          }
          if (event.target !== row) {
            return;
          }
          event.preventDefault();
          var modal = modalForRow(row);
          if (modal) {
            openModal(modal, row);
          }
        });
      });

      context.querySelectorAll('.teamer-termin-modal').forEach(function (modal) {
        if (modal.dataset.aeoModalBound === 'true') {
          return;
        }
        modal.dataset.aeoModalBound = 'true';

        modal.querySelectorAll('[data-modal-close]').forEach(function (el) {
          el.addEventListener('click', function () {
            closeModal(modal);
          });
        });
      });

      if (!escapeBound) {
        escapeBound = true;
        document.addEventListener('keydown', function (event) {
          if (event.key !== 'Escape') {
            return;
          }
          document.querySelectorAll('.teamer-termin-modal').forEach(function (modal) {
            if (!modal.hidden) {
              closeModal(modal);
            }
          });
        });
      }
    },
  };
})(Drupal);