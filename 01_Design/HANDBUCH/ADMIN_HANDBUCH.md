# 🎛️ ADMIN-HANDBUCH — AEO Hub V2 Watercraft

> **Version:** 1.0 (08.08.2026) · **System:** Drupal 11 · **URL:** http://100.93.250.103 (Produktion: watercraft.einfach-online.dev)
> **Zielgruppe:** Administrator, Content-Editor, Influencer (Teamer)
> **Grundlage:** Großes Audit Phase A+B+C (08.08.2026) — alle beschriebenen Funktionen live verifiziert

---

## 📑 INHALT

1. [Login & Rollen](#1-login--rollen)
2. [Toolbar & Navigation](#2-toolbar--navigation)
3. [AEO Dashboard (Übersicht)](#3-aeo-dashboard-übersicht)
4. [Inhalte verwalten (Content)](#4-inhalte-verwalten-content)
5. [Inhalte bearbeiten (Node-Edit)](#5-inhalte-bearbeiten-node-edit)
6. [Hubs verwalten (Multi-Hub)](#6-hubs-verwalten-multi-hub)
7. [KI-Chat & Analytics](#7-ki-chat--analytics)
8. [Crawler-Report](#8-crawler-report)
9. [PDF-Report](#9-pdf-report)
10. [Teamer-Dashboard](#10-teamer-dashboard)
11. [Konfiguration (AEO-Hub-Settings)](#11-konfiguration-aeo-hub-settings)
12. [Fehlerbehebung](#12-fehlerbehebung)

---

## 1. LOGIN & ROLLEN

| Rolle | Benutzer | Rechte |
|-------|----------|--------|
| **Administrator** | admin | Vollzugriff + Publish + Konfiguration |
| **Content-Editor** | teamer1 | Inhalte bearbeiten, KEIN Publish |
| **Influencer (Teamer)** | teamer2 | Blog-Erstellung → automatisch zum Teamer-Dashboard |

**Login:** `/de/user/login` → Benutzername + Passwort → Anmelden.

![Login](screens/front-login.png)

**Wichtig:**
- Nach Login erscheint die schwarze **Drupal-Toolbar** oben (siehe Abschnitt 2)
- Content-Editor (teamer1): darf Inhalte anlegen/bearbeiten, aber nicht veröffentlichen — Änderungen bleiben **Entwurf**
- Influencer (teamer2): wird nach Login automatisch zum **Teamer-Dashboard** (/admin/teamer) geleitet

---

## 2. TOOLBAR & NAVIGATION

![Toolbar](screens/admin-toolbar.png)

Die schwarze Drupal-Toolbar nach Login bietet:
- **Verwalten** — Admin-Menü (Inhalt, Struktur, Design, Erweitern, Konfiguration, Benutzer, Berichte, Hilfe)
- **Bearbeiten** — aktuelle Seite direkt editieren
- **Ankündigungen** — Drupal-News
- **Devel-Modul** — Entwickler-Tools (nur Admin)

**Schnellzugriff auf wichtige Bereiche:**
| Bereich | Pfad |
|---------|------|
| AEO Dashboard | `/admin/aeo/dashboard` |
| Inhalte (alle) | `/admin/content` |
| Crawler-Report | `/admin/reports/aeo-crawlers` |
| AEO-Hub-Konfiguration | `/admin/config/aeo-hub` |
| Teamer-Dashboard | `/admin/teamer` |

---

## 3. AEO DASHBOARD (ÜBERSICHT)

**Pfad:** `/admin/aeo/dashboard` (nach Login)

![Admin Dashboard](screens/admin-dashboard.png)

Das AEO-Dashboard ist die **Zentrale** für alle Optimierungs-Kennzahlen:

### 3.1 Übersicht (Content-Status)
| Kennzahl | Bedeutung |
|----------|-----------|
| Total | Gesamtzahl aller Inhalte (Nodes) |
| Published | Veröffentlichte Inhalte |
| Needs Review | Inhalte mit Review-Bedarf |
| Draft | Entwürfe (noch nicht veröffentlicht) |

### 3.2 Score-Verteilung
| Ampelfarbe | Score | Bedeutung |
|------------|-------|-----------|
| 🟢 Grün | ≥ 70 | Gut optimiert für KI-Suche |
| 🟡 Gelb | 40–69 | Mittelmäßig, Verbesserung möglich |
| 🔴 Rot | < 40 | Schlecht, Handlungsbedarf |

Der **Ø Score** zeigt den Gesamtdurchschnitt (z.B. 50,7).

### 3.3 Crawler-Aktivität
Zeigt Requests von KI-Crawlern (GPTBot, PerplexityBot etc.):
- Total Requests · JSON-LD · llms.txt · Sitemap · Days Tracked · Daily Average

### 3.4 KI-Chat-Analyse (30 Tage)
| KPI | Bedeutung |
|-----|-----------|
| Total Requests | Anzahl Chat-Anfragen |
| Response Rate | % erfolgreich beantwortet |
| Ø Response-Länge | Durchschnittliche Antwortlänge in Zeichen |
| Tokens / Kosten | Verbrauchte Tokens + geschätzte Kosten (€) |

Zusätzlich aufklappbar: **Daily Requests**, **Top Questions**, **Knowledge Gaps**, **Business Report**.

### 3.5 Neueste Inhalte
Tabelle der letzten Inhalte mit technischer Readiness:
- ✅ JSON-LD · ✅ Answer · ✅ llms.txt · ✅ Sitemap

**Aktion:** Über den **„PDF generieren"**-Button lässt sich ein Report erstellen (siehe Abschnitt 9).

---

## 4. INHALTE VERWALTEN (CONTENT)

**Pfad:** `/admin/content`

![Content-Übersicht](screens/admin-content.png)

### Content-Typen (10)
| Typ | Zweck | Wichtige Felder |
|-----|--------|-----------------|
| **blog** | Blog-Artikel | field_faq_items (Paragraphs), field_autor_reference, field_image, field_tags |
| **product** | Produkte (Shopify-Sync) | 13× field_shopify_*, field_category_chip, field_hub_reference |
| **autor** | Autoren | 6× field_autor_social_*, field_autor_bio, field_autor_image |
| **faq** | FAQ-Einträge | field_aeo_answer, field_aeo_score |
| **video** | Videos | field_video_media, field_faq_items |
| **article/page/event/howto/localbusiness** | Standard-Inhalte | Standard-Felder |

**Aktionen:** Filter nach Typ/Status · Neuen Inhalt anlegen · Bearbeiten · Löschen · Veröffentlichen/Zurückziehen (je nach Rolle)

**⚠️ Hub-Zuordnung:** Jeder Inhalt hat ein `field_hub_reference` — Inhalte werden dem jeweiligen Hub (default/boilies/tackle/bekleidung) zugeordnet und sind **nur dort sichtbar** (Hub-Isolation).

---

## 5. INHALTE BEARBEITEN (NODE-EDIT)

**Pfad:** `/node/[id]/edit` oder „Bearbeiten" in Toolbar

![Node bearbeiten](screens/admin-node-edit.png)

**Hinweis:** Der Screenshot oben zeigt das Standard-Bearbeitungsformular. Die wichtigsten Felder pro Typ:

### Blog-Artikel
- **Titel** — Artikelüberschrift (wird als H1 + JSON-LD headline)
- **Body** — Inhalt (WYSIWYG)
- **field_image** — Titelbild (mit Alt-Text)
- **field_tags** — Kategorien (Chips: ANGELTIPPS, KÖDER, TACKLE, TECHNIK)
- **field_autor_reference** — Autor auswählen
- **field_aeo_answer** — Kurzantwort (für KI-Suche, "Answer First")
- **field_hub_reference** — Hub-Zuordnung
- **field_og_image** — Social-Share-Bild (optional)

### Produkt
- **field_shopify_*** — Shopify-Synced Felder (Preis, Bild, Beschreibung)
- **field_category_chip** — Kategorie-Chip
- **field_hub_reference** — Hub

**Speichern:** „Speichern" (bleibt Entwurf) oder „Speichern und veröffentlichen" (nur Admin)

---

## 6. HUBS VERWALTEN (MULTI-HUB)

**Pfad:** `/admin/structure/hub` (Struktur → Hub)

Die 4 Hubs:
| Hub | Zweck | Content |
|-----|-------|---------|
| **default** (Base) | Haupt-Hub, Blog | 4 blog |
| **boilies** | Köder-Produkte | 2 product |
| **tackle** | Tackle-Produkte | 2 product |
| **bekleidung** | Bekleidung | 0 (vorbereitet) |

**Hub-Einstellungen pro Entity:**
- **hub_id** — technischer Schlüssel (z.B. `boilies`)
- **hub_name** — Anzeigename
- **accent_color / Fonts** — Design-Tokens (pro Hub überschreibbar)
- **logo_path / favicon_path** — Branding
- **hero_title / hero_subtitle / tagline** — Hero-Inhalte
- **cta_label / cta_url** — Call-to-Action
- **field_og_image** — Social-Image
- **social_links** — Footer-Social (Facebook, Instagram, YouTube)

**⚠️ Wichtig:** Produkte sind NUR auf Sub-Hubs sichtbar. Der Base-Hub (default) zeigt **keine Produkte** — das ist gewollte Hub-Isolation (Produkt-Detail am Base-Hub = 403).

---

## 7. KI-CHAT & ANALYTICS

### Chat-Settings
**Pfad:** `/admin/config/aeo-hub/chat`

![Chat-Settings](screens/admin-chat-settings.png)

Einstellungen für den KI-Chat:
- **DeepSeek API-Key** — für LLM-Antworten (aus .env, nie im Handbuch!)
- **Budget/Tokens** — Limits pro Session
- **Consent-Pflicht** — DSGVO (Chat nur nach Einwilligung)

### Chat-Verhalten (vom Nutzer gesehen)
1. Nutzer klickt „KI-Chat öffnen" (schwebender Button unten rechts)
2. Chat-Panel öffnet sich mit Consent-Checkbox + Datenschutz-Link
3. Nach Zustimmung: Frage eingeben → Antwort vom LLM
4. **Ohne Consent:** Antwort verweigert (`consent_required`)

![Chat-Widget](screens/front-chat-widget.png)

### Analytics
- Chat-Daten landen in `aeo_chat_log` (Tabelle)
- Im Dashboard unter „KI-Chat-Analyse (30 Tage)" einsehbar

---

## 8. CRAWLER-REPORT

**Pfad:** `/admin/reports/aeo-crawlers`

![Crawler-Report](screens/admin-crawler.png)

Zeigt Aktivität von KI-Crawlern:
- **Total Requests** — Summe aller Crawler-Zugriffe
- **JSON-LD / llms.txt / Sitemap** — welche Endpoints die Crawler abrufen
- **Days Tracked** — Beobachtungszeitraum
- **Daily Average** — Ø Anfragen pro Tag

**Tipp:** Wenn hier lange 0 steht, prüfen ob die Crawler die Seite überhaupt finden (robots.txt erlaubt alles, llms.txt verlinkt).

---

## 9. PDF-REPORT

**Pfad:** `/admin/aeo/chat-report/pdf-form`

![PDF-Report-Form](screens/admin-pdf-form.png)

1. Zeitraum wählen (z.B. letzte 30 Tage)
2. **„PDF generieren"** klicken
3. PDF wird erstellt (Chat-Analyse, Top-Fragen, Knowledge Gaps)

**Tipp:** Auch direkt im Dashboard über den „PDF generieren"-Button erreichbar.

---

## 10. TEAMER-DASHBOARD

**Pfad:** `/admin/teamer` (nur Influencer-Rolle)

![Teamer-Dashboard](screens/admin-teamer.png)

- Influencer (teamer2) wird nach Login **automatisch hierher** geleitet
- Vereinfachte Oberfläche für Content-Erstellung (Blog)
- Kein Zugriff auf volle Admin-Bereiche

**Hinweis:** Der automatische Redirect funktioniert nur für die **influencer**-Rolle (nicht für content_editor/admin).

---

## 11. KONFIGURATION (AEO-HUB-SETTINGS)

**Pfad:** `/admin/config/aeo-hub`

![AEO-Hub-Settings](screens/admin-settings.png)

| Bereich | Einstellung |
|---------|-------------|
| **Allgemein** | Site-Name, Slogan, Kontakt |
| **Chat** | DeepSeek-Key, Budget, Consent |
| **Shopify** | API-Key/Secret (für Produkt-Import), Shop-Domain |
| **SEO/GEO** | JSON-LD-Optionen, llms.txt, Sitemap |

**⚠️ Sicherheit:** API-Keys werden aus der `.env`-Datei geladen (nie in der UI speichern, nie im Handbuch dokumentieren).

---

## 12. FEHLERBEHEBUNG

| Problem | Lösung |
|---------|--------|
| **Produkt-Detail 403 am Base-Hub** | Gewollte Hub-Isolation — Produkt auf Sub-Hub aufrufen |
| **Inhalt unsichtbar** | Hub-Zuordnung prüfen (field_hub_reference) — Node 47 „carp24" war Phantom-Hub, jetzt auf default |
| **Cache zeigt alte Version** | Cache leeren: `/admin/config/development/performance` → „Cache löschen" (oder drush cr) |
| **Chat antwortet nicht** | Consent fehlt → Browser-Cookies löschen, Consent neu geben. API-Key prüfen |
| **Crawler 0 Requests** | robots.txt + llms.txt prüfen, Seite in Google Search Console einreichen |
| **Konfiguration nicht synchron** | `drush cim` (Config-Import) — nach Deploy nötig |

---

## ✅ VERIFIKATION (Stand Audit 08.08.)

Alle in diesem Handbuch beschriebenen Funktionen wurden im **Großen Audit (Phase A+B+C)** live verifiziert:
- 23 Services ladbar · 7 Hooks aktiv · 34 Routen-Pfade korrekt
- 0 Phantom-Hub-Refs · Redis aktiv · SMTP/Cron/Queue funktional
- 21 SDCs konsistent · Design-Tokens 100% Stitch-konform
- Kontakt-Formular speichert (10 DB-Einträge) · Chat-Widget öffnet · JSON-LD valid

**Ergebnis: CORE WORKS AS INTENDED ✅**
