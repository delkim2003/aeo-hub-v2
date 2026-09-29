# PRE-LIVE-AUDIT-PLAN — AEO Hub V2 (Watercraft)

> **Stand:** 29.09.2026 | **Autor:** Hermes (Dirigent) | **Freigabe:** Philipp — offen
> **Ziel:** Vor Go-Live beweisen, dass das System hält, was es verspricht — mit BEWEIS pro Check, nicht mit Bauchgefühl.
> **Basis:** `MASTER_SPRINT.md` (279 ✅ / 187 ⬜ / 25 🔴 / 25 🟡) · `AUDIT_PLAN.md` (08.08., Core-Proof) · Endspiel-Gates G0–G5
> **Vorgänger:** `AUDIT_PLAN.md` = „Core works as intended" (erledigt 08.08.). Dieser Plan hier = **Vor-Live-Gesamtabnahme**.

---

## 0. AUSNAHMEZUSTAND-KLÄRUNG (vorab entschieden)

| Punkt | Entscheidung | Datum |
|-------|-------------|-------|
| **P15 Provisions-Modell** | ✅ **ENTFÄLLT** — durch das Reward-System abgedeckt (Team-Credits / Rewards / Redemptions / Rangliste, Modul `aeo_challenges`) | 29.09., Philipp |
| P11 Social-Media-Autoposting | ⬜ **OFFEN** — bauen ODER aus dem Präsentations-Versprechen nehmen → **Paket 8** | — |
| P14 Share-of-Voice | ⬜ **OFFEN** — bauen ODER nach Live → **Paket 8** | — |

---

## 1. LEITPRINZIP (unveränderlich)

```
Jeder Check bekommt:  IST-Zustand (gemessen) → SOLL (geplant) → BEWEIS (Terminal/DB/Browser)
→ Ergebnis: ✅ BESTANDEN  /  🔴 DEFEKT (mit Root-Cause)  /  🟡 OFFEN (Philipp entscheidet)
```

**Harte Regeln (aus Operating Contract + Endspiel-Pipeline):**
1. **Hermes codet NIE selbst** → alle Fixes via OpenCode (Ares = Backend, Apollo = Frontend). Nur <20-Zeilen-Deltas dürfen als `patch()` direkt.
2. **Hermes designed NIE selbst** → Design-Entscheidungen nur mit Stitch-Referenz + Philipp.
3. **Hermes testet NIE selbst** → Durchführung via **Minerva** (QA), mechanische Read-only-Checks macht Hermes selbst (Lektion 29.09.: Flash-Subagenten ruinieren sich an read_file-Loops).
4. **1 Befund = 1 Fix = 1 Commit** (Gate G1). Keine Sammel-Commits.
5. **Jede Datei MUSS vollständig überschrieben werden. Keine Diffs, keine Snippets.** (in JEDEM Build-Briefing wörtlich)
6. **Stateless Subagenten** — jeder liest seine Pfade SELBST via `read_file`. Kein Shared State, keine Zusammenfassungen im Briefing.
7. **QA-Loop:** QA (Minerva) → Philipp → Hermes → Coder. Niemand überspringt Hermes. Max. 3 Schleifen.
8. **Minerva-Veto:** Kein `[x]` ohne `✅ VERIFIZIERT` in den letzten 5 Nachrichten von Minerva. Max. 2 Retries, dann Eskalation mit Root-Cause-Analyse.
9. **Re-Audit nach Fixes:** ANDERE Perspektiven als im Vorlauf (Skill `aeohub-audit-workflow`). Bis 0 Funde.
10. **MASTER_SPRINT.md + MASTER_TODO.md nach JEDEM Schritt aktualisieren** — das Dashboard liest automatisch via `sprint.php`.

---

## 2. AUSGANGSLAGE (gemessen 29.09.2026)

