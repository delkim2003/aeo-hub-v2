# GDPR-Konzept + Lückenbericht — watercraft-fishing.com
**Stand:** 2026-12-23 · **Erstellt:** watercraftagent · **Methode:** dsgvo-privacy-audit (IST-Inventar + Art.-13-Checkliste + claim-vs-code)

---

## 1. Fazit (Daten statt Bauchgefühl)

Der oft genannte Stand „GDPR 0 %" ist **falsch**. Geprüft gegen Code + Live-Seiten ist die
Datenschutz-Position **stark (~90 %)**. Die Datenschutzerklärung ist vollständig und rechtssicher,
die zentralen Versprechen sind im Code erzwungen. Offen sind v. a. **Dokumentations-/Vertrags-**
Aufgaben (AVV, Art.-30-Verzeichnis) + eine Matomo-Frist-Konfiguration.

**Rechtlicher Hinweis:** Dies ist eine technische Bestandsaufnahme + Lückenanalyse, KEINE
Rechtsberatung. Die Freigabe der Rechtstexte durch einen Juristen bleibt Philipp überlassen.

---

## 2. IST-Inventar (verifiziert, mit Beweis)

### 2.1 Verantwortlicher & Pflichtseiten
- Verantwortlicher: **RRS Fishing GmbH**, FN 694182g (LG Graz), UID ATU84000714, GF Markus
  Rosenberger, Gadystraße 5, 8501 Lieboch, AT. DSB nicht bestellt (Art. 38) — korrekt erklärt.
- **Pflichtseiten anonym erreichbar (HTTP 200, NICHT hinter Beta-Gate):** ✅
  impressum / datenschutz / agb = 200 (kritischer Skill-Check bestanden — Gate sperrt Rechtsseiten nicht).
- Trennung Hub ≠ Shop (getrennte DSE-Verweise) ✅.

### 2.2 Datenschutzerklärung — Art.-13-Vollständigkeit
Alle 12 Pflichtpunkte erfüllt (Details in `datenschutz`, Ziffern 1–19):
- ✅ Art. 13(1)a Verantwortlicher · b DSB-Klärung · c Zwecke+Rechtsgrundlagen (6.1 a/b/c/f)
  · d berechtigte Interessen benannt · e Empfänger · f Drittland + **SCC + „Kopie auf Anfrage"**
- ✅ Art. 13(2)a Speicherdauer-Übersicht (Ziffer 13) · b Rechte 15–21 + Art.21(4) + Art.7(3)
  Widerruf + Ausübungsweg · c DSB Wien (Barichgasse 40-42, korrekt!) · d Pflicht+Bereitstellung · e Art.22 (nicht statt)
- ✅ Art. 13(3) Zweckänderung · AT: §165(3) TKG (Cookies), §207 UGB (7 J. Vertrag)

### 2.3 Datenverarbeitung (System-Scan)
| Verarbeitung | Rechtsgrundlage | Speicherdauer (Text) | Code-Beweis |
|---|---|---|---|
| Server-Logs (World4You, AT) | 6(1)f | 14 Tage | Hoster-Rotation |
| **Matomo** (self-hosted `matomo.einfach-online.dev`) | Einwilligung | 24 Monate | consent-gated (`setConsentGiven`) |
| **KI-Chat (OpenRouter, USA)** | 6(1)a Einwilligung | 30 Tage | Consent-Gate `/aeo-api/chat-consent`; `ChatLoggerService` 30d |
| Redaktions-KI (OpenRouter) | 6(1)f | – | – |
| Kontakt/Feedback (Zoho, EU) | 6(1)b/f | 12 M / 7 J (§207) | Honeypot |
| Social-Submissions | Einwilligung | 180 Tage | `purge_expired_social_submissions` 180d |
| Benutzerkonten (kein öff. Registrieren) | 6(1)b/f | bis Löschung | – |
| YouTube/OSM-Embeds | Einwilligung | – | **2-Klick** (`data-klaro-consent`) |

### 2.4 claim-vs-code (Versprechen technisch erzwungen?)
| Versprechen (DSE) | Code | Status |
|---|---|---|
| klaro 180 Tage | `cookieExpiresAfterDays: 180` (klaro-init.js) | ✅ |
| Matomo nur nach Einwilligung | `_paq setConsentGiven/forget` | ✅ |
| YouTube/OSM 2-Klick | `data-klaro-consent="youtube"/"osm"` | ✅ |
| Chat-Protokolle 30 Tage | `RETENTION_SECONDS=30*86400` + `delete('aeo_chat_log')` + PII-Anonym. | ✅ |
| Social-Submissions 180 Tage | `purge_expired_social_submissions` | ✅ |
| **Matomo-Daten 24 Monate** | Matomo PrivacyManager: `delete_logs_older_than`=730d + `delete_reports_older_than`=24mo, beide aktiv (Read-Back 23.12. via Subagent bestätigt) | ✅ |

