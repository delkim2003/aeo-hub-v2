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

    function open() {
      panel.hidden = false;
      toggle.setAttribute('aria-expanded', 'true');
      input.focus();
    }

    function closeWidget() {
      panel.hidden = true;
      toggle.setAttribute('aria-expanded', 'false');
    }

    toggle.addEventListener('click', function () {
      if (panel.hidden) { open(); } else { closeWidget(); }
    });
    close.addEventListener('click', closeWidget);

    function appendMessage(role, text) {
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

    form.addEventListener('submit', function (e) {
      e.preventDefault();
      sources.textContent = '';
      if (!consent.checked) {
        status.textContent = 'Bitte zuerst der Datenschutzerklärung zustimmen.';
        return;
      }
      var q = input.value.trim();
      if (!q) return;

      appendMessage('user', q);
      input.value = '';
      status.textContent = '…';

      var headers = { 'Content-Type': 'application/json' };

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
          if (!r.ok) {
            appendMessage('bot', 'Fehler (HTTP ' + r.status + '): ' + (r.data.error || 'unbekannt'));
            return;
          }
          appendMessage('bot', r.data.answer || '');
          if (r.data.sources && r.data.sources.length) {
            renderSources(r.data.sources);
          }
        })
        .catch(function (err) {
          status.textContent = '';
          appendMessage('bot', 'Netzwerkfehler: ' + err.message);
        });
    });
  });
})(Drupal);
