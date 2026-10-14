# PLAN — TEAM REWARDS v2: Globale Challenges + Social-Media-Content + Einlösen

> Stand: 09.10.2026 (R5 — nach Experten-Audit Runde 3: 3 Experten, 55 Funde, eingearbeitet; R1 = 28, R2 = 30) · Ziel: Team-Präsentation **15.10.2026**
> Ersetzt das alte `aeo_challenges`-Konzept vollständig. Audit-Historie + Traceability: §12.

---

## 1. Grundidee

Challenges sind **globale Gemeinschaftsaufgaben** (z. B. „50 Blog Posts", „20 Social-Media-Beiträge"),
die das ganze Team gemeinsam abarbeitet. Jeder Beitrag zählt, senkt den Zähler und wird direkt
gutgeschrieben. Social-Media-Challenges sind **Content-Produktion für echte Posts**: Teamer liefern
Bild(er)/Video + kurzen Text, **Philipp lädt das Material im Admin Panel herunter und verwendet es
für echte Posts**. Ist das Ziel erreicht, bekommen alle Mitwirkenden einen Bonus — ausbezahlt,
wenn Philipp die Challenge als „fertig" erklärt. Credits können gegen **Gutscheine/Rabatt eingelöst** werden.

---

## 2. Entscheidungen (Philipp, 09.10. — verbindlich)

| # | Thema | Entscheidung |
|---|-------|--------------|
| 1 | Gutschrift der Beitrag-Credits | **erst nach Veröffentlichung/Freigabe** (nie bei Einreichung/Entwurf) |
| 2 | Credit-Wert pro Beitrag | **pro Challenge einstellbar** (z. B. 200 Credits/Blog-Post) |
| 3 | Bonus bei Zielerreichung | **Höhe pro Challenge einstellbar**, **Verteilungsmodus einstellbar** (`equal` / `proportional`) |
| 4 | Beitragstypen (Content) | **alle Content-Arten möglich** (blog, product, promotion, event pro Challenge wählbar — feste Liste, §3) |
| 5 | Zustand nach Zielerreichung | **Challenge friert ein** — keine neuen Beiträge, bis Philipp „fertig" erklärt |
| 6 | Parallelität | **beliebig viele Challenges parallel aktiv** |
| 7 | Social-Media-Challenges | **JA — 2. Challenge-Typ** (Beitrag / Reel / Story): Teamer laden **Content hoch**, **Philipp prüft im Admin Panel, lädt den Content herunter und verwendet ihn für echte Posts** |
| 8 | Admin-Challenges-Panel | eigener Bereich **„Social-Media-Prüfungen"** inkl. **Download-Funktion** |
| 9 | Rangliste | jeder erscheint mit **User-Namen + Credits + Beitragsanzahl** |
| 10 | Einlösen von Credits | **BLEIBT**: Gutscheine/Rabatt einlösen, sauber neu gebaut |
| 11 | Zweck Social-Uploads | **Content-Produktion/Materiallieferung** (KEINE Nachweise eigener Posts) |
| 12 | Upload-Speicherung (R1 E3-F2) | **immer `private://`**, Zugriff nur Admin (`administer team challenges`) |
| 13 | Rechte am Upload (R1 E3-F3) | **Pflicht-Checkbox** (Klauseln §3B) + Einwilligung wird **persistiert** (`consent_given`, `consent_at`, `terms_version`) |
| 14 | Aufbewahrung/Löschung (R1 E3-F4) | Uploads **6 Monate nach `completed_at`** löschen (Datei + DB); Teamer darf eigene `pending` löschen; Admin kann Einzel-Einreichungen löschen (`file_delete`) |
| 15 | Unpublish-Regel | Einmal veröffentlicht = **Credits bleiben**; Contribution bleibt erhalten (Negativ-Test P7) |
| 16 | Freigabe-Qualität (R2 E3-F3) | **3-Punkte-Checkliste** im Prüfbereich + **10 %-Nachprüfung** (7 Tage, Zufallsauswahl + `recheck_done`-Flag) |
| 17 | Werte-Kalibrierung (R2 E3-F7) | Faustformel **Bonus ≥ 20–30 %** des Durchschnittsverdienstes; Beispielrechnung = Reward-Katalog (P6) |
| 18 | Stellvertreter/Flaschenhals (R2 E3-F10) | **kein Stellvertreter-Feature** — Admin-Zugang wird geteilt (Philipp 09.10.). Statuszeile „abwesend bis …" bleibt |
| 19 | Mix-Faktor gegen Farming (R2 E3-F2) | **JA — einstellbar, Standard = aus** (Ein/Aus + Faktor, Admin-Config) |
| 20 | Startwerte (Philipp 09.10., **Kurs bestätigt 14.10.: 10 Cr = 1 €**) | Blog-Post 200 · Social 50 · Reel 150 · Story 50 Credits; Boni 600/450/750; Gutscheine **10 € = 100 Cr, 20 € = 200 Cr (glatt, kein Mengenbonus — vereinfacht 14.10.)** — alles frei einstellbar |
| 21 | Bonus-Semantik (R3 E1-F7) | **`bonus_credits` = GESAMTTOPF** pro Challenge: `equal` = Topf/N je Mitwirkendem, `proportional` = Anteil nach Contributions — je mit Rest-Credits reihum, Summe = exakt Topf |
| 22 | Upload-Granularität (R3 E1-F5) | **pro Datei eigener Request** (Drupal-seitige Fehlermeldungen); keine 110-MB-Formulare |
| 23 | Zeiten/Kalender (R3 E1-F17, E3-F20) | Wochen = **Mo 00:00–So 23:59 Europe/Berlin**, alle Zeiten `\Drupal::time()` |
| 24 | Prüf-SLA (R3 E3-F16/F17) | Freigabe/Ablehnung/Einlösung **binnen 2 Werktagen**; „älteste offene Einreichung seit X Tagen" im UI |
| 25 | Wertstabilität (R3 E3-F12) | Reward-Preis-Änderungen nur mit **7 Tagen Ankündigung** (Regelblatt) |
| 26 | Zählt / Zählt nicht (R3 E3-F8) | **Zählt:** neuer Beitrag, erstmalig veröffentlicht. **Zählt NICHT:** Bearbeitung bestehender Beiträge, Re-Publish, Übersetzung, Entwurf. Fixe Inhaltstypen-Liste: blog, product, promotion, event |