| Messung | Wert | Beweis |
|---------|------|--------|
| Status-Marker in `MASTER_SPRINT.md` | 279 ✅ / 187 ⬜ / 25 🔴 / 25 🟡 | `grep -c` |
| Tabellenzeilen gesamt | 609 | `grep -c '^|'` |
| Dashboard-API zählt | **372 Items, 66 %** | `curl /dashboard/api/sprint.php` |
| **Differenz** | **≈ 125 Checks fehlen in der Anzeige** | Sektionen `### P/Q/R` (Template-Audit, Deployment, Experten-Review) |
| PHPStan `--level=5` (ohne `phpstan.neon`) | **37 errors** | Live-Lauf 29.09. |
| PHPStan-Zahl im Dashboard (Hardcode) | 139 errors (Stand 17.09.) | `pages/aeo-hub-v2.html` |
| PHPStan-Zahl in `MASTER_TODO.md` (23.09.) | 0 Fehler | Doku |
| → **Widerspruch 37 / 139 / 0** | ✅ **GEKLÄRT 29.09.** | 0 = MIT `phpstan.neon` (level 5 + phpstan-drupal + **23 dokumentierte Suppressions**, nur `web/modules/custom`) · 37 = OHNE Config (`--level=5`, modules+themes) = Drupal-Typisierungs-Grenzen (`EntityInterface`/`FormInterface`/`QueryPluginBase`/`ResponsePolicyInterface`, `property.onlyWritten`), die genau die 23 Suppressions unterdrücken · 139 = veraltet (17.09., vor den Type-Fixes `70a65455`+`f87c6d65`). **Die „0" hängt an 23 nachvollziehbaren, kommentierten Suppressions — das ist transparent gemacht.** |
| Secrets im Dashboard-HTML | 3 Klartext-Logins (Zeilen 45–46) | `grep` |
| Dashboard-Apache-Auth | ✅ Tailscale-only (`Require ip 100.64.0.0/10 …`) | `000-default.conf` |
| Drupal-Cron | ✅ heute 09:00 gelaufen | `system.cron_last` |
| `drush config:status` | ✅ „No differences" | Gate G2 grün |
| Git Working Tree | 2 modified (`composer.lock`, `phpstan.neon`) | `git status` |

---

## 3. DIE 8 PRÜFPAKETE

> **Briefing-Regel für JEDES Paket an den Subagenten:** er liest die Pfade selbst, bekommt KEINE Inhalts-Zusammenfassung, muss `✅ VERIFIZIERT` melden, und bei Bauen gilt „Jede Datei MUSS vollständig überschrieben werden. Keine Diffs, keine Snippets."

---

### 📦 PAKET 1 — Code-Qualität & Static Analysis *(Basis für alles)*
**Klärt u. a. den PHPStan-Widerspruch 37/139/0.**

| # | Check | Methode / Beweis | SOLL |
|---|-------|------------------|------|
| 1.1 | PHPStan **MIT** `phpstan.neon` + Drupal-Stubs | `vendor/bin/phpstan analyse` → Voll-Output ins Vault | 0 errors (oder Differenz erklären) |
| 1.2 | PHPStan `--level=5` ohne Config (Reproduktion 29.09.) | dito | Abweichung zu 1.1 begründen |
| 1.3 | `phpcs` Drupal-Coder Restfehler | `vendor/bin/phpcs --standard=Drupal` | 0 errors (309E/85W waren Stand 17.09.) |
| 1.4 | `composer audit` | CVE-Scan | 0 CVEs |
| 1.5 | `npm audit` | CVE-Scan (Theme/JS) | 0 CVEs |
| 1.6 | Dead Code | `aeo_theme_preprocess_*` ohne Effekt, ungenutzte Klassen | 0 |
| 1.7 | Escape-Audit | `\|raw`, `innerHTML` in Twig/JS, fehlende `\|t` | 0 Funde |
| 1.8 | SQL-Injection | nur DB-API/Entity-API, keine rohen Queries | 0 Funde |

**Wer:** Ares (Backend) · **Dauer:** ~2 h · **Gate:** G0→G3

---

### 📦 PAKET 2 — Sicherheit *(vor jedem anderen Paket außer 1)*

