(function (Drupal) {
  'use strict';

  document.addEventListener('DOMContentLoaded', function () {
    var widget = document.querySelector('[data-aeo-chat-widget]');
    if (!widget) return;

    var toggle = widget.querySelector('.aeo-chat-widget-toggle');
    var panel = widget.querySelector('.aeo-chat-widget-panel');
    var close = widget.querySelector('.aeo-chat-widget-close');
    var messages = widget.querySelector('.aeo-chat-widget-messages');
    var consent = widget.querySelector('#aeo-chat-widget-consent');
    var form = widget.querySelector('.aeo-chat-widget-form');
    var input = widget.querySelector('.aeo-chat-widget-input');
    var status = widget.querySelector('.aeo-chat-widget-status');
    var sources = widget.querySelector('.aeo-chat-widget-sources');
    var thinking = widget.querySelector('.aeo-chat-widget-thinking');
    var thinkingText = widget.querySelector('.aeo-chat-widget-thinking-text');
    var clear = widget.querySelector('.aeo-chat-widget-clear');

    // CSRF-Token aus drupalSettings (Routen seit Audit S-P0.3 geschuetzt).
    var csrfToken = (window.drupalSettings && window.drupalSettings.aeo_chat_widget)
      ? window.drupalSettings.aeo_chat_widget.csrfToken
      : '';

    // Chat-Verlauf in localStorage persistieren (pro Domain getrennt —
    // passt zur Hub-Isolation: watercraft.aeo-hub.local ≠ carp24.aeo-hub.local).
    var STORAGE_KEY = 'aeo_chat_history';
    var MAX_HISTORY = 50;
    var history = loadHistory();

    function loadHistory() {
      try {
        var raw = window.localStorage.getItem(STORAGE_KEY);
        var arr = raw ? JSON.parse(raw) : [];
        return Array.isArray(arr) ? arr : [];
      }
      catch (e) {
        return [];
      }
    }

    function saveHistory() {
      try {
        window.localStorage.setItem(STORAGE_KEY, JSON.stringify(history));
      }
      catch (e) {
        // Private-Modus / Quota — Verlauf bleibt dann nur in dieser Session.
      }
    }

    function pushHistory(role, text) {
      history.push({ role: role, text: text });
      if (history.length > MAX_HISTORY) {
        history = history.slice(-MAX_HISTORY);
      }
      saveHistory();
    }

    function renderMessage(role, text) {
      var line = document.createElement('div');
      line.className = 'aeo-chat-widget-msg ' + (role === 'user' ? 'is-user' : 'is-bot');
      var label = document.createElement('div');
      label.className = 'aeo-chat-widget-msg-label';
      label.textContent = role === 'user' ? 'Du' : 'Watercraft Berater';
      var body = document.createElement('div');
      body.className = 'aeo-chat-widget-msg-body';
      body.textContent = text;
      line.appendChild(label);
      line.appendChild(body);
      messages.appendChild(line);
      messages.scrollTop = messages.scrollHeight;
    }

    function appendMessage(role, text) {
      renderMessage(role, text);
      pushHistory(role, text);
    }

    // Verlauf nach Reload wiederherstellen (Feedback 05.08.).
    history.forEach(function (m) {
      if (m && m.role && typeof m.text === 'string') {
        renderMessage(m.role, m.text);
      }
    });

    if (clear) {
      clear.addEventListener('click', function () {
        history = [];
        saveHistory();
        messages.textContent = '';
        sources.textContent = '';
      });
    }

    // Karpfenangler-witzige Denk-Sprüche (Feedback 05.08.).
    var THINKING_PHRASES = [
      'Angeln nach der Antwort… 🎣',
      'Köder wird ausgeworfen…',
      'Der Karpfen denkt nach…',
      'Boilies werden gemischt…',
      'Rute ist eingestellt… Moment',
      'Der große Fisch kommt gleich…',
      'Anschlag! … nein, nur die KI…',
    ];
    var thinkingTimer = null;
    var phraseIdx = 0;

    function startThinking() {
      phraseIdx = 0;
      thinkingText.textContent = THINKING_PHRASES[0];
      thinking.classList.add('is-visible');
      thinkingTimer = setInterval(function () {
        phraseIdx = (phraseIdx + 1) % THINKING_PHRASES.length;
        thinkingText.textContent = THINKING_PHRASES[phraseIdx];
      }, 2500);
    }

    function stopThinking() {
      thinking.classList.remove('is-visible');
      if (thinkingTimer) {
        clearInterval(thinkingTimer);
        thinkingTimer = null;
      }
    }

    // Aus dem Footer-Kontext lösen: Im body liegt das fixed-Widget im
    // Wurzel-Stacking-Kontext und ist über dem Content klickbar
    // (Bug 05.08.: site-footer hat z-index:1 < layout-main-wrapper z:2).
    if (widget.parentElement !== document.body) {
      document.body.appendChild(widget);
    }

    function open() {
      panel.classList.add('is-open');
      toggle.setAttribute('aria-expanded', 'true');
      input.focus();
    }

    function closeWidget() {
      panel.classList.remove('is-open');
      toggle.setAttribute('aria-expanded', 'false');
    }

    if (toggle) {
      toggle.addEventListener('click', function () {
        if (panel && panel.classList.contains('is-open')) { closeWidget(); } else { open(); }
      });
    }
    if (close) {
      close.addEventListener('click', closeWidget);
    }

    function renderSources(list) {
      sources.textContent = '';
      var strong = document.createElement('strong');
      strong.textContent = 'Quellen:';
      sources.appendChild(strong);
      sources.appendChild(document.createElement('br'));
      list.forEach(function (s) {
        var link = document.createElement('a');
        link.href = s.url;
        link.target = '_blank';
        link.rel = 'noopener';
        link.textContent = s.title;
        sources.appendChild(link);
        sources.appendChild(document.createElement('br'));
      });
    }

    var sending = false;
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      if (sending) return;
      sending = true;
      sources.textContent = '';
      if (!consent.checked) {
        status.textContent = 'Bitte zuerst der Datenschutzerklärung zustimmen.';
        sending = false;
        return;
      }
      var q = input.value.trim();
      if (!q) { sending = false; return; }

      appendMessage('user', q);
      input.value = '';
      status.textContent = '';
      startThinking();

      var headers = { 'Content-Type': 'application/json' };
      if (csrfToken) {
        headers['X-CSRF-Token'] = csrfToken;
      }

      fetch('/aeo-api/chat-consent', { method: 'POST', headers: headers })
        .then(function () {
          return fetch('/aeo-api/chat', {
            method: 'POST',
            headers: headers,
            body: JSON.stringify({ question: q }),
          });
        })
        .then(function (res) {
          return res.json().then(function (data) {
            return { ok: res.ok, status: res.status, data: data };
          });
        })
        .then(function (r) {
          status.textContent = '';
          stopThinking();
          if (!r.ok) {
            appendMessage('bot', 'Fehler (HTTP ' + r.status + '): ' + (r.data.error || 'unbekannt'));
            return;
          }
          appendMessage('bot', r.data.answer || '');
          if (r.data.sources && r.data.sources.length) {
            renderSources(r.data.sources);
          }
          sending = false;
        })
        .catch(function (err) {
          status.textContent = '';
          stopThinking();
          appendMessage('bot', 'Netzwerkfehler: ' + err.message);
          sending = false;
        });
    });
  });
})(Drupal);