**Defaults (anpassbar):** bis **10 Bilder** je Einreichung (jpg/png/webp, je max 10 MB); Reel zusätzlich **Video** (mp4/mov; Größe = PROD-Limit); Text max. 500 Zeichen (Plain-Text); Aufbewahrung 6 Monate; **Credit-Ablauf: 12 Monate** (Config `credit_expiry_months`, Vorab-Mail 14 Tage vorher).

---

## 3. Challenge-Typen

**Mapping:** Typ A = `content` · Typ B = `social` (R2 E2-F12).

### Typ A — Content-Challenge (`content`)
- Konfiguration: **Inhaltstyp(en)** (feste Liste: blog/product/promotion/event), **Zielanzahl**, **Credits pro Beitrag**, **Bonus** + **Bonus-Modus**, optional Monat.
- Gutschrift beim **Veröffentlichen** (Teamer → Needs Review → Admin veröffentlicht → **Credits + Zähler −1**).
- **Challenge-Zuordnung (R1 E2-F7, R3 E3-F1):** Dropdown im Beitrags-Formular, gefiltert auf Inhaltstyp;
  **Option „keine passende Challenge" ist immer möglich — die Auswahl blockiert NIEMALS die Veröffentlichung**
  (ohne Zuordnung: keine Credits, kein Zähler). Jeder Beitrag zählt für **genau eine** Challenge.

### Typ B — Social-Media-Challenge (`social`) — Content-Produktion
- Konfiguration: **Format** (`post` | `reel` | `story`), **Zielanzahl**, **Credits pro Freigabe**, **Bonus** + **Bonus-Modus**, optional Monat.
- **Upload-Absicherung (R1 E3-F1/F2/F5, R2 E1-3, R3):**
  - **pro Datei eigener Request** (R3 E2-F2 des E1-Teams: keine Mega-Formulare).
  - MIME per **Magic-Bytes (finfo)** — Whitelist image/jpeg, image/png, image/webp, video/mp4, video/quicktime.
  - **Bilder: EXIF strippen (inkl. GPS)** via GD-Neuencodierung. **Video: Metadaten/GPS strippen via ffmpeg** (P0 prüft PROD-Verfügbarkeit; **fehlt ffmpeg → Video-Upload gesperrt**, bis geklärt — KEIN GPS-Rest).
  - Speicherung **ausschließlich `private://`**, randomisierte Dateinamen.
  - **Content-Fingerprint (R2 E3-F1, R3 E1-F11):** SHA-256 **pro Datei** in Hilfstabelle `team_submission_file_hash` (Indizes (user_id, file_hash), (file_hash)). **Blockierend pro User nur gegen `approved`/`pending`** (Korrektur-Wiedereinreichung nach `rejected` bleibt möglich); über User hinweg Warnung im Prüfbereich.
  - **Honeypot** + **Rate-Limit** (Drupal-Flood, Default 10 Einreichungen/h/User, Config).
  - Text: 500 Z., HTML-Tags entfernen. **Einwilligung persistiert** (`consent_given`, `consent_at`, `terms_version`).
  - **Fairness-Klauseln (R2 E3-F9):** erkennbarer Mehrwert, kein Copy-&-Paste/KI-Dumping, Freigabe endgültig aber begründet; **nach 3 Ablehnungen pro Challenge/User** ist weitere Freigabe nur nach Vier-Augen-Gespräch (R3 E3-F11). Prüf-Kriterien stehen **auch im Upload-Formular** (R3 E3-F18).
- **Prüfflow:** `pending` → Philipp prüft (Checkliste §2-16, Referenz letzte 3 Freigaben des Users):
  **freigegeben** = Credits + Zähler −1 · **abgelehnt** = mit Begründung (`rejected` bleibt Verlauf, korrigiert = neuer `pending`).