| # | Check | Methode | SOLL |
|---|-------|---------|------|
| 2.1 | XSS (stored + reflected) | Twig-Escape-Review + Browser-Payload | 0 |
| 2.2 | CSRF | alle POST-Forms + `chat-consent`, `live-score`, `generate-answer`, Approve/Reject | Token überall |
| 2.3 | IDOR auf NID-Endpunkte | `/api/v1/jsonld/{nid}`, `/api/v1/score/{nid}` mit fremdem Hub | 403/404 |
| 2.4 | CORS | `Access-Control-Allow-Origin` auf allen API-Routen | kein `*` mit Credentials |
| 2.5 | Rate-Limiting Login + KI-Endpunkte | Brute-Force-Simulation (sanft) | gedrosselt |
| 2.6 | Session-Security | Timeout, Fixation, Cookie-Flags (`secure`, `samesite`) | konform |
| 2.7 | Security-Header | CSP, HSTS, X-Frame-Options, Referrer-Policy | vollständig |
| 2.8 | Error-Pages 403 / 404 / 500 | Browser, je 1× | sauber, kein Stacktrace |
| 2.9 | Devel-Modul / Debug-Endpoints | `drush pm:list` + `/admin/reports/status` | aus / 403 |
| 2.10 | `settings.php` / `.env` im Git? | `git ls-files \| grep -E 'settings.php\|\.env'` + Secret-Scan | 0 Secrets im Repo |
| 2.11 | **Secrets im Dashboard** (Befund D2) | Quick-Access-Zeilen 45–46 entschärfen | siehe Abschnitt 5 |

**Wer:** Ares + Minerva · **Dauer:** ~2 h · **Gate:** G0→G3

---

### 📦 PAKET 3 — Multi-Hub & Daten-Integrität *(Kern des Produkts)*

| # | Check | Methode | SOLL |
|---|-------|---------|------|
| 3.1 | Alle 5 Hubs: Frontpage + Edit + Content | Browser je Hub | 3×200 |
| 3.2 | **Cross-Hub-Isolation** | Node Hub A → Hub B aufrufen | 403 |
| 3.3 | `field_hub_reference` Phantom-Refs | DB-Query | 0 |
| 3.4 | Verwaiste Nodes / Terms | DB-Query | 0 |
| 3.5 | `data_table` `translatable=TRUE` (Checkliste-Abweichung 22.09.) | Entity-Annotationen prüfen/korrigieren | konform |
| 3.6 | Hub-Branding greift (accent_color, Fonts, Hero) | 5 Hubs vergleichen | 5× unterscheidbar |
| 3.7 | `D15 Products nur Sub-Hubs` | default-Hub: 0 Produkte, boilies: sichtbar | korrekt |
| 3.8 | Cache-Tags `hub:{hub_id}` invalidieren | Content-Änderung → Sichtbarkeit | sofort |

**Wer:** Minerva (Browser) + Ares (DB) · **Dauer:** ~2 h

---

### 📦 PAKET 4 — Funktion & Workflow *(was der Kunde wirklich klickt)*

| # | Check | Methode | SOLL |
|---|-------|---------|------|
| 4.1 | **Teamer-Workflow** (L2–L12, 11 Punkte) | Browser als `teamer1`: Login → Blog → „Zur Überprüfung" → Admin veröffentlicht → Grenzen (darf nicht veröffentlichen / nicht fremd editieren) | 11/11 |
| 4.2 | Content CRUD + Moderation (E16, E22) | Blog/FAQ/Video/Autor anlegen→editieren→löschen | sauber |
| 4.3 | Medien-Manager Upload (E24) | Bild hochladen, alt-Text | OK |
| 4.4 | Offene Audit-Features **F5** Live-Score, **F12** ProductHubMapper, **F15** Chat-PDF-Report, **F17** Teamer-Redirect, **F18** Crawler-Report | je 1 Browser/API-Roundtrip | funktioniert ODER als ❌ melden |
| 4.5 | **Chat-Roundtrip E2E** (offen seit 30.08.) | Consent → Frage → Antwort → Log-Eintrag | vollständig |
| 4.6 | Shopify-Webhook E2E (Regression zu 10.09. `0a0004eb`) | create/update/delete + HMAC | 11/11 |
| 4.7 | Kontakt-Formular + **SMTP-E2E** (E18) | Submit → `contact_message` + Mail raus | beides |
| 4.8 | `difficulty`/`status` Widget (Nebenbefund 22.09.) | `options_select` ohne Allowed-Values → Freitext | auf Select fixen + Admin-Handbuch-Korrektur |
| 4.9 | drush-uli-Links **ohne** `/de`-Präfix (Nebenbefund 22.09.) | 1× Login-Roundtrip | landet korrekt |

**Wer:** Minerva · **Dauer:** ~3 h

---

