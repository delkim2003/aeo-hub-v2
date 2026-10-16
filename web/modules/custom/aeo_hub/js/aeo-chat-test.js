(function (Drupal) {
  document.addEventListener('DOMContentLoaded', function () {
    var conversation = document.getElementById('aeo-chat-conversation');
    var consent = document.getElementById('aeo-consent');
    var question = document.getElementById('aeo-question');
    var send = document.getElementById('aeo-send');
    var status = document.getElementById('aeo-status');
    var sources = document.getElementById('aeo-sources');
    if (!send || !conversation || !question) return;

    var sending = false;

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
      if (sending) return;
      sending = true;
      sources.textContent = '';
      if (!consent.checked) {
        status.textContent = 'Bitte zuerst der Datenschutz-Erklärung zustimmen.';
        sending = false;
        return;
      }
      var q = question.value.trim();
      if (!q) { status.textContent = 'Bitte eine Frage eingeben.'; sending = false; return; }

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
        if (!res.ok) {
          var errorMsg = 'HTTP ' + res.status;
          try {
            var errorData = await res.json();
            if (errorData.error) { errorMsg = errorData.error; }
          } catch (e) {}
          appendMessage('bot', 'Fehler: ' + errorMsg);
          status.textContent = '';
          return;
        }
        var data = await res.json();
        appendMessage('bot', data.answer || '');
        status.textContent = '';
        if (data.sources && data.sources.length) {
          sources.innerHTML = '<b>Quellen:</b><br>' + data.sources.map(function (s) {
            return '<a href="' + escapeAttr(s.url) + '" target="_blank" rel="noopener">' + escapeHtml(s.title) + '</a>';
          }).join('<br>');
        }
        sending = false;
      } catch (e) {
        appendMessage('bot', 'Netzwerkfehler: ' + e.message);
        status.textContent = '';
        sending = false;
      }
    }
  });

  function escapeHtml(str) {
    return (str || '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  function escapeAttr(str) {
    return (str || '')
      .replace(/&/g, '&amp;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;');
  }
})(Drupal);