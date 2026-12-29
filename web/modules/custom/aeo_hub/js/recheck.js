/**
 * AEO Hub — Rechtschreibprüfung (Recheck) für CKEditor 5 Formulare.
 *
 * Button „✍️ Rechtschreibung prüfen" im Blog-/Artikel-Formular sendet den
 * CKEditor-Inhalt an /aeo-api/recheck-text und zeigt Vorschläge an.
 * Jeder Vorschlag hat einen „Übernehmen"-Button der den Fehler im Text
 * ersetzt (Formatierung bleibt erhalten — nur Textknoten werden geändert).
 *
 * Wichtig: Der LLM-Proofreader liefert approximative Offsets, daher wird
 * der tatsächliche Fehlertext (Snippet) im Editor gesucht, nicht blind
 * per Offset ersetzt. Die Ersetzung läuft über HTML-Textknoten-Manipulation,
 * nicht über die CKEditor-Model-API (die komplexe Position-Semantik hat).
 */
(function (Drupal, drupalSettings, once) {
  'use strict';

  Drupal.behaviors.aeoHubRecheck = {
    attach: function (context, settings) {
      once('aeo-hub-recheck', '[data-drupal-selector="edit-recheck"]', context).forEach(function (button) {
        var resultsContainer = context.querySelector('[data-drupal-selector="edit-recheck-results"]');
        if (!resultsContainer) {
          return;
        }

        button.addEventListener('click', function (e) {
          e.preventDefault();

          var text = readEditorText();
          if (!text || text.trim() === '') {
            resultsContainer.innerHTML = '<div style="color:#666;padding:8px;">Kein Text zum Prüfen.</div>';
            return;
          }

          button.disabled = true;
          button.value = '✍️ Prüfe…';
          resultsContainer.innerHTML = '<div style="color:#666;padding:8px;">Prüfe Rechtschreibung…</div>';

          fetchRecheck(text, function (err, data) {
            button.disabled = false;
            button.value = '✍️ Rechtschreibung prüfen';

            if (err) {
              resultsContainer.innerHTML = '<div style="color:#d32f2f;padding:8px;">' + escapeHtml(err) + '</div>';
              return;
            }

            renderResults(data);
          });
        });
      });
    }
  };

  function readEditorText() {
    var editable = document.querySelector('.ck-editor__editable');
    if (editable) {
      return editable.innerText || '';
    }
    var bodyField = document.querySelector('[data-drupal-selector="edit-body-0-value"]');
    return bodyField ? bodyField.value : '';
  }

  function getCkEditorInstance() {
    var editable = document.querySelector('.ck-editor__editable');
    return editable ? editable.ckeditorInstance : null;
  }

  function fetchRecheck(text, callback) {
    fetch('/aeo-api/recheck-text', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-Token': drupalSettings.aeo_hub.recheckToken || '',
      },
      body: JSON.stringify({ text: text }),
    })
      .then(function (response) {
        if (response.status === 429) {
          return response.json();
        }
        if (!response.ok) {
          throw new Error('HTTP ' + response.status);
        }
        return response.json();
      })
      .then(function (data) {
        if (data.error) {
          callback(data.error, null);
          return;
        }
        callback(null, data);
      })
      .catch(function (err) {
        callback('Netzwerkfehler: ' + err.message, null);
      });
  }

  function renderResults(data) {
    var resultsContainer = document.querySelector('[data-drupal-selector="edit-recheck-results"]');
    if (!resultsContainer) {
      return;
    }

    var matches = data.matches || [];
    var truncatedHint = data.truncated ? '<div style="color:#b26a00;padding:8px;">Der Text ist zu lang: Nur der Anfang wurde geprüft.</div>' : '';
    if (matches.length === 0) {
      resultsContainer.innerHTML = truncatedHint + '<div style="color:#2e7d32;padding:8px;">✓ Keine Rechtschreib- oder Grammatikfehler gefunden.</div>';
      return;
    }

    var text = readEditorText();

    var html = truncatedHint + '<div style="margin-top:8px;font-weight:bold;">' + matches.length + ' Fundstellen:</div>';
    html += '<button type="button" class="recheck-accept-all-btn" style="margin:4px 0 8px;padding:4px 12px;font-size:0.85em;cursor:pointer;border:1px solid #1976d2;border-radius:3px;background:#1976d2;color:#fff;">Alle übernehmen</button>';
    html += '<ul style="margin:4px 0 0;padding-left:16px;">';

    for (var i = 0; i < matches.length; i++) {
      var m = matches[i];
      var msg = m.message || m.shortMessage || 'Unbekannter Fehler';
      var snippet = text.substr(m.offset, m.length);
      var suggs = m.replacements || [];

      html += '<li class="recheck-item" style="margin-bottom:8px;line-height:1.4;" data-offset="' + m.offset + '" data-length="' + m.length + '" data-snippet="' + escapeAttr(snippet) + '" data-message="' + escapeAttr(msg) + '">';
      html += '<span style="color:#d32f2f;">"' + escapeHtml(snippet) + '"</span> — ' + escapeHtml(msg);

      if (suggs.length > 0) {
        html += '<br><span style="color:#555;font-size:0.9em;">Ersetzen durch:</span> ';
        for (var j = 0; j < suggs.length; j++) {
          html += '<button type="button" class="recheck-replace-btn" data-replacement="' + escapeAttr(suggs[j]) + '" style="margin:2px 4px;padding:2px 6px;font-size:0.85em;cursor:pointer;border:1px solid #ccc;border-radius:3px;background:#f8f9fa;">' + escapeHtml(suggs[j]) + '</button> ';
        }
      }

      html += '</li>';
    }

    html += '</ul>';
    resultsContainer.innerHTML = html;

    var acceptAllBtn = resultsContainer.querySelector('.recheck-accept-all-btn');
    if (acceptAllBtn) {
      acceptAllBtn.addEventListener('click', function () {
        acceptAllMatches(matches);
      });
    }

    var replaceBtns = resultsContainer.querySelectorAll('.recheck-replace-btn');
    for (var k = 0; k < replaceBtns.length; k++) {
      replaceBtns[k].addEventListener('click', function (evt) {
        evt.preventDefault();
        var btn = evt.currentTarget;
        var li = btn.closest('.recheck-item');
        if (!li) {
          return;
        }
        var offset = parseInt(li.getAttribute('data-offset'), 10);
        var length = parseInt(li.getAttribute('data-length'), 10);
        var snippet = li.getAttribute('data-snippet') || '';
        var message = li.getAttribute('data-message') || '';
        var replacement = btn.getAttribute('data-replacement');

        replaceInEditor(offset, length, snippet, replacement, message, function (success) {
          if (success) {
            btn.style.textDecoration = 'line-through';
            btn.style.opacity = '0.5';
            btn.disabled = true;

            var newText = readEditorText();
            if (newText && newText.trim()) {
              resultsContainer.innerHTML = '<div style="color:#666;padding:8px;">Prüfe Rechtschreibung…</div>';
              fetchRecheck(newText, function (err, data) {
                if (!err) {
                  renderResults(data);
                }
              });
            }
          }
        });
      });
    }
  }

  function acceptAllMatches(matches) {
    var editor = getCkEditorInstance();

    if (!editor) {
      return;
    }

    try {
      var plainText = readEditorText();
      var html = editor.getData();

      // Sortiere von hinten nach vorn (höchster Offset zuerst),
      // damit frühere Positionen durch spätere Ersetzungen nicht verschoben werden.
      var sorted = matches.slice().sort(function (a, b) {
        return b.offset - a.offset;
      });

      for (var i = 0; i < sorted.length; i++) {
        var m = sorted[i];
        var replacement = (m.replacements && m.replacements.length > 0) ? m.replacements[0] : '';
        if (!replacement) {
          continue;
        }
        // Finde den echten Offset via Message-Wort (LLM-Offsets ungenau).
        var range = findErrorRange(plainText, m);
        var realPos = range.pos;
        var realLen = range.len;
        // Wende die Ersetzung im aktuellen HTML an.
        html = replacePlainTextInHtml(html, realPos, realLen, replacement);
        // Aktualisiere plainText für die nächste Iteration.
        plainText = plainText.substring(0, realPos) + replacement + plainText.substring(realPos + realLen);
      }

      editor.setData(html);
    } catch (e) {
      // Silent fail.
    }

    var newText = readEditorText();
    var resultsContainer = document.querySelector('[data-drupal-selector="edit-recheck-results"]');
    if (newText && newText.trim() && resultsContainer) {
      resultsContainer.innerHTML = '<div style="color:#666;padding:8px;">Prüfe Rechtschreibung…</div>';
      fetchRecheck(newText, function (err, data) {
        if (!err) {
          renderResults(data);
        }
      });
    } else if (resultsContainer) {
      resultsContainer.innerHTML = '<div style="color:#2e7d32;padding:8px;">✓ Keine Rechtschreib- oder Grammatikfehler gefunden.</div>';
    }
  }

  /**
   * Ersetzt einen Plain-Text-Bereich im CKEditor.
   *
   * Verwendet HTML-Textknoten-Manipulation: parsed editor.getData(),
   * sammelt Textknoten, findet die vom Bereich betroffenen Knoten und
   * ersetzt deren Text. HTML-Tags, Attribute, Struktur bleiben erhalten.
   */
  function replaceInEditor(apiOffset, apiLength, snippet, replacement, message, callback) {
    var editor = getCkEditorInstance();

    if (!editor) {
      fallbackTextarea(apiOffset, apiLength, snippet, replacement);
      callback(true);
      return;
    }

    try {
      var plainText = readEditorText();
      // Exakte Fehlerstelle über das Message-Wort (LLM-Offsets ungenau).
      var range = findErrorRange(plainText, {
        offset: apiOffset,
        length: apiLength,
        message: message || ''
      });

      var html = editor.getData();
      var newHtml = replacePlainTextInHtml(html, range.pos, range.len, replacement);
      if (newHtml !== html) {
        editor.setData(newHtml);
      }
      callback(true);
    } catch (e) {
      callback(false);
    }
  }

  function replaceInEditorSync(apiOffset, apiLength, replacement) {
    var editor = getCkEditorInstance();

    if (!editor) {
      fallbackTextarea(apiOffset, apiLength, '', replacement);
      return;
    }

    try {
      var plainText = readEditorText();
      var html = editor.getData();
      var newHtml = replacePlainTextInHtml(html, apiOffset, apiLength, replacement);
      if (newHtml !== html) {
        editor.setData(newHtml);
      }
    } catch (e) {
      // Silent fail.
    }
  }

  /**
   * Ersetzt einen Plain-Text-Bereich im HTML-String.
   * Sammelt alle Textknoten, findet die betroffenen und ersetzt deren Text.
   */
  function replacePlainTextInHtml(html, offset, length, replacement) {
    // DOMParser statt innerHTML: im inerten Dokument laufen keine Event-Handler
    // (z. B. onerror) aus fremden Texten.
    var div = new DOMParser().parseFromString(html, 'text/html').body;

    var textNodes = [];
    collectTextNodes(div, textNodes);

    var currentOffset = 0;
    var startNode = null;
    var startPos = 0;
    var endNode = null;
    var endPos = 0;

    for (var i = 0; i < textNodes.length; i++) {
      var tn = textNodes[i];
      var tnLen = tn.nodeValue.length;
      if (startNode === null && currentOffset + tnLen > offset) {
        startNode = tn;
        startPos = offset - currentOffset;
      }
      if (startNode !== null && currentOffset + tnLen >= offset + length) {
        endNode = tn;
        endPos = offset + length - currentOffset;
        break;
      }
      currentOffset += tnLen;
    }

    if (!startNode || !endNode) {
      return html;
    }

    if (startNode === endNode) {
      startNode.nodeValue = startNode.nodeValue.substring(0, startPos) + replacement + startNode.nodeValue.substring(endPos);
    } else {
      startNode.nodeValue = startNode.nodeValue.substring(0, startPos) + replacement;
      var between = false;
      for (var j = 0; j < textNodes.length; j++) {
        if (textNodes[j] === startNode) { between = true; continue; }
        if (textNodes[j] === endNode) { break; }
        if (between) { textNodes[j].nodeValue = ''; }
      }
      endNode.nodeValue = endNode.nodeValue.substring(endPos);
    }

    return div.innerHTML;
  }

  function collectTextNodes(el, result) {
    for (var i = 0; i < el.childNodes.length; i++) {
      var child = el.childNodes[i];
      if (child.nodeType === 3) {
        result.push(child);
      } else if (child.nodeType === 1) {
        collectTextNodes(child, result);
      }
    }
  }

  function fallbackTextarea(apiOffset, apiLength, snippet, replacement) {
    var bodyField = document.querySelector('[data-drupal-selector="edit-body-0-value"]');
    if (!bodyField) {
      return;
    }
    var t = bodyField.value;
    var realPos = -1;
    if (snippet) {
      realPos = findSnippetInText(t, snippet, apiOffset);
    }
    if (realPos < 0) {
      realPos = apiOffset;
    }
    bodyField.value = t.substring(0, realPos) + replacement + t.substring(realPos + (snippet ? snippet.length : apiLength));
  }

  function findSnippetInText(text, snippet, nearOffset) {
    if (!snippet || !text) {
      return -1;
    }
    var searchStart = Math.max(0, nearOffset - 20);
    var pos = text.indexOf(snippet, searchStart);
    if (pos >= 0) {
      return pos;
    }
    return text.indexOf(snippet);
  }

  /** Extrahiert das Fehlerwort aus der Message ("Das Wort 'X' ist ..."). */
  function extractErrorWord(msg) {
    var m = (msg || '').match(/'([^']+)'/);
    return m ? m[1] : '';
  }

  /** Liefert {pos, len} der realen Fehlerstelle (mit Offset-Korrektur). */
  function findErrorRange(plainText, m) {
    var errorWord = extractErrorWord(m.message || m.shortMessage || '');
    if (errorWord) {
      var pos = findSnippetInText(plainText, errorWord, m.offset);
      if (pos >= 0) {
        return {pos: pos, len: errorWord.length};
      }
    }
    var snippet = plainText.substr(m.offset, m.length);
    var p = findSnippetInText(plainText, snippet, m.offset);
    if (p < 0) {
      p = m.offset;
    }
    return {pos: p, len: (snippet && snippet.length) ? snippet.length : m.length};
  }

  /**
   * Erweitert die Ersetzungslänge vom Snippet-Ende bis zum nächsten
   * Wort-Ende (Leerzeichen, Satzzeichen oder Textende).
   * Behebt das Problem, dass der LLM-Proofreader zu kurze Längen liefert.
   */
  function expandToWordEnd(text, startPos, snippetEnd) {
    // Dehnt von snippetEnd bis zum nächsten Wort-Ende.
    var end = snippetEnd;
    while (end < text.length && !/[\\s.,;:!?]/.test(text[end])) {
      end++;
    }
    return end - startPos;
  }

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
})(Drupal, drupalSettings, once);