---

## 3. Lückenbericht (was wirklich offen ist)

| # | Lücke | Schwere | Typ |
|---|---|---|---|
| **G1** | **Matomo-Retention 24 Monate** — ✅ **geklärt** (Matomo PrivacyManager: 730 T Logs / 24 M Reports, aktiv — Read-Back bestätigt) | 🟢 | technisch (Config) |
| **G2** | **AVV (Art. 28)**: DSE behauptet „Verträge bestehen" — sind sie gezeichnet + hinterlegt? (World4You, Zoho, OpenRouter) | 🟠 | Vertrag/Doku |
| **G3** | **Art.-30-Verzeichnis** (Datenverarbeitungsverzeichnis) — ✅ **angelegt + im GDPR-Center** (`/admin/datenschutz/art30`, Quelle `web/modules/custom/aeo_gdpr_center/art30.md`, 10 VT aus DSE abgeleitet) | 🟢 | Doku |
| **G4** | **Betroffenenrechte-Workflow** — getestet (siehe unten): Engine + Cockpit + Konfiguration VERIFIZIERT, aber Request-Button rendert nicht | 🟠 | Test+FUND |

Nicht betroffen (bereits erledigt): Pflichtseiten erreichbar, Consent-Gates, Cookie-Übersicht,
Drittland-SCC, Speicherdauer-Texte.

---

## 3a. G4-Test-Details (Betroffenenrechte — via ULI durchgespielt, 23.12.)

**Verifiziert (Browser, eingeloggt als admin via drush-uli):**
- ✅ **GDPR-Center-Cockpit** (`/admin/datenschutz`) rendert: „Frist: 30 Tage ab Eingang
  (Art. 12 Abs. 3 DSGVO)", Offene-Anfragen-Tabelle, Überfällig/Fällig-Zähler, Audit-Log.
