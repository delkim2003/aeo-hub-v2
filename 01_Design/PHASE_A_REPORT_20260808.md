# PHASE A — BACKEND-PROOF REPORT (08.08.2026)

> **Auftrag:** AUDIT_PLAN Phase A — „Core works as intended" beweisen (3 Drupal-Experten parallel + eigene Gegenverifikation)
> **Projekt:** aeo-hub-v2 · Base: http://100.93.250.103 · Redis aktiv (Predis)

---

## 🎯 GESAMTERGEBNIS: WORK AS INTENDED ✅ (2 Funde, 1 gefixt)

**A1 Services/DI: WORK AS INTENDED** · **A2 Hooks: WORK AS INTENDED** · **A3 Routen: WORK AS INTENDED** · **A4 Daten: WORK AS INTENDED** · **A5 Integrationen: WORK AS INTENDED**

---

## A1 — SERVICES + DI (23 Services) ✅

| Prüfung | Ergebnis | Beweis |
|---------|----------|--------|
| Alle 23 Drupal-Services ladbar | ✅ 23/23 | `drush php:eval hasService()` |
| Interface-Aliase | ✅ 5/5 | |
| Drush-Commands (2) | ✅ via `drush list` (nicht im Drupal-Container — erwartet) | aeo:map-products, aeo:score-bulk, aeo:sync |
| 0 tote Klassen | ✅ 25/25 Dateien existieren | Dateisystem-Scan |
| 0 DI-Zyklen | ✅ acyclisch (analytics→hub→multihub) | DFS-Analyse |

## A2 — HOOKS (7/7) ✅

| Hook | Datei:Zeile | Live-Test |
|------|-------------|-----------|
| hook_entity_access (Hub-Isolation) | `aeo_multihub.module:670` | Node boilies → default = **403** ✅ |
| hook_entity_query_alter | `aeo_multihub.module:201` | Frontpage-Filter via field_hub_reference ✅ |
| hook_views_query_alter | `aeo_multihub.module:602` | Blog zeigt nur default+NOHUB ✅ |
| hook_user_login (Teamer-Redirect) | `aeo_analytics.module:66` | Influencer→Dashboard ✅ |
| hook_entity_presave (Score) | `aeo_analytics.module:79` | 11 blog+1 faq+1 video haben Scores ✅ |
| hook_schema | `aeo_hub.install:13` + `aeo_analytics.install:7` | aeo_llm_tracker (2) + aeo_chat_log (25) ✅ |
| hook_page_attachments_alter | `aeo_multihub.module:578` | Generator-Meta entfernt ✅ |

## A3 — ROUTEN-MATRIX (35 Pfade) ✅ (1 Fix umgesetzt)

| Gruppe | Ergebnis |
|--------|----------|
| SEO (jsonld, llms.txt, sitemap, robots) | 4/4 ✅ 200 + valider Inhalt |
| API (chat, consent, live-score, generate-answer, webhook) | 11/12 ✅ korrekt (405/403/400) |
| Frontend (10 Seiten) | 10/10 ✅ 200 |
| Admin (8 Pfade) | 8/8 ✅ 403 geschützt |
| 404-Check | ✅ echte 404, keine Lecks |

**🔴 Defekt gefunden + GEFIXT (`41bc175c`):**
- **GET /aeo-api/chat-consent → 200** (Route deklariert POST-only, aber `csrfOrAnonymousAccess` gibt für anonyme User `allowed()` VOR der Method-Prüfung → GET setzte Consent-Flag)
- **Fix:** Method-Check im Controller (`isMethod('POST')` → 405)
- **Verifiziert:** GET → 405 ✅, POST → 200 ✅, Gates GRÜN

## A4 — DATEN-INTEGRITÄT ✅

| Prüfung | Ergebnis |
|---------|----------|
| Phantom-Hub-Refs | **0** (B1 carp24-Fix bestätigt) |
| Content-Zuordnung | default: 4 blog · boilies: 2 product · tackle: 2 product · bekleidung: 0 (leer, ok) |
| Verwaiste Nodes | 0 |

## A5 — INTEGRATIONEN ✅

| System | Status |
|--------|--------|
| Queue `aeo_hub_shopify_import` + ShopifyImportWorker | ✅ existiert, 0 Items |
| Redis Cache-Backend | ✅ **aktiv** (Predis, 297 Keys) — heute konfiguriert (`b61fe485`) |
| SMTP Zoho | ✅ smtp.zoho.eu:465 |
| Cron (system.cron_last) | ✅ frisch |

---

## ⚠️ KOSMETISCHE ANMERKUNG (kein Defekt)

- **D1:** Hub-Tabelle hat KEIN `subdomain`-Feld in DESCRIBE-Ausgabe — Subagent meldete „subdomain NULL" als Konfig-Defekt, aber das Feld existiert nicht im Schema (Base-Hub-Konzept nutzt Subdomain-Konfig anders). Kein Handlungsbedarf ohne Feature-Request.
- **Interface-Alias** für ShopifyImportService fehlt (Service ist konkret injiziert) — kosmetisch.

---

## 📊 PHASE-A-SCORECARD

| Bereich | Status |
|---------|--------|
| A1 Services/DI | ✅ WORK AS INTENDED |
| A2 Hooks | ✅ WORK AS INTENDED |
| A3 Routen | ✅ WORK AS INTENDED (1 Defekt gefixt) |
| A4 Daten | ✅ WORK AS INTENDED |
| A5 Integrationen | ✅ WORK AS INTENDED |

**→ Phase A BESTANDEN. Nächster Schritt: Phase B (Frontend-Proof).**
