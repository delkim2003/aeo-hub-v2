(function (Drupal) {
  document.addEventListener('DOMContentLoaded', function () {
    var consent = document.getElementById('aeo-consent');
    var question = document.getElementById('aeo-question');
    var send = document.getElementById('aeo-send');
    var status = document.getElementById('aeo-status');
    var answer = document.getElementById('aeo-answer');
    var sources = document.getElementById('aeo-sources');
    if (!send) return;

    send.addEventListener('click', async function () {
      status.textContent = '';
      answer.textContent = '';
      sources.innerHTML = '';
      if (!consent.checked) {
        status.textContent = 'Bitte zuerst der Datenschutz-Erklärung zustimmen.';
        return;
      }
      var q = question.value.trim();
      if (!q) { status.textContent = 'Bitte eine Frage eingeben.'; return; }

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
          status.textContent = 'Fehler (HTTP ' + res.status + '): ' + (data.error || 'unbekannt');
          return;
        }
        status.textContent = '✅';
        answer.textContent = data.answer || '';
        if (data.sources && data.sources.length) {
          var html = '<b>Quellen:</b><br>';
          for (var i = 0; i < data.sources.length; i++) {
            var s = data.sources[i];
            var url = s.url || '';
            if (url && (url.indexOf('http://') === 0 || url.indexOf('https://') === 0)) {
              html += '<a href="' + url + '" target="_blank" rel="noopener">' + (s.title || url) + '</a><br>';
            }
          }
          sources.innerHTML = html;
        }
      } catch (e) {
        status.textContent = 'Netzwerkfehler: ' + e.message;
      }
    });
  });
})(Drupal);
