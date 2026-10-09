# PLAN — TEAM REWARDS v2: Globale Challenges + Social-Media-Content + Einlösen

> Stand: 09.10.2026 (R4 — nach Experten-Audit Runde 2: 3 Experten, 30 Funde, eingearbeitet; R1 waren 28 Funde) · Ziel: Team-Präsentation **15.10.2026**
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
| 4 | Beitragstypen (Content) | **alle Content-Arten möglich** (Blog, Produkt, Aktion … pro Challenge wählbar) |
| 5 | Zustand nach Zielerreichung | **Challenge friert ein** — keine neuen Beiträge, bis Philipp „fertig" erklärt |
| 6 | Parallelität | **beliebig viele Challenges parallel aktiv** |
| 7 | Social-Media-Challenges | **JA — 2. Challenge-Typ** (Beitrag / Reel / Story): Teamer laden **Content hoch (Bilder + kurzer Text, bei Reel zusätzlich Video)**, **Philipp prüft im Admin Panel, lädt den Content herunter und verwendet ihn für echte Posts** |
| 8 | Admin-Challenges-Panel | eigener Bereich **„Social-Media-Prüfungen"** inkl. **Download-Funktion** |
| 9 | Rangliste | jeder erscheint mit **User-Namen + Credits + Beitragsanzahl** |
| 10 | Einlösen von Credits | **BLEIBT**: Gutscheine/Rabatt einlösen, sauber neu gebaut |
| 11 | Zweck Social-Uploads | **Content-Produktion/Materiallieferung** (KEINE Nachweise eigener Posts) |
| 12 | Upload-Speicherung (R1 E3-F2) | **immer `private://`**, Zugriff nur Admin (`administer team challenges`) |
| 13 | Rechte am Upload (R1 E3-F3) | **Pflicht-Checkbox**: Urheber-/Nutzungsrechte + Einwilligung zur Verwendung für Social-Media-Posts + Hinweis zu abgebildeten Personen + Fairness-Klauseln (§3B) |
| 14 | Aufbewahrung/Löschung (R1 E3-F4) | Uploads **6 Monate nach Challenge-Abschluss** automatisch löschen (Datei + DB); Teamer darf **eigene pending-Einreichungen** löschen; Admin kann Einzel-Einreichungen löschen (`file_delete`) |
| 15 | Unpublish-Regel | Einmal veröffentlicht = **Credits bleiben**; Contribution bleibt bei Unpublish erhalten (Negativ-Test P7) |
| 16 | Freigabe-Qualität (R2 E3-F3) | **3-Punkte-Checkliste** im Prüfbereich (Qualität/Text/Unterschiedlichkeit) vor Freigabe; **10 %-Nachprüfung** nach 7 Tagen (Dashboard-Liste) |
| 17 | Werte-Kalibrierung (R2 E3-F7) | Vor der Präsentation: **3 Beispiel-Challenges durchrechnen** + Faustformel **Bonus ≥ 20–30 %** des Durchschnittsverdienstes; Ergebnis = Reward-Katalog (P6) |
| 18 | Stellvertreter/Flaschenhals (R2 E3-F10) | **kein Stellvertreter-Feature nötig** — der Admin-Zugang wird von mehreren Personen genutzt (Philipp 09.10.). Statuszeile „abwesend bis …" bleibt als Minimum. *Hinweis: Aktionen erscheinen unter einem Konto (keine Personen-Attribution).* |
| 19 | Mix-Faktor gegen Farming (R2 E3-F2) | **JA — aber einstellbar, NICHT Default** (Standard = aus). Ein/Aus + Faktor im Admin frei konfigurierbar |
| 20 | Startwerte (Philipp 09.10.) | Blog-Post 200 · Social 50 · Reel 150 · Story 50 Credits; Boni 600/450/750; Gutscheine 10 € = 1.000 Cr, 20 € = 1.900 Cr — **alles frei einstellbar** (Architektur: `credits_per_unit`, `bonus_credits`, `credits_cost` = editierbare Felder) |

