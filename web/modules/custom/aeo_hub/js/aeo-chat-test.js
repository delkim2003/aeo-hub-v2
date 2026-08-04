(function (Drupal) {
  document.addEventListener('DOMContentLoaded', function () {
    var conversation = document.getElementById('aeo-chat-conversation');
    var consent = document.getElementById('aeo-consent');
    var question = document.getElementById('aeo-question');
    var send = document.getElementById('aeo-send');
    var status = document.getElementById('aeo-status');
    var sources = document.getElementById('aeo-sources');
    if (!send || !conversation) return;

    function appendMessage(role, text) {
      var line = document.createElement('div');
      line.style.marginBottom = '6px';
      line.innerHTML = '<b>' + (role === 'user' ? 'Du:' : 'Bot:') + '</b> ' + text.replace(/</g, '&lt;');
      conversation.appendChild(line);
      conversation.scrollTop = conversation.scrollHeight;
    }

    send.addEventListener('click', doSend);
    question.addEventListener('keydown', function (e) {
      if (e.key === 'Enter' && !e.shiftKey) {
        e.preventDefault();
        doSend();
      }
    });

    async function doSend() {
      sources.textContent = '';
      if (!consent.checked) {
        status.textContent = 'Bitte zuerst der Datenschutz-Erklärung zustimmen.';
        return;
      }
      var q = question.value.trim();
      if (!q) { status.textContent = 'Bitte eine Frage eingeben.'; return; }

      appendMessage('user', q);
      question.value = '';
      question.focus();
      status.textContent = '…';

      try {
        await fetch('/aeo-api/chat-consent', { method: 'POST', headers: { 'Content-Type': 'application/json' } });
        var res = await fetch('/aeo-api/chat', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ question: q }),
        });
        var data = await res.json();
        if (!res.ok) {
          appendMessage('bot', 'Fehler (HTTP ' + res.status + '): ' + (data.error || 'unbekannt'));
          status.textContent = '';
          return;
        }
        appendMessage('bot', data.answer || '');
        status.textContent = '';
        if (data.sources && data.sources.length) {
          sources.innerHTML = '<b>Quellen:</b><br>' + data.sources.map(function (s) {
            return '<a href="' + s.url + '" target="_blank" rel="noopener">' + s.title + '</a>';
          }).join('<br>');
        }
      } catch (e) {
        appendMessage('bot', 'Netzwerkfehler: ' + e.message);
        status.textContent = '';
      }
    }
  });
})(Drupal);