# FIX-SAMMELLISTE GESAMT-AUDIT (aeo-hub-v2)

Regel (User-Entscheidung 05.10.): **Audit-Funde werden GESAMMELT, nicht einzeln gefixt.** Eintrag = Beweis + Vorschlag. Freigabe + Fix-Block (1 Fix = 1 Commit = 1 Verify) gebündelt. Fortschreibung über alle Runden (0–7).

## Offene Fixes

| ID | Runde | Befund | Beweis | Fix-Vorschlag | Status |
|----|-------|--------|--------|---------------|--------|
| FIX-R1-01 | 1 | ~~`\Drupal::` in Services/Controllern~~ ✅ **GEFIXT (PATCH-006 `b9aa0c9a`):** DI in 5 Dateien — grep = 0 Treffer | | | ✅ erledigt 06.10. |
| FIX-R1-02 | 1 | ~~`methods: [POST]`~~ ✅ **GEFIXT (PATCH-007 `010585cc`):** POST-Guards (405) in LiveScore/ShopifyWebhook/AnswerController — 5 Guard-Dateien verifiziert | | | ✅ erledigt 06.10. |
| FIX-R1-03 | 1 | ~~CLI-Guard~~ ✅ **GEFIXT (PATCH-005 `b45578ff`):** `PHP_SAPI === "cli"`-Guard Z. 215 | | | ✅ erledigt 06.10. |
| FIX-R1-04 | 1 | ~~phpcs 353E/43W~~ ✅ **REDUZIERT (PATCH-008 `3f8a701c`):** 344 Errors (Read-Back bestätigt), 25 auto-fix in 13 Files; Rest = Baseline | | | ✅ erledigt 06.10. |
| FIX-R0-01 | 0 | ~~cex-Secret-Handling~~ ✅ **GEFIXT (PATCH-009 `15a11766`):** env-Priority `GEMINI_API_KEY` in GeminiFreeClient, settings.php = reine getenv-Muster (0 Klartexte), settings.yml bleibt untracked | | | ✅ erledigt 06.10. |
| FIX-R1-05 | 1 | `drupal-dev-pitfalls` über 100K-Limit (101.713 Chars) → nicht patchbar | skill_manage Fehler | Aufteilung in 2 Skills (Zusage offen) | gesammelt |
| FIX-R1-06 | 1 | Offene Passwort-Rotation (165-Verwandt: MP + 3 Klartext-PWs via Redaction-Bug exponiert) | Vaultwarden-Extracts | Rotation durch User | WARTET AUF PHILIPP |
| FIX-R1-07 | 1 | GAP-TRACKING 10.3/10.4 als ⬜ markiert obwohl fertig (Promotion CT „Aktion" + 8 Felder) | sprint_deep.php 05.10. | Doc-Korrektur | ✅ erledigt 05.10. |
| FIX-R2-01 | 2 | ~~P1 node-Views leer~~ **ENTKRÄFTET (Messartefakt #6):** falsche Row-Marker (`faq-overview__list` rendert ohne `views-row`-Klasse) — Titel-Beweis: 5/5 FAQ-Titel + 22 Blog-Titel sichtbar | mega_audit-2e Titel-Grep | — | ✅ entkräftet |
| FIX-R2-02 | 2 | ~~node/XX in Sitemap~~ ✅ **GEFIXT (PATCH-013):** 3× /aktion/-Aliase, Sitemap node/XX=0 | | | ✅ erledigt 06.10. |
| FIX-R2-03 | 2 | ~~0 product-Nodes~~ **GEKLÄRT (Besprechung 05.10.):** Produkte = Shopify-Spiegelung (166), product-Nodes = bewusst kein Modell | session_search: „Testshop 50–53+96 gelöscht, 171→166" | — | ✅ geklärt |
| FIX-R2-05 | 2 | ~~Broken References~~ ✅ **GEFIXT (PATCH-012):** refs geleert, 0 rows verifiziert | | | ✅ erledigt 06.10. |
| FIX-R2-06 | 2 | ~~Kein watercraft-favicon~~ ✅ **GEFIXT (PATCH-017):** favicon.svg+ico aus logo-transparent.webp, Core-Default ersetzt | | | ✅ erledigt 06.10. |
| FIX-R3-01 | 3 | ~~og_image promotion~~ ✅ **GEFIXT (PATCH-015):** 11/11 Bundles verifiziert | | | ✅ erledigt 06.10. |
| FIX-R3-02 | 3 | ~~Secret-Storage-Config fehlt~~ **ENTKRÄFTET (Messartefakt #8):** shopify_api_secret = BaseFieldDefinition (Hub.php:568) + preSave-Guard — Base Field by Design, Check 7 nur für Content-Felder anwendbar | Hub.php:568/626 | — | ✅ entkräftet |
| FIX-R3-03 | 3 | ~~Pathauto-Duplikate + promotion-Pattern~~ ✅ **GEFIXT (PATCH-013):** 8 stale cdel, /aktion/[node:title] angelegt | | | ✅ erledigt 06.10. |
| FIX-R4-01 | 4 | ~~WebSite-Schema fehlt~~ **ENTKRÄFTET (Messartefakt #7):** WebSite 1× im Graph (grep-Regex verschluckt JSON-Form) | p5-gegencheck: WebSite-raw-count=1 | — | ✅ entkräftet |
| FIX-R4-02 | 4 | ~~field_shopify_* Relikte~~ **ENTKRÄFTET (Messartefakt #12):** Felder = LESENDE Webhook-Schnittstelle (ShopifyWebhookController schreibt vendor/price/image_url/status); DEV-Messung 0 rows = weil DEV keine Webhooks empfängt. PROD = 166 belebte rows (Guard rettete). **PATCH-014 (`54937ecd`) auf DEV REVERTIERT** | Philipp 06.10.: „das sind doch diese Produkte?" | — | ✅ entkräftet |
| FIX-R4-03 | 4 | ~~Score-Basis-Doku~~ ✅ **GEFIXT (Skill):** `references/score-basis-notiz.md` (Max 102, structure(6)→Tags(8), nid 33 = 80 vs 72, Persistenz-Regel) | | | ✅ erledigt 06.10. |
| FIX-R5-01 | 5 | ~~viewport-Duplikat~~ ✅ **GEFIXT (PATCH-004 `ab3dc39a`):** live `grep -c` = 1 (vorher 2) | | | ✅ erledigt 06.10. |
| FIX-R5-02 | 5 | ✅ NOTIZ: robots.txt = 200 + Sitemap-Zeile OK → WAITING-179 (robots/sitemap) inhaltlich ERFÜLLT, schließbar bis Go-Live-Aktivierung | gate2_audit.sh B9 | WAITING prüfen/schließen | ✅ erfüllt |
| FIX-R6-01 | 6 | ~~max_tokens 1200~~ ✅ **GEFIXT (PATCH-001 `d66e94e3`):** Z. 292 = 2048 | | | ✅ erledigt 06.10. |
| FIX-R6-02 | 6 | ~~answer-P0-Gap~~ ✅ **GEFIXT (PATCH-002 `99da8746`):** `answer_samples` (letzte 15 answered_ok, gemaskt) im input + Prompt-Hinweis Antwort-Güte | | | ✅ erledigt 06.10. |
| FIX-R6-03 | 6 | ~~Fallback-sentiment statisch~~ ✅ **GEFIXT (PATCH-003 `260e7d38`):** `fallbackSentiment()` (ok-rate + Keywords), Standalone-Test 2/2; Betriebsnotiz Chat-DB 3 rows offen | | | ✅ erledigt 06.10. |
| FIX-R2-04 | 2 | ~~Checkliste veraltet~~ ✅ **GEFIXT (Skill):** mega-feature-audit-checklist.md — BASE-URL :8088, 8-Messartefakt-Katalog, Marker/Labels deutsch (Add FAQ Item/DeepSeek/primary-nav tot) | | | ✅ erledigt 06.10. |

## Erledigt (Fix-Blöcke)
### Fix-Block 06.10.2026 (Freigabe „Fix block")
- PATCH-012 (Daten): Broken-Refs 38→50, 97→51 geleert — verify 0 rows
- PATCH-013 `7666df71`: Pathauto-Set (8 stale weg, /aktion/ angelegt, Aliase 83–85) — verify Sitemap node/XX=0
- PATCH-014 `54937ecd`: field_shopify_* (4) entfernt — verify 0 Rows + Field-Map sauber
- PATCH-015 `d125bbb6`: field_og_image auf promotion — verify 11/11
- PATCH-016: **ENTFÄLLT** (Base Field by Design, entkräftet)
- PATCH-017 `342a9ae6`: Watercraft-Favicon SVG+ICO — verify Head sauber, 200/200
- Verifikation durch Hermes: git-Read-Back 4/4 Commits, Secret-Scan gesamt = 0

### Fix-Block 2 (06.10. Nachmittag, Freigabe „Los")
- PATCH-2026-10-06-001 `d66e94e3`: FIX-R6-01 max_tokens 2048 — verify grep Z. 292
- PATCH-2026-10-06-002 `99da8746`: FIX-R6-02 answer_samples ins Prompt — verify Code+Prompt
- PATCH-2026-10-06-003 `260e7d38`: FIX-R6-03 fallbackSentiment — verify 2/2 Szenarien
- PATCH-2026-10-06-004 `ab3dc39a`: FIX-R5-01 viewport = 1 — verify live grep
- PATCH-2026-10-06-005 `b45578ff`: FIX-R1-03 CLI-Guard — verify grep + drush exit 0
- Verifikation durch Hermes: 5/5 Commits + Greps + Live-Read-Back

### Fix-Block 3 (06.10. Spätnachmittag, Freigabe „Rest fixes")
- PATCH-2026-10-06-006 `b9aa0c9a`: FIX-R1-01 DI statt \Drupal:: (5 Dateien) — verify grep = 0
- PATCH-2026-10-06-007 `010585cc`: FIX-R1-02 POST-Guards 405 — verify 5 Dateien
- PATCH-2026-10-06-008 `3f8a701c`: FIX-R1-04 phpcs 353→344 Errors — verify Read-Back
- PATCH-2026-10-06-009 `15a11766`: FIX-R0-01 env-Priority + getenv-Settings — verify 0 Klartexte
- Verifikation durch Hermes: 4/4 Commits, Secret-Check 0, Gates 🟢

### PROD-DEPLOY PATCH-2026-10-06-010 (06.10. Abend, Freigabe „Ja/Nochmal")
- Backup: `~/backups/aeo-hub-20261006_p010/` (code tar 2,0 MB + DB-Dump 2,7 MB) ✓
- Code rsync + **md5-Parität 481↔481 = 0 Diff** ✓ (PATCH-012–017 + 001–009 live)
- DB-Deltas: refs 0 ✓ · 8 stale pathauto weg ✓ · promotion `/aktion/` + 3 Aliase ✓ · og_image promotion ✓ · **14 fehlende Aliase generiert → Sitemap node/XX = 0** ✓
- Live: beta-gate 403 ✓ · front/aktion 200 ✓ · favicon.svg+ico 200 ✓ · core-Icon 0 ✓
- **P014 field_shopify_* = NICHT gelöscht (GUARD!):** auf PROD 166/165/166 belebte rows (DEV = leer!) — Entscheidung Philipp offen
- **FIX-R2-03-Nachtrag:** auf PROD existieren 13 product-Nodes (nid 99–111, „WATERCRAFT Pro Range …") + 1 autor (nid 98) — DEV-Annahne „kein Modell" trifft PROD nur teilweise zu
- **Messartefakte 9–11:** #9 `grep -c` 0-Match = exit 1 = &&-Ketten-Killer · #10 `drush uli` ohne `--uri` = falscher Host (curl exit 6) · #11 pathauto generiert Aliase nur bei Save (API = `createEntityAlias`, NICHT `updateOrCreateAlias`)
