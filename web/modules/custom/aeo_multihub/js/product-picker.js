/**
 * @file
 * Produkt-Picker: Suche filtert sofort, ALLE passenden Produkte sichtbar.
 *
 * Verhalten OHNE JavaScript: vollstaendige Checkbox-Liste (alle Produkte).
 * Verhalten MIT JavaScript: vollstaendige Liste, das Suchfeld filtert
 * sofort (alle Treffer, keine kuenstliche Begrenzung), Chips zeigen die
 * Auswahl.
 *
 * WICHTIG (D11-Markup, gegen das hier selektiert wird):
 * - Listen-Wrapper: div.form-checkboxes
 * - Zeile:           div.form-type--checkbox  (Doppelstrich!)
 * - Checkbox-Input:  input.form-checkbox
 */

(function (Drupal, once) {
  'use strict';

  /**
   * Liefert die Produktzeilen des Pickers.
   *
   * @param {HTMLElement} picker
   *   Der Produkt-Picker-Container.
   *
   * @returns {Array}
   *   Die Zeilen-Elemente.
   */
  function rowsOf(picker) {
    var root = picker.querySelector('.form-checkboxes');
    return root
      ? Array.prototype.slice.call(root.querySelectorAll('.form-type--checkbox'))
      : [];
  }

  /**
   * Baut die Chip-Uebersicht aus den gesetzten Haekchen neu auf.
   *
   * @param {HTMLElement} picker
   *   Der Produkt-Picker-Container.
   */
  function renderChips(picker) {
    var chips = picker.querySelector('.wc-product-picker__chips');
    var root = picker.querySelector('.form-checkboxes');
    if (!chips || !root) {
      return;
    }
    // Ohne Produkte bleibt der Server-Hinweis stehen.
    if (picker.getAttribute('data-wc-product-count') === '0') {
      return;
    }
    var checked = root.querySelectorAll('input[type="checkbox"]:checked');
    chips.textContent = '';

    if (checked.length === 0) {
      chips.hidden = true;
      return;
    }
    chips.hidden = false;

    Array.prototype.forEach.call(checked, function (input) {
      var row = input.closest('.form-type--checkbox');
      var label = row ? row.querySelector('label') : null;
      var chip = document.createElement('span');
      chip.className = 'wc-product-picker__chip';

      var text = document.createElement('span');
      text.textContent = label ? label.textContent.trim() : input.value;
      chip.appendChild(text);

      var remove = document.createElement('button');
      remove.type = 'button';
      remove.className = 'wc-product-picker__chip-remove';
      remove.setAttribute('aria-label', Drupal.t('Auswahl entfernen'));
      remove.textContent = '×';
      remove.addEventListener('click', function () {
        input.checked = false;
        applyFilter(picker);
        renderChips(picker);
      });
      chip.appendChild(remove);

      chips.appendChild(chip);
    });
  }

  /**
   * Setzt den Hinweis bei aktiver Suche.
   *
   * @param {HTMLElement} picker
   *   Der Produkt-Picker-Container.
   * @param {number} shown
   *   Angezeigte Zeilen.
   * @param {number} matches
   *   Treffer insgesamt.
   */
  function updateHints(picker, shown, matches) {
    var hint = picker.querySelector('.wc-product-picker__hint');

    if (hint) {
      if (matches > shown) {
        hint.textContent = Drupal.t('@shown von @matches Produkten sichtbar.', {
          '@shown': shown,
          '@matches': matches,
        });
        hint.hidden = false;
      }
      else {
        hint.hidden = true;
      }
    }
  }

  /**
   * Filtert die Liste. Alle passenden Zeilen bleiben sichtbar — keine
   * kuenstliche Begrenzung (Abnahme-Fund: „es fehlen fast alle Produkte").
   *
   * @param {HTMLElement} picker
   *   Der Produkt-Picker-Container.
   */
  function applyFilter(picker) {
    var filter = picker.querySelector('.wc-product-picker__filter');
    var term = filter ? filter.value.trim().toLowerCase() : '';
    var rows = rowsOf(picker);
    var shown = 0;
    var matches = 0;

    rows.forEach(function (row) {
      var match = !term || row.textContent.toLowerCase().indexOf(term) !== -1;
      if (match) {
        matches++;
        shown++;
      }
      row.hidden = !match;
    });

    updateHints(picker, shown, matches);
  }

  Drupal.behaviors.wcProductPicker = {
    attach: function (context) {
      once('wc-product-picker', '.wc-product-picker', context).forEach(function (picker) {
        var filter = picker.querySelector('.wc-product-picker__filter');
        var root = picker.querySelector('.form-checkboxes');
        var chips = picker.querySelector('.wc-product-picker__chips');

        // Hinweis-Zeile anlegen (nur mit JS).
        if (root && !picker.querySelector('.wc-product-picker__hint')) {
          var hint = document.createElement('p');
          hint.className = 'wc-product-picker__hint';
          hint.hidden = true;
          root.parentNode.insertBefore(hint, root.nextSibling);
        }

        if (filter) {
          filter.addEventListener('input', function () {
            applyFilter(picker);
          });
        }

        if (root) {
          root.addEventListener('change', function (event) {
            if (event.target && event.target.matches('input[type="checkbox"]')) {
              renderChips(picker);
            }
          });
        }

        if (chips) {
          renderChips(picker);
        }
        applyFilter(picker);
      });
    }
  };
})(Drupal, once);
