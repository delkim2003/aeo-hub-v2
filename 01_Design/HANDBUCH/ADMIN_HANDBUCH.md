# 🎛️ ADMIN-HANDBUCH — AEO Hub V2 Watercraft (KOMPLETT)

> **Version:** 2.0 (08.08.2026) · **System:** Drupal 11 · **URL:** http://100.93.250.103 (Produktion: watercraft.einfach-online.dev)
> **Zielgruppe:** **Administrator (Philipp)** — alle Einstellungen, alle Bereiche, inkl. Drupal-Systemthemen (Watchdog, Cron, Cache, Rollen)
> **Grundlage:** Großes Audit Phase A+B+C (08.08.2026) — alle Funktionen live verifiziert · Systemdaten (Rollen, Permissions, Felder, Views, SDCs) direkt aus Drupal abgefragt

---

## 📑 INHALT

**Teil A — Tägliche Verwaltung**
1. [Login & Rollen](#1-login--rollen)
2. [Toolbar & Navigation](#2-toolbar--navigation)
3. [AEO Dashboard](#3-aeo-dashboard)
4. [Inhalte verwalten (Content)](#4-inhalte-verwalten-content)
5. [Inhalte bearbeiten (Node-Edit)](#5-inhalte-bearbeiten-node-edit)
6. [Workflow: Entwurf → Review → Veröffentlichen](#6-workflow-entwurf--review--veröffentlichen)
7. [Content-Typen & alle Felder](#7-content-typen--alle-felder)

**Teil B — Struktur & Konfiguration**
8. [Hubs verwalten (Multi-Hub)](#8-hubs-verwalten-multi-hub)
9. [Taxonomie (Kategorien/Tags)](#9-taxonomie-kategorien-tags)
10. [Menü verwalten](#10-menü-verwalten)
11. [Views (Listen & Filter)](#11-views-listen--filter)

**Teil C — KI-Chat & Analytics**
12. [KI-Chat-Konfiguration](#12-ki-chat-konfiguration)
13. [Chat-Analyse & PDF-Report](#13-chat-analyse--pdf-report)
14. [Crawler-Report](#14-crawler-report)

**Teil D — Drupal-System (wichtig!)**
15. [Watchdog (Logs/Fehler)](#15-watchdog-logstfehler)
16. [Cron (Automatische Tasks)](#16-cron-automatische-tasks)
17. [Cache leeren](#17-cache-leeren)
18. [Rollen & Berechtigungen](#18-rollen--berechtigungen)
19. [Benutzer verwalten](#19-benutzer-verwalten)
20. [Konfiguration importieren/exportieren](#20-konfiguration-importierenexportieren)
21. [Wartungsmodus](#21-wartungsmodus)
22. [Fehlerbehebung](#22-fehlerbehebung)

---

# TEIL A — TÄGLICHE VERWALTUNG

## 1. LOGIN & ROLLEN

**Login:** `/de/user/login` → Benutzername + Passwort → Anmelden.

![Login](screens/vp-login.png)

### Rollen (aus Drupal verifiziert)
| Rolle | ID | Rechte |
|-------|-----|--------|
| **Administrator** | administrator | Alles: publish, Konfiguration, Benutzer, Module |
| **Redakteur** | content_editor | Blog/FAQ/Videos/Autoren/Artikel anlegen + eigene bearbeiten, KEIN Publish |
| **Influencer** | influencer | Blog + FAQ anlegen, eigene bearbeiten, KEIN Publish, Teamer-Dashboard |
| **Angemeldeter Benutzer** | authenticated | Basis-Rechte |
| **Gast** | anonymous | Nur Frontend lesen, Kontakt, Chat mit Consent |

### Rollen-Permissions (Detail — verifiziert)
| Berechtigung | Redakteur | Influencer |
|--------------|-----------|------------|
| Blog anlegen | ✅ | ✅ |
| FAQ anlegen | ✅ | ✅ |
| Video anlegen | ✅ | ❌ |
| Autor anlegen | ✅ | ❌ |
| Artikel anlegen | ✅ | ❌ |
| Eigene Blog/FAQ bearbeiten | ✅ | ✅ |
| Eigene Blog/FAQ löschen | ✅ | ✅ |
| Fremde Inhalte bearbeiten | ❌ | ❌ |
| **Veröffentlichen** | ❌ | ❌ |
| Entwurf → „Zur Überprüfung" | ✅ | ✅ |
| Ungedruckte Inhalte sehen | ✅ | ✅ |

**Konsequenz:** Nur der Admin veröffentlicht. Teammitglieder schicken zur Überprüfung.

---

## 2. TOOLBAR & NAVIGATION

![Toolbar](screens/vp-admin-toolbar.png)

Nach Login als Admin erscheint die schwarze Toolbar:

| Element | Funktion |
|---------|----------|
| **Verwalten** | Hauptmenü: Inhalt, Struktur, Design, Erweitern, Konfiguration, Benutzer, Berichte, Hilfe |
| **Bearbeiten** | Aktuelle Seite direkt editieren |
| **Devel** | Entwickler-Tools (PHP, Variablen, Router) |
| **Ankündigungen** | Drupal-Systemmeldungen |

### Schnellzugriff (wichtige Pfade)
| Bereich | Pfad |
|---------|------|
| **AEO Dashboard** | `/admin/aeo/dashboard` |
| **Inhalte (alle)** | `/admin/content` |
| **Neuer Inhalt** | `/node/add` |
| **Crawler-Report** | `/admin/reports/aeo-crawlers` |
| **AEO-Hub-Konfiguration** | `/admin/config/aeo-hub` |
| **Chat-Settings** | `/admin/config/aeo-hub/chat` |
| **Watchdog (Logs)** | `/admin/reports/dblog` |
| **Cron** | `/admin/config/system/cron` |
| **Cache leeren** | `/admin/config/development/performance` |
| **Rollen** | `/admin/people/roles` |
| **Benutzer** | `/admin/people` |
| **Struktur (Hubs, Taxonomie, Menü, Views)** | `/admin/structure` |
| **Konfiguration (Import/Export)** | `/admin/config/development/configuration` |
| **Teamer-Dashboard** | `/admin/teamer` |

---

## 3. AEO DASHBOARD

**Pfad:** `/admin/aeo/dashboard`

![Admin Dashboard](screens/vp-admin-dashboard.png)

### 3.1 Übersicht (Content-Status)
| Kennzahl | Bedeutung |
|----------|-----------|
| Total | Gesamtzahl aller Inhalte (Nodes) |
| Published | Veröffentlicht |
| Needs Review | Wartet auf Freischaltung |
| Draft | Entwürfe |

### 3.2 Score-Verteilung
| Ampelfarbe | Score | Bedeutung |
|------------|-------|-----------|
| 🟢 Grün | ≥ 70 | Gut für KI-Suche optimiert |
| 🟡 Gelb | 40–69 | Verbesserbar |
| 🔴 Rot | < 40 | Handlungsbedarf |

Der **Ø Score** = Gesamtdurchschnitt (z.B. 50,7).

### 3.3 Crawler-Aktivität
Requests von KI-Crawlern (GPTBot, PerplexityBot …): Total, JSON-LD, llms.txt, Sitemap, Days Tracked, Daily Average.

### 3.4 KI-Chat-Analyse (30 Tage)
Total Requests · Response Rate · Ø Antwortlänge · Tokens/Kosten. Aufklappbar: Daily Requests, Top Questions, Knowledge Gaps, Business Report.

### 3.5 Neueste Inhalte
Liste mit Readiness-Checks: ✅ JSON-LD · ✅ Answer · ✅ llms.txt · ✅ Sitemap.

---

## 4. INHALTE VERWALTEN (CONTENT)

**Pfad:** `/admin/content`

![Content-Übersicht](screens/vp-admin-content.png)

### Was du hier siehst
| Spalte | Bedeutung |
|--------|-----------|
| Titel | Inhalt + Typ-Icon |
| Typ | blog, product, autor, faq, video, page … |
| Autor | Wer hat erstellt |
| Status | Veröffentlicht / Entwurf / Zur Überprüfung |
| Aktualisiert | Letzte Änderung |
| Aktionen | Bearbeiten, Löschen (Dropdown) |

### Filter nutzen
1. Oben **„Filter"** aufklappen
2. Nach **Typ** (z.B. Blog), **Status** (Veröffentlicht/Entwurf) oder **Autor** filtern
3. „Anwenden" klicken

### Neuen Inhalt anlegen
**„+ Inhalt hinzufügen"** → Content-Typ wählen (Blog, FAQ, Video, Autor, Produkt …)

### Massenaktionen
Mit Checkboxen links mehrere Inhalte auswählen → unten **„Aktion ausführen"** → z.B. Veröffentlichen, Zurückziehen, Löschen.

---

## 5. INHALTE BEARBEITEN (NODE-EDIT)

**Pfad:** `/node/[id]/edit` (oder „Bearbeiten" in Toolbar/Content-Liste)

![Node-Edit](screens/vp-admin-node-edit.png)

### Blog-Formular (alle Felder, verifiziert)
| Feld | Typ | Erklärung |
|------|-----|-----------|
| **Titel** | text | Überschrift → H1 + SEO-Titel |
| **Kurze Antwort (field_aeo_answer)** | string_long | 1-3 Sätze, Antwort zuerst — **wichtig für KI-Suche** |
| **Text (body)** | text_with_summary | Artikel-Inhalt (WYSIWYG mit Zusammenfassung) |
| **FAQ-Elemente (field_faq_items)** | Paragraphs | Zusatz-Fragen/Antworten zum Artikel |
| **Bild (field_image)** | image | Titelbild |
| **Kategorien (field_tags)** | entity_reference | Tags → Chips (ANGELTIPPS, KÖDER, TACKLE, TECHNIK) |
| **Autor (field_autor_reference)** | entity_reference | Autor-Node |
| **Hub (field_hub_reference)** | entity_reference | default/boilies/tackle/bekleidung |
| **Social-Bild (field_og_image)** | image | Social-Share-Bild |
| **Path-Alias** | path | URL (z.B. /blog/tigernuesse-richtig-kochen) |
| **Moderation** | moderation_state | Entwurf / Zur Überprüfung / Veröffentlicht |
| **Status** | boolean | Veröffentlicht ja/nein |

### Produkt-Formular (Shopify-synchronisiert)
Felder sind **feld_shopify_*** (Auto-Sync vom Shopify-Import):
- field_shopify_id, handle, price, compare_at_price, image_url, body_html, vendor, product_type, tags, status, updated_at, options_json, variants_json

**Nicht manuell pflegen** — diese kommen vom Shopify-Import. Nur **field_category_chip** + **field_hub_reference** sind manuell.

### Speichern
| Button | Wirkung |
|--------|---------|
| **Speichern** | Änderung übernehmen (bleibt im aktuellen Moderation-Status) |
| **Speichern und veröffentlichen** | Sofort live (nur Admin) |

---

## 6. WORKFLOW: ENTWURF → REVIEW → VERÖFFENTLICHEN

**Der redaktionelle Workflow** (Content-Moderation):

```
┌────────────┐     ┌─────────────────┐     ┌──────────────┐
│  ENTWURF   │ ──► │ ZUR ÜBERPRÜFUNG │ ──► │ VERÖFFENTLICHT│
│ (Teammit-  │     │ (Teammitglied    │     │ (Admin)       │
│  glied)    │     │  schickt los)    │     │               │
└────────────┘     └─────────────────┘     └──────────────┘
```

**Als Admin:**
1. **Verwalten → Inhalt**
2. Filter: Status **„Zur Überprüfung"**
3. Beitrag öffnen → **Bearbeiten**
4. Moderation auf **„Veröffentlicht"** stellen
5. **„Speichern und veröffentlichen"**

**Tipp:** So bleibt die Qualitätskontrolle bei dir — nichts geht ungeprüft live.

---

## 7. CONTENT-TYPEN & ALLE FELDER (verifiziert)

| Typ | Felder |
|-----|--------|
| **blog** | body, field_aeo_answer, field_aeo_score, field_autor_reference, field_faq_items, field_hub_reference, field_image, field_og_image, field_tags |
| **product** | field_aeo_answer, field_category_chip, field_hub_reference, field_og_image, field_shopify_body_html, field_shopify_compare_at_price, field_shopify_handle, field_shopify_id, field_shopify_image_url, field_shopify_options_json, field_shopify_price, field_shopify_product_type, field_shopify_status, field_shopify_tags, field_shopify_updated_at, field_shopify_variants_json, field_shopify_vendor |
| **autor** | field_aeo_answer, field_autor_bio, field_autor_image, field_autor_social_facebook, field_autor_social_instagram, field_autor_social_linkedin, field_autor_social_tiktok, field_autor_social_twitter, field_autor_social_youtube, field_hub_reference, field_og_image |
| **faq** | field_aeo_answer, field_aeo_score, field_hub_reference, field_og_image |
| **video** | body, field_aeo_answer, field_aeo_score, field_faq_items, field_hub_reference, field_image, field_og_image, field_tags, field_video_media |
| **article/page/event/howto/localbusiness** | Standard-Felder (Titel, Body, ggf. Autor) |

**Gemeinsame Felder:** field_aeo_answer (10×), field_hub_reference (10×), field_og_image (10×)

**Hinweis:** Die Feld-IDs sind wichtig, wenn du mit Views/JSON-LD/SDC arbeitest — siehe Template-Doku.

---

# TEIL B — STRUKTUR & KONFIGURATION

## 8. HUBS VERWALTEN (MULTI-HUB)

**Pfad:** `/admin/structure/hub`

![Hub-Struktur](screens/vp-admin-hub-edit.png)

### Die 4 Hubs
| Hub | Zweck | Content |
|-----|-------|---------|
| **default** (Base) | Haupt-Hub: Blog + Startseite | 4 blog |
| **boilies** | Köder-Produkte | 2 product |
| **tackle** | Tackle-Produkte | 2 product |
| **bekleidung** | Bekleidung | 0 (bereit) |

### Hub-Einstellungen pro Entity
| Feld | Bedeutung |
|------|-----------|
| hub_id | Technischer Schlüssel (z.B. `boilies`) |
| hub_name | Anzeigename |
| accent_color / headline_font / body_font / mono_font | Design-Tokens (pro Hub überschreibbar) |
| logo_path / favicon_path | Branding-Dateien |
| hero_title / hero_subtitle / tagline | Hero-Inhalte |
| hero_image / field_og_image | Bilder |
| cta_label / cta_url | Call-to-Action |
| social_links | Footer-Social (Facebook, Instagram, YouTube) |

**⚠️ Hub-Isolation:** Produkte sind NUR auf Sub-Hubs sichtbar. Base-Hub zeigt keine Produkte (403 auf Produkt-Detail am Base = **gewollt**).

---

## 9. TAXONOMIE (KATEGORIEN/TAGS)

**Pfad:** `/admin/structure/taxonomy`

### Vokabular „Tags"
Enthält die Blog-Kategorien: **ANGELTIPPS, KÖDER, TACKLE, TECHNIK**

**Neue Kategorie anlegen:**
1. **Struktur → Taxonomie → Tags → „+ Begriff hinzufügen"**
2. Name eintragen (z.B. „AUSRÜSTUNG")
3. Speichern

**Oder beim Blog-Schreiben** (Redakteur tippt → „+ Neue Kategorie erstellen").

---

## 10. MENÜ VERWALTEN

**Pfad:** `/admin/structure/menu/manage/main`

### Hauptmenü (verifiziert)
| Titel | Pfad | Gewicht |
|-------|------|---------|
| Startseite | /de | -50 |
| Blog | /de/blog | -49 |
| Produkte | /de/produkte | -48 |
| FAQ | /de/faq | -47 |
| Kontakt | /de/contact | -46 |
| KI-Chat | /de/aeo/chat-test | -45 |

**Neuer Menüpunkt:**
1. **Struktur → Menüs → Hauptnavigation → „+ Link hinzufügen"**
2. Titel + Pfad (z.B. `/de/faq`)
3. Gewicht (je kleiner, desto weiter links)
4. Speichern

---

## 11. VIEWS (LISTEN & FILTER)

**Pfad:** `/admin/structure/views`

### Verifizierte Views (22)
| View | Zweck |
|------|-------|
| **frontpage_blogs** | Blog-Cards auf Startseite |
| **frontpage_products** | Produkt-Cards auf Startseite |
| **produktbereiche** | /de/produkte (3 Bereichs-Karten) |
| **faq_overview** | /de/faq |
| **video_overview** | /de/videos |
| **autoren** | /de/autoren |
| **autor_articles** | Artikel eines Autors |
| **archive** | Blog-Archiv |
| **frontpage** | Startseiten-Content |
| **watchdog** | System-Logs (Drupal-Standard) |
| + content, content_recent, files, glossary, media, media_library, redirect, taxonomy_term, user_admin_people, who_s_new, who_s_online, block_content, contact_messages | Drupal-Standard |

**Wichtig für Redakteure:** Views rendern die Listen — wenn ein Beitrag nicht in einer Liste erscheint, prüfe: (1) Veröffentlicht? (2) Richtiger Hub? (3) View-Filter?

---

# TEIL C — KI-CHAT & ANALYTICS

## 12. KI-CHAT-KONFIGURATION

**Pfad:** `/admin/config/aeo-hub/chat`

![Chat-Settings](screens/vp-admin-chat-settings.png)

### Einstellungen
| Bereich | Bedeutung |
|---------|-----------|
| **DeepSeek API-Key** | LLM-Anbieter (aus .env — nie hier hart speichern) |
| **Modell** | Welches LLM-Modell antwortet |
| **Budget / Token-Limit** | Begrenzung pro Session/Anfrage |
| **Consent-Pflicht** | DSGVO: Chat erst nach Einwilligung |
| **Antwort-Länge** | Max. Zeichen der Antwort |

### So funktioniert der Chat (vom Nutzer gesehen)
1. Grüner Button **„KI-Chat öffnen"** (unten rechts)
2. Panel mit Consent-Checkbox + Datenschutz-Link
3. Frage → Antwort vom LLM
4. **Ohne Consent:** `consent_required` (403)

![Chat-Widget](screens/vp-front-chat-widget.png)

---

## 13. CHAT-ANALYSE & PDF-REPORT

**Pfad:** `/admin/aeo/dashboard` → „KI-Chat-Analyse (30 Tage)"

### KPIs
Total Requests · Response Rate · Ø Antwortlänge · Tokens/Kosten

### PDF-Report
**Pfad:** `/admin/aeo/chat-report/pdf-form` (oder Button im Dashboard)

![PDF-Report](screens/vp-admin-pdf-form.png)

1. Zeitraum wählen
2. **„PDF generieren"** klicken
3. PDF enthält: Chat-Analyse, Top-Fragen, Knowledge Gaps

**Datenquelle:** Tabelle `aeo_chat_log` (in Drupal: Berichte → AEO Chat Log).

---

## 14. CRAWLER-REPORT

**Pfad:** `/admin/reports/aeo-crawlers`

![Crawler-Report](screens/vp-admin-crawler.png)

Zeigt KI-Crawler-Aktivität:
- Total Requests · JSON-LD · llms.txt · Sitemap · Days Tracked · Daily Average

**Tipp:** Dauerhaft 0? → robots.txt + llms.txt prüfen, Seite in Google Search Console einreichen.

---

# TEIL D — DRUPAL-SYSTEM (WICHTIG!)

## 15. WATCHDOG (LOGS/FEHLER)

**Pfad:** `/admin/reports/dblog`

**Der Watchdog ist Drupals Fehler-Logbuch — bei JEDEM Problem zuerst hier schauen!**

### Was du siehst
| Spalte | Bedeutung |
|--------|-----------|
| ID | Laufende Nummer |
| Datum | Wann |
| Typ | page not found, php, user, cron, system … |
| Schweregrad | Debuggen / Hinweis / Warnung / Fehler |
| Meldung | Was passiert ist |

### Schweregrade (wichtig!)
| Grad | Bedeutung | Handlung |
|------|-----------|----------|
| **Debuggen** | Info (z.B. Deprecated-Funktion) | Meist harmlos, notieren |
| **Hinweis** | Normale Meldung | Nichts tun |
| **Warnung** | Auffällig (z.B. 404) | Prüfen ob häufig |
| **Fehler** | Ernst (z.B. PHP-Fehler, DB) | **Sofort beheben** |

### Häufige Meldungen
| Meldung | Bedeutung | Lösung |
|---------|-----------|--------|
| `page not found` | Jemand rief nicht-existierende URL auf (auch Bots) | Harmlos, wenn einzeln; bei Massen → Route prüfen |
| `Deprecated function: ReflectionProperty::setAccessible()...` | PHP 8.1-Warnung in Metatag-Views | Harmlos, Drupal-Modul-Update abwarten |
| `PDOException` | DB-Fehler | **Ernst** — Hosting/DB prüfen |
| `Uncaught PHP Exception` | Code-Fehler | Log in der Meldung lesen, Modul/Theme prüfen |

### Watchdog per Drush (Terminal)
```bash
cd /mnt/projekte/aeo-hub-v2/web
../vendor/bin/drush watchdog:show --count=20     # letzte 20
../vendor/bin/drush watchdog:show --severity=error  # nur Fehler
```

---

## 16. CRON (AUTOMATISCHE TASKS)

**Pfad:** `/admin/config/system/cron`

### Was Cron macht
- Indexierung, Queue-Verarbeitung (Shopify-Import), Cleanup, Metatag-Aktualisierung

### Status prüfen
```bash
cd /mnt/projekte/aeo-hub-v2/web
../vendor/bin/drush php:eval 'echo \Drupal::state()->get("system.cron_last", "nie");'
# → Unix-Timestamp (z.B. 1786199281 = vor kurzem)
```

**Frisch = < 24h.** Wenn älter:
1. **Konfiguration → System → Cron** öffnen
2. **„Cron ausführen"** klicken (manueller Run)
3. Oder Drush: `../vendor/bin/drush cron`

**Dauerhaft:** Cron via Server-Cron (crontab) alle 15 Min einrichten:
```bash
*/15 * * * * cd /mnt/projekte/aeo-hub-v2/web && ../vendor/bin/drush cron
```

---

## 17. CACHE LEEREN

**Pfad:** `/admin/config/development/performance`

### Warum
Nach Änderungen an Theme, Modulen, Konfiguration zeigt die Seite manchmal alte Inhalte.

### So leeren
1. **Konfiguration → Entwicklung → Performance**
2. **„Cache löschen"** klicken
3. Fertig — Seite lädt neu

### Per Drush (schneller)
```bash
cd /mnt/projekte/aeo-hub-v2/web
../vendor/bin/drush cr
```

**Hinweis:** Das System nutzt **Redis** als Cache-Backend (Predis) — der Cache lebt im RAM, `drush cr` leert ihn sofort. Verifiziert: `get_class(\Drupal::cache())` = `Drupal\redis\Cache\Predis`.

---

## 18. ROLLEN & BERECHTIGUNGEN

**Pfad:** `/admin/people/roles`

### Rollen ansehen
| Rolle | ID | Standard? |
|-------|-----|-----------|
| Gast | anonymous | ✅ |
| Angemeldeter Benutzer | authenticated | ✅ |
| Redakteur | content_editor | ✅ |
| Administrator | administrator | ✅ |
| Influencer | influencer | ✅ |

### Berechtigungen bearbeiten
1. Rolle → **„Berechtigungen bearbeiten"**
2. Haken setzen/entfernen (z.B. „Blog: eigene bearbeiten")
3. Speichern

**Wichtige Permission-Gruppen:**
- **Inhalt:** create/edit/delete own/any blog content
- **Moderation:** „Entwurf → Zur Überprüfung"-Übergang
- **Taxonomie:** create/edit terms in tags
- **System:** administer (nur Admin!)

**⚠️ Nie dem Gast (anonymous) Admin-Rechte geben!**

---

## 19. BENUTZER VERWALTEN

**Pfad:** `/admin/people`

### Neuen Benutzer anlegen
1. **„+ Benutzer hinzufügen"**
2. Benutzername, E-Mail, Passwort
3. **Rolle(n)** zuweisen (Redakteur/Influencer/Admin)
4. **„Konto erstellen"**

### Benutzer bearbeiten/deaktivieren
- Klick auf Benutzer → Rollen ändern, Passwort zurücksetzen
- **„Konto sperren"** → Zugriff sofort entzogen

**Test-Zugänge (Stand Audit):**
| User | Passwort | Rolle |
|------|----------|-------|
| admin | AdminTest2026! | Administrator |
| teamer1 | Teamertest2026! | Redakteur |
| teamer2 | Teamertest2026! | Influencer |

---

## 20. KONFIGURATION IMPORTIEREN/EXPORTIEREN

**Pfad:** `/admin/config/development/configuration`

### Warum
Alle Einstellungen (Views, Content-Typen, Menüs, Rollen) liegen als YAML in `config/sync/`. Das ist die **Source of Truth** — nach Deploy/Änderungen synchronisieren.

### Import (nach Code-Änderung)
```bash
cd /mnt/projekte/aeo-hub-v2/web
../vendor/bin/drush cim --source=../config/sync -y
../vendor/bin/drush cr
```

### Export (nach UI-Änderung)
```bash
../vendor/bin/drush cex --destination=../config/sync -y
```

**Regel (Endspiel-Pipeline):** `cex` SOFORT nach jeder Konfig-Änderung, `cim` vor jedem Test. Nie blind löschen — verwaiste Dateien erst Philipp zeigen.

---

## 21. WARTUNGSMODUS

**Pfad:** `/admin/config/development/maintenance`

### Wartung aktivieren
1. **Konfiguration → Entwicklung → Wartungsmodus**
2. Checkbox **„Website in den Wartungsmodus versetzen"**
3. Meldung eintragen (z.B. „Wartungsarbeiten — bitte später wiederkehren")
4. Speichern

**Effekt:** Nur Admins sehen die Seite, Besucher die Wartungsmeldung.

**Per Drush:**
```bash
../vendor/bin/drush sset system.maintenance_mode 1   # AN
../vendor/bin/drush sset system.maintenance_mode 0   # AUS
```

**Wichtig für Deploy:** Vor Webhook-E2E-Tests (shopify_secrets) in den Wartungsmodus gehen.

---

## 22. FEHLERBEHEBUNG

| Problem | Lösung |
|---------|--------|
| **Seite zeigt 500** | Watchdog prüfen (`/admin/reports/dblog`) → PHP-Fehler lesen |
| **Änderung nicht sichtbar** | `drush cr` (Cache) → ggf. `drush cim` (Config) |
| **Produkt-Detail 403 am Base-Hub** | Gewollte Hub-Isolation — auf Sub-Hub aufrufen |
| **Inhalt unsichtbar** | Hub-Zuordnung + Status prüfen (field_hub_reference, moderation) |
| **Chat antwortet nicht** | Consent-Checkbox → API-Key prüfen (`/admin/config/aeo-hub/chat`) |
| **Watchdog voller „page not found"** | Bots/Crawler — harmlos; bei Mustern Route prüfen |
| **Cron nicht gelaufen** | `/admin/config/system/cron` → manuell ausführen; Server-Crontab prüfen |
| **Config nicht synchron** | `drush cim --source=../config/sync -y` + `drush cr` |
| **Login nach Update kaputt** | `drush cr` → ggf. `drush updb` (DB-Updates) |
| **E-Mail geht nicht raus** | SMTP-Zoho prüfen (smtp.zoho.eu:465, Passwort aus .env) |

---

## ✅ ADMIN-CHECKLISTE (wöchentlich)

- [ ] Watchdog auf **Fehler** prüfen (`/admin/reports/dblog`, Severity=Fehler)
- [ ] „Zur Überprüfung"-Beiträge freischalten (`/admin/content` → Filter)
- [ ] Cron-Status prüfen (`system.cron_last` < 24h)
- [ ] Crawler-Aktivität im AEO-Dashboard checken
- [ ] Chat-Analyse kurz ansehen (Top-Fragen, Knowledge Gaps)
- [ ] Backups laufen? (Vault/Git/DB)

---

*Handbuch v2.0 · 08.08.2026 · Alle Systemdaten live aus Drupal verifiziert (Rollen, Permissions, Felder, Views, Menü, Watchdog)*
