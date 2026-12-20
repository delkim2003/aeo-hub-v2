/**
 * @file
 * Produkt-Picker: Suche-zuerst mit begrenzter Trefferliste.
 *
 * Verhalten OHNE JavaScript: vollstaendige Checkbox-Liste (alle Produkte).
 * Verhalten MIT JavaScript: nur wenige Zeilen sichtbar, Suche filtert sofort
 * (max. MAX_RESULTS Treffer), „Alle anzeigen“ klappt die Liste auf, Chips
 * zeigen die Auswahl.
 *
 * WICHTIG (D11-Markup, gegen das hier selektiert wird):
 * - Listen-Wrapper: div.form-checkboxes
 * - Zeile:           div.form-type--checkbox  (Doppelstrich!)
 * - Checkbox-Input:  input.form-checkbox
 */

(function (Drupal, once) {
  'use strict';

  var MAX_DEFAULT = 8;
  var MAX_RESULTS = 12;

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
   * Setzt Hinweis-Zeile und „Alle anzeigen“-Button.
   *
   * @param {HTMLElement} picker
   *   Der Produkt-Picker-Container.
   * @param {number} shown
   *   Angezeigte Zeilen.
   * @param {number} matches
   *   Treffer insgesamt.
   * @param {boolean} expanded
   *   Ob die volle Liste aufgeklappt ist.
   */
  function updateHints(picker, shown, matches, expanded) {
    var hint = picker.querySelector('.wc-product-picker__hint');
    var more = picker.querySelector('.wc-product-picker__more');

    if (hint) {
      if (matches > shown) {
        hint.textContent = Drupal.t('@shown von @matches Produkten sichtbar – Suche nutzen oder alle anzeigen.', {
          '@shown': shown,
          '@matches': matches,
        });
        hint.hidden = false;
      }
      else {
        hint.hidden = true;
      }
    }

    if (more) {
      more.hidden = matches <= MAX_DEFAULT && !expanded;
      more.textContent = expanded
        ? Drupal.t('Weniger anzeigen')
        : Drupal.t('Alle @n Produkte anzeigen', {'@n': matches});
    }
  }

  /**
   * Filtert die Liste und begrenzt die sichtbaren Zeilen.
   *
   * @param {HTMLElement} picker
   *   Der Produkt-Picker-Container.
   */
  function applyFilter(picker) {
    var filter = picker.querySelector('.wc-product-picker__filter');
    var term = filter ? filter.value.trim().toLowerCase() : '';
    var rows = rowsOf(picker);
    var expanded = picker.getAttribute('data-wc-expanded') === '1';
    var limit = term ? MAX_RESULTS : (expanded ? rows.length : MAX_DEFAULT);
    var shown = 0;
    var matches = 0;

    rows.forEach(function (row) {
      var match = !term || row.textContent.toLowerCase().indexOf(term) !== -1;
      if (match) {
        matches++;
      }
      var show = match && shown < limit;
      if (show) {
        shown++;
      }
      row.hidden = !show;
    });

    updateHints(picker, shown, matches, expanded);
  }

  Drupal.behaviors.wcProductPicker = {
    attach: function (context) {
      once('wc-product-picker', '.wc-product-picker', context).forEach(function (picker) {
        var filter = picker.querySelector('.wc-product-picker__filter');
        var root = picker.querySelector('.form-checkboxes');
        var chips = picker.querySelector('.wc-product-picker__chips');

        // Steuerelemente anlegen (Hinweis + „Alle anzeigen“) – nur mit JS.
        if (root && !picker.querySelector('.wc-product-picker__more')) {
          var hint = document.createElement('p');
          hint.className = 'wc-product-picker__hint';
          hint.hidden = true;
          root.parentNode.insertBefore(hint, root.nextSibling);

          var more = document.createElement('button');
          more.type = 'button';
          more.className = 'wc-product-picker__more';
          more.addEventListener('click', function () {
            var expanded = picker.getAttribute('data-wc-expanded') === '1';
            picker.setAttribute('data-wc-expanded', expanded ? '0' : '1');
            applyFilter(picker);
          });
          hint.parentNode.insertBefore(more, hint.nextSibling);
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