**Defaults (anpassbar):** bis **10 Bilder** je Einreichung (jpg/png/webp, je max 10 MB); Reel zusätzlich **Video** (mp4/mov; max. Größe = PROD-Limit, P0 klärt); Text max. 500 Zeichen (Plain-Text); Aufbewahrung 6 Monate. Startwerte Credit-Werte/Gutscheine siehe Entscheidung 20.

---

## 3. Challenge-Typen

**Mapping (R2 E2-F12):** Typ A = `content` · Typ B = `social` (Datenmodell-Wert in Klammern).

### Typ A — Content-Challenge (`content`)
- Konfiguration: **Inhaltstyp(en)** (blog / product / promotion / …), **Zielanzahl**, **Credits pro Beitrag**, **Bonus** + **Bonus-Modus**, optional Monat.
- Gutschrift beim **Veröffentlichen** (Moderation unverändert: Teamer → Needs Review → Admin veröffentlicht → **Credits + Zähler −1**).
- **Challenge-Zuordnung (R1 E2-F7):** Teamer wählt im Beitrags-Formular **eine passende aktive Challenge**
  (Dropdown, gefiltert auf Inhaltstyp; Default = älteste passende). Jeder Beitrag zählt für **genau eine** Challenge.

### Typ B — Social-Media-Challenge (`social`) — Content-Produktion
- Konfiguration: **Format** (`post` | `reel` | `story`), **Zielanzahl**, **Credits pro Freigabe**, **Bonus** + **Bonus-Modus**, optional Monat.
- **Upload:** Bild(er) + **kurzer Text** (+ bei Reel **Video**).
- **Upload-Absicherung (R1 E3-F1/F2/F5, R2 E1-3):**
  - MIME-Prüfung per **Magic-Bytes (finfo)** — Whitelist image/jpeg, image/png, image/webp, video/mp4, video/quicktime.
  - **EXIF-Metadaten strippen (inkl. GPS)** — separater Service-Schritt nach Upload (GD-Neuencodierung), **kein Auto-Feature** des Feldtyps.
  - Speicherung **ausschließlich `private://`**, randomisierte Dateinamen.
  - **Content-Fingerprint (R2 E3-F1):** SHA-256 pro Datei, Feld `file_hash`. **Pro User blockierend** („Medium bereits in Challenge Y verwendet"), über User hinweg Warnung im Prüfbereich.
  - **Honeypot** + **Rate-Limit 10 Einreichungen/h/User**.
  - Text: 500 Z., HTML-Tags entfernen.
  - **Fairness-Klauseln in der Pflicht-Checkbox (R2 E3-F9):** erkennbarer Mehrwert, kein Copy-&-Paste/KI-Dumping, Freigabe-Entscheidung endgültig aber mit Begründung einsehbar, 3× Ablehnung = Gespräch.
- **Prüfflow:** `pending` → **Philipp prüft im Admin Panel** (Checkliste §2-16; Prüf-View zeigt **letzte 3 Freigaben desselben Users** als Referenz, R2 E3-F4):
  - **freigegeben/übernommen** = Credits + Zähler −1 · Download für echte Posts
  - **abgelehnt** = mit Begründung. **`rejected` bleibt `rejected`** (Verlauf) — korrigiert = **neuer `pending`-Eintrag**.
- Formate = getrennte Challenges („50 Beiträge", „10 Reels", „30 Stories" parallel).

---

## 4. Challenge-Lifecycle (global) + Edit-Regeln

**Status-Matrix:** `draft` → `active` → `frozen` → `completed` → `archived`

| Von → Nach | Auslöser |
|---|---|
| draft → active | Admin aktiviert |
| draft → (gelöscht) | nur solange ohne Beiträge |
| active → frozen | Zähler erreicht 0 (automatisch, atomar) |
| **active → draft** | Admin zurück in Entwurf (**nur solange keine Contributions**; `frozen → draft` existiert NICHT — R2 E2-F3: toter Übergang, gestrichen) |
| frozen → completed | **Philipp „Fertig erklären"** (atomar, R1 E2-F2) |
| completed → archived | Admin-Button |

```
DRAFT → ACTIVE ── Zähler 0 ──> FROZEN ── „Fertig erklären" ──> COMPLETED ──> ARCHIVED
                │                  │                              │
                │ Beiträge zählen │ keine neuen Beiträge          │ Bonus AUTOMATISCH
                │ Credits laufend │ Badge „wartet auf Fertig"     │ an alle Mitwirkenden
```

- **Zähler-Anzeige (R2 E3-F6):** „**X von Y geschafft — noch Z**" (Fortschritt primär, Rest sekundär; Fortschrittsbalken wächst).
- **Edit-Regeln (R1 E2-F12):** `credits_per_unit`/`bonus_credits`/`bonus_mode` änderbar bis „Fertig erklären" — nur für **neue** Contributions (Snapshots). `target` nur im `draft`. Nach COMPLETED nur noch Archivierung.

---

## 5. Datenmodell (Ziel-Architektur + D11-Umsetzung, R2 E1)

### `team_challenge` (umbauen — Migration auf BESTEHENDER Entity mit Daten)
Felder: Titel, Beschreibung, **typ** (`content`|`social`), **content_types**, **social_format**,
**target**, **credits_per_unit**, **bonus_credits**, **bonus_mode**, status (5 Werte §4), month, created_by, created/changed.
**Migration (R2 E1-1 — Update-Hook-Reihenfolge, Blueprint `aeo_multihub_update_8025`):**
1. `schema()->addFields()` für neue Spalten
2. `installFieldStorageDefinition()` + `setLastInstalledFieldStorageDefinition()` je Feld
3. `entityDefinitionUpdateManager()->updateFieldStorageDefinition()`-Sync
4. Datenmigration `credits → credits_per_unit` (UPDATE aus alter Spalte) + `expired → archived`
5. alte Spalten (`metric`, `difficulty`, `is_template`, `credits`) **zuletzt** droppen.
*Verifiziert (R2, FP-Check):* `uuid`/`created_by` existieren (entity_keys + Owner-Trait) — **keine UUID-Migration**. Entity ist **nicht revisionable** — „Revisions-Parität" entfällt (nur Schema-/Datenmigration).

### `team_contribution` (NEU — Nachweis + Zähler)
challenge_id, user_id, ref_type (`node`|`social_submission`), ref_id, **credits_awarded** (Snapshot), created.
- **Composite-UNIQUE (ref_type, ref_id) (R1 E2-F1, R2 E1-2):** als **DB-Unique-Key** `$schema->addUniqueKey('team_contribution', ['ref_type','ref_id'])` (Entity-API hat KEIN Composite-UniqueField!) + Applikations-Existenz-Check als zweite Schicht. Pro Beitrag = **genau eine** Contribution.
- Zähler = `target − COUNT(contributions)` · „Mitwirkende" = DISTINCT user_id · Indizes: (challenge_id), (user_id), UNIQUE (ref_type, ref_id).

### `team_social_submission` (NEU — Content-Material)
challenge_id, user_id, **images** (mehrere, `private://`), **video** (optional, `private://`), **file_hash** (SHA-256, R2 E3-F1),
**text** (Plain-Text 500 Z.), status (`pending`|`approved`|`rejected`), admin_note, created, reviewed_at, reviewed_by.
- **Feld-Typ-Entscheidung (R2 E1-3):** **P3a-Spike (0.25 Tag):** `BaseFieldDefinition::create('image')` auf Custom-Entity testen (Multi-Column-Schema braucht `data_table`). **Fallback:** `entity_reference` auf `file` + manuelles Upload-Widget + Service-Validierung. `file_extensions`/`max_filesize` = Field-Level-Settings (`setSetting`).
- Teamer darf eigene `pending` löschen (R1 E2-F13). **Doppel-Submit (R1 E2-F3, R2 E1-5):** **`#once`-Button + Applikations-Dedup (nur 1 `pending` pro User/Challenge) + Rate-Limit** — KEIN selbstgebautes One-Time-Token.

### `team_credit` (Ledger)
user_id, amount, source (`challenge_unit`|`challenge_bonus`|`social_unit`|`mix_bonus`|`redeem_debit`|`redeem_refund`), challenge_id, expires_at, created.
Guthaben = `SUM(Gutschriften) − SUM(Einlösungen)`; negatives Guthaben unmöglich (atomarer Check).

### Mix-Bonus (R2 E3-F2 · Entscheidung 19: einstellbar, Standard = AUS)
- **Konfiguration (global, Admin):** Ein/Aus + Faktor (z. B. 1.3). **Standard: aus.**
- **Regel (wenn an):** User mit Beiträgen in **≥ 2 Challenge-Typen** im laufenden Monat erhält den Faktor auf **alle** Beitrag-Credits des Monats — **nachschüssig** zum Monatsende als Ausgleichs-Gutschrift (`mix_bonus`). Keine Echtzeit-Berechnung.

### `team_reward` (bleibt)
Titel, Beschreibung, credits_cost, **is_active** (bestehendes Feld), sort_weight.

### `team_redemption` (Semantik verbindlich, R1 E2-F5)
user_id, reward_id, credits_cost (Snapshot), status (`pending`|`approved`|`rejected`), resolved_at, admin_note.
1. **Einlösen = SOFORTIGE Abbuchung** (Transaktion) · 2. **approve = NUR Statuswechsel** (KEINE zweite Abbuchung) · 3. **reject = Rückbuchung** in derselben Transaktion · 4. **Flache Transaktionen** (R1 E2-F4): `subtractCredits()` ohne eigene Transaktion, wenn Teil größerer Vorgänge.

### Rangliste (R2 E2-F4 vereinheitlicht)
**User-Name + Credits + Beitragsanzahl** — dazu **Wochen-Rangliste** + **Eigenfortschritt** (R2 E3-F5, §8).

### Architektur-Bausteine
- **Services:** CreditService, NotificationService, LeaderboardService (bleiben) · **NEU (Skelette+Interfaces in P1, R2 E2-F5):** `ContributionService`, `SocialSubmissionService`, `ChallengeLifecycleService` · **ENTFALLEN:** ChallengeProgressService, ChallengeCompletionService.
- **Permissions (R2 E2-F6):** bestehende + **`submit social content`** (P1 anlegen, Rolle Teamer). Admin = `administer team challenges`.
- **Routen (NEU):** Upload-Formular, Social-Prüf-Übersicht + Einzelprüfung, Datei-Download, ZIP je Einreichung, Sammel-ZIP, „Fertig erklären" (POST), Teamer-Dashboard, Einlösen-Formular. Alle POST-Routen **mit CSRF** (R2 E2-F7, QA-Gate je Phase).
- **Hooks:** `hook_node_insert/update` (Veröffentlichung + Challenge-Auswahl; **Unpublish löscht KEINE Contribution**, R2 E2-F9), `hook_entity_insert/update` `team_social_submission` (Mails — **erst in P4**, R2 E2-F11), `hook_cron` (Credit-Ablauf + Aufbewahrungs-Löschung). Alt: `node_presave`-Completion + Cron-Progress entfernen.

---

## 6. Flows im Detail

### A) Content-Beitrag → Credits
1. Teamer wählt passende aktive Challenge (Pflicht) → reicht ein (Needs Review).
2. Admin veröffentlicht.
3. **Post-Save (unpublished→published):** Contribution (idempotent, UNIQUE ref) + `credits_per_unit` + Zähler — **sofort**.
   - **Atomarität (R1 E2-F15):** Contribution + Credit in einer Transaktion. Bei Fehler: **kein Publish-Rollback** — Watchdog + Mail an Philipp + Nachtrag per Admin-Credit-Formular.
   - **Unpublish (R2 E2-F9):** Contribution bleibt, keine Löschung (Negativ-Test P7).
4. Zähler 0 → atomarer Freeze (wie C), Mail an Philipp + Badge.

### B) Social-Einreichung → Prüfung → Credits + Download
1. Upload (Absicherung §3B inkl. Hash-Block) + **Rechte-/Fairness-Checkbox** → `pending`.
2. Mail an Philipp. **Statuszeile für Teamer (R2 E3-F11):** „Offene Prüfungen: N — Philipp prüft / abwesend bis …" (Datum setzt Philipp).
3. Prüfbereich: Vorschau + **3-Punkte-Checkliste** (R2 E3-F3) + Referenz letzte 3 Freigaben des Users + Cross-User-Hash-Warnung; **Freigeben / Ablehnen** (Begründung) + **Löschen**.
4. Freigabe: `approved` + Contribution + Credits + Zähler −1 + Mail. Ablehnung: `rejected` + Grund-Mail.
5. **Downloads:** pro Datei, **Einreichung als ZIP** (inkl. Textdatei), **Sammel-ZIP** (nur `approved`).
   **ZIP-Pattern (R2 E1-6):** `ZipArchive` mit **Temp-Datei (path-based)** + BinaryResponse + Cleanup via shutdown — KEIN In-Memory, KEIN ZipStream. **Harte Obergrenze 150 MB / 20 Einreichungen** (Überschreitung = klare Fehlermeldung, kein Teil-ZIP).
6. Zähler 0 → `frozen`.

### C) Fertig erklären → Bonus (atomar, R1 E2-F2)
1. Erster Schritt der Transaktion: `UPDATE team_challenge SET status='completed' WHERE id=:id AND status='frozen'` — nur bei affected rows = 1 weiter.
2. Bonus (R1 E2-F6): 0 Mitwirkende → kein Bonus + Hinweis · `equal` = fix pro Mitwirkenden · `proportional` = `floor`-Anteil + **Rest-Credits reihum** (Summe exakt `bonus_credits`).
3. Alle `challenge_bonus`-Gutschriften in derselben Transaktion.
4. **Mails NACH Commit** (R1 E2-F8) + Watchdog.

### D) Einlösen (sauber neu)
1. „Einlösen" (`#once` + Dedup): **sofortige Abbuchung** + `pending` in einer Transaktion (atomarer Guthaben-Check).
2. Mail an Philipp + Bestätigung an User.
3. Admin: `approved` (nur Statuswechsel) oder `rejected` + **Rückbuchung in derselben Transaktion**. **Differenzierte Fehlermeldungen** (R1 E2-F14).

### E) Verhalten bei Fehlern
- Gutschrift-Fehler → Beitrag bleibt veröffentlicht, Mail+Watchdog, Nachtrag per Admin-Credit.
- Upload-Fehler → klare Meldung (Typ/Größe/Rate/Hash), nichts halb gespeichert.
- `frozen` → Uploads/Beiträge im UI deaktiviert („Challenge erreicht – wartet auf Fertig-Erklärung").
- Alle Meldungen **auf Deutsch** mit Grund.

---

## 7. Admin „Challenges Panel"

- **Übersicht:** alle Challenges (Typ, Zähler „X von Y — noch Z", Status, Credits/Bonus), Aktionen: bearbeiten (Edit-Regeln §4), aktivieren, **„Fertig erklären"** (nur frozen), archivieren.
- **Challenge anlegen/bearbeiten:** Typ A/B, Ziel, Credit-Wert, Bonus + Modus, Format bzw. Inhaltstyp(en).
- **„Social-Media-Prüfungen":** pending-Liste, Prüf-View (Checkliste + Referenz-Freigaben), Freigeben/Ablehnen mit Begründung, Löschen, Downloads (Datei/ZIP/Sammel-ZIP).
- **„Nachprüfung fällig"** (10 % Stichprobe, 7 Tage alt, R2 E3-F3) · **Einlösungen** bestätigen/ablehnen · **Rangliste** · **manuelle Credit-Gutschrift**.
- Alle Admin-Routen: `administer team challenges` + CSRF.

## 8. Teamer-UI (inkl. Motivations-UI, R2 E3-F5/F6)

- Dashboard: laufende Challenges mit **„X von Y geschafft — noch Z"** + Fortschrittsbalken, **eigene Beiträge**, Upload-Button, Status eigener Einreichungen (Löschen bei pending), **Wochen-Rangliste + Gesamt-Rangliste** (User-Name + Credits + Beiträge), **Eigenfortschritt** („diese Woche N Beiträge — letzte Woche M"), Guthaben, Einlösen-Button, **Prüf-Statuszeile** („Philipp prüft / abwesend bis …").
- *Optionale Ausbaustufe (nicht MVP):* persönliche Badges/Teilziele, Ähnlichkeits-Warnung (SimHash), Challenge-Serien-Level (R2 E3-F12 = reine Konfiguration möglich: „Herbst-Challenge Level 1–3").

## 9. Mails (Aufrufer explizit je Flow, R1 E2-F9)

| Ereignis | Empfänger | Ort |
|----------|-----------|-----|
| Beitrag veröffentlicht → Credits | User | A.3 |
| Neue Social-Einreichung | **Philipp** | B.1 |
| Social freigegeben / abgelehnt (+Grund) | User | B.4 |
| Challenge erreicht (frozen) | Philipp + Mitwirkende | A.4 |
| Bonus (nach „Fertig") | Mitwirkende | C.4 |
| Neue Einlösung | Philipp | D.1 |
| Einlösung bestätigt / abgelehnt (+Rückbuchung) | User | D.3 |

**Regel:** Mails **nie in** DB-Transaktionen (R1 E2-F8) — immer nach Commit + Watchdog.

## 10. Ablösung Alt-System

- Persönliche Metriken + Cron-Completion → globaler Contribution-Zähler (Post-Save).
- `ChallengeProgressService` + `ChallengeCompletionService` + `node_presave`-Completion entfernen.
- `aeo_challenge_completions`: per Update-Hook **archivieren** (Timestamp-Umbenennung, Muster `aeo_challenges_uninstall()`).
- Alt-Defekte (E2E-Beweise 09.10.): #markup-Formular (→ echtes Form API), Feldnamen-Fehler (`uid`/`approved_time`/`rejected_reason`), Notification ohne Aufrufer, Presave-Timing — sauber neu.
- Legacy-Fixes im Worktree (CreditService + services.yml) = Basis für P1.

## 11. Phasenplan (×1.5-Puffer; R2 E2-F8: P3 gesplittet; DoD je Phase, R2 E2-F10)

| Phase | Inhalt | Aufwand | Ziel | Abnahme (Kriterien) |
|-------|--------|---------|------|---------------------|
| **P0 (SOFORT)** | Externe Klärungen (Hoster-Vorlauf 1–3 Tage!): PROD-Web-PHP + Limits (upload/post/memory/max_execution_time), SMTP-Echtversand-Test, Rechtstext-Check | 0.5 T | **heute** | Limits notiert; Echt-Mail im Posteingang; Rechts-Hinweis freigegeben |
| **P1** | Schema-Migration `team_challenge` (5-Schritt-Reihenfolge §5), `team_contribution` + `team_social_submission` (addUniqueKey), `team_redemption`-Semantik, CreditService flach+Logger, Altdaten-Archiv, **3 NEU-Services als Skelette+Interfaces**, **Permission `submit social content`** (reine Schema-/Basis-Hooks, Mail-Hooks NICHT hier — R2 E2-F11) | 2 T | 10./11.10. | `drush updb` sauber auf Alt-DATEN (2 Alt-Challenges migriert); UNIQUE schlägt bei Duplikat an; phpstan 0 |
| **P2** | Typ-A: Post-Save-Hook, Challenge-Dropdown im Node-Form (+Pflicht), Gutschrift atomar, Zähler, Freeze, Unpublish-Regel | 1.5 T | 11.10. | E2E: Beitrag→Credits sofort in DB; Re-Publish = KEIN 2. Credit; Freeze bei 0 |
| **P3a** | Typ-B-Upload: **Spike image-Feld auf Custom-Entity (0.25 T)**, Upload-Formular (MIME/EXIF/private/Hash/Honeypot/Rate-Limit/Checkbox), pending-Dedup | 2 T | 12.10. | Upload-E2E + Fuzzing (falsche Endung/0-Byte/übergroß) abgewiesen; EXIF-Strip bewiesen (Vorher/Nachher-Metadaten) |
| **P3b** | Admin-Prüfbereich (Checkliste + Referenz-Freigaben + Nachprüfung), Freigeben/Ablehnen, Downloads/ZIP (ZipArchive-Temp, 150-MB-Grenze) | 1.5 T | 13.10. | Freigabe→Credits+Zähler; Ablehnung→Grund-Mail; ZIP-Download funktioniert (Datei landet auf Disk) |
| **P4** | „Fertig erklären" (atomar) + Bonus (equal/proportional/Rest) + **Mix-Bonus** (einstellbar, Standard aus, nachschüssig Monat, Quelle `mix_bonus`) + **Mail-Verdrahtung komplett** (inkl. Entity-Hooks) | 1 T | 13.10. | Race-Test doppelter Klick = 1× Bonus; Mails im Posteingang; 0-Mitwirkende-Fall; Mix-Bonus: Monat mit 2 Typen = Gutschrift ×Faktor, mit 1 Typ = keine |
| **P5** | Einlösen (Sofort-Abbuchung/Rückbuchung) + Ranglisten (Gesamt/Woche) + Teamer-Dashboard-UI + Prüf-Statuszeile | 1.5 T | 14.10. | Einlösen→Debit; reject→Refund (Ledger-Summe = 0); Rangliste zeigt Namen |
| **P6** | **Präsentationspaket (R2 E3-F8 — kritischer Pfad 15.10.!):** 1-Seiten-Regelblatt (Team-Sprache, 10 Bullets), **Reward-Katalog mit Beispielrechnung** (3 Beispiel-Challenges durchgerechnet, Faustformel Bonus 20–30 %), Story-Beispiel („Mona: 5 Posts + 3 Bilder → 1.600 Credits → 15-€-Gutschein") | 0.5 T | 14.10. | Zahlen = Startwerte aus Entscheidung 20 (Philipp justiert); Regelblatt ≤ 1 Seite |
| **P7** | E2E (Redakteur+Admin) + Race (Re-Publish, doppelte Freigabe, doppelter Klick) + **Unpublish-Negativtest** + Upload-Fuzzing + Mail-Echtzustellung + **Backup-Restore inkl. private://** + Rollback-Übung | 1 T | 14.10. | Alle E2E grün mit Beweisen; Restore läuft |
| **P8** | PROD-Deploy (Backup → Deploy → md5-Verify → updb+cr → Render-Probes → Beta-Gate-Readback) | 0.5 T | 14.10. spät | Philipp testet auf PROD |

- **QA-Gates (jede Phase):** phpstan 0 + php -l + `drush cr` + **CSRF für neue POST-Routen** (R2 E2-F7) + Funktionsbeweis (DB/DOM) + DoD erfüllt.
- **Fallback (R1 E3-F11):** Wenn P8 kippt → **Präsentation 15.10. zeigt DEV**. Kein halbes Deploy. P6 ist Code-frei und läuft parallel.

## 12. Audit-Historie & Traceability

**R1 (09.10.):** E1 Datenmodell (SOLL/IST) · E2 Business-Logik (15 F, AENDERN 92 %) · E3 Operations/DSGVO (13 F, AENDERN 95 %) → eingearbeitet in R3 (Matrix in git-Historie R3).
**R2 (09.10.):** E1 Drupal-11-Umsetzbarkeit (6 F, AENDERN 89 %) · E2 Konsistenz/PM (12 F, AENDERN 92 %) · E3 Devil's Advocate (12 F, AENDERN 88 %) → eingearbeitet in R4:

| R2-Fund | Thema | → Abschnitt |
|---|---|---|
| E1-1 | Update-Hook-5-Schritt-Migration (installFieldStorageDefinition, Entity-Sync, Datenmigration) | §5, §11 P1 |
| E1-2 | Composite-UNIQUE = addUniqueKey (DB), nicht Entity-API | §5 |
| E1-3 | image auf Custom-Entity ungeprüft → Spike + Fallback; EXIF-Strip separat | §5, §11 P3a |
| E1-4 | Challenge-Dropdown machbar (Hinweis bestätigt) | §3A |
| E1-5 | One-Time-Token → `#once` + Dedup + Rate-Limit | §5 |
| E1-6 | ZIP = ZipArchive Temp-File + BinaryResponse, kein In-Memory | §6B |
| E2-F1 | Label-Kollision „(Audit F8)" → eindeutige Labels (R1 E2-Fx / R1 E3-Fx / R2 Ex) | überall |
| E2-F2 | E3-Labels in Zielabschnitten ergänzt | überall |
| E2-F3 | frozen→draft toter Übergang → gestrichen | §4 |
| E2-F4 | Ranglisten-Widerspruch vereinheitlicht (Name+Credits+Beiträge) | §2, §5 |
| E2-F5 | 3 NEU-Services phasen-gebucht (Skelette in P1) | §5, §11 P1 |
| E2-F6 | Permission `submit social content` phasen-gebucht | §5, §11 P1 |
| E2-F7 | CSRF je Phase als QA-Gate | §5, §11 |
| E2-F8 | P3 gesplittet (P3a Upload / P3b Admin+Downloads) | §11 |
| E2-F9 | Unpublish-Flow explizit + Negativtest | §5, §6A, §11 P7 |
| E2-F10 | Abnahmekriterien je Phase (DoD-Spalte) | §11 |
| E2-F11 | Mail-Hooks von P1 nach P4 verschoben | §5, §11 P1/P4 |
| E2-F12 | Typ A/B ↔ content/social deklariert | §3 |
| E3-F1 | Content-Fingerprint gegen Wiederverwendung | §3B, §5 |
| E3-F2 | Farming-Spreizung → Werte-Kalibrierung (Faustformel) + Mix-Faktor = Option | §2-17, §13 |
| E3-F3 | Freigabe-Checkliste + 10 %-Nachprüfung | §2-16, §7 |
| E3-F4 | Referenz letzte Freigaben gegen Copy-Varianten | §6B |
| E3-F5 | Wochen-Rangliste + Eigenfortschritt | §8 |
| E3-F6 | Zähler-Anzeige „X von Y — noch Z" | §4, §8 |
| E3-F7 | Werte-Rechnung + Reward-Katalog vor Präsentation | §2-17, §11 P6 |
| E3-F8 | Präsentationspaket (Regelblatt/Katalog/Story) = P6 | §11 P6 |
| E3-F9 | Fairness-Klauseln in Checkbox + Regelblatt | §3B |
| E3-F10 | SPOF Philipp → **offene Entscheidung** (§13-1) + Statuszeile als Minimum | §8, §13 |
| E3-F11 | Philipp-Auslastungs-Sichtbarkeit (Statuszeile) | §6B, §8 |
| E3-F12 | Serien/Level = reine Konfiguration (Ausbaustufe) | §8 |
| — | **False Positives verworfen (verifiziert):** „uuid/created_by fehlt" (existiert, E2E-Beweis 09.10.) · „Revisions-Parität nötig" (Entity nicht revisionable) · R1-E3-F7 „PHP 7.2 = nicht deploybar" (CLI ≠ Web-PHP) | §5, §12 |

## 13. Offene Punkte — ALLE ENTSCHEIDEN (Philipp, 09.10.)

1. **SPOF/Stellvertreter** → entschieden: kein Extra-Feature (Zugang wird geteilt), Statuszeile bleibt → Entscheidung 18.
2. **Werte** → entschieden: Startwerte übernommen (Entscheidung 20), **alles frei einstellbar**. Konkrete Katalog-Texte entstehen mit P6 (Reward-Katalog); Philipp justiert dort die Preise.
3. **Mix-Faktor** → entschieden: **einbauen, aber einstellbar (Standard aus)** → Entscheidung 19, spezifiziert §5, gebaut in P4.
4. **Defaults** → entschieden: OK (10 Bilder à 10 MB, Reel-Video = PROD-Limit, Text 500 Z., Aufbewahrung 6 Monate).
