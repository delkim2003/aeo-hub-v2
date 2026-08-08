# AUDIT-PLAN — AEO Hub V2 Watercraft (GROSSES FRONTEND- + BACKEND-AUDIT)

> Stand: 08.08.2026 (aktualisiert nach 3-Experten-Verifikation — siehe `AUDIT_PLAN_VERIFIKATION_20260808.md`)
> Basis: BESTANDSAUFNAHME V3 + 3-Spezialisten-Abgleich (deleg_5875e48b) + 3-Drupal-Experten-Check (deleg_18061b99)
> Ziel: **„Core works as intended" BEWEISEN** — nicht nur Fehler finden, sondern für jedes
> Systemteil den Nachweis liefern, dass es wie geplant funktioniert.

## 🎯 LEITPRINZIP

```
Jeder Prüfbereich bekommt:  IST-Zustand (gemessen) → SOLL (geplant) → BEWEIS (Terminal/DB/Browser)
→ Ergebnis: WORK AS INTENDED ✅ ODER DEFEKT 🔴 (mit Root-Cause)
```

## ✅ VERIFIZIERTE ZAHLEN (08.08., 3 Drupal-Experten + Gegen-Check)

| Bereich | Zahl | Verifiziert |
|---------|------|-------------|
| Services | **23** (+2 Drush) | ✅ 0 tote, 0 Zyklen |
| Controller | **10** | ✅ exakt |
| Hooks | 7 geplant + 12 weitere aktiv | ✅ alle existieren |
| Routen | **21 Custom** + 9 Views + 4 System = **34 Zugriffs-Pfade** | ✅ (Plan: „34 Routen" = Summe) |
| SDCs | **21** | ✅ |
| Templates | 21 | ✅ |
| CSS | **28** (nicht 24/25) | ✅ korrigiert |
| JS | **5** (inkl. vendor/klaro) | ✅ korrigiert |
| Module | **61** (nicht 56) | ✅ korrigiert (+matomo, redis, content_moderation, workflows, media_library, announcements_feed) |
| Config-YAML | **579** (nicht 452) | ✅ korrigiert |

## 🛑 VORSTUFE: 2 BLOCKER FIXEN (bevor Proof-Tests starten)

| Blocker | Befund | Fix |
|---------|--------|-----|
| **B1: carp24 Phantom-Hub** | Node 47 (Blog) referenziert Hub `carp24` der nicht existiert → Node unsichtbar | ✅ **GEFIXT** (07.08.): auf `default` umgehängt |
| **B2: shopify_api_secrets NOT SET** | default hat Domain aber kein Secret; 3 Hubs leer → Webhook-HMAC = 500 | ⏸️ Aufgeschoben (Webhook-E2E auf öffentlichem Server) |

## ✅ VORBEREITETE FIXES (08.08., durch Gates)

| Fix | Commit | Status |
|-----|--------|--------|
| K11: feature-section attach_library entfernt (Doppel-Loading) | `1c755a7f` | ✅ GATES GRÜN |
| Redis Cache-Backend aktiviert (Predis) — war nur Modul ohne Backend | `b61fe485` | ✅ Cache-Backend=Redis, 297 Keys |
| smoke-routes.sh curl -L (Redirect-Follow) — Routen liefern 301 → 200 | `1c755a7f` | ✅ 8/8 Routen OK |

## 📋 PHASE A — BACKEND-PROOF (3 Experten parallel)

### A1: Services + DI-Graph (23 Services)
| Prüfung | Methode | Beweis |
|---------|---------|--------|
| Alle 23 Services registriert & ladbar | `drush php:eval "hasService()"` pro Service | 23× bool(true) |
| Keine toten Services | services.yml ↔ src/ Klassen-Abgleich | 0 nicht-existierende Klassen |
| Keine Zyklen | DI-Graph-Analyse | 0 Zyklen |

### A2: Hooks + Architektur (K4-Funde)
| Prüfung | Methode | Beweis |
|---------|---------|--------|
| hook_entity_access Hub-Isolation | Node außerhalb Hub → 403 | curl-Check |
| hook_entity_query_alter + views_query_alter | Views filtern nach Hub | 23 Views geprüft |
| hook_user_login Teamer-Redirect | Login als teamer1 → /admin/teamer | Browser |
| hook_entity_presave Score | Node-Save → field_aeo_score persistiert | DB-Check |
| hook_schema Tabellen | aeo_llm_tracker + aeo_chat_log existieren | sql:query |

### A3: Routen (21+13) — HTTP-Status-Matrix
| Gruppe | Methode | Soll |
|--------|---------|------|
| SEO (jsonld, llms, sitemap, robots) | curl | 200 + valider Inhalt |
| API (chat, consent, live-score, generate-answer, webhook) | curl + Payload | 200/400 korrekt |
| Admin (dashboard, crawler, pdf, settings) | Browser (Login admin) | 200 |
| Frontend (9 Seiten) | smoke-routes.sh | alle 200/403 |

### A4: Daten-Integrität
| Prüfung | Methode | Beweis |
|---------|---------|--------|
| Alle field_hub_reference zeigen auf existierende Hubs | DB-Query | 0 Phantom-Refs (nach B1-Fix) |
| Content-Zuordnung korrekt | pro Hub Produkt/Blog-Count | 4 Hubs korrekt |
| Keine verwaisten Nodes | DB-Check | 0 |

### A5: Integrationen (Queue, Redis, SMTP, Cron)
| Prüfung | Methode | Beweis |
|---------|---------|--------|
| ShopifyImportWorker registriert | `drush queue:list` + Plugin-Check | Worker gefunden |
| Webhook→Queue→Import→Mapper Kette | Mock-Payload durchspielen | Node entsteht + Hub korrekt |
| Redis aktiv | redis-cli PING + Drupal-Cache-Backend | PONG + backend=redis |
| SMTP sendet | drush mail:test | Mail versendet |
| Cron läuft | system.cron_last frisch | ≤24h |

## 📋 PHASE B — FRONTEND-PROOF (3 Experten parallel)

### B1: SDC-Konsistenz (21 SDCs)
| Prüfung | Methode | Beweis |
|---------|---------|--------|
| Alle SDCs includiert (keine toten) | grep `include 'aeo_theme:` in allen twig | 20/20 genutzt |
| 3-Schichten-Prinzip in ALLEN Templates | node--video.html.twig fixen (K10) → check | 21/21 |
| feature-section.css nicht doppelt (K11) | attach_library entfernen | 1× geladen |
| JSON-Schema-Props + include-only | Code-Review | 20/20 |

### B2: Visuell gegen Stitch (9 Seiten, Desktop+Mobile)
| Prüfung | Methode | Beweis |
|---------|---------|--------|
| Jede Seite = Stitch-Referenz | Playwright + vision_analyze | Screenshot-Vergleich |
| Header/Footer konsistent | alle Seiten | gleich |
| Typo-Hierarchie (80/48/24) | getComputedStyle | token-konform |
| Mobile (560/851/1280 Breakpoints) | Responsive-Modus | keine Brüche |

### B3: Funktionstests
| Prüfung | Methode | Beweis |
|---------|---------|--------|
| Kontakt-Formular speichert | Browser-Submit + DB | contact_message Eintrag |
| Login/Logout + Toolbar | Browser | 200 + Sichtbar |
| Chat-Widget öffnet | Browser | Widget erscheint |
| Blog/FAQ/Videos Filter | Browser | filtert korrekt |
| /produkte Karten + Links | Browser | 3 Karten, Links OK |

## 📋 PHASE C — GESAMT-REPORT

| Output | Inhalt |
|--------|--------|
| Feature-Matrix | 20+ Features: Feature → Beweis → Status (✅ WORK AS INTENDED / 🔴 DEFEKT) |
| Service-Matrix | 23 Services: ladbar + Funktion |
| Route-Matrix | 34 Zugriffs-Pfade (21 Custom + 9 Views + 4 System): HTTP-Status |
| SDC-Matrix | 21 SDCs: includiert + visuell |
| Blocker-Report | B1/B2 + Rest-Funde priorisiert |
| **Abschluss-Statement** | „Core works as intended" mit Beweisliste ODER offene Punkte |

### ZUSÄTZLICHE SYSTEME (08.08. — im Plan ergänzt, vorher fehlend)
| System | Prüfung |
|--------|---------|
| **Content-Moderation/Workflows** | Editorial-Workflow pro CT verifizieren (content_moderation + workflows enabled) |
| **Metatag-Vollständigkeit** | 17 metatag-Defaults: og:image-Fallback + Twitter-Cards auf allen 10 CTs |
| **Hreflang/Language** | x-default, Per-Hub-Hreflang-Mappings (4 Sprach-Configs) |
| **Pathauto/Redirect** | 18 Patterns (Redundanz article.yml vs node__article.yml), Redirect-Status |
| **Simple Sitemap** | Modul enabled aber NULL Config-Dateien — Sitemap-Generierung prüfen |
| **Matomo** | Modul neu (08.08.): Tracking-E2E auf Site 2 (consent=1, IP anonym) |
| **Redis** | ✅ aktiviert (08.08.): Cache-Backend=Redis, Predis, 297 Keys |

## 🔁 RE-AUDIT-ZYKLUS (nach Fixes)
- Jeder Fix → Gate G0-G5 → Re-Audit (andere Experten-Perspektiven) → bis 0 Funde
- MASTER_TODO-Update nach jedem Schritt

## ⏱️ REIHENFOLGE
1. **Vorstufe**: B1 (carp24) + B2 (Secrets) fixen — 2 Commits durch Gates
2. **Phase A**: Backend-Proof (3 Experten) → Report
3. **Phase B**: Frontend-Proof (3 Experten) → Report
4. **Phase C**: Konsolidierung → Feature-Matrix + Abschluss-Statement
5. Fix-Zyklus für alle 🔴 → Re-Audit bis GRÜN
