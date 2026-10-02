# PRÄSENTATIONS-ABGLEICH — AEO HUB PRAESENTATION.pdf vs. Realität

> Quelle: `/mnt/projekte/vault/02_PRODUKTE/aeo-hub-template/AEO_HUB_PRAESENTATION.pdf` (16.06.2026)
> Prüfung: 07.08.2026 | Zweck: Sicherstellen, dass ALLE versprochenen Features gebaut sind
> ⚠️ Die Präsentation ist eine KUNDENVERSPRECHEN-Quelle — der Audit-Plan MUSS sie als Anforderung prüfen.

## LEGENDE
- ✅ = gebaut + verifiziert
- 🟡 = gebaut, aber Abweichung zur Präsentation
- 🔴 = FEHLT (versprochen, nicht gebaut)
- ⏸️ = aufgeschoben (bewusst)

## MATRIX: 16 Features

| # | Feature (Präsentation) | Versprochener Status | Realität | Status |
|---|------------------------|----------------------|----------|--------|
| 1 | **🧠 answer_first KI-Antworten** (200-Zeichen-Feld) | Aktiv | `field_aeo_answer` auf ALLEN 10 CTs | ✅ |
| 2 | **📊 JSON-LD für 8 Content-Typen** | Aktiv | Article, BlogPosting, FAQPage, Product, Person, HowTo, Event, VideoObject, LocalBusiness, BreadcrumbList, Site (11 Schemas!) | ✅ |
| 3 | **📄 llms.txt Generator** | Aktiv | `llms_txt_generator` Service + Route /llms.txt | ✅ |
| 4 | **🎨 Hub-Wechsel (Branding)** | Aktiv | HubResolver + accent_color/headline_font/body_font + subdomain | ✅ |
| 5 | **📈 AEO Score-Ampel** | Aktiv | ScoreCalculator: answer_first, links, images, headings, content, meta (6 Kategorien) — ⚠️ Präsentation sagt „4 Kategorien à 25" | 🟡 |
| 6 | **👤 Influencer-Zugänge** (Login + Profil + Social + Archiv) | Aktiv | Rolle influencer + autor-CT mit 6 Social-Links + autor-card-SDC | ✅ |
| 7 | **🎬 YouTube-Einbettung** (DSGVO Privacy-Modus) | Aktiv | video-CT + video-card-SDC + oembed + field_video_media | ✅ |
| 8 | **📸 Instagram-Galerie** | Aktiv | instagram-section-SDC (6 Bilder) | ✅ |
| 9 | **🛒 Shopify-Integration** (Import, Preise, Bilder, Lager) | Bald | ShopifyImportService + Webhook + Queue + Mapper + field_shopify_* (13 Felder) | ✅ (mehr als versprochen) |
| 10 | **👥 Multi-User-Workflow** (Admin/Redakteur/Influencer/Gast, Freigabe) | Bald | Workflow „Editorial" + Rollen (5) + content_moderation | ✅ |
| 11 | **📱 Social-Media-Autoposting** (Instagram/FB/YT/LinkedIn) | Bald | **NICHT GEFUNDEN** — kein Autoposting-Code | 🔴 |
| 12 | **🤖 LLM-Analytics** (Welche KI abgerufen? Zitiert?) | Vision | `llm_tracker` Service + aeo_llm_tracker-Tabelle | ✅ (teilweise) |
| 13 | **📊 Zero-Click-Tracking** | Vision | ⚠️ nicht explizit — Analytics misst Chats, nicht Zero-Click | 🟡 |
| 14 | **🗣️ Share-of-Voice** | Vision | **NICHT GEFUNDEN** | 🔴 |
| 15 | **💰 Provisions-Modell** | Vision | **NICHT GEFUNDEN** | 🔴 |
| 16 | **🔍 LLM-Zugriffe im Dashboard** | Bald | Dashboard + llm_tracker — prüfen ob Anzeige existiert | 🟡 zu prüfen |

## ZUSÄTZLICHE PRÄSENTATIONS-VERSPRECHEN (nicht in den 16)

| Versprechen | Realität | Status |
|-------------|----------|--------|
| „Jeder Hub eigenes Design (Farbe, Schrift, Logo) — 3 Variablen" | HubResolver + accent_color/headline_font/body_font + logo_path | ✅ |
| „Influencer-Profil-URL: watercraft.at/autor/thomas-fischer" | autor-CT + /autoren-View + autor-card | ✅ (Domain anders) |
| „Dashboard: Ampel checken" | Dashboard + Score | ✅ |
| „Neuen Produkt-Hub anlegen: Name + Subdomain + Farbe + Logo" | Hub-Formular | ✅ |
| „Beliebig viele Produkt-Hubs" | Hub-Entity + Admin-Routen | ✅ |
| DSGVO: „Cookiefreies Tracking (Plausible)" | ⚠️ **Plausible NICHT gefunden** — Chat-Logging vorhanden, aber kein Plausible | 🟡 |
| DSGVO: „Zoho Mail (EU)" | SMTP Zoho konfiguriert | ✅ |
| DSGVO: „Hosting IONOS EU" | ⏸️ Server lokal (Tailscale) — IONOS nur für einfach-online.dev | ⏸️ |

## OFFENE FRAGEN FÜR AUDIT-PHASE A (aus Präsentation)

1. **AEO Score: 4 vs 6 Kategorien** — Präsentation verspricht exakt „4 Kategorien à 25 (answer_first, Strukturierte Daten, Lesbarkeit, KI-Kompatibilität)". Real: 6 Kategorien (answer_first, links, images, headings, content, meta). **Kundenversprechen vs. Implementierung klären!**
2. **Autoposting** — ~~versprochen „Bald", fehlt komplett~~ **ENTSCIEDEN (29.09. + bestätigt 02.10., Philipp): WIRD NICHT GEBAUT** — Versprechen wird gestrichen/getauscht gegen Share-of-Voice (gebaut, `aeo_sov`). Vor Kunden-Präsentation Feature-Liste entsprechend zeigen.
3. **Share-of-Voice + Provision (🔴)** — beide „Vision". Klären ob im Scope.
4. **Plausible-Tracking** — DSGVO-Versprechen „cookiefreies Tracking (Plausible)" — fehlt. Prüfen ob Chat-Logging das abdeckt oder Plausible nachrüsten.
5. **LLM-Zugriffe im Dashboard** — prüfen ob llm_tracker-Daten sichtbar sind.

## FAZIT
**12/16 Features gebaut** (davon 1× mehr als versprochen: Shopify). **3 fehlen** (Autoposting, Share-of-Voice, Provision — alle Bald/Vision). **1 Abweichung** (Score: 4 vs 6 Kategorien). Plus 1 DSGVO-Frage (Plausible).

**Der Audit-Plan MUSS diese Matrix als Phase-0-Check einbauen** — sonst prüfen wir nur, was wir gebaut haben, nicht was wir dem Kunden versprochen haben.
