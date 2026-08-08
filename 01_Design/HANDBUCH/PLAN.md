# PLAN — Admin- & User-Handbuch AEO Hub V2 Watercraft (08.08.2026)

> **Ziel:** Zwei vollständige Handbücher mit Screenshots — jedes Feature geklärt, keine Lücken.
> **Ablage:** `01_Design/HANDBUCH/` im Projekt

---

## 📚 Ziel-Dokumente

| Datei | Zielgruppe | Inhalt |
|-------|-----------|--------|
| `01_Design/HANDBUCH/ADMIN_HANDBUCH.md` | Admin + Content-Editor + Influencer | Login, Dashboard, Content-Pflege (Blog/FAQ/Videos/Autoren/Produkte), Hubs, Chat, Crawler, PDF-Report, Teamer-Dashboard |
| `01_Design/HANDBUCH/USER_HANDBUCH.md` | Endnutzer (Frontend) | Navigation, Blog-Filter, Produkte, FAQ, Videos, Kontakt, KI-Chat, Consent |

---

## 🎭 ROLLEN (aus Drupal)

| Rolle | User | Rechte | Relevanz |
|-------|------|--------|----------|
| administrator | admin / AdminTest2026! | Alles + Publish | Admin-Handbuch |
| content_editor | teamer1 / Teamertest2026! | Inhalte bearbeiten, kein Publish | Admin-Handbuch (eingeschränkt) |
| influencer | teamer2 / Teamertest2026! | Blog-Erstellung → Teamer-Dashboard | Admin-Handbuch (Teamer) |
| anonymous | — | Frontend lesen, Kontakt, Chat mit Consent | User-Handbuch |

---

## 📸 SCREENSHOT-MATRIX (alle Features, mit Beweis)

### Frontend (User-Handbuch) — ohne Login
| # | Seite/Feature | URL | Screenshot-Datei |
|---|---------------|-----|------------------|
| S1 | Startseite (Hero, Feature, Blog, Instagram) | /de | `screens/front-startseite.png` |
| S2 | Consent-Banner (Cookie-Dialog) | /de (Banner) | `screens/front-consent-banner.png` |
| S3 | Blog-Übersicht + Filter-Chips | /de/blog | `screens/front-blog.png` |
| S4 | Blog-Artikel (Detail) | /de/blog/[slug] | `screens/front-blog-detail.png` |
| S5 | Produkte-Bereiche (3 Karten) | /de/produkte | `screens/front-produkte.png` |
| S6 | Produkt-Liste (alle) | /de/produkte/alle | `screens/front-produkte-alle.png` |
| S7 | FAQ + Akkordeon | /de/faq | `screens/front-faq.png` |
| S8 | Videos-Übersicht | /de/videos | `screens/front-videos.png` |
| S9 | Autoren | /de/autoren | `screens/front-autoren.png` |
| S10 | Kontakt-Formular | /de/contact | `screens/front-kontakt.png` |
| S11 | KI-Chat-Widget (geöffnet, mit Consent) | /de/blog (Widget) | `screens/front-chat-widget.png` |
| S12 | Login-Seite | /de/user/login | `screens/front-login.png` |

### Admin (Admin-Handbuch) — Login als admin
| # | Seite/Feature | URL | Screenshot-Datei |
|---|---------------|-----|------------------|
| S13 | Admin-Dashboard (Publish/Crawler/Hub/Chat) | /admin/aeo/dashboard | `screens/admin-dashboard.png` |
| S14 | Crawler-Report | /admin/reports/aeo-crawlers | `screens/admin-crawler.png` |
| S15 | AEO-Hub-Settings | /admin/config/aeo-hub | `screens/admin-settings.png` |
| S16 | Chat-Settings | /admin/config/aeo-hub/chat | `screens/admin-chat-settings.png` |
| S17 | Chat-PDF-Report-Form | /admin/aeo/chat-report/pdf-form | `screens/admin-pdf-form.png` |
| S18 | Content-Übersicht (Blog-Nodes) | /admin/content | `screens/admin-content.png` |
| S19 | Node bearbeiten (Blog-Formular) | /node/[id]/edit | `screens/admin-node-edit.png` |
| S20 | Hub-Entity bearbeiten (default) | /admin/structure/hub | `screens/admin-hub-edit.png` |
| S21 | Teamer-Dashboard (als influencer) | /admin/teamer | `screens/admin-teamer.png` |
| S22 | Werkzeugleiste (Toolbar) | nach Login | `screens/admin-toolbar.png` |

---

## 🏗️ ARBEITSSCHRITTE

1. **Screenshots sammeln** — Browser (browser_navigate + browser_vision → Screenshot-Pfad) für Frontend; Login als admin für Admin-Seiten (via drush uli One-Time-Login). Jede Screenshot-Datei in `screens/` ablegen.
2. **Feature-Erklärungen verifizieren** — Jedes Feature gegen Live prüfen (curl/browser), korrekte Feldnamen, echte Menü-Pfade. KEINE erfundenen Screens.
3. **ADMIN_HANDBUCH.md schreiben** — Struktur nach Feature-Gruppen: Login → Dashboard → Content-Arten → Hubs → Chat/Analytics → Crawler → PDF → Teamer. Pro Feature: Zweck, Schritte, Screenshot, Tipps.
4. **USER_HANDBUCH.md schreiben** — Für Endnutzer: Navigation, jede Seite, KI-Chat mit Consent, Kontakt. Einfache Sprache, Screenshots.
5. **QA-Cross-Check** — Jede Screenshot-Referenz existiert, jeder Menü-Pfad stimmt, keine Platzhalter.
6. **Commit + MASTER_TODO** — F20 (Admin-Handbuch) abhaken.

---

## ⚠️ REGELN

- Screenshots = ECHTE Browser-Aufnahmen (browser_vision), keine Platzhalter/Stock
- Jede Feature-Erklärung gegen Live verifiziert (Routen, Feldnamen, Buttons)
- Admin-Zugang via `drush uli` (One-Time-Login), keine Passwörter im Handbuch
- Handbuch in deutscher Sprache (Zielgruppe: Philipp + Kunden-Team)
- Ziel: F20 „Admin-Handbuch" in Feature-Matrix auf ✅