### 📦 PAKET 5 — Frontend & Design *(Template-Audit + Stitch-Abgleich)*

| # | Check | Methode | SOLL |
|---|-------|---------|------|
| 5.1 | `### P: TEMPLATE-AUDIT` (54 Checks: P1.1–P1.11, P2.1–P2.21, P3.1–P3.12, P4.1–P4.5, P5.1–P5.5) | Playwright + `vision_analyze` | je Screenshot ins Vault |
| 5.2 | Stitch-Abgleich je Seite | Screenshot vs. Stitch-Referenz | token-konform |
| 5.3 | Mobile 320 / 768 / 1440 | Playwright-Viewports | keine Brüche |
| 5.4 | Leer-/Fehler-Zustände (11.50, E25) | 0 Produkte, 0 Blog-Posts, leere FAQ | saubere Empty-States |
| 5.5 | `E10/E12/E13/E14/E15` Hub-Felder (tagline, cta_secondary, social, Fonts, logo/favicon) | je Hub-Feld ändern → Frontpage | wirkt |
| 5.6 | `D1/D2/D3/D13` Hero, Hero-Image, Footer-Kontakt, Menü | Hub-Edit → Frontpage | wirkt |
| 5.7 | Klaro-Consent + YouTube-Opt-in + Matomo-Kopplung (E6/E7/E21) | Browser durchklicken | wie DSGVO-Matrix 08.08. |
| 5.8 | WCAG (M1–M5): Alt, Kontrast, Keyboard, Skip-Link, focus-visible | axe-core + manuell | AA |

**Wer:** Apollo (Frontend) + Vision-QA (Gate G4) · **Dauer:** ~4 h

---

### 📦 PAKET 6 — Performance & SEO/GEO *(AEO ist das Produkt)*

| # | Check | Methode | SOLL |
|---|-------|---------|------|
| 6.1 | Lighthouse je Hauptseite (Front, /produkte, /blog, /faq, Detail ×2) | Lighthouse CLI | Performance > 90 |
| 6.2 | Core Web Vitals (H4–H7) | FCP < 1,8 s · LCP < 2,5 s · CLS < 0,1 · TTI < 3,8 s | erfüllt |
| 6.3 | Bildoptimierung (H8) | WebP / lazy / srcset | konform |
| 6.4 | CSS/JS-Aggregation (H9) | ACHTUNG: Aggregation ist AN (Pitfall 23.09.) — nach CSS-Fix IMMER `drush cr` | konform |
| 6.5 | Redis Cache-Hit-Rate (H10, M14) | `redis-cli INFO` | hoch |
| 6.6 | DB-Queries pro Seite (H11) | Webprofiler/`drush` | < 50 |
| 6.7 | Page-Weight (H12) | Lighthouse | < 2 MB |
| 6.8 | OG-Image auf Produktseiten (M18) | `/produkte/[nid]` | `og:image` gesetzt |
| 6.9 | JSON-LD Validierung (8 Content-Typen) | `/jsonld`, `/jsonld/node/{nid}` + Rich-Results-Test | valide |
| 6.10 | `llms.txt` + `sitemap.xml` + `robots.txt` (F16) | curl + Hub-Isolation-Check (keine fremden Hubs drin) | korrekt |
| 6.11 | Share-of-Voice/Tracking-Readiness für AEO | Basis für P14-Entscheidung (Paket 8) | Datengrundlage da? |

**Wer:** Minerva + Tools · **Dauer:** ~3 h

---

### 📦 PAKET 7 — Betrieb, DR & Go-Live-Voraussetzungen *(unverhandelbar vor Live)*

