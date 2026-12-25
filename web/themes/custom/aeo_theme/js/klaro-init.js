window.klaroConfig = {
  showNoticeTitle: true,
  lang: 'de',
  translations: {
    de: {
      acceptAll: 'Alle akzeptieren',
      acceptSelected: 'Auswahl akzeptieren',
      decline: 'Nur notwendige',
      privacyPolicy: { name: 'Datenschutzerklärung', text: 'Weitere Informationen finden Sie in unserer {privacyPolicy}.', privacyPolicyUrl: '/datenschutz', default: '/datenschutz' },
      consentModal: {
        title: 'Datenschutzeinstellungen',
        privacyPolicy: { name: 'Datenschutzerklärung', text: 'Bitte lesen Sie unsere {privacyPolicy}.', privacyPolicyUrl: '/datenschutz', default: '/datenschutz' },
        learnMore: 'Lass mich wählen'
      },
      consentNotice: {
        description: 'Wir nutzen Cookies, um dein Erlebnis auf Watercraft zu verbessern. Deine Auswahl kannst du jederzeit über Cookie-Einstellungen im Footer ändern.',
        title: 'COOKIE-EINSTELLUNGEN',
        learnMore: 'Lass mich wählen',
        changeDescription: 'Es gab Änderungen seit Ihrem letzten Besuch, bitte erneuern Sie Ihre Einwilligung.'
      },
      ok: 'Alle akzeptieren',
      save: 'Speichern',
      service: { purposes: 'Zwecke', purpose: 'Zweck' },
      purposes: {
        functional: { title: 'Funktional', description: 'Diese Dienste sind für die Kernfunktion der Website nötig.' },
        external: { title: 'Externe Medien', description: 'Inhalte von externen Plattformen: Videos, Karten und Produktbilder.' },
        statistik: { title: 'Statistik', description: 'Anonyme Besucherstatistik (Matomo, on-Premise — keine Daten an Dritte).' }
      }
    }
  },
  purposes: ['functional', 'external', 'statistik'],
  services: [
    {
      name: 'youtube',
      title: 'YouTube-Videos',
      description: 'Eingebettete Videos von YouTube (Privacy-Enhanced Mode).',
      purposes: ['external'],
      default: false,
      required: false
    },
    {
      name: 'osm',
      title: 'OpenStreetMap-Karte',
      description: 'Eingebettete Karte von OpenStreetMap (OpenStreetMap Foundation).',
      purposes: ['external'],
      default: false,
      required: false
    },
    {
      // Muss zu ConsentImageGate::SERVICE und zur CSP-Regel in web/.htaccess passen.
      name: 'shopify-cdn',
      title: 'Produktbilder (Shopify)',
      description: 'Produktbilder vom Bilderserver des Shops (Shopify). Beim Laden wird deine IP-Adresse an Shopify übertragen.',
      purposes: ['external'],
      default: false,
      required: false
    },
    {
      name: 'matomo',
      title: 'Matomo Analytics',
      description: 'Anonyme Besucherstatistik auf eigenem Server.',
      purposes: ['statistik'],
      default: false,
      required: false
    },
    {
      name: 'notwendig',
      title: 'Notwendig',
      description: 'Notwendige Dienste fuer die Grundfunktion der Website.',
      purposes: ['functional'],
      required: true,
      default: true
    }
  ],
  cookieName: 'klaro',
  storageMethod: 'cookie',
  // Consent pro Domain-Familie: einmal akzeptiert gilt es fuer www./boilies./tackle.
  // Ohne Domain-Cookie fragt JEDE Subdomain neu (Overlay blockiert Formulare = Bug 15.10.).
  // WICHTIG: Klaro 0.7 liest cookieDomain/cookieExpiresAfterDays TOP-LEVEL (config.cookieDomain),
  // NICHT in storageOptions (bewiesen im Vendor: this.config.cookieDomain || void 0).
  // Auf DEV (IP-Host) bleibt der Cookie host-only (undefined), sonst wird Consent nie gespeichert.
  cookieDomain: (/(^|\.)watercraft-fishing\.com$/.test(window.location.hostname) ? '.watercraft-fishing.com' : undefined),  // Bare-Domain (watercraft-fishing.com ohne www) ebenfalls abdecken, sonst Host-Only-Cookie und Consent beim Subdomain-Wechsel verloren.
  cookieExpiresAfterDays: 180,
  privacyPolicyUrl: '/datenschutz',
  styling: { theme: ['light'], background: '#f7fbec', text: '#181d14' },
  acceptAll: true,
  hideDeclineAll: false,
  mustConsent: false
};

