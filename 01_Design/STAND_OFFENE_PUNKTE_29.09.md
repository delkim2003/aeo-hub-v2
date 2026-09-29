# AEO Hub V2 · Stand aller offenen Punkte
**Stand: 29.09.2026, Ende Vormittag** · für Philipp, als Gesamtübersicht

---

## 1 · Was gerade läuft
- **Paket 5 (Frontend/Mobile)** und **Paket 6 (Performance/SEO-GEO)** — beide Prüfungen laufen gerade im Hintergrund (`deleg_a44cbc73`), Ergebnis kommt automatisch.

---

## 2 · MUSS vor dem Go-Live (Blocker)
- [ ] **Paket 7 Betrieb/DR** (noch nicht gestartet): Backup **wirklich einspielen und ausprobieren** (nicht nur prüfen ob eine Datei da ist), Matomo-Site-2-URL setzen, Git-Tag für den Live-Stand, dokumentierten Rückfallweg („wie komme ich zum alten Stand zurück")
- [ ] **Sicherheit härten (aus Paket 2):** Session-Cookie auf `secure` + `samesite` stellen; CSP von „nur gemeldet" auf „durchgesetzt" umstellen
- [ ] **Zwei Passwort-/Schlüssel-Rotationen:** ① die 3 Testpasswörter (admin, teamer1, teamer2), ② der `hash_salt` in `web/sites/default/settings.php` — beide waren im Klartext im Chat gelandet, Werte sind nirgends notiert
- [ ] **Abnahme:** 0 rote Punkte + ausprobiertes Restore + dein ausdrückliches „GO Live"

---

## 3 · Was DU entscheiden musst (4 Punkte)
1. **JSON-LD-Sichtbarkeit (IDOR-Fund):** jeder kann aktuell jeden *veröffentlichten* Artikel aus allen 5 Hubs über die JSON-LD-Adresse auslesen. Für KI-Sichtbarkeit ist das **gewünscht** (sonst kann Google/ChatGPT es nicht lesen). Vorschlag: so lassen + feste Regel „wer nicht sichtbar sein soll, bleibt unveröffentlicht". → bitte bestätigen.
2. **P14 Messung – Restfragen:** ① Google-Antworten (AI Overviews) nur als lockere Stichprobe mitnehmen? ② 5 Wiederholungen pro Frage reichen, oder 10 (doppelte Kosten)? ③ Stimmung automatisch einschätzen lassen + manuelle Stichprobe zur Kontrolle?
3. **P14 – die 15 wichtigsten deutschen/österreichischen Wettbewerber** für die Detail-Ansicht (Liste liegt vor, Vorschlag in Abschnitt 5 von `P14_WETTBEWERBER_SET.md`).
4. **P11 (wird nicht gebaut):** Wann passen wir das Versprechen in der Kundenpräsentation an? (Betrifft auch die „Beta"-Zusage in `MASTER_SPRINT.md`)

---

## 4 · Offene Produkt-Features (~55 Stück)
**Wichtig vorweg:** Keines davon ist ein Go-Live-Hindernis. Das sind Ausbau-Features. Wer alles vor Live haben will, verschiebt das Go-Live um Wochen. Meine Empfehlung: **Go-Live mit dem was da ist, Rest geplant nachziehen.**

**Score / Scorekarten (16):** F24, F26, F27, F38, F43, F45, F47, F50, F52, F53, F60, F61, F62, F64, F71, F72
**KI-Chat Oberfläche (27):** F15, F48, F51, F58, F65–F89 (Widget, Popup, History, Upload, Eingabefelder, Accordion, Footer, Overlay, Toggle …)
**Teamer-Dashboard (7):** F17, F46, F54, F55, F56, F57, F63 (Header V2)
**Produkt/Hub (3):** F12 (ProductHubMapper), F59 (Social-Links Hubseiten), F39 (Dark-Mode)
**Sonstiges (4):** F18 (Crawler-Report), F33 (Microsoft Clarity), F36 (DSGVO-Score-Report), F69 (Multi-Tool-Aktionen)
**Doku (3, ⚠️):** F28 (Readme-Neustruktur), F29 (Privacy-Policy-Test), F34 (Knowledge-Base-Artikel)

---

## 5 · Altlasten Technik & Doku
- [ ] **`MASTER_SPRINT.md` ist beschädigt:** ab ca. Zeile 490 steht ~100-mal hintereinander „F100 Chat-Support-Box" (Vervielfältigungs-Schleife). Muss aufgeräumt werden, sonst ist die Feature-Liste unbrauchbar.
- [ ] **Commit `1c39f1f7` (29.09.):** da sind `composer.lock` + `phpstan.neon` in einem „Docs"-Commit gelandet — verstößt gegen die Regel „1 Fix = 1 Commit". Rein dokumentarisch, kein technischer Schaden.
- [ ] **Drei Befunde aus Paket 1 ohne Beweis** (gemeldet, aber nicht reproduziert): PHPUnit-Einstellungen, `method_exists` im Theme, Gewichtung der 34 PHP-Dateien. Nachmessen oder streichen.

---

## 6 · Kundensachen
- [ ] **Rechtstexte:** stehen fertig, enthalten aber noch Platzhalter für Firmendaten. Ersetzen am Tag der GmbH-Gründung. Bis dahin gilt: **Closed Alpha, nur mit Login** (kein öffentliches Go-Live ohne Impressum).
- [ ] **P11-Versprechen** in der Kundenpräsentation anpassen (siehe Punkt 3.4).

---

## 7 · Fahrplan bis Go-Live
1. Paket 5 + 6 fertig auswerten (läuft)
2. Paket 7 (Betrieb/DR) durchführen — **direkt vor Live**
3. Blocker aus Abschnitt 2 erledigen (2 Sicherheits-Härtungen + 2 Rotationen)
4. Abnahme: 0 rote Punkte + ausprobiertes Restore + „GO Live"
5. Technisch live, **öffentlich erst mit GmbH** (Closed Alpha bis dahin)
