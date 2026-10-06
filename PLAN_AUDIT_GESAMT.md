# PLAN_AUDIT_GESAMT — AEO Hub V2
Stand: 05.10.2026 · Gültig für DEV (100.93.250.103:8088) + PROD (www94.world4you.com) · www + tackle + boilies

## 0. Grundlagen — welche Skills regeln dieses Audit
- **`aeohub-audit-workflow`** = DAS speziell gebaute Audit-Verfahren (maßgeblich): Schema Schritt 1–6 (unveränderlich) + fertige Audit-Playbooks
- **`aeo-hub-endgame-pipeline`** = G0–G5-Gates für JEDE Änderung/Fix (qa-gate.sh, smoke-routes.sh)
- **`code-quality-tools`** (gesammelte Werkzeuge) = PHPStan + phpcs + phpcbf — PFLICHT seit 17.09.2026
- **`drupal-audit-methodology`** = Zusatz-Referenzen, falls ein Playbook tiefer muss
- Prinzip: **Audit ≠ Fix** — Fixes erst nach Philipps Freigabe je Runde.

## 1. Das Schema (unveränderlich — gilt für JEDE Runde)
```
SCHRITT 1 — AUDIT: 3 Subagenten, 3 VERSCHIEDENE Perspektiven
SCHRITT 2 — VALIDIERUNG: alle 🔴-Funde via Terminal gegenchecken (kein False-Positive-Glaube)
SCHRITT 3 — FIX: SEQUENTIELL. 1 Fix = 1 Commit = 1 Verify (php -l → drush cr → curl)
SCHRITT 4 — RE-AUDIT: 2–3 Subagenten, ANDERE Perspektiven als Schritt 1
SCHRITT 5 — REPEAT: noch Funde? → zurück zu Schritt 3
SCHRITT 6 — ✅ erst bei 0 Funde → VERDICT: PROCEED / PAUSE / ESCALATE + Konfidenz + SINGLE-BEST-ACTION
```
Pro Schritt:
- **PHPStan-Gate:** kein Build ohne `phpstan analyse web/modules/custom --level=5` + `phpcs --standard=Drupal,DrupalPractice` (Auto-fix: `phpcbf`)
- **Endgame-Gates pro Fix:** G0 (Tree sauber + php -l) → G1 (1 Fix = 1 Commit, `drush cex` nach `cim`) → G2 (drush cr + config:status) → G3 (Smoke-Routen); G4 Vision bei Design; G5 3-Subagenten-Re-Audit bei Meilenstein
- Beweis-Standard: JEDE Behauptung mit curl-Output / Screenshot / DB-Read
- Subagent-Berichte sind Selbstberichte → jeden Fund gegen Code/DB/Live gegenchecken

## 2. Ständige Messregeln (aus realen Fehlern — DEV + PROD)
- **md5-Abgleich BEIDER Seiten ZUERST** (`parity_check.sh`) — Code-Divergenz ist die häufigste Pseudo-Ursache (Lektion 203/PATCH-011)
- PROD-Messung nur mit ULI-Session; **403 anonym = Beta-Gate = by Design**
- IMMER `curl -L` (301 → leerer Body = Messartefakt)
- Verdacht ≠ Beweis: Messartefakte (Browser-Cache, 301, lazy-load, Output-Maske `https://***@graph`) VOR jedem Bugfix ausschließen
- Zahlen nicht glauben: gegen Codebasis zählen (2 Gegenproben)
- QA/Re-Audits = unabhängige Subagenten (Minerva-Paradigma): „Hermes testet nie selbst"
- Stitch = Design-Quelle: Screens 1:1, Vision-Abnahme gegen Stitch-Referenz (Klaro-Modal vorher schließen)
- Secrets nie in argv/Output/Chat; Temp-Dateien shred nach Gebrauch

## 3. Runden-Plan (Schritt für Schritt)

### Runde 0 — TOOLING + ENVIRONMENT (Phase-0-Environment-Regel: fehlende Infra = 🔴-Fund!)
- [ ] PHPStan-Set installieren (DEV): `composer require --dev phpstan/phpstan mglaman/phpstan-drupal drupal/coder`
- [ ] `phpstan.neon` anlegen (level=5, Pfade `web/modules/custom` + Theme-PHP)
- [ ] Baseline-Lauf: PHPStan + phpcs → Funde als Baseline protokollieren (Referenzwert für alle Folge-Builds)
- [ ] `scripts/qa-gate.sh` + `scripts/smoke-routes.sh` vorhanden + lauffähig (G0–G3)
- [ ] DEV↔PROD Voll-Parität: `parity_check.sh` (letzter Lauf 05.10.: 479↔479, 5 Divergenzen → PATCH-011)
- [ ] Präsentations-Abgleich: Kundenversprechen (PDF/Angebot) als Anforderungsquelle bereitlegen
- **DoD:** Tools grün, Baseline-Report steht, Parität bestätigt