- Formate = getrennte Challenges („50 Beiträge", „10 Reels", „30 Stories" parallel).

---

## 4. Challenge-Lifecycle (global) + Edit-Regeln

**Status-Matrix:** `draft` → `active` → `frozen` → `completed` → `archived`

| Von → Nach | Auslöser |
|---|---|
| draft → active | Admin aktiviert |
| draft → (gelöscht) | nur solange ohne Beiträge |
| active → frozen | Zähler erreicht 0 (automatisch, atomar) |
| active → draft | Admin zurück in Entwurf (nur solange keine Contributions) |
| **active → completed** | **Admin „vorzeitig beenden"** (R3 E1-F3/E3-F5 — Sackgassen-Exit): Bonus nur an Mitwirkende, Topf unverändert (= Topf/N bzw. Anteile zum Abbruchzeitpunkt) |
| frozen → completed | **Philipp „Fertig erklären"** (atomar, R1 E2-F2) |
| completed → archived | Admin-Button |

```
DRAFT → ACTIVE ── Zähler 0 ──> FROZEN ── „Fertig erklären" ──> COMPLETED ──> ARCHIVED
                │                  │                              │
                │ Beiträge zählen │ keine neuen Beiträge          │ Bonus AUTOMATISCH
                │ Credits laufend │ Badge „wartet auf Fertig"     │ an alle Mitwirkenden
                └── „vorzeitig beenden" (Override) ───────────────┘
```

- **Freeze-Regel (R3 E3-F4):** vor Freeze eingereichte Beiträge zählen mit — das Ziel kann **übertroffen** werden (Zähler zeigt „0 — Ziel erreicht (+N)"), kein Zurückweisen.
- **Zähler-Anzeige:** „**X von Y geschafft — noch Z**" (Fortschritt primär, Balken wächst).
- **Edit-Regeln (R1 E2-F12):** `credits_per_unit`/`bonus_credits`/`bonus_mode` änderbar bis „Fertig erklären" (nur neue Contributions, Snapshots). `target` nur im `draft`. Nach COMPLETED nur Archivierung.
- **Monatsverhalten (R3 E1-F4):** `month` ist **Beschriftung/Filter**, KEIN Auto-Reset. Der alte **Monthly-Reset-Cron wird gestrichen** (§10). Status-Mapping der Migration enthält `expired → archived` + Catch-All (§5).

---

## 5. Datenmodell (Ziel-Architektur + D11-Umsetzung)

### `team_challenge` (umbauen — BESTEHENDE Entity mit Daten)
Felder: Titel, Beschreibung, **typ** (`content`|`social`), **content_types** (`string_long`, komma-separiert, max. 4 Werte — R3 E2-F5), **social_format**, **target**, **credits_per_unit**, **bonus_credits** (GESAMTTOPF, §2-21), **bonus_mode**, status (5 Werte), month, **completed_at** (immutable, gesetzt bei „Fertig erklären"/„vorzeitig beenden" — Basis der Aufbewahrungs-Löschung, R3 E1-F8), created_by, created/changed.

**Migration (korrigiert nach Repo-Mustern, R3 E1-F2/R3 E2-F1/F6):**
- **Deploy-Reihenfolge:** Code mit neuen `baseFieldDefinitions()` **VOR** `drush updb` deployen (sonst `installFieldStorageDefinition`-Fehler).
- **Neue Felder** → exakt nach Muster `aeo_multihub_update_8026`: `entityDefinitionUpdateManager()->installFieldStorageDefinition()` (managed Schema **und** Registry — **KEIN** rohes `schema()->addField()`, keine Doppelung).
- **Geänderte Felder** → `updateFieldStorageDefinition()` (Muster 8025). **Entity-Keys-Änderungen** → `updateEntityType()`. Danach `clearCachedFieldDefinitions()` + `clearCachedDefinitions()`.
- **Altfelder entfernen** (`metric`, `difficulty`, `is_template`, `credits`) → **`uninstallFieldStorageDefinition()`** — Roh-Drop erzeugt Schema-Fatals (R3 E1-F2). Drops als **eigenes Update-Hook 2, erst NACH erfolgreichem P8-Render-Probe** laufen lassen (Rollback-Punkt, R3 E1-F9).
- **Datenmigration (R3 E2-F2/F3/F4, R3 E1-F18):**
  - `credits → **bonus_credits**` (Alt = Abschlussbonus! **NICHT** `credits_per_unit` — 1:1 wäre ein Business-Logik-Bruch). `credits_per_unit` = Default 200.
  - Status: `draft→draft`, `active→active`, `expired→archived`, **Catch-All: sonstige → `archived` + Watchdog-Warnung** je abweichendem Wert.
  - `COALESCE(credits, 0)`; neue String-Felder mit Leerstring initialisieren.
- *Verifiziert:* `uuid`/`created_by` existieren (keine UUID-Migration); Entity **nicht revisionable** (keine Revisions-Parität nötig).

### `team_contribution` (NEU — Nachweis + Zähler)
challenge_id (unsigned), user_id (unsigned), ref_type (**max_length 20, required**), ref_id (**unsigned, required**), **credits_awarded** (Snapshot), created.
- **Composite-UNIQUE (ref_type, ref_id)** als DB-Unique-Key + Applikations-Existenz-Check. **Beide Felder `not null` (R3 E2-F8):** NULLs würden den UNIQUE in MySQL aushebeln. `ref_type` max_length 20 vermeidet Index-Limit-Probleme (R3 E2-F7).
- Zähler = `target − COUNT(contributions)` · „Mitwirkende" = DISTINCT user_id · Indizes: (challenge_id), (user_id), UNIQUE (ref_type, ref_id).
- **Engine InnoDB, Charset utf8mb4 (Drupal-Defaults); Fremdschlüssel auf Applikationsebene (Drupal-Standard)** — für alle neuen Tabellen (R3 E2-F15).

### `team_social_submission` (NEU — Content-Material)
challenge_id, user_id, **images** (mehrere, `private://`), **video** (optional, `private://`), **text** (500 Z.), status (`pending`|`approved`|`rejected`), admin_note, **consent_given**, **consent_at**, **terms_version**, created, **changed** (EntityChangedTrait, R3 E2-F11), reviewed_at, reviewed_by.
- **Bild-Reihenfolge = `delta` der Field-Data-Tabelle; Upload-Widget garantiert Ordnung** (Upload-Reihenfolge/Drag-Sort) (R3 E2-F10).
- **Hilfstabelle `team_submission_file_hash`:** submission_id, user_id, file_hash (SHA-256 pro Datei), created + Indizes (user_id, file_hash), (file_hash) (R3 E2-F9).
- **Feld-Typ-Spike (R2 E1-3):** `BaseFieldDefinition::create('image')` auf Custom-Entity testen (0.25 T, `data_table`-Anforderung). Fallback: `entity_reference` auf `file` + manuelles Widget.
- Teamer darf eigene `pending` löschen. **Doppel-Submit:** `#once`-Button + Dedup (1 `pending` pro User/Challenge) + Rate-Limit.

### `team_credit` (Ledger)
user_id (unsigned), **amount (SIGNED integer — enthält negative Buchungen!** R3 E2-F13), source (`challenge_unit`|`challenge_bonus`|`social_unit`|`mix_bonus`|`redeem_debit`|`redeem_refund`|**`expiry_debit`**), challenge_id (unsigned), expires_at, created.
- **Indizes (R3 E2-F12):** (user_id), (user_id, created), (challenge_id), (expires_at).
- Guthaben = `SUM(amount)`; negatives Guthaben unmöglich (atomarer Check).
- **Ablauf-Regel (R3 E1-F14/E3-F7):** Gutschriften verfallen **12 Monate** nach `created` (Config `credit_expiry_months`), **nur positive Quellen**; Verfall = eigener `expiry_debit`-Eintrag; Debits expiren nie. **Vorab-Mail 14 Tage vorher**, Ablaufdatum im Guthaben sichtbar, Regelblatt-Bullet.

### Mix-Bonus (Entscheidung 19: einstellbar, Standard = AUS)
- Config: Ein/Aus + Faktor (z. B. 1.3). Regel (wenn an): User mit Beiträgen in ≥ 2 Challenge-Typen im Monat → Faktor auf alle Beitrag-Credits des Monats, **nachschüssig** zum Monatsende (`mix_bonus`).

### `team_reward` / `team_redemption`
- Reward: Titel, Beschreibung, credits_cost, **is_active**, sort_weight. Preise nur mit 7-Tage-Ankündigung änderbar (§2-25).
- Redemption-Semantik (R1 E2-F5): **Einlösen = SOFORTIGE Abbuchung** · **approve = NUR Statuswechsel** · **reject = Rückbuchung in derselben Transaktion** · flache Transaktionen (R1 E2-F4).

### Rangliste + Teamer-Verläufe
**User-Name + Credits + Beitragsanzahl** — Gesamt + **Wochen-Rangliste** (Mo–So Europe/Berlin) + **Eigenfortschritt**. Seite **„Meine Credits"**: kompletter Verlauf (Quelle, Challenge, Datum, Betrag, Ablaufdatum) (R3 E3-F6).

### Architektur-Bausteine
- **Services:** CreditService, NotificationService, LeaderboardService (bleiben) · **NEU** (Skelette+Interfaces in P1): `ContributionService`, `SocialSubmissionService`, `ChallengeLifecycleService` · **ENTFALLEN:** ChallengeProgressService, ChallengeCompletionService.
- **Config `aeo_challenges.settings`** (rate-limit, mix-bonus, credit_expiry_months, recheck-Quote) + **`aeo_challenges.admin_status`** (message + until — Speicherort der „abwesend"-Statuszeile, R3 E1-F13).
- **Permissions:** bestehende + **`submit social content`** → Rolle **`content_editor`** (R3 E1-F19b). Admin = `administer team challenges`.
- **Mail-Keys (R3 E1-F19a):** `contribution_published`, `social_submitted`, `social_approved`, `social_rejected`, `challenge_frozen`, `bonus_credited`, `redemption_requested`, `redemption_resolved`.
- **Routen (NEU):** Upload-Formular (pro Datei), Social-Prüf-Übersicht + Einzelprüfung, Datei-Download, ZIP je Einreichung, Sammel-ZIP, „Fertig erklären"/„vorzeitig beenden" (POST, CSRF), Teamer-Dashboard, „Meine Credits", Einlösen-Formular.
- **Hooks:** `hook_node_insert/update` (Veröffentlichung + Challenge-Auswahl; Unpublish löscht KEINE Contribution), `hook_entity_insert/update` `team_social_submission` (Mails, erst P4), `hook_cron` (Credit-Ablauf + Aufbewahrungs-Löschung ab `completed_at`). Alt: `node_presave`-Completion + Cron-Progress + **Monthly-Reset** entfernen. **`hook_uninstall` `$protected_tables` um `team_contribution`, `team_social_submission`, `team_submission_file_hash` erweitern** (R3 E1-F16).

---

## 6. Flows im Detail

### A) Content-Beitrag → Credits
1. Teamer wählt Challenge (Dropdown, **„keine passende Challenge" möglich — blockiert nie**, R3 E3-F1) → reicht ein (Needs Review).
2. Admin veröffentlicht.
3. **Post-Save (unpublished→published):** Contribution (idempotent, UNIQUE ref) + `credits_per_unit` + Zähler — **sofort**.
   - **Atomarität:** Contribution + Credit in einer Transaktion. Bei Fehler: **kein Publish-Rollback** — Watchdog + Mail an Philipp + **Marker „Credits folgen"** am Beitrag/auf Dashboard (R3 E3-F2) + Nachtrag per Admin-Credit.
   - **Unpublish:** Contribution bleibt (Negativ-Test P7). Re-Publish = keine 2. Gutschrift (UNIQUE).
4. Zähler 0 → atomarer Freeze (Mail + Badge). **Vor Freeze eingereichte Beiträge zählen mit** (Übertreffen erlaubt).

### B) Social-Einreichung → Prüfung → Credits + Download
1. **Pro Datei Upload-Request** (R3 E1-F5) + Text + **Rechte-/Fairness-Checkbox** (persistiert) → `pending`.
2. Mail an Philipp. **Statuszeile:** „Offene Prüfungen: N — älteste seit X Tagen — Philipp prüft / abwesend bis …" (R3 E3-F16).
3. Prüfbereich: Vorschau + **3-Punkte-Checkliste** + Referenz letzte 3 Freigaben des Users + Cross-User-Hash-Warnung; **Freigeben / Ablehnen** (Begründung) + **Löschen**.
4. Freigabe: `approved` + Contribution + Credits + Zähler −1 + Mail. Ablehnung: `rejected` + Grund-Mail — **Grund + letzte 3 Prüfergebnisse dauerhaft im Teamer-Dashboard** (R3 E3-F3).
5. **Downloads:** pro Datei, **Einreichung als ZIP** (inkl. Textdatei), **Sammel-ZIP** (nur `approved`). ZIP = `ZipArchive` Temp-Datei + BinaryResponse + shutdown-Cleanup; **harte Obergrenze 150 MB / 20 Einreichungen** (Überschreitung = klare Meldung).
6. Zähler 0 → `frozen`.

### C) Fertig erklären / Vorzeitig beenden → Bonus (atomar)
1. Erster Schritt der Transaktion: `UPDATE team_challenge SET status='completed', completed_at=NOW() WHERE id=:id AND status IN ('frozen','active')` — nur bei affected rows = 1 weiter (verhindert Doppel-Bonus). Aus `active` nur per explizitem „vorzeitig beenden"-Button (R3 E1-F3).
2. Bonus = **GESAMTTOPF `bonus_credits`** (§2-21): 0 Mitwirkende → kein Bonus + Hinweis · `equal` = Topf ÷ N je Mitwirkendem · `proportional` = `floor`-Anteil nach Contributions — beide mit **Rest-Credits reihum** (größte-Reste-Methode), **Summe = exakt Topf**. Bei „vorzeitig beenden": N bzw. Anteile zum Abbruchzeitpunkt.
3. Alle `challenge_bonus`-Gutschriften in derselben Transaktion.
4. **Mails NACH Commit** + Watchdog.

### D) Einlösen (sauber neu)
1. „Einlösen" (`#once` + Dedup): **sofortige Abbuchung** + `pending` in einer Transaktion (atomarer Guthaben-Check).
2. Mail an Philipp + Bestätigung an User. **„Offene Einlösung seit X Tagen" im Dashboard** (R3 E3-F17).
3. Admin: `approved` (nur Statuswechsel, **SLA 2 Werktage**) oder `rejected` + **Rückbuchung in derselben Transaktion**. Bei SLA-Verzug: Teamer kann Rückbuchung verlangen (Regelblatt). Differenzierte Fehlermeldungen (R1 E2-F14).

### E) Verhalten bei Fehlern
- Gutschrift-Fehler → Beitrag bleibt veröffentlicht, „Credits folgen"-Marker, Mail+Watchdog, Nachtrag per Admin-Credit.
- Upload-Fehler → klare Meldung (Typ/Größe/Rate/Hash/Video-Metadaten), nichts halb gespeichert.
- `frozen` → Uploads/Beiträge im UI deaktiviert („Challenge erreicht – wartet auf Fertig-Erklärung").
- Alle Meldungen **auf Deutsch** mit Grund.

---

## 7. Admin „Challenges Panel"

- **Übersicht:** alle Challenges (Typ, Zähler „X von Y — noch Z", Status, Credits/Bonus-**Topf + Modus + Beispiel** (R3 E3-F10)), Aktionen: bearbeiten, aktivieren, **„Fertig erklären"** (nur frozen), **„vorzeitig beenden"** (active), archivieren.
- **Challenge anlegen/bearbeiten:** Typ A/B, Ziel, Credit-Wert, Bonus-Topf + Modus, Format bzw. Inhaltstyp(en).
- **„Social-Media-Prüfungen":** pending-Liste, Prüf-View (Checkliste + Referenz-Freigaben), Freigeben/Ablehnen mit Begründung, Löschen, Downloads (Datei/ZIP/Sammel-ZIP).
- **„Nachprüfung fällig"** (10 % Zufallsstichprobe, 7 Tage, `recheck_done`-Flag) · **Einlösungen** (SLA-Anzeige) · **Rangliste** · **manuelle Credit-Gutschrift** · **Status „abwesend bis …"** (Config `admin_status`).
- Alle Admin-Routen: `administer team challenges` + CSRF.

## 8. Teamer-UI

- Dashboard: laufende Challenges („X von Y geschafft — noch Z" + Balken; **Karte zeigt Bonus-Topf + Modus + Beispiel**), eigene Beiträge (inkl. „Credits folgen"-Marker), Upload-Button (Prüf-Kriterien sichtbar), Status eigener Einreichungen (**Grund + letzte 3 Prüfergebnisse**, Löschen bei pending), **Wochen- + Gesamt-Rangliste** (Mo–So Europe/Berlin), **Eigenfortschritt** („diese Woche N — letzte Woche M"), Guthaben **mit Ablaufdatum**, **„Meine Credits"** (Verlauf), Einlösen-Button (**„offene Einlösung seit X Tagen"**), **Prüf-Statuszeile** (SLA-Anzeige + „abwesend bis …").
- *Ausbaustufe (nicht MVP):* Badges/Teilziele, SimHash-Ähnlichkeitswarnung, Challenge-Serien-Level.

## 9. Mails (Aufrufer explizit je Flow)

| Ereignis (Mail-Key) | Empfänger | Ort |
|----------|-----------|-----|
| Beitrag veröffentlicht → Credits (`contribution_published`) | User | A.3 |
| Neue Social-Einreichung (`social_submitted`) | **Philipp** | B.1 |
| Social freigegeben / abgelehnt (`social_approved`/`social_rejected`) | User | B.4 |
| Challenge erreicht (`challenge_frozen`) | Philipp + Mitwirkende | A.4 |
| Bonus (`bonus_credited`, NACH Commit) | Mitwirkende | C.4 |
| Neue Einlösung (`redemption_requested`) | Philipp | D.1 |
| Einlösung bestätigt/abgelehnt (`redemption_resolved`) | User | D.3 |
| **Credit-Ablauf-Warnung (14 Tage vorher)** | User | cron |

**Regel:** Mails **nie in** DB-Transaktionen — immer nach Commit + Watchdog.

## 10. Ablösung Alt-System

- Persönliche Metriken + Cron-Completion + **Monthly-Reset-Cron** (R3 E1-F4) → ersetzt/entfernt.
- `ChallengeProgressService` + `ChallengeCompletionService` + `node_presave`-Completion entfernen.
- `aeo_challenge_completions`: per Update-Hook **archivieren** (Timestamp-Umbenennung).
- Alt-Defekte (E2E-Beweise 09.10.): #markup-Formular (→ echtes Form API), Feldnamen-Fehler, Notification ohne Aufrufer, Presave-Timing — sauber neu.
- **Worktree-Legacy-Fixes (CreditService + services.yml) VOR P1 committen** (R3 E1-F20).
- **`hook_uninstall` `$protected_tables`** erweitern (§5).

## 11. Phasenplan (DoD je Phase; „blockiert von" = Abhängigkeiten, R3 E1-F15; **Kalender neu geschnitten, R3 E1-F1**)

| Phase | Inhalt | Aufwand | Ziel | blockiert von | Abnahme (Kriterien) |
|-------|--------|---------|------|--------------|---------------------|
| **P0 (SOFORT)** | Externe Klärungen (Hoster-Vorlauf 1–3 Tage!): PROD-Web-PHP + Limits, SMTP-Echtversand-Test, **ffmpeg-Verfügbarkeit** (Video-Strip!), Rechtstext-Check | 0.5 T | **heute** | — | Limits notiert; Echt-Mail im Posteingang; ffmpeg ja/nein dokumentiert |
| **P1** | **Worktree committen**; Schema-Migration `team_challenge` (Repo-Muster §5!), `team_contribution` + `team_social_submission` + `team_submission_file_hash` (UNIQUE/Indizes), Altfelder via `uninstallFieldStorageDefinition` (Drops nur in Update-Hook 2, läuft erst nach P8-Probe), `team_redemption`-Semantik, CreditService flach+Logger, Altdaten-Archiv, **3 NEU-Services als Skelette**, Permission `submit social content` (→ `content_editor`), Configs (`settings`, `admin_status`) | 2 T | 11.10. | — | `drush updb` sauber auf Alt-DATEN (2 Alt-Challenges migriert, `credits` → `bonus_credits`!); UNIQUE feuert bei Duplikat; phpstan: **keine NEUEN Fehler** (Alt-Niveau vorher messen) |
| **P2** | Typ-A: Post-Save-Hook, Challenge-Dropdown (blockiert nie!), Gutschrift atomar, Zähler, Freeze (Übertreffen-Regel), Unpublish-Regel | 1.5 T | 12.10. | P1 | E2E: Beitrag→Credits sofort; Re-Publish = KEIN 2. Credit; Freeze bei 0; „keine Challenge"-Veröffentlichung funktioniert |
| **P3a** | Typ-B-Upload (**Spike image-Feld 0.25 T**), Upload pro Datei (MIME/EXIF/Video-Strip/private/Hash-Hilfstabelle/Honeypot/Flood/Checkbox-Persistenz), pending-Dedup | 2 T | 13.10. | P1, P0 (Limits/ffmpeg) | Upload-E2E + Fuzzing abgewiesen; EXIF-/Video-Metadaten-Strip bewiesen (Vorher/Nachher); Hash-Block gegen `approved`, Freigabe nach `rejected` möglich |
| **P3b** | Admin-Prüfbereich (Checkliste + Referenz-Freigaben + Nachprüfung), Freigeben/Ablehnen, Downloads/ZIP (ZipArchive-Temp) | 1.5 T | 13.10. | P2, P3a | Freigabe→Credits+Zähler; Ablehnung→Grund-Mail + Dashboard-Verlauf; ZIP landet auf Disk |
| **P4** | „Fertig erklären" + **„vorzeitig beenden"** + Bonus (Topf, equal/proportional, Rest) + **Mix-Bonus** + **Mail-Verdrahtung komplett** (inkl. Ablauf-Warnung) | 1 T | 14.10. | P2 | Race-Test = 1× Bonus; Mails im Posteingang; 0-Mitwirkende-Fall; Topf-Summe exakt; Mix-Bonus DoD |
| **P5** | Einlösen (Sofort-Abbuchung/Rückbuchung, SLA-Anzeige) + Ranglisten (Gesamt/Woche Mo–So Berlin) + Dashboard (inkl. „Meine Credits", „Credits folgen", Ablaufdatum) | 1.5 T | 14.10. | P3a/P3b | Einlösen→Debit; reject→Refund (Ledger-Summe = 0); Rangliste zeigt Namen; Verlauf vollständig |
| **P6** | **Präsentationspaket (kritischer Pfad 15.10.!):** 1-Seiten-Regelblatt (10 Bullets inkl. **Zählt/Nicht-Zählt, Credit-Ablauf, SLA, Abwesenheit, Wertstabilität**), Reward-Katalog mit Beispielrechnung (Startwerte E20), Story-Beispiel, **Launch-Challenge(n) live angelegt + aktiviert** (R3 E3-F13), **Demo-Script** (Regelblatt+Katalog+Challenge-Ansicht+1 Live-Freigabe, R3 E3-F15) | 1 T | 14.10. | P2 (Launch-Challenge) | Regelblatt ≤ 1 Seite; Launch-Challenge im System sichtbar; Demo-Script vorhanden |
| **P7** | E2E + Race (Re-Publish, doppelte Freigabe, doppelter Klick) + **Unpublish-Negativtest** + **Freeze-Mitten-Review-Test** + Upload-Fuzzing + Mail-Echtzustellung + **Backup-Restore inkl. private://** + Rollback-Übung | 1 T | **15.10. vormittags** | P2–P6 | Alle E2E grün mit Beweisen; Restore läuft |
| **P8** | PROD-Deploy **nach der Präsentation**: Backup → Deploy → md5-Verify → updb+cr → Render-Probes → **Update-Hook 2 (Altfeld-Drops)** → **Beta-Gate-Readback** (Status der Beta-Sperre von PROD ablesen) | 0.5 T | **15.10. nachmittags** | P7 | Philipp testet auf PROD |

- **QA-Gates (jede Phase):** phpstan (keine neuen Fehler) + php -l + `drush cr` + **CSRF für neue POST-Routen** + Funktionsbeweis (DB/DOM) + DoD.
- **Rollback-Policy (R3 E1-F9):** (1) Backup vor Deploy = Restore-Punkt; (2) Code-Rollback vor `updb` ohne Restore möglich, **nach `updb` nur mit DB-Restore** (daher Altfeld-Drops erst in Update-Hook 2 nach Probe); (3) Entscheidung rollback vs. fix-forward: **Philipp**; (4) akzeptierter Datenverlust bei Restore = Stand seit Backup; (5) Rollback-Übung in P7 gegen DEV-Kopie.
- **Verbindlicher Fallback:** **Präsentation 15.10. zeigt DEV** (P5/P6-Stand). Deploy erst danach. Kein halbes Deploy. P6 ist code-frei und läuft parallel.
- **Muss vs. Ausbaustufe (R3 E1-F1):** Wenn Zeit fehlt, wandern **Sammel-ZIP + 10 %-Nachprüfung + Wochen-Rangliste** hinter die Präsentation — Kern-MVP (Challenges, Credits, Social-Upload/Prüfung, Einlösen, Regelblatt) hat Vorrang.

## 12. Audit-Historie & Traceability

**R1 (28 F) + R2 (30 F):** eingearbeitet in R3/R4 (Matrizen in git-Historie).
**R3 (09.10., „frisch von vorne"):** E1 System-Architekt (20 F, AENDERN 82 %) · E2 SQL-Schema (15 F, AENDERN 85 %) · E3 Product-Owner (20 F, AENDERN 88 %) → eingearbeitet in R5 (Kürzel R3 E1-Fx usw.):

| R3-Fund | Thema | → Abschnitt |
|---|---|---|
| E1-F1 | Kalender unmöglich (12 PT, 3.5 PT/Tag) → P7/P8 auf 15.10. | §11 |
| E1-F2 / E2-F1 | Migration nach Repo-Muster 8026/8025, Drop = `uninstallFieldStorageDefinition` | §5, §11 P1 |
| E1-F3 / E3-F5 | „vorzeitig beenden" (active→completed) | §4, §6C, §7 |
| E1-F4 | Monthly-Reset-Cron streichen, `expired`-Catch-All | §4, §5, §10 |
| E1-F5 / E2-22 | Upload pro Datei (post_max_size-Falle) | §2-22, §3B, §6B |
| E1-F6 | Video-GPS/Metadaten: ffmpeg-Strip, sonst Upload gesperrt | §3B, §11 P0/P3a |
| E1-F7 | Bonus-Semantik = Gesamttopf | §2-21, §5, §6C |
| E1-F8 | `completed_at` für Aufbewahrungs-Löschung | §5 |
| E1-F9 | Rollback-Policy + Drop erst nach Probe | §11 |
| E1-F10 / E3-F14 | ~~Zahlen auf krit. Pfad~~ → erledigt durch Entscheidung 20 | §2-20 |
| E1-F11 | Hash pro Datei, Block nur gegen approved/pending | §3B, §5 |
| E1-F12 | Consent persistieren | §2-13, §5 |
| E1-F13 | Config `admin_status` für „abwesend" | §5, §7 |
| E1-F14 / E3-F7 | Credit-Ablauf 12 Monate, `expiry_debit`, Warn-Mail | §2-Defaults, §5, §9 |
| E1-F15 | Abhängigkeitsspalte „blockiert von" | §11 |
| E1-F16 | `hook_uninstall` `$protected_tables` erweitern | §5, §10 |
| E1-F17 / E3-F20 | Zeiten Europe/Berlin, Woche Mo–So | §2-23, §8 |
| E1-F18 / E2-F2 | `credits → bonus_credits` (Alt = Abschlussbonus!) | §5 |
| E1-F19 | Mail-Keys, Rolle `content_editor`, Nachprüfung-Flag, Flood | §5, §11 |
| E1-F20 | Worktree committen, phpstan = keine NEUEN Fehler | §10, §11 P1 |
| E2-F3 | Status-Migration Catch-All | §5 |
| E2-F4 | COALESCE/Leerstring-Init | §5 |
| E2-F5 | `content_types` = string_long, max. 4 Werte | §5 |
| E2-F6 | Code VOR updb deployen | §5, §11 P1 |
| E2-F7/F8 | ref_type max_length 20 + NOT NULL (UNIQUE-Schutz) | §5 |
| E2-F9 | `team_submission_file_hash` mit Indizes | §5 |
| E2-F10 | Bild-Reihenfolge = delta, Widget garantiert Ordnung | §5 |
| E2-F11 | `changed` ergänzt | §5 |
| E2-F12 | Ledger-Indizes (4×) | §5 |
| E2-F13 | `amount` signed | §5 |
| E2-F14/F15 | unsigned IDs, InnoDB/utf8mb4 dokumentiert | §5 |
| E3-F1 | Dropdown blockiert nie („keine passende Challenge") | §3A, §6A |
| E3-F2 | „Credits folgen"-Marker | §6A, §6E, §8 |
| E3-F3 | Ablehnungsgrund + letzte 3 Prüfergebnisse im Dashboard | §6B, §8 |
| E3-F4 | Freeze-Mitten-Review-Regel (Übertreffen erlaubt) | §4, §6A |
| E3-F6 | „Meine Credits"-Verlauf | §5, §8 |
| E3-F8 | Zählt/Nicht-Zählt-Liste + feste Typen-Liste | §2-26 |
| E3-F9 | Abwesenheitsregel ins Regelblatt | §2-24, §11 P6 |
| E3-F10 | Bonus-Topf + Modus auf Challenge-Karte | §7, §8 |
| E3-F11 | 3× Ablehnung → Vier-Augen-Gespräch | §3B |
| E3-F12 | Reward-Preise: 7-Tage-Ankündigung | §2-25 |
| E3-F13 | Launch-Challenge live zum Mitmachen = P6-Deliverable | §11 P6 |
| E3-F15 | Demo-Script = P6-Deliverable | §11 P6 |
| E3-F16/F17 | Prüf-SLA 2 Werktage + „offene seit X Tagen" | §2-24, §6B, §6D |
| E3-F18 | Prüf-Kriterien auch im Upload-Formular | §3B |
| — | **False Positives (verifiziert):** E2-F1 „8025 nutzt updateEntityType" (Code zeigt `updateFieldStorageDefinition`, Z.1626 — Kern über 8026-Muster gelöst) · „uuid/created_by fehlt" (R2) · „Revisions-Parität" (R2) · „PHP 7.2" (R1) | §5, §12 |

## 13. Offene Punkte (klein — Restbestand)

1. **Bonus = Gesamttopf** (§2-21) ist meine Festlegung aus E1-F7 — Philipp: widersprechen, falls „pro Kopf" gemeint war.
2. **Deploy 15.10. nach der Präsentation** (§11) — bestätigt? (Präsentation zeigt DEV.)
3. **P0-Ergebnisse** (Limits, SMTP, **ffmpeg**) abwarten — ffmpeg-Nein sperrt Video-Uploads (§3B).
