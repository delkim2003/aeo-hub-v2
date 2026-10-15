/**
 * @file
 * Fix für HTML5-required-Felder in collapseden Paragraphs-Widgets.
 *
 * Browser-Validation (invalid-Event) bubblet nicht — Capture-Phase ist nötig.
 * Beim Submit werden versteckte required-Felder sichtbar geschaltet, damit der
 * native Validation-Bubble erscheint und der User das Feld korrigieren kann.
 */
(function () {
  'use strict';

  document.addEventListener('invalid', function (event) {
    var el = event.target;
    if (!el || !el.closest) {
      return;
    }

    // Alle Vorfahren des invaliden Elements sichtbar schalten.
    var ancestor = el.parentElement;
    while (ancestor) {
      // <details>-Elemente aufklappen.
      if (ancestor.tagName === 'DETAILS' && !ancestor.open) {
        ancestor.open = true;
      }

      // hidden-Attribut entfernen.
      if (ancestor.hasAttribute && ancestor.hasAttribute('hidden')) {
        ancestor.removeAttribute('hidden');
      }

      // Paragraphs: Behavior-Tab aktiv (Content versteckt) → Content-Tab aktivieren.
      if (ancestor.classList && ancestor.classList.contains('behavior-active')) {
        ancestor.classList.remove('behavior-active');
        ancestor.classList.add('content-active');
      }

      // Paragraphs-Tabs: Content-Tab als aktiv markieren.
      if (ancestor.classList && ancestor.classList.contains('paragraphs-tabs-wrapper')) {
        ancestor.classList.remove('behavior-active');
        ancestor.classList.add('content-active');
      }

      ancestor = ancestor.parentElement;
    }

    // Ins Viewport scrollen und fokussieren, damit der native Bubble erscheint.
    if (el.scrollIntoView) {
      el.scrollIntoView({ block: 'center' });
    }
    if (el.focus) {
      el.focus({ preventScroll: true });
    }
  }, true);
})();