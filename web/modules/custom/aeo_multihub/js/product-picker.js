/**
 * @file
 * Produkt-Picker: Sofort-Filter und Auswahl-Chips.
 *
 * Progressive Erweiterung: Ohne JavaScript bleibt die Checkbox-Liste
 * vollstaendig nutzbar; hier kommen nur Filter, Chips und Zaehler dazu.
 */

(function (Drupal, once) {
  'use strict';

  /**
   * Baut die Chip-Uebersicht aus den gesetzten Haekchen neu auf.
   *
   * @param {HTMLElement} picker
   *   Der Produkt-Picker-Container.
   */
  function renderChips(picker) {
    var chips = picker.querySelector('.wc-product-picker__chips');
    if (!chips) {
      return;
    }
    // Ohne Produkte bleibt der Server-Hinweis stehen.
    if (picker.getAttribute('data-wc-product-count') === '0') {
      return;
    }
    var checked = picker.querySelectorAll('.wc-product-picker__list input[type="checkbox"]:checked');
    chips.textContent = '';

    if (checked.length === 0) {
      chips.hidden = true;
      return;
    }
    chips.hidden = false;

    Array.prototype.forEach.call(checked, function (input) {
      var row = input.closest('.form-type-checkbox');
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
        input.dispatchEvent(new Event('change', {bubbles: true}));
      });
      chip.appendChild(remove);

      chips.appendChild(chip);
    });
  }

  /**
   * Filtert die Produktliste nach dem Suchbegriff.
   *
   * @param {HTMLElement} picker
   *   Der Produkt-Picker-Container.
   * @param {string} term
   *   Der Suchbegriff (Kleinschreibung).
   */
  function applyFilter(picker, term) {
    var rows = picker.querySelectorAll('.wc-product-picker__list .form-type-checkbox');
    var visible = 0;

    Array.prototype.forEach.call(rows, function (row) {
      var match = !term || row.textContent.toLowerCase().indexOf(term) !== -1;
      row.hidden = !match;
      if (match) {
        visible++;
      }
    });

    var empty = picker.querySelector('.wc-product-picker__no-match');
    if (empty) {
      empty.hidden = visible !== 0;
    }
    else if (visible === 0 && rows.length > 0) {
      var hint = document.createElement('p');
      hint.className = 'wc-product-picker__no-match';
      hint.textContent = Drupal.t('Kein Produkt passt zu deiner Suche.');
      var list = picker.querySelector('.wc-product-picker__list');
      list.appendChild(hint);
    }
  }

  Drupal.behaviors.wcProductPicker = {
    attach: function (context) {
      once('wc-product-picker', '.wc-product-picker', context).forEach(function (picker) {
        var filter = picker.querySelector('.wc-product-picker__filter');
        var list = picker.querySelector('.wc-product-picker__list');

        if (filter) {
          filter.addEventListener('input', function () {
            applyFilter(picker, filter.value.trim().toLowerCase());
          });
        }

        if (list) {
          list.addEventListener('change', function (event) {
            if (event.target && event.target.matches('input[type="checkbox"]')) {
              renderChips(picker);
            }
          });
        }

        renderChips(picker);
      });
    }
  };
})(Drupal, once);