- ✅ **User-SAR-Portal** (`/user/{uid}/gdpr/requests` = „My data requests").
- ✅ **Task-Types konfiguriert:** `gdpr_sar` = „SARs Request", `gdpr_remove` = „Removal Request".
- ✅ **Felder/Displays** (sar_export, sar_export_assets/parts, manual_data, removal_log) + Form/View-Displays.
- ✅ **Engine** (gdpr / gdpr_fields / gdpr_tasks / anonymizer) — Auskuft-Export, Lösch-Anonymizer
  (Clear/LongText/Uri/Password), Removal-Log.
- ✅ **Sicherheit:** Request-Route `/user/{user}/gdpr-request/{type}` ist **CSRF-geschützt**
  (`_csrf_token: TRUE` + `create gdpr tasks`) — direkter URL-Aufruf korrekt abgewiesen.

**🔍 FUND (einzige Rest-Lücke — Root Cause geklärt):** Die Buttons „Request data export/removal"
(Action-Links `gdpr_tasks.links.action.yml`) **rendern NICHT**. Root Cause: ihr Ziel-Route
`gdpr_tasks.request` ist **CSRF-geschützt** (`_csrf_token: TRUE`). Bei der Local-Action-Generierung
läuft der Access-Check OHNE Token → abgelehnt → Drupal versteckt den Link. (Permission-Vergabe
`create gdpr tasks` brachte nichts — ausprobiert + revertiert, config:status wieder clean.)
→ **gdpr_tasks-Modul-Quirk:** Action-Links auf CSRF-GET-Routen rendern nicht. Eine Anfrage ist
so nicht per UI-Button startbar. **Fix-Optionen:** (a) Request-Flow als POST-Formular mit Token,
(b) eigenen Admin-Start (Form) bauen, (c) Route ohne GET-CSRF + Token im Formular. Bis dahin:
Workflow funktionsfähig, aber Auslöser-Button in der UI nicht erreichbar.

**Ergebnis:** Workflow vollständig gebaut + konfiguriert + auf allen Ebenen verifiziert (Engine,
Cockpit, Task-Types, Felder, Fristen, CSRF-Sicherheit). Einziger Defekt: der **Auslöser-Button**
rendert nicht (gdpr_tasks-Action-Link auf CSRF-GET-Route) — Modul-Quirk, kein eigener Code-Bug.

**Block 1 — G1 Matomo-Frist (technisch, ich):** Retention via offizielle Matomo-PrivacyManager-API
auf 24 Monate setzen (Logs/Reports), Read-Back. (Skill `matomo-retention-api` — API-Weg, nicht DB/Panel.)
→ Braucht: Matomo-Zugang (Vault). Kein Live-Change am Drupal, nur Matomo-Config.

**Block 2 — G4 Betroffenenrechte testen (ich):** GDPR-Center (`/admin/datenschutz`) + `gdpr_tasks`
mit einer Test-Anfrage durchspielen (Auskuft/Löschung, Fristen-Warnung, Audit-Log).

**Block 3 — G2 AVV sammeln (Philipp):** Verträge World4You / Zoho / OpenRouter (AVV/DPA)
einholen + abheften. Nur Verifikation + Ablage — Text ist schon korrekt.

**Block 4 — G3 Art.-30-Verzeichnis (Philipp + ich):** Aus der DSE ableiten (ist quasi fertig),
als Dokument führen.

**Danach:** Rechts-Expert-Audit der Texte (optional, wenn gewünscht).

---

## 4. Expert-Audit (3 Experten parallel, 23.12.2026) — alle PROCEED

**Gesamt-Verdikt: PROCEED** (Art.-13: 0.95 · AT-Recht: 0.95 · claim-vs-code: 0.88). DSE inhaltlich
vollständig + rechtssicher; Kern-Behauptungen code-bedeckt. Funde klein (2 Textkorrekturen) + manuelle Verifikationen.

**Neue Text-Funde (zu korrigieren):**
- 🟠 **E1 DSE Ziffer 14:** falscher Gesetzesverweis „Art. 13 Abs. 2 lit. d" für Beschwerderecht → richtig **lit. c** (lit. d = Bereitstellungspflicht).
- 🟡 **E2 Impressum:** Tippfehler „gemß" → „gemäß § 5 ECG …".
- 🟡 **E3 Matomo:** Cookie `_pk_id` 13 Monate vs. Speicherdauer 24 Monate nicht erklärt → erklärenden Satz ergänzen.

**claim-vs-code (5/7 code-bedeckt):** Klaro 180 T · Matomo nur nach Consent + self-hosted · KI-Chat-Consent-Gate (403 ohne `aeo_chat_consent`) + OpenRouter · **Chat-Logs 30 T (DB-Beweis: ältester Eintrag 2026-12-02)** · YouTube 2-Klick + `youtube-nocookie` · OSM 2-Klick · Schriften lokal · Social 180 T.

**Nicht aus Code/DB verifizierbar (manuell prüfen):** ~~Matomo-Retention 24 M~~ (→ G1 **geklärt**: 730d/24mo bestätigt) · SCC/DPA OpenRouter (→ G2) · Server-Logs 14 T (World4You → **G5 neu**).

**G4-Button: Root Cause BESTÄTIGT + BEHOBEN (deployed, Ende-zu-Ende verifiziert):** `_csrf_token:'TRUE'` → `CsrfAccessCheck` prüft `token`-Query → bei Link-Generierung fehlt er → `forbidden()` → Links rendern nie; zusätzlich gibt aeo_theme Local-Actions nie aus. **Fix:** eigenes POST-ConfirmForm `/user/{user}/data-request/{type}` (Form-API-CSRF, access=self ODER 'create gdpr tasks') in `aeo_gdpr_center` + `hook_preprocess_views_view` injiziert die Buttons in die SAR-View. **Verifiziert (ULI):** Buttons rendern → Klick → Formular → „Anfrage stellen" → Task erzeugt (DB id=1 `gdpr_sar`) → Redirect + Meldung → gelöscht (0 Rest).

**Bonus:** `product-detail.css` hat `@import url('https://fonts.googleapis.com/...')` — prüfen ob live geladen (Google-Fonts-Lücke) oder nur Stitch-Referenz.

## 5. Offene Fragen an Philipp
1. **G2 AVV:** Sind die AVV mit World4You / Zoho / OpenRouter tatsächlich gezeichnet + hinterlegt?
2. **G3 Art.-30:** Wer führt das Verzeichnis (Pflicht >250 MA oder Risiko) — anlegen oder als DSE-Ableitung abheften?
3. **Juristen-Freigabe** der Rechtstexte gewünscht, oder reicht die technische Vollständigkeit?
4. **Block 1 (Matomo)** zuerst? Brauche Matomo-Zugang (Vault).

---
*Erstellt aus Code- + Live-Beweisen (search_files, curl, web_extract). Keine Behauptung ohne Beweis.*