| # | Check | Methode | SOLL |
|---|-------|---------|------|
| 7.1 | **Backup + Restore-Test** (K2–K5) | `drush sql:dump` + files-tar + Config, **Restore in Test-DB durchspielen** | wiederherstellbar |
| 7.2 | Git-Tag `alpha-v1` (K6) | vor Go-Live | gesetzt |
| 7.3 | Rollback-Plan (M11, K5) | schriftlich + 1× geprobt | vorhanden |
| 7.4 | Deployment-Befehl dokumentiert (E3) | `AEO_HUB_DEPLOYMENT_GUIDE.md` gegenprüfen | aktuell |
| 7.5 | **Matomo Site-2-URL** (offen seit 08.08.) | `matomo.settings` → echte Domain statt Platzhalter | gesetzt + Tracking-E2E |
| 7.6 | Crontab + Cron-Vollständigkeit (J8) | alle 15 min? Shopify-Sync? | konfiguriert |
| 7.7 | Trusted-Host / Hash-Salt / .htaccess / settings.php (J4/J5/J14/J15) | Review | konform |
| 7.8 | PHP-Konfig (E20): `memory_limit`, `max_execution_time` | `php -i` | ausreichend |
| 7.9 | **24h-Beobachtung** nach Live (11.59, M12) | Wer schaut? Welcher Alarmweg? | Person + Kanal definiert |
| 7.10 | Wartungsmodus-Roundtrip (M10): 503 korrekt | an → 503 mit Text, aus → 200 | sauber |
| 7.11 | Deploy/Abnahme-Rest: Multi-Hub-Test auf **Live-Server** (offen seit 30.08.) | nach 7.1–7.10 | bestanden |

**Wer:** Ares + Hermes (Briefing) + Philipp (Freigaben) · **Dauer:** ~3 h

---

### 📦 PAKET 8 — Offene PRODUKT-Entscheidungen *(Philipp, jederzeit)*

| # | Frage | Optionen | Empfehlung |
|---|-------|----------|------------|
| 8.1 | **P11 Social-Media-Autoposting** (in Präsentation versprochen, nicht gebaut) | a) bauen · b) Versprechen streichen/anpassen | **✅ ENTSCIEDEN 29.09. (Philipp): WIRD NICHT GEBAUT** → Versprechen beim Kunden anpassen; Feature-Liste (P1–P16) + **Beta-Kriterium `MASTER_SPRINT.md` Z. 470** entsprechend korrigieren |
| 8.2 | **P14 Share-of-Voice** (versprochen, nicht gebaut) | a) MVP bauen · b) nach Live · c) streichen | **✅ ENTSCIEDEN 29.09. (Philipp): WIRD GEBAUT** — harte Vorgabe: *sehr gut planen, aussagekräftig, keine Vermutungen oder Falschaussagen*. **Zwingend VOR dem Bau:** Mess-/Methodikplan (reproduzierbare Proben, definierte Metrik, dokumentierte Grenzen) |
| 8.3 | Rechtstexte/Impressum (Watercraft-WAITING 134/63) | JETZT (Rosenberger) oder GmbH abwarten | **✅ ENTSCIEDEN 29.09. (Philipp): „GmbH abwarten"** → kein öffentliches Go-Live ohne Impressum mit GmbH-Firmendaten (TMG §5) → bis zur GmbH **Closed Alpha mit Login-Pflicht**. Bestehende Texte (Commit `4908f7a9`, 29.08.) bleiben liegen, werden mit der GmbH überarbeitet |
| 8.4 | Dashboard-Secrets (Befund D2) | a) Logins raus (Empfehlung) · b) bewusst behalten | **✅ a) ERLEDIGT 29.09.** (Commit `5c4a9dd`) |
| 8.5 | Dashboard-Fixes D1–D6 (Befunde Abschnitt 5) | a) alle · b) nur D1+D2 · c) keiner | **✅ a) ERLEDIGT 29.09.** (Commits `5c4a9dd` + `2c9cc38`; D4 um `invoice.php`/`carp24.php` ergänzt — mein erster Fix war zu eng) |

---

## 4. REIHENFOLGE & DURCHLAUF

```
1. Paket 1 (Code)  ──► 2. Paket 2 (Security)      = technische Basis, kein Go-Live ohne
3. Paket 3 (Multi-Hub) ──► 4. Paket 4 (Funktion) = Produktkern
5. Paket 5 (Frontend)  ──► 6. Paket 6 (Performance)
7. Paket 7 (Betrieb/DR)                             = zwingend direkt vor Live
8. Paket 8                                          = parallel, sobald Philipp antwortet
```

**Gate-Regel:** Paket 1–2 bauen dürfen nur, wenn `bash scripts/qa-gate.sh` grün ist. Jeder Fix läuft durch G0→G1→G2→G3 (+G4 bei Design, +G5 am Paket-Ende = 3-Subagenten-Re-Audit mit ANDEREN Perspektiven).

