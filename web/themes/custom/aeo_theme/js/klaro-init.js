window.klaroConfig = {
  lang: 'de',
  translations: {
    de: {
      acceptAll: 'Alle akzeptieren',
      acceptSelected: 'Auswahl akzeptieren',
      decline: 'Nur notwendige',
      consentModal: {
        title: 'Datenschutzeinstellungen',
        description: 'Wir respektieren Ihre Privatsphäre. Dienste wie eingebettete YouTube-Videos werden erst nach Ihrer Einwilligung geladen. Ihre Daten bleiben in der EU (DSGVO).'
      }
    }
  },
  services: [
    {
      name: 'youtube',
      title: 'YouTube-Videos',
      description: 'Eingebettete Videos von YouTube (Privacy-Enhanced Mode).',
      default: false,
      required: false
    }
  ],
  cookieName: 'klaro',
  styling: {
    theme: ['light'],
    background: '#f7fbec',
    text: '#181d14'
  },
  hideDeclineAll: false
};

(function (Drupal, klaro) {
  Drupal.behaviors.aeoKlaro = {
    attach: function (context) {
      if (context !== document) {
        return;
      }
      klaro.getManager().then(function (manager) {
        if (manager.consents && manager.consents.youtube) {
          showYoutubeEmbeds();
        }
        manager.watch({
          update: function (consents, changed) {
            if (changed.indexOf('youtube') !== -1 && consents.youtube) {
              showYoutubeEmbeds();
            }
          }
        });
      });
      document.addEventListener('click', function (e) {
        var trigger = e.target.closest('[data-klaro-consent-trigger]');
        if (trigger) {
          e.preventDefault();
          klaro.show();
        }
      });
    }
  };

  function showYoutubeEmbeds() {
    var containers = document.querySelectorAll('[data-klaro-consent="youtube"]');
    containers.forEach(function (container) {
      container.classList.add('is-consented');
    });
  }
})(Drupal, klaro);