(function (Drupal) {
  var klaro = null;
  var attached = false;

  // NodeList.forEach-Polyfill (aeltere Browser, z.B. IE11) — sonst bricht der
  // gesamte Consent-Mechanismus an querySelectorAll(...).forEach still.
  if (window.NodeList && NodeList.prototype && !NodeList.prototype.forEach) {
    NodeList.prototype.forEach = Array.prototype.forEach;
  }

  // HTML-Escaping fuer das Diagnose-Panel (?cd=1) — Cookie-Werte und
  // UserAgent sind nicht vertrauenswuerdig (DOM-XSS-Fund Runde 2).
  function wcEsc(s) {
    return String(s === null || s === undefined ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  // Zentraler Cookie-Schreibblock (EIN Muster fuer alle Stellen; vorher 5x
  // dupliziert mit abweichenden Pfad-/Domain-Mustern). Schreibt Host-only UND
  // Domain-Variante (zwei echte Cookie-Slots — Domain .x == x laut RFC 6265),
  // Pfade inkl. aktuellem Pfad, SameSite=Lax explizit. value = roher
  // URL-kodierter Consent-String; maxAge 0 = loeschen.
  function wcWriteKlaro(value, maxAge) {
    var age = (maxAge === 0) ? 0 : 15552000;
    var attr = 'klaro=' + value + '; Max-Age=' + age + '; path=';
    var isWfc = /(^|\.)watercraft-fishing\.com$/.test(window.location.hostname);
    ['/', '/de', '/de/', window.location.pathname].forEach(function (p) {
      document.cookie = attr + p + '; SameSite=Lax';
      if (isWfc) {
        document.cookie = attr + p + '; domain=.watercraft-fishing.com; SameSite=Lax';
      }
    });
  }

  // Schatten-Angleichung (Cookie-Haertung): wenn mehrere klaro-Cookies mit
  // unterschiedlichen Werten sichtbar sind (z.B. alter Host-only-Cookie + neuer
  // Domain-Cookie), liest Klaro immer den ERSTEN/AELTESTEN — der frischeste
  // Accept klebt dann nie. Gewinner-Reihenfolge (Experten-Re-Audit 17.12.2026):
  // (1) Wert mit den MEISTEN Cookie-Slots = die juengste Entscheidung (wird auf
  // alle Varianten geschrieben, Alt-Schatten ueberlebt nur in Einzel-Slots),
  // (2) bei Gleichstand: mehr Service-Keys der aktuellen Config,
  // (3) bei weiterem Gleichstand: WENIGER true = restriktivere Entscheidung
  // (DSGVO Art. 7 Abs. 3 — ein Widerruf darf nie durch Alt-Accept kippen).
  try {
    // Reopen-Flow (Cookie-Einstellungen) nicht stoeren: dort muss erst die
    // Nutzer-Entscheidung im Modal fallen.
    if (!(window.sessionStorage && sessionStorage.getItem('wcKlaroOpen') === '1')) {
      var __wcRaws = [];
      document.cookie.split('; ').forEach(function (c) {
        if (c.indexOf('klaro=') === 0) { __wcRaws.push(c.slice(6)); }
      });
      var __wcDistinct = [];
      __wcRaws.forEach(function (r) {
        var dupe = __wcDistinct.some(function (d) {
          try { return decodeURIComponent(d) === decodeURIComponent(r); } catch (e1) { return d === r; }
        });
        if (!dupe) { __wcDistinct.push(r); }
      });
      if (__wcDistinct.length > 1) {
        var __wcCounts = {};
        __wcRaws.forEach(function (r) { __wcCounts[r] = (__wcCounts[r] || 0) + 1; });
        var __wcServices = (window.klaroConfig && window.klaroConfig.services) ? window.klaroConfig.services : [];
        var __wcBest = __wcDistinct[0];
        var __wcBestSlots = -1;
        var __wcBestScore = -1;
        var __wcBestTrues = Infinity;
        __wcDistinct.forEach(function (r) {
          var score = 0;
          var trues = 0;
          try {
            var obj = JSON.parse(decodeURIComponent(r));
            if (obj !== null && typeof obj === 'object') {
              __wcServices.forEach(function (s) {
                if (Object.prototype.hasOwnProperty.call(obj, s.name)) {
                  score++;
                  if (obj[s.name] === true) { trues++; }
                }
              });
            }
          } catch (e2) {
            try { JSON.parse(r); } catch (e3) {
              try { console.warn('Klaro kaputter Cookie-Wert:', r.substring(0, 40)); } catch (e4) {}
            }
          }
          var slots = __wcCounts[r] || 0;
          if (slots > __wcBestSlots
            || (slots === __wcBestSlots && score > __wcBestScore)
            || (slots === __wcBestSlots && score === __wcBestScore && trues < __wcBestTrues)) {
            __wcBestSlots = slots;
            __wcBestScore = score;
            __wcBestTrues = trues;
            __wcBest = r;
          }
        });
        wcWriteKlaro(__wcBest);
        var __wcDidReload = false;
        if (__wcRaws[0] !== __wcBest) {
          // Klaro wuerde den Alt-Wert lesen: einmalig neu laden. Gleicher
          // Schleifen-Schutz wie der Restore-Flow (ein Sonder-Reload je Lauf).
          // OHNE sessionStorage KEIN Reload — sonst Endlosschleife.
          if (window.sessionStorage && sessionStorage.getItem('wcKlaroReloading') !== '1') {
            sessionStorage.setItem('wcKlaroReloading', '1');
            __wcDidReload = true;
            window.location.reload();
          }
        }
        // Kein Reload in DIESEM Lauf: Guards bereinigen (gesetzter Key ist
        // wcKlaroReloading; der Altname wcKlaroVariantsReloading wird mit
        // entfernt — sonst blockiert ein haengender Flag den Restore-Flow).
        if (window.sessionStorage && !__wcDidReload) {
          sessionStorage.removeItem('wcKlaroReloading');
          sessionStorage.removeItem('wcKlaroVariantsReloading');
        }
      }
    }
  } catch (e) {
    try { console.warn('Klaro Schatten-Angleichung fehlgeschlagen:', e); } catch (e2) {}
  }

  function syncMatomoConsent() {
    if (!window._paq || !window.klaro) {
      return;
    }
    var manager = window.klaro.getManager();
    var matomoConsent = !!(manager && manager.consents && manager.consents.matomo);
    if (matomoConsent === window.__matomoConsentSynced) {
      return;
    }
    window.__matomoConsentSynced = matomoConsent;
    if (matomoConsent) {
      window._paq.push(['setConsentGiven']);
    } else {
      window._paq.push(['forgetConsentGiven']);
    }
  }

  function showYoutubeEmbeds() {
    var containers = document.querySelectorAll('[data-klaro-consent="youtube"]');
    containers.forEach(function (container) {
      // Der Embed liegt bis zur Einwilligung inaktiv im <template>.
      container.querySelectorAll('template[data-klaro-embed]').forEach(function (tpl) {
        tpl.parentNode.replaceChild(tpl.content.cloneNode(true), tpl);
      });
      container.classList.add('is-consented');
    });
  }

  function showOsmEmbeds() {
    var containers = document.querySelectorAll('[data-klaro-consent="osm"]');
    containers.forEach(function (container) {
      container.querySelectorAll('iframe[data-src]').forEach(function (frame) {
        frame.src = frame.getAttribute('data-src');
        frame.removeAttribute('data-src');
      });
      container.classList.add('is-consented');
    });
  }

  // Gespeicherte Entscheidung, nicht der Schalter-Zustand: manager.consents
  // aendert sich schon beim Umlegen im Modal, also vor dem Speichern.
  function hasSavedConsent(name) {
    var mgr = window.klaro ? window.klaro.getManager() : null;
    return !!(mgr && mgr.confirmed && mgr.savedConsents && mgr.savedConsents[name] === true);
  }

  // Shopify-Bilder (PHP: ConsentImageGate): Platzhalter gegen data-src tauschen,
  // nach einem Widerruf zurueck auf den Platzhalter.
  function syncShopifyImages(root) {
    var allowed = hasSavedConsent('shopify-cdn');
    (root || document).querySelectorAll('[data-klaro-service="shopify-cdn"]').forEach(function (el) {
      if (el.classList.contains('is-consented') === allowed) {
        return;
      }
      ['src', 'srcset'].forEach(function (attr) {
        if (!el.hasAttribute('data-' + attr)) {
          return;
        }
        if (allowed) {
          if (el.hasAttribute(attr)) {
            el.setAttribute('data-placeholder-' + attr, el.getAttribute(attr));
          }
          el.setAttribute(attr, el.getAttribute('data-' + attr));
        } else if (el.hasAttribute('data-placeholder-' + attr)) {
          el.setAttribute(attr, el.getAttribute('data-placeholder-' + attr));
        } else {
          el.removeAttribute(attr);
        }
      });
      el.classList.toggle('is-consented', allowed);
    });
  }

  // Die CSP gibt Shopify erst frei, wenn das Consent-Cookie beim Seitenaufruf
  // schon da war (web/.htaccess). Ist sie scharf geschaltet, braucht die erste
  // Zustimmung deshalb einen Reload. Im Report-Only-Betrieb passiert nichts.
  document.addEventListener('securitypolicyviolation', function (e) {
    if (e.disposition !== 'enforce' || !hasSavedConsent('shopify-cdn')
      || !/^https:\/\/(cdn\.shopify\.com|shop\.watercraft-fishing\.com)/.test(e.blockedURI)) {
      return;
    }
    try {
      if (sessionStorage.getItem('wcCspReload') !== '1') {
        sessionStorage.setItem('wcCspReload', '1');
        window.location.reload();
      }
    } catch (err) {}
  });

  function insertModalPrivacyLink() {
    var inserted = false;
    var timer = null;
    var hardTimer = null;
    var observer = null;
    var modalSelector = '.cookie-modal';

    function addLink(modal) {
      if (modal.querySelector('.cm-privacy-link')) {
        return true;
      }
      var link = document.createElement('a');
      link.setAttribute('href', '/datenschutz');
      link.setAttribute('class', 'cm-link cm-privacy-link');
      link.textContent = 'Datenschutzerklärung';
      var footer = modal.querySelector('.cm-footer, .cn-footer');
      var target = footer || modal.querySelector('.cm-body, .cn-body');
      if (!target) {
        return false;
      }
      target.appendChild(link);
      return true;
    }

    function tryInsert() {
      var ziele = document.querySelectorAll('.cookie-modal, .cookie-notice');
      if (!ziele.length) {
        return false;
      }
      var alle = true;
      ziele.forEach(function (el) {
        if (!addLink(el)) {
          alle = false;
        }
      });
      if (alle) {
        inserted = true;
        stopWatching();
        return true;
      }
      return false;
    }

    function stopWatching() {
      if (timer) {
        window.clearInterval(timer);
        timer = null;
      }
      if (hardTimer) {
        window.clearTimeout(hardTimer);
        hardTimer = null;
      }
      if (observer) {
        observer.disconnect();
        observer = null;
      }
    }

    if (tryInsert()) {
      return;
    }

    timer = window.setInterval(function () {
      tryInsert();
    }, 200);

    hardTimer = window.setTimeout(function () {
      stopWatching();
    }, 30000);

    if (document.body) {
      observer = new MutationObserver(function () {
        tryInsert();
      });
      observer.observe(document.body, { childList: true, subtree: true });
    }
  }

  function restructureConsentModal() {
    var inserted = false;
    var timer = null;
    var hardTimer = null;
    var observer = null;
    var modalSelector = '.cookie-modal';

    function svgIcon(svg) {
      var el = document.createElement('span');
      el.setAttribute('aria-hidden', 'true');
      el.innerHTML = svg;
      return el;
    }

    function titleFromLabel(labelEl) {
      if (!labelEl) {
        return '';
      }
      var t = labelEl.querySelector('.cm-list-title');
      return t ? (t.textContent || '').trim() : '';
    }

    function buildCard(li, required) {
      var card = document.createElement('div');
      card.className = 'stitch-card' + (required ? ' stitch-required-card' : '');

      var header = document.createElement('div');
      header.className = 'stitch-card-header';
      var title = document.createElement('span');
      title.className = 'stitch-card-title';
      var serviceLi = li.querySelector('.cm-services li.cm-service');

      if (required) {
        title.textContent = titleFromLabel(serviceLi) || 'Notwendig';
        header.appendChild(title);
        header.appendChild(svgIcon('<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>'));
      } else {
        var purposeLabel = li.querySelector(':scope > label.cm-list-label');
        title.textContent = titleFromLabel(purposeLabel) || 'Externe Medien';
        header.appendChild(title);
        header.appendChild(svgIcon('<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>'));
      }
      card.appendChild(header);

      if (!required) {
        var services = li.querySelectorAll('.cm-services li.cm-service');
        if (services.length) {
          var body = document.createElement('div');
          body.className = 'stitch-card-body';
          for (var s = 0; s < services.length; s++) {
            var serviceInput = services[s].querySelector('input.cm-list-input');
            var serviceLabel = services[s].querySelector('label.cm-list-label');
            if (serviceInput) {
              body.appendChild(serviceInput);
            }
            if (serviceLabel) {
              body.appendChild(serviceLabel);
            }
          }
          if (body.childNodes.length) {
            card.appendChild(body);
          }
        }
      }

      if (required) {
        li.classList.add('stitch-required');
      }
      li.appendChild(card);
    }

    function applyStructure() {
      var ul = document.querySelector(modalSelector + ' ul.cm-purposes');
      if (!ul) {
        return false;
      }
      var lis = ul.querySelectorAll('li.cm-purpose');
      var touched = 0;
      for (var i = 0; i < lis.length; i++) {
        var li = lis[i];
        if (li.classList.contains('cm-toggle-all') || li.classList.contains('cm-stitch-done')) {
          continue;
        }
        li.classList.add('cm-stitch-done');
        var required = !!li.querySelector('input.cm-list-input.required');
        buildCard(li, required);
        touched++;
      }
      return touched > 0;
    }

    function tryRestructure() {
      if (inserted) {
        return true;
      }
      var modal = document.querySelector(modalSelector);
      if (!modal) {
        return false;
      }
      if (applyStructure()) {
        inserted = true;
        addDeclineAllButton();
        stopWatching();
        return true;
      }
      return false;
    }

    function stopWatching() {
      if (timer) {
        window.clearInterval(timer);
        timer = null;
      }
      if (hardTimer) {
        window.clearTimeout(hardTimer);
        hardTimer = null;
      }
      if (observer) {
        observer.disconnect();
        observer = null;
      }
    }

    if (tryRestructure()) {
      return;
    }

    timer = window.setInterval(function () {
      tryRestructure();
    }, 200);

    hardTimer = window.setTimeout(function () {
      stopWatching();
    }, 30000);

    if (document.body) {
      observer = new MutationObserver(function () {
        tryRestructure();
      });
      observer.observe(document.body, { childList: true, subtree: true });
    }
  }

  /* Widerruf in 2 Klicks (Footer-Link + Alle ablehnen) — Art. 7 Abs. 3 DSGVO: so einfach wie die Erteilung. */
  function addDeclineAllButton() {
    var modal = document.querySelector('.cookie-modal');
    if (!modal) { return; }
    var exists = modal.querySelector('[data-wc-decline-all]');
    if (exists) { return; }
    var btn = document.createElement('button');
    btn.setAttribute('data-wc-decline-all', '1');
    btn.className = 'wc-decline-all cm-btn';
    btn.textContent = 'Alle ablehnen';
    var target = modal.querySelector('.cm-footer, .cn-footer');
    if (!target) { return; }
    target.appendChild(btn);
    btn.addEventListener('click', function () {
      try {
        var mgr = window.klaro ? window.klaro.getManager() : null;
        if (!mgr || !mgr.consents) { return; }
        var konsentenMap = {};
        for (var k in mgr.consents) {
          if (Object.prototype.hasOwnProperty.call(mgr.consents, k)) {
            // Key-weise mutieren statt Objekt ersetzen — Klaros interne
            // Watcher haengen an der Referenz (State-Machine-Fund Runde 2).
            mgr.consents[k] = false;
            konsentenMap[k] = false;
          }
        }
        mgr.consents.notwendig = true;
        konsentenMap.notwendig = true;
        wcWriteKlaro(encodeURIComponent(JSON.stringify(konsentenMap)));
        if (window.sessionStorage) { sessionStorage.removeItem('wcKlaroBackup'); }
        var closeBtn = document.querySelector('#klaro .cookie-modal .cm-close');
        if (closeBtn) { closeBtn.click(); } else {
          var modStyle = document.querySelector('#klaro .cookie-modal');
          if (modStyle) { modStyle.style.display = 'none'; }
        }
        window.location.reload();
      } catch (e) {
        try { console.warn('Klaro Decline-All fehlgeschlagen:', e); } catch (e2) {}
      }
    });
  }

  function registerBehavior() {
    klaro = window.klaro;
    if (!klaro) {
      return false;
    }
    Drupal.behaviors.aeoKlaro = {
      attach: function (context) {
        if (context !== document || attached) {
          // Nachgeladene Inhalte (Ajax) bekommen denselben Zustand.
          syncShopifyImages(context.querySelectorAll ? context : document);
          return;
        }
        attached = true;
        var manager = klaro.getManager();
        if (manager && manager.consents && manager.consents.youtube) {
          showYoutubeEmbeds();
        }
        if (manager && manager.consents && manager.consents.osm) {
          showOsmEmbeds();
        }
        syncShopifyImages(document);
        if (manager && manager.consents && manager.consents.matomo && window._paq) {
          window._paq.push(['setConsentGiven']);
        }
        else if (window._paq) {
          // Kein Matomo-Consent: Tracking-Fenster SOFORT schliessen (der Poller
          // wuerde erst nach 500ms greifen — DSGVO-Fund Runde 2).
          window._paq.push(['forgetConsentGiven']);
        }
        if (manager && typeof manager.watch === 'function') {
          manager.watch({
            update: function (consents, changed) {
              if (consents.youtube) {
                showYoutubeEmbeds();
              }
              if (consents.osm) {
                showOsmEmbeds();
              }
              if (window._paq) {
                if (consents.matomo) {
                  window._paq.push(['setConsentGiven']);
                } else {
                  window._paq.push(['forgetConsentGiven']);
                }
              }
            }
          });
        }
        // Consent-Sync: watch feuert nach acceptAll/decline NICHT (Klaro v0.7) —
        // daher Poller (20x500ms), der bei JEDEM Klick in #klaro neu startet.
        var syncTimer = null;
        function syncConsentUi() {
          try {
            syncMatomoConsent();
            // Restore: wurde der Cookie geloescht, aber kein Modal geoeffnet, stellen wir die alte Einwilligung wieder her.
            if (window.sessionStorage && sessionStorage.getItem('wcKlaroBackup') && sessionStorage.getItem('wcKlaroReloading') !== '1') {
              var backupNotice = document.querySelector('#klaro .cookie-notice');
              var backupModal = document.querySelector('#klaro .cookie-modal');
              var backupModalVis = backupModal ? window.getComputedStyle(backupModal).display !== 'none' : false;
              if (!(/(?:^|;\s*)klaro=/.test(document.cookie)) && !backupModalVis && backupNotice) {
                sessionStorage.setItem('wcKlaroReloading', '1');
                restoreKlaroBackup();
                window.location.reload();
              }
            }
            // Erst nach dem Speichern laden, nicht schon beim Umlegen des Schalters.
            if (hasSavedConsent('youtube')) { showYoutubeEmbeds(); }
            if (hasSavedConsent('osm')) { showOsmEmbeds(); }
            syncShopifyImages(document);
          } catch (e) {
            // Consent-Sync darf die Seite nie brechen — Fehler aber sichtbar machen.
            try { console.warn('Klaro syncConsentUi fehlgeschlagen:', e); } catch (e2) {}
          }
        }
        function startConsentPoll() {
          if (syncTimer) { window.clearInterval(syncTimer); }
          var syncTicks = 0;
          syncTimer = window.setInterval(function () {
            syncConsentUi();
            syncTicks++;
            if (syncTicks >= 20) {
              window.clearInterval(syncTimer);
            }
          }, 500);
        }
        document.addEventListener('click', function (e) {
          if (e.target.closest('#klaro')) { startConsentPoll(); }
        });
        startConsentPoll();
        function restoreKlaroBackup() {
          var backup = window.sessionStorage ? sessionStorage.getItem('wcKlaroBackup') : null;
          if (!backup) { return; }
          var c = document.cookie;
          if (/(?:^|;\s*)klaro=/.test(c)) {
            sessionStorage.removeItem('wcKlaroBackup');
            return;
          }
          wcWriteKlaro(backup);
        }
        // Restore: Wurde der Cookie fuer die Modal-Oeffnung geloescht und bricht der
        // Nutzer ohne Entscheidung ab, gilt die alte Einwilligung weiter. Nicht beim
        // Flag-Flow (wcKlaroOpen): dort muss das Consent-Modal erst geoeffnet werden.
        if (window.sessionStorage && sessionStorage.getItem('wcKlaroOpen') !== '1') {
          sessionStorage.removeItem('wcKlaroReloading');
          restoreKlaroBackup();
        }
        // Selbst-Diagnose-Modus (cd=1): Diagnose-Box fuer Mobile-Bug-Reports.
        if (window.location && window.location.search && window.location.search.indexOf('cd=1') !== -1) {
          window.setTimeout(function () {
            try {
              var diagHtml = '<div id="wcDiag" style="position:fixed;bottom:0;left:0;width:100%;background:#fff;z-index:2147483647;font-family:monospace;font-size:14px;padding:8px;border-top:2px solid #ccc;max-height:60vh;overflow-y:auto;white-space:pre-wrap;word-break:break-all;">';
              diagHtml += '<strong>Cookie-Check</strong>\n';
              diagHtml += 'Hostname: ' + wcEsc(window.location.hostname || '?') + '\n';
              var ua = (navigator.userAgent || '?');
              diagHtml += 'UserAgent: ' + wcEsc(ua.substring(0, 90)) + '\n';
              var klaroCookie = '';
              try {
                var cMatch = document.cookie.match(/(?:^|;\s*)klaro=([^;]*)/);
                if (cMatch) {
                  var decoded = '';
                  try { decoded = decodeURIComponent(cMatch[1]); } catch (e) { decoded = cMatch[1]; }
                  klaroCookie = 'JA (' + wcEsc(decoded.substring(0, 80)) + ')';
                } else {
                  klaroCookie = 'NEIN';
                }
              } catch (e) { klaroCookie = 'NEIN (Fehler)'; }
              diagHtml += 'klaro-Cookie: ' + klaroCookie + '\n';
              var ssBackup = '';
              try { ssBackup = sessionStorage.getItem('wcKlaroBackup') ? 'vorhanden' : 'leer'; } catch (e) { ssBackup = 'Fehler'; }
              diagHtml += 'sessionStorage.wcKlaroBackup: ' + ssBackup + '\n';
              var lsCount = '';
              try { lsCount = localStorage.length; } catch (e) { lsCount = 'Fehler'; }
              diagHtml += 'localStorage-Zaehler: ' + lsCount + '\n';
              try {
                document.cookie = 'wcdiag=1; Max-Age=60; path=/';
                var written = document.cookie.indexOf('wcdiag=1') !== -1;
                diagHtml += 'Schreibtest: ' + (written ? 'OK' : 'FEHLER (Cookies blockiert?)') + '\n';
              } catch (e) { diagHtml += 'Schreibtest: FEHLER (Ausnahme)\n'; }
              diagHtml += 'document.cookie gesamt: ' + (document.cookie ? 'Ja' : 'Nein') + '\n';
              diagHtml += '</div>';
              document.body.insertAdjacentHTML('beforeend', diagHtml);
            } catch (e) {}
          }, 600);
        }
        // Cookie-Einstellungen (Footer) nach Reload: direkt ins Consent-Modal.
        if (window.sessionStorage && sessionStorage.getItem('wcKlaroOpen') === '1') {
          sessionStorage.removeItem('wcKlaroOpen');
          window.setTimeout(function () {
            var lm = document.querySelector('#klaro .cn-learn-more');
            if (lm) { lm.click(); }
          }, 400);
        }
        document.addEventListener('click', function (e) {
          var trigger = e.target.closest('[data-klaro-consent-trigger]');
          if (trigger) {
            e.preventDefault();
            // klaro.show() ist ab v0.7.47 defekt (oeffnet kein Modal) — Workaround:
            // 1) sichtbare Notice: .cn-learn-more oeffnet das Modal zuverlaessig.
            var learnMore = document.querySelector('#klaro .cn-learn-more');
            if (learnMore) {
              learnMore.click();
              return;
            }
            // 2) Notice dismissed: klaro-Cookie ueber ALLE Pfade + Domain loeschen
            //    (cookieDomain '.watercraft-fishing.com' — Host-Only-Delete trifft ihn nie!),
            //    Flag setzen + Reload; nach dem Reload oeffnet das Flag das Consent-Modal.
            // Consent sichern: Abbruch des Modals darf die Einwilligung nicht zerstoeren.
            try {
              var klaroMatch = document.cookie.match(/(?:^|;\s*)klaro=([^;]*)/);
              if (klaroMatch) {
                sessionStorage.setItem('wcKlaroBackup', klaroMatch[1]);
              }
            } catch (e) {
              try { console.warn('Klaro Trigger-Backup fehlgeschlagen:', e); } catch (e2) {}
            }
            wcWriteKlaro('', 0);
            if (window.sessionStorage) { sessionStorage.setItem('wcKlaroOpen', '1'); }
            window.location.reload();
          }
        });
        // Cookie-Einstellungen Footer-Link: öffnet das Consent-Modal via setup
        document.addEventListener('click', function (e) {
          var trigger = e.target.closest('[data-klaro-reopen]');
          if (trigger) {
            e.preventDefault();
            var mgr = window.klaro ? window.klaro.getManager() : null;
            if (mgr) {
              mgr.resetConsents();
            }
            var cfg = window.klaroConfig ? JSON.parse(JSON.stringify(window.klaroConfig)) : {};
            cfg.mustConsent = true;
            cfg.noticeAsModal = true;
            window.klaro.setup(cfg);
          }
        });
        // Fallback: Wenn Klaros eigener Save greift wird dieser Block nicht benoetigt;
        // er persistiert die Entscheidung als Cookie, falls der Vendor-Save scheitert.
        // Schreibt SOFORT und nochmal nach 400ms (idempotent) — wer innerhalb von
        // 400ms navigiert, hat trotzdem bereits alle Varianten geschrieben.
        document.addEventListener('click', function (e) {
          try {
            // NIE .cn-ok pruefen: das ist der Container DIV.cn-ok, nicht der Button
            // (sonst gilt jeder Klick als Accept - auch Decline, live bewiesen).
            var isDecision = e.target.closest('#klaro .cm-btn-success, #klaro .cn-decline, #klaro .cm-btn-danger');
            if (!isDecision) { return; }
            var syncDecision = function () {
              try {
                var mgr = window.klaro ? window.klaro.getManager() : null;
                if (!mgr || !mgr.consents) { return; }
                // Quelle der Wahrheit = manager.consents (deckt Accept, Decline UND
                // Einzel-Toggles im Modal korrekt ab).
                var baked = {};
                for (var k in mgr.consents) {
                  if (Object.prototype.hasOwnProperty.call(mgr.consents, k)) {
                    baked[k] = !!mgr.consents[k];
                  }
                }
                // Klaro-Cookie = reine Consents-Map (live bewiesen), NIE {consents:...}.
                wcWriteKlaro(encodeURIComponent(JSON.stringify(baked)));
                if (window.sessionStorage) { sessionStorage.removeItem('wcKlaroBackup'); }
              } catch (e) {
                try { console.warn('Klaro Entscheidungs-Sync fehlgeschlagen:', e); } catch (e2) {}
              }
            };
            syncDecision();
            window.setTimeout(syncDecision, 400);
          } catch (e) {
            try { console.warn('Klaro Entscheidungs-Handler fehlgeschlagen:', e); } catch (e2) {}
          }
        });
        insertModalPrivacyLink();
        restructureConsentModal();
        addDeclineAllButton();
      }
    };
    return true;
  }

  function init(attempts) {
    if (registerBehavior()) {
      if (document.readyState === 'interactive' || document.readyState === 'complete') {
        Drupal.behaviors.aeoKlaro.attach(document);
      }
      return;
    }
    if (attempts >= 100) {
      return;
    }
    window.setTimeout(function () {
      init(attempts + 1);
    }, 100);
  }

  init(0);
})(Drupal);