**Schleifen-Regel:** Bei 🔴 → Fix-Briefing an Ares/Apollo → Re-Audit → bis 0 Funde. Max. 3 Schleifen pro Paket, dann Eskalation mit Root-Cause an Philipp.

---

## 5. BEKANNTE FUNDE (Dashboard-Check 29.09.) — hier festgehalten, Fixes in Paket 8

| # | Schwere | Fund | Beweis | Fix-Vorschlag |
|---|---------|------|--------|---------------|
| **D1** | 🔴 | **Parser-Bug `sprint.php`: ≈ 125 Checks fehlen** (Sektionen `### P/Q/R` — Template-Audit, Deployment, Experten-Review). Fortschritt wird als **66 %** gezeigt statt real niedriger | API zählt 372 Items; `MASTER_SPRINT.md` hat 609 Tabellenzeilen | `sprint.php`: `## 🛡️ SICHERHEITS-PROTOKOLL` setzt `$current=null` → `###`-Sektionen ohne `##`-Parent werden nie eingesammelt (Zeilen 51/57). Fix: Sektionen ohne Parent als eigene Phase führen (~12 Zeilen) |
| **D2** | 🔴 | **3 Klartext-Logins im Dashboard-HTML** (Zeilen 45–46: `admin`, `teamer1`, `teamer2`) | `grep -noE '(admin\|teamer[0-9]) / …'` | raus aus dem HTML, Zugänge ins Vault/Vaultwarden. Apache ist Tailscale-only ✅ — aber „0 Secrets" auf derselben Seite stimmt dann nicht |
| **D3** | 🟡 | PHPStan-Zahl **139** im Dashboard ist Hardcode vom 17.09. — Live heute **37 errors** (ohne Config), Doku behauptet **0** | 3 Messwerte im Widerspruch | Paket 1 klärt; dann Dashboard-Text dynamisch oder Stand datieren |
| **D4** | 🟡 | `Access-Control-Allow-Origin: *` in `api/sprint.php` (Zeile 10) | Datei | entfernen (Dashboard läuft same-origin) |
| **D5** | 🟡 | Hartcodierte Stats: `hubs => 5`, `audits => 3`, `hours => '10 Phasen'` | `sprint.php` Zeilen 141–142 | aus `MASTER_SPRINT.md` lesen oder als `n/a` |
| **D6** | ⚪ | Scorecard-Parsing tot: sucht `SCORECARD` in `MASTER_SPRINT.md` — existiert nicht | `sprint.php` 121–131 | toten Code entfernen ODER Scorecard-Sektion anlegen |

**Positiv (geprüft, hält):** `shared.css` + `shared.js` + `sidebar.js` geladen ✅ · `esc()` bei Task-IDs/-Namen ✅ · alle 8 Doku-Links zeigen auf existierende Vault-Dateien ✅ · Apache `Require ip 100.64.0.0/10` (Tailscale-only) ✅ · Viewport-Meta ✅ · Dark-Mode-Toggle ✅ · `app-sidebar` (kein 717px-Header) ✅

---

## 6. GO-LIVE-ABNAHME (Checkliste — alle Häkchen oder kein Live)

- [ ] Pakete 1–7 mit **0 🔴**
- [ ] Jeder 🟡 hat eine dokumentierte **Philipp-Entscheidung**
- [ ] Backup + **durchgespielter** Restore grün
- [ ] Git-Tag `alpha-v1` + Rollback-Plan geprobt
- [ ] Matomo Site-2-URL gesetzt + Tracking-E2E
- [ ] 24h-Beobachtung: Person + Alarmweg definiert
- [ ] Wartungsmodus-Roundtrip sauber (503)
- [ ] Dashboard-Funde D1–D6 erledigt oder als „bewusst offen" abgenickt
- [ ] **Philipp sagt ausdrücklich „GO Live"**

---

## 7. ANSCHLÜSSE NACH LIVE (nicht Teil dieses Plans)

- Phase 13: P11/P14 falls gewünscht (Paket 8)
- Q1–Q7 Deployment-Pipeline (Git-Flow, Staging, CI/CD) — eigener Plan
- Monitoring/Alerting (Q4) + 24h-Beobachtung ausrollen
- `sites/default/files` (19 MB) ins Backup (WAITING 156)
