/**
 * „MEHR LADEN" je Kollektions-Grid (views-view--produktbereiche--page-1).
 * Initial zeigt jedes .collection-products__grid nur die ersten 6 Produkte;
 * alle weiteren liegen als .collection-products__grid-item[hidden] vor.
 * Jeder Klick auf den Grid-Button (aria-expanded) deckt 6 weitere auf.
 * Sobald alle Produkte sichtbar sind, wird der Button ausgeblendet.
 */
(function (Drupal) {
  Drupal.behaviors.aeoCollectionExpand = {
    attach() {
      const STEP = 6;
      const sections = Array.from(document.querySelectorAll('section.collection-products'));
      sections.forEach((section) => {
        if (section.dataset.collectionExpandBound) {
          return;
        }
        const grid = section.querySelector('.collection-products__grid');
        const button = section.querySelector('.collection-products__more');
        if (!grid || !button) {
          return;
        }
        section.dataset.collectionExpandBound = '1';
        const hiddenItems = () => Array.from(grid.children).filter((el) => el.hidden);
        const syncButton = () => {
          const done = hiddenItems().length === 0;
          if (done) {
            button.hidden = true;
          } else {
            button.removeAttribute('hidden');
          }
          button.setAttribute('aria-expanded', done ? 'true' : 'false');
        };
        button.addEventListener('click', () => {
          hiddenItems().slice(0, STEP).forEach((el) => el.removeAttribute('hidden'));
          syncButton();
        });
        syncButton();
      });
    },
  };
})(Drupal);