### Runde 1 — ARCHITEKTUR (ARCHITECTURE-INTEGRITY-AUDIT, 7 Punkte) + SPRINT-CLAIM-VERIFICATION
- Perspektiven: (1) Config/Services/DI · (2) DB/Entity/Schema · (3) Claims-vs-Code (MASTER_SPRINT ✅ → Code)
- Inhalt: Entity vs DB, Services/DI, Cache, Config, DB-Tabellen, Hooks/Whitelist, Routing-Konflikte, **Multi-Hub-Isolation** (Views host-blind, Internal-Page-Cache pro Host)
- **DoD:** Fundliste 🔴/🟠/🟡 + VERDICT

### Runde 2 — FEATURES (MEGA-FEATURE-AUDIT, 14 Features) + V2-FEATURE-GAP-ANALYSIS
- Perspektiven: (1) Feature-Code · (2) Live-Verifikation · (3) Kundenwert/Promise
- Inhalt: 14 Features einzeln (Source → drush ev → curl → Cleanup), V1→V2 Parity, PRÄSENTATION-LIVE-FEATURE-ABGLEICH (Promise-vs-Code)
- **DoD:** Feature-Matrix ✅/🟡/❌ + Aufwandsschätzung + VERDICT

### Runde 3 — DATEN (P9 DATENINTEGRITÄTS-FIX-AUDIT, 10 Punkte)
- Perspektiven: (1) Daten/DB · (2) Storage/Mapping · (3) Import/Export-Wege
- Inhalt: Revisions-Parität (5+ Tabellen!), Last-Installed-Snapshot (203-Lektion: `installFieldStorageDefinition()`, nie Roh-SQL), Field-Storage-UUID, Pathauto-Keys, `node__`-Tabellen vs Config
- **DoD:** VERDICT

### Runde 4 — FRONTEND (P5 FRONTEND-ENDPOINTS-AUDIT + V2-FRONTEND-LIVE-RE-AUDIT)
- Perspektiven: (1) Routes/Endpoints · (2) Live-vs-DEV · (3) Sprach-Präfix /de/ + Multi-Hub
- Inhalt: alle Endpunkte × 3 Hubs (www/tackle/boilies), Live-vs-Dev-Diskrepanz, Templates/SDC vs Stitch
- **DoD:** VERDICT

### Runde 5 — GATE-2 USABILITY + SEO/GEO (14 Checks: A = Usability 4, B = SEO/GEO 10)
- VORHER: PRÄSENTATIONS-ABGLEICH (Phase 0 vor jedem Kunden-Audit!)
- Perspektiven: (1) anonyme Kund:in · (2) Redakteur · (3) SEO/GEO-Crawler
- Vision-Abnahme PFLICHT (Playwright-Screenshot + vision_analyze)
- **DoD:** Urteil KUNDENREADY / HALB / NICHT READY + VERDICT

### Runde 6 — LLM BUSINESS-REPORT QUALITY (5-Dimensionen-Solo)
- Output-Qualität · Prompt-Design · Fallback-Qualität · Cache-Verifikation (Dual-Call + Timing) · Business-Wert-Gap
- **DoD:** VERDICT

### Runde 7 — DOKUMENTATION (DOKUMENTATIONS-AUDIT R1→R2→R3)
- R1 3 Agenten · R2 3 Agenten ANDERE Schwerpunkte · R3 nur Verifikation; Multi-Source-Consolidation (Alte ARCHIVIEREN, nie löschen)
- **DoD:** Doku = Wahrheit + VERDICT

## 4. Fix-Phase (nach Freigabe je Runde)
- Schema Schritt 3–5: sequentiell, **1 Fix = 1 Commit = 1 Verify**
- PHPStan + phpcs Gate vor JEDEM Commit; komplexe Builds via OpenCode (Briefing ≤ 2,5 KB)
- Endgame-Gates G0–G5 je Änderungstyp (Fix = G0–G3, Template/Feature = +G4, Meilenstein = +G5)
- Nach 3–4 Fixes: Stand-Zusammenfassung (Philipp-Regel)
- Re-Audit mit ANDEREN Perspektiven bis **0 Funde**

## 5. Hinweis „Punkte (1–10)"
Das Schema gilt „für ALLE Punkte (1–10)". Im Skill namentlich ausgeführt: **P5** (Frontend-Endpoints), **P9** (Datenintegrität). Falls eine kanonische 10-Punkte-Liste existiert (Ticket/Checkliste): herzeigen, Mapping 1:1 auf die Runden ergänze ich.

## 6. Empfehlung
Start mit **Runde 0** — ohne Tooling-Baseline (PHPStan/phpcs) und bestätigte DEV↔PROD-Parität hat jedes spätere Audit keine statische Grundlage und läuft Gefahr, Code-Divergenzen als Bugs zu melden.
