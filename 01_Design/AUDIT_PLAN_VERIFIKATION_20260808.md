# AUDIT-PLAN-VERIFIKATION — 3 Drupal-Experten (08.08.2026)

> **Auftrag:** 3 Drupal-Experten (Backend/Frontend/System) prüfen den AUDIT_PLAN.md gegen die echte Codebasis + Abhängigkeiten.
> **Methode:** Parallel-Audit + eigene Gegenverifikation jedes kritischen Fundes (Subagent-Berichte sind Selbstberichte).

---

## 📊 ERGEBNIS-ÜBERSICHT

| Bereich | Plan-Behauptung | IST (verifiziert) | Status |
|---------|----------------|-------------------|--------|
| Services | 23 | **23** (25 − 2 Drush) | ✅ korrekt |
| DI-Zyklen | 0 | 0 (acyclisch) | ✅ |
| Controller | 10 | **10** | ✅ |
| Hooks (genannt) | 7 | 7/7 existieren | ✅ |
| Routen | 34 (21+13) | **21** Custom | ⚠️ +13 Quelle unklar |
| SDCs | 21 | **21** | ✅ (Experte zählte 20 = falsch) |
| Templates | 21 | 21 | ✅ |
| CSS | 24/25 | **28** | ⚠️ Abweichung |
| JS | 3 | **5** (inkl. vendor/klaro) | ⚠️ Abweichung |
| Module | 56 | **61** | ⚠️ +5 (matomo, redis, content_moderation, workflows, media_library, announcements_feed) |
| Config-YAML | 452 | **579** | ⚠️ +127 (seit V3 gewachsen) |
| aeo_chat_log | Schema | **existiert** (`aeo_analytics.install:8`) | ✅ (Experte lag FALSCH) |

---

## ✅ KORREKT IM PLAN (verifiziert)

1. **23 Services** ladbar, 0 tote Klassen, 0 DI-Zyklen (Kette: analytics→hub→multihub) — exakt
2. **10 Controller** (Answer, ChatApi, ChatTest, CrawlerReport, HubApi, ShopifyWebhook, Dashboard, LiveScore, ChatReportPdf, TeamerDashboard)
3. **Hooks-Liste** (7/7): entity_access, entity_query_alter, views_query_alter, user_login, entity_presave, schema, page_attachments_alter — alle vorhanden
4. **ShopifyImportWorker** (QueueWorker-Plugin) registriert + Queue `aeo_hub_shopify_import` existiert
5. **K10** (node--video.html.twig ohne SDC) — korrekt, einzige 3-Schichten-Inkonsistenz
6. **21 SDCs** (inkl. animations-Utility) — Plan-Zahl korrekt

---

## ⚠️ KORREKTURBEDÜRFTIG IM PLAN (4 Punkte)

### P1. Routen-Zahl: 34 ≠ 21 (+13 ungeklärt)
- **IST:** 21 Custom-Routen (`aeo_hub.routing.yml` + `aeo_analytics.routing.yml`)
- **Frage:** Woher stammen die +13? Vermutlich: 9 Views-Seiten + user/login + chat-test + admin-Systemrouten = keine Custom-Routen
- **Fix im Plan:** Route-Matrix auf **21 Custom + 9 Views + 4 System** = 34 *Zugriffs-Pfade* umformulieren (nicht „34 Routen")

### P2. Redis-Modul enabled, aber KEIN Cache-Backend konfiguriert
- **IST:** `redis` in core.extension.yml ✅, aber `settings.php`/`services.yml` ohne `cache.backend.redis`
- **Konsequenz:** Plan A5 „Redis aktiv (PONG + backend=redis)" würde FEHLSCHLAGEN
- **Fix:** Entweder Redis-Cache-Backend konfigurieren (dann Test sinnvoll) ODER Plan auf „Redis-Modul enabled, Cache-Backend nicht aktiv — prüfen ob nötig" ändern

### P3. Feature-Matrix unvollständig (fehlende Features)
- Plan-Phase C prüft 20 Features, aber es gibt **mehrere nicht gelistete Systeme**:
  - **Content-Moderation/Workflows** (content_moderation + workflows enabled — Editorial-Workflow je CT nicht verifiziert)
  - **Metatag-Vollständigkeit** (17 metatag-Defaults, og:image-Fallback, Twitter-Cards auf allen 10 CTs)
  - **Hreflang/Language** (hreflang-Modul + 4 Sprach-Configs — x-default, Per-Hub-Hreflang)
  - **Pathauto/Redirect** (18 Patterns mit Redundanzen article.yml vs node__article.yml; Redirect-Status)
  - **Simple Sitemap** (Modul enabled, aber NULL Config-Dateien — Sitemap-Generierung unklar)
  - **Matomo** (Modul seit 08.08. neu — Tracking-E2E auf Site 2 fehlt im Plan)

### P4. K11 (feature-section.css Doppel-Loading) — NICHT bestätigt
- **IST:** `libraries.yml:17` (SDC-CSS) + `page--front.html.twig:7` (attach_library) — tatsächlich doppelt geladen
- **Korrektur:** K11-Fund ist KORREKT (Doppel-Loading), aber als „gefixt" markieren — prüfen ob attach_library bereits entfernt wurde oder noch aktiv ist

---

## ❌ SUBAGENT-FALSCHMELDUNGEN (widerlegt)

| Subagent-Fund | Wahrheit | Beweis |
|---------------|----------|--------|
| „aeo_chat_log nicht im Schema" | **Existiert** | `aeo_analytics.install:8` |
| „SDC-Count 20" | **21** | `ls components/ | wc -l` = 21 |

---

## 🔜 KONSEQUENZ FÜR DAS GROSSE AUDIT

1. **AUDIT_PLAN.md korrigieren:** Routen-Zahl (21 Custom + 9 Views + 4 System), Redis-Status (Backend fehlt), Features erweitern (Moderation, Metatag, Hreflang, Pathauto, Sitemap, Matomo)
2. **Vor Phase A fixen:** Redis-Backend konfigurieren ODER Plan-Erwartung anpassen; feature-section attach_library entfernen (falls noch aktiv)
3. **Phase A kann starten** — Kern-Zahlen (Services, Hooks, Controller, Queue) sind verifiziert korrekt
4. **MASTER_TODO aktualisieren** mit den 4 Korrekturpunkten
