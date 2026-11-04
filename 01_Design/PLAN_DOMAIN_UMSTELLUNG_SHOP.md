# PLAN — Domain-Umstellung Shop & Webhooks („nichts vergessen") — v2

**Status:** v2.1 — Philipp-Entscheidungen 04.11. eingearbeitet (§8) · wartet auf GO zur Ausführung
**Stand:** 2026-11-04 · **Autor:** watercraftagent · **Ausführung:** erst nach Freigabe
**Audit-Korrekturen:** Primary-Domain `shop.watercraft-fishing.com` ist laut API bereits gesetzt (B5 → nur noch Verifikation); Webhook-API-Version `2026-07` ist die NEUERE stabile Version (Subagent-Bewertung „veraltet" war falsch) — nur Angleichung, kein Downgrade.

## 0. Ziel & Scope

Der Shop läuft unter **`shop.watercraft-fishing.com`** (DNS → 23.227.38.65 = Shopify, TLS ok). Alle Alt-Referenzen müssen umgestellt werden:

| Rolle | ALT (Ist) | NEU (Soll) |
|---|---|---|
| Shop-Domain (Kauf/Produktlinks) | `ifc6n7-0w.myshopify.com` (Hub-DB `shopify_domain`, 3 Hubs) | `shop.watercraft-fishing.com` |
| Alt-Vorkommen | `watercraft.at` (DNS noch aktiv → 81.19.159.94), `watercraft.com` (Fremdfirma!) | `watercraft-fishing.com` / `shop.watercraft-fishing.com` |
| Hub-Domains | `www.` / `boilies.` / `schnuere.watercraft-fishing.com` | unverändert |

**Nicht im Scope:** Verkaufsstart (Gate D hält dicht), Druck (Gate C).

## 1. Faktenbasis (gemessen 04.11.2026)

- Hub-DB `aeo_hub` (nicht revisionable!): 3 Hubs `default`(→www), `boilies`, `tackle`(→schnuere); `shopify_domain = ifc6n7-0w.myshopify.com` (alle); `shopify_api_secret` pro Hub (Webhook-HMAC); `footer_email = info@carphunterco.com` ⚠️ (Zielwert offen, s. §8); `footer_phone = +43 3136 61878` (**bestätigt** 04.11. = carphunterco); `cta_url`: default/boilies=`/produkte`, tackle=`/blog` (by Design).
- Keine Alt-Domain in DB-Content (0 Treffer, geprüft). Codebasis hardcode-frei (Audit P1).
- Shopify-App-Token (24h-Mint): Scopes `write_products, write_themes, write_content, write_online_store_navigation` — **fehlend:** `read/write_webhooks`, `read/write_publications`, `read_legal_policies` (Beweise: Access denied).
- **Webhooks aktuell: nur 3 Stück, alle auf `https://www.watercraft-fishing.com/aeo-api/shopify/webhook` (PRODUCTS_CREATE/UPDATE/DELETE, API-Version 2026-07). Für boilies + schnuere: KEINE Webhooks** (Audit P2). Hub-Matching über `X-Shopify-Shop-Domain` gegen `shopify_domain` (ShopifyWebhookController.php:52-58).
- Shop: `primaryDomain = shop.watercraft-fishing.com` (myshopify → 301); `shop.email = dr550@outlook.com` ⚠️ (erscheint in Order-Mails); Produkte Count **164** (Altangabe 166 klären); Pages nur „Kontakt" + „Händler werden" — **Rechtstexte fehlen**; Footer-Menü ohne Rechts-Links; **Judge.me aktiv** (10 Metafields, injiziert Widgets).
- Backlog: 477 (Launch-Blocker: Passwort/Rechtstexte/Payments-Versand), 469 (3× rsync-`--delete`-Vorfälle!), 468b (Backup 0-Byte-Dumps), 479 (Webhook-Queue ≠ verarbeitet; **PROD-Cron tot**), 405 (URL-Ground-Truth-Lektion), 437 (SPF/DKIM/DMARC-Lücken), 506 (Render-Cache-Leak).
- `aeo_multihub.install`: letzter Update-Hook = 8036 → **nächste freie Nummer 8037**.

## 2. Arbeitspaket A — Hub (Drupal, DEV → PROD)

| # | Aufgabe | Beweis (Pflicht) |
|---|---|---|
| A1 | **PROD-Ist ZUERST erheben** (VOR A2!): `SELECT hub_id, subdomain, shopify_domain, footer_email, footer_phone FROM aeo_hub` auf www94 | Query-Output dokumentiert |
| A2 | Update-Hook `aeo_multihub_update_8037`: `shopify_domain` aller Hubs → `shop.watercraft-fishing.com` per Entity-API (Load→set→Save; **trim + lowercase** — exakter String-Vergleich im Webhook-Matching!). Kein rohes SQL, kein `drush ev`. (aeo_hub nicht revisionable → Revisions-Parität entfällt) | `php -l`, `drush updb`, Read-Back `drush sqlq` (Daten-Beweis; `getChangeList()` nur „unverändert", kein Schema-Change erwartet) |
| A3 | Kontakt/Footer/Impressum: Quelle = **Impressum-Node nid 48** (Ist: „Carphunter & Co, Inhaber: Philipp Schlemmer", **Gadystrasse 5, 8501 Lieboch**, Tel `+43 3136 61878`, `info@carphunterco.com`) — **Firmenname überall → RRS GmbH** (Entscheidung 04.11., inkl. Impressum-Node 48 + Firmen-Referenzen), Adresse/Telefon/E-Mail bleiben. ⚠️ **Kontakt-Node zeigt falschen Kontext** (AEO/GEO-Text + `info@aeo-hub.de`) → korrigieren. `footer_email`/Hardcodes (A5.8) angleichen | Read-Back + DOM-Probe |
| A4 | Link-Read-Back „Im Shop kaufen" → `https://shop.watercraft-fishing.com/products/...` — **auf PROD** (DEV hat keine Shopify-Produkt-Nodes → DEV-Verify = Code-Review + Twig-Propagation), ≥3 Produkte/Hub, alle 3 Hubs (Cache-Leak 506: `url.site` im Cache-Context verifizieren) | href-Sample PROD |
| A5 | SEO-Mitlauf: Sitemap/llms.txt/canonical ohne Alt-Domain + **CSP/Security-Header**: keine Alt-Domain in script-src/connect-src/frame-src/form-action | curl-Proben |
| A5b | **JSON-LD Offer-URLs → Shop-Produkt-URL** `https://shop.watercraft-fishing.com/products/{handle}` ändern (JsonLdGenerator.php:86-92). Beweis: Google Merchant-Listing-Doku definiert `Offer.url` = „A URL of the product web page **from which a shopper can purchase the product**" (developers.google.com/search/docs/appearance/structured-data/merchant-listing) — Kaufseite = Shop, nicht Hub-Node. Voraussetzung: Shop erreichbar (Gate D) | Rich-Results-Test + Read-Back |
| A6 | PROD-Deploy **strikt über `deploy/prod-deploy.sh`** mit Gate-Lauf G0–G8 (`DEPLOY_GATES.md`), Simulator-Suite T1–T13 VORAB, DRY_RUN-Beweis, **Backup-Integritäts-Gate** (Dump >0 Bytes/Größenschwelle, `mysqlcheck` — 468b!), Upload-Integrität G3 (`pub/`-Protektion, 469), dann klassische Read-Backs + `PATCH-2026-11-04-NNN` | Deploy-Log + alle Read-Backs |

## 3. Arbeitspaket B — Shopify (Shop + Webhooks)

| # | Aufgabe | Beweis (Pflicht) |
|---|---|---|
| B1 | **BLOCKER-GATE:** App-Scopes erweitern (`read_webhooks, write_webhooks, read_publications, read_legal_policies`) im Dev-Dashboard, Token neu minten (No-Echo-Mint-Kette). Ohne B1: Plan pausieren | Mint-Read-Back `scope=` |
| B2 | Webhook-Inventar exportieren (Topic, URL, API-Version, Status) — SICHERUNGSKOPIE vor jeder Änderung | Export-Datei |
| B3 | **Webhooks pro Hub vervollständigen:** boilies + schnuere fehlen → 3 Hubs × 3 Topics = 9 Registrierungen (`https://<hub>/aeo-api/shopify/webhook`, HMAC-Secret je Hub = `shopify_api_secret`); **PARALLEL anlegen, alte NICHT löschen** bis B4 grün; Registrierungen auf aktuellen Stand erneuern (API-Version 2026-07 = aktuell stabil, konsistent halten — Entscheidung 04.11.) | Registrations-Read-Back 9/9 |
| B4 | E2E 9/9 (create/update/delete × 3 Hubs): Payload → Hub-Node-Update, HMAC ok/403 falsch; **VORHER PROD-Cron aktivieren** (479: sonst staut die Queue!), danach Queue-Leerung beweisen; erst DANN alte/deaktivierte Registrierungen bereinigen | Testlog + DB-Diff + Queue=0 |
| B5 | Nur Verifikation: `primaryDomain` + myshopify-301 + canonical-Tag | curl/browser |
| B6 | **Rechtstexte (HARTES GATE vor D1!) — Texte in Arbeit (04.11., agentur-berater):** Shop benötigt Impressum (**RRS GmbH, Gadystrasse 5, 8501 Lieboch**), AGB, Datenschutz, Widerruf als Pages/Policies + **Footer-Menü erweitern**. Hub hat schon Nodes 48/49/55 — Texte gegen Lieferung abgleichen | 4 Seiten erreichbar + Footer-Links |
| B7 | Notification-Templates (Admin→Settings→Notifications, API nicht lesbar) auf Alt-Domain prüfen; **Shop-E-Mail `dr550@outlook.com` → professionelle Adresse** (Ground Truth Frage 1) | Prüfprotokoll + Read-Back |
| B8 | Sales-Channel-Feeds: Publikationen listen (mit `read_publications`), Google Merchant + Meta Commerce manuell prüfen (Domain-Update) | Status-Read-Back |
| B8a | **Judge.me:** Admin-Panel → Store-Domain `shop.watercraft-fishing.com`, Widget-Callbacks, Storefront-Test mit Bewertungs-Widget | Screenshot/DOM |

## 4. Arbeitspaket C — Flyer/Print

| # | Aufgabe | Beweis |
|---|---|---|
| C1 | Flyer-Text „www.watercraft.at/community" = ALT → Ziel-URL = **`https://www.watercraft-fishing.com/community`** (neue Community-Seite, WP F). MADARO GmbH, Liebochstrasse 8, 8143 Dobl = **Lieferadresse Flyer-Druck** (NICHT Impressum) | angeglicher Text |
| C2 | **QR-Erzeugung/Druckfreigabe ERST HINTER D3!** Vorher Variant-ID `55329600405842` per API verifizieren (produkt active, Online-Store-Publikation) | E2E-Protokoll + ID-Read-Back + QR SVG/PNG |
| C3 | Rechtschreibung + QR-Funktionstest (Flyeralarm/agentur-berater) | Prüfprotokoll |

## 5. Arbeitspaket D — la-famiglia Go-Live-Gates (Reihenfolge!)

1. D1 Shop-Passwort entfernen — **erst wenn B6 komplett grün** (harte Regel)
2. D2 Verkaufskanal „Online Store" abhaken (Philipp; API-Read-Back mit `read_publications`)
3. D3 E2E: QR → Warenkorb → 5 Auswahlen (Cap, Shirt-Farbe, Shirt-Größe, Futter, Pop-Up) → `/cart/change.js` → Checkout bis vor Zahlung (Klick-Delta)
4. D4 Bestandspolitik-Read-Back (gesetzt ✅) + Payments/Versand-Check (477d)
5. D5 → C2/C3 Druckfreigabe

## 5b. Arbeitspaket F — Community-Seite (NEU, Philipp 04.11.)

| # | Aufgabe | Beweis |
|---|---|---|
| F1 | Community-Seite auf **allen 3 Hubs** (www, boilies, schnuere): **neues Stitch-Design** (Entscheidung 04.11.), Ziel: **zum Community-Beitritt anregen** — erklärt „la famiglia" + CTA „Jetzt Member werden" → **Warenkorb-Link** `https://shop.watercraft-fishing.com/cart/55329600405842:1` (Add-to-Cart-Permalink). Ablauf: Stitch-Screen → SDC-Umsetzung (`stitch-to-drupal-sdc-workflow`) | 3 Seiten live, CTA-Klick-Delta → Cart |
| F2 | Flyer-Text-URL (C1) zeigt auf die www-Community-Seite | Abgleich |

## 6. Arbeitspaket E — Externe Restanten

- E1a **watercraft.at: Redirect FEHLT aktuell (gemessen 04.11.):** `http(s)://watercraft.at` → 301 → `www.watercraft.at` → **HTTP 400**. Fix: serverseitiger 301 (World4you-Vhost) `watercraft.at` + `www.watercraft.at` → `https://www.watercraft-fishing.com` (Shop-Pfade → `shop.`), danach Redirect-Kette testen. Philipp-Annahme „sollte schon erfolgt sein" ist durch Messung widerlegt
- E2 **E-Mail-Zustellung**: SPF (include:spf.zoho.eu), DKIM, DMARC (437) + Test an mail-tester.com (Gate ≥9/10) vor A3/B7
- E3 Google Search Console: Property/Sitemap neue Shop-Domain, alte archivieren
- E4 Uptime-Kuma-Monitore umstellen
- E5 Vaultwarden Domain-Angaben nachziehen
- E6 **DNS-Propagation multi-resolver** (dig @8.8.8.8 / @1.1.1.1 / @9.9.9.9) als Gate VOR Shopify-Operationen + TTL alter Records beachten
- E7 Backlog: 477(c) erledigt abhaken; 405-Lesson in Briefing-Template; Produkt-Count 164 vs. 166 klären

## 7. Sequenz & Gates (audit-korrigiert)

```
E6 DNS-Gate + B1 Scope-GATE (Blocker!)
→ A1 PROD-Ist → A2 Update-Hook (DEV) → A3/A4/A5 DEV-Verify → A6 PROD-Deploy (prod-deploy.sh, G0–G8, Backup-Gate)
→ B3 Webhooks PARALLEL anlegen (Altbestand bleibt) → B4 E2E 9/9 + Queue-Leerung → Altbestand bereinigen
→ B5/B6/B7/B8/B8a → D1–D4 → C1/C2/C3 Druck
```
**Harte Gates:**
- A6 (Hub-Domain-Read-Back PROD) MUSS vor B5/B3-Wirksamkeit abgeschlossen sein — sonst 404 auf ALLE Webhooks (Domain-Mismatch `X-Shopify-Shop-Domain`)
- B6 (Rechtstexte) vor D1 (Passwort) — KEIN Verkaufsstart ohne Rechtstexte
- D3 (E2E) vor C2 (QR/Druck)
- Kein Deploy ohne Backup-Integritäts-Gate (468b) + `deploy/prod-deploy.sh` (469)

**Rollback:** A = DB-Backup vor updb + Rücksetzer-Hook 8038; B = Webhook-Altbestand aus B2 (Parallelbetrieb macht Umkehr unschädlich); D = Produkt → DRAFT; C = Druck nicht gestartet.

## 8. Ground-Truth-Stand (Philipp entschieden 04.11.)

**Entschieden:**
1. Impressum = **RRS GmbH**, Gadystraße — Telefon `+43 3136 61878` bleibt (wie carphunterco). MADARO GmbH, Liebochstrasse 8, 8143 Dobl = **Lieferadresse Flyer-Druck**, NICHT Impressum.
2. Flyer-URL → neue **Community-Seite auf allen 3 Hubs** (WP F) → `https://www.watercraft-fishing.com/community` mit CTA direkt in den Warenkorb (Add-to-Cart-Permalink des la-famiglia-Pakets).
3. Redirect `watercraft.at` soll erfolgen — **ist es aber nicht** (Messung 04.11.: →www → HTTP 400), Fix = E1a.
4. Rechtstexte **in Arbeit** (agentur-berater) — harte Gate-Regel B6 vor D1 bleibt.
5. Offer-URL: **Shop-Produkt-URL** (Google Merchant-Listing-Doku, A5b) — beweisbasiert entschieden.
6. Webhooks: **auf aktuellen Stand erneuern** (API-Version 2026-07 = aktuell stabil; Parallelbetrieb B3/B4).

**Infra-Funde DEV (04.11., Debug-Odyssee → Root Causes):** (1) `web/sites/default/.env` war `600` → www-data konnte sie nicht lesen → Web renderte aus der **ALT-DB :3306** (System-MariaDB, alte `aeo_hub_v2`-Kopie: 4 Hubs inkl. `bekleidung`, `footer_email=info@watercraft.at`, `+43 123 456789`) statt :3308. **FIX: chmod 640** ✅. (2) Twig-Cache liegt in `web/pub/php/twig` + `auto_reload: false` → Template-Änderungen ohne `drush cr` unsichtbar (stale Renders). **FIX: `auto_reload: true`** in services.yml ✅. (3) ⚠️ Alt-DB :3306 liegt als Verwechslungsfalle weiterhin herum — nie für Verifikation nutzen; Web-DB per Probe beweisen (s. `drupal-dev-pitfalls`). Final-Beweis nach Fix+cr: Footer zeigt `info@carphunterco.com` / `+43 3136 61878` (:3308-Werte) ✅.

**Restoffen (klein):** — 04.11. restgeklärt: Firmenschreibweise = **RRS GmbH** ✅; Adresse = **Gadystrasse 5, 8501 Lieboch** (Impressum-Node 48 als Quelle) ✅; Community-Seite: **neues Stitch-Design** (Ziel: zum Beitritt anregen) ✅. **Entschieden (04.11.):** (a) „Carphunter & Co, Inhaber: Philipp Schlemmer" → **überall auf RRS GmbH umstellen** (Impressum-Node 48, Shop-Impressum, Firmen-Referenzen) ✅; (b) E-Mail `info@carphunterco.com` **bleibt vorerst** ✅; (c) Kontakt-Node = falscher AEO/GEO-Text mit `info@aeo-hub.de` (Bug → A3).

## 9. Qualitätsregeln

Beweise statt Behauptungen (Read-Back BEIDE Seiten, Klick-Delta, md5). DEV grün ≠ PROD grün. Kein rohes SQL, kein `drush ev`. Secrets nie in argv/Output. Max 2 Retries, dann Eskalation.

## 10. Audit-Nachweis (3 Reviewer, 04.11.2026, 34 Funde)

- **P1 Drupal-Hub:** 1 kritisch (Webhook-Sequenzierung A6 vor B5), 4 wichtig (Revisions-Parität entfällt, JSON-LD-Offer-URL, shopify_domain-Validierung trim/lowercase, footer_phone), 4 Hinweis (getChangeList-Beweis, Hook-Nummer 8037, DEV ohne Produkt-Nodes, cta_url tackle=/blog)
- **P2 Shopify/Extern:** 4 kritisch (nur 1/3 Hubs mit Webhooks, Rechtstexte fehlen, Judge.me fehlt, Scope read_legal_policies), 5 wichtig (API-Version, Shop-E-Mail, watercraft.at-Redirect, Feeds, Notification-Templates), 3 Hinweis (B5 nur Verifikation, Count 164, Footer-Menü)
- **P3 Risiko/Sequenz:** 4 kritisch (Deploy-Löschrisiko, Webhook-Ausfallfenster, Scope-Gate, Rechtstexte-Gate), 7 wichtig (A1 vor A2, B3/B4 nach A6, DNS-Propagation, Redirects, E-Mail-Auth, Backup-Integrität, QR-Timing hinter D3), 2 Hinweis (CSP, Cache-Leak 506)
- Alle 34 Funde in v2 eingearbeitet (übernommen/abgewandelt/korrigiert — siehe Audit-Korrekturen im Kopf).
