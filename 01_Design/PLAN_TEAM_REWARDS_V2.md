# PLAN — TEAM REWARDS v2: Globale Challenges + Social-Media-Content + Einlösen

> Stand: 09.10.2026 (R3 — nach Experten-Audit Runde 1: 3 Experten, 28 Funde, alle eingearbeitet) · Ziel: 100 % funktionsfähig für Team-Präsentation **15.10.2026**
> Ersetzt das alte `aeo_challenges`-Konzept vollständig — Komplett-Umbau. Audit-Traceability: §12.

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
| 9 | Rangliste | jeder erscheint mit **User-Namen** (+ Credits) |
| 10 | Einlösen von Credits | **BLEIBT** (Runde 2): Gutscheine/Rabatt einlösen, sauber neu gebaut |
| 11 | Zweck Social-Uploads | **Content-Produktion/Materiallieferung** (KEINE Nachweise eigener Posts) |
| 12 | Upload-Speicherung (Audit R1) | **immer `private://`** (Drupal Private File System), Zugriff nur Admin (`administer team challenges`) — nie öffentliches files-Verzeichnis |
| 13 | Rechte am Upload (Audit R1) | **Pflicht-Checkbox** am Upload: „Ich bestätige die Urheber-/Nutzungsrechte und erkläre mich mit der Verwendung für Social-Media-Posts einverstanden" + Hinweis zu abgebildeten Personen |
| 14 | Aufbewahrung/Löschung (Audit R1) | Uploads **6 Monate nach Challenge-Abschluss** automatisch löschen (Datei + DB); Teamer darf **eigene pending-Einreichungen** löschen; Admin kann Einzel-Einreichungen löschen (Datei wirklich löschen, `file_delete`) |
| 15 | Unpublish-Regel (Audit R1) | Einmal veröffentlicht = **Credits bleiben** (auch wenn der Beitrag später zurückgezogen wird); Contribution bleibt erhalten |

**Defaults (anpassbar):** bis **10 Bilder** je Einreichung (jpg/png/webp, je max 10 MB); Reel zusätzlich **Video-Upload** (mp4/mov; max. Größe = PROD-Limit, P0 klärt); Text max. 500 Zeichen (HTML-Tags werden entfernt).

---

## 3. Challenge-Typen

### Typ A — Content-Challenge
- Konfiguration: **Inhaltstyp(en)** (blog / product / promotion / …), **Zielanzahl** (z. B. 50),
  **Credits pro Beitrag** (einstellbar), **Bonus** + **Bonus-Modus**, optional Monat.
- Gutschrift: beim **Veröffentlichen** des Beitrags (Moderation unverändert:
  Teamer reicht ein → Needs Review → Admin veröffentlicht → **Credits + Zähler −1**).
- **Challenge-Zuordnung (Audit F7):** Der Teamer wählt im Beitrags-Formular **eine passende aktive
  Challenge** (Dropdown, gefiltert auf passenden Inhaltstyp; Default = älteste passende aktive Challenge).
  Jeder Beitrag zählt für **genau eine** Challenge.

### Typ B — Social-Media-Challenge (Content-Produktion)
- Konfiguration: **Format** (`post` | `reel` | `story`), **Zielanzahl**, **Credits pro Freigabe**,
  **Bonus** + **Bonus-Modus**, optional Monat.
- **Upload für Teammitglieder:** Bild(er) + **kurzer Text** (+ bei Reel zusätzlich **Video**).
- **Upload-Absicherung (Audit R1):**
  - Serverseitige MIME-Prüfung per **Magic-Bytes (finfo)** — Whitelist: image/jpeg, image/png, image/webp, video/mp4, video/quicktime. Dateiendung allein zählt NICHT.
  - **EXIF-Metadaten strippen** (inkl. GPS) über Drupal Image-Toolkit/GD-Neuencodierung.
  - Speicherung **ausschließlich `private://`**, randomisierte Dateinamen.
  - **Honeypot** am Formular + **Rate-Limit max. 10 Einreichungen/Stunde/User**.
  - Text: max. 500 Zeichen, HTML-Tags entfernen (Plain-Text).
  - Pflicht-Checkbox (Entscheidung 13).
- **Prüfflow:** Einreichung = `pending` → **Philipp prüft im Admin Panel**:
  - **freigegeben/übernommen** = Credits + Zähler −1 · Material per Download weiterverwenden
  - **abgelehnt** = mit Begründung, keine Credits. **`rejected` bleibt `rejected` (Audit-Verlauf!)** —
    korrigierte Einreichung = **neuer `pending`-Eintrag**. Verlauf bleibt einsehbar.
- Formate sind getrennte Challenges („50 Beiträge", „10 Reels", „30 Stories" laufen parallel).

---

## 4. Challenge-Lifecycle (global) + Edit-Regeln

**Status-Matrix (Audit F11):** `draft` → `active` → `frozen` → `completed` → `archived`

| Von → Nach | Auslöser |
|---|---|
| draft → active | Admin aktiviert (Button) |
| draft → (gelöscht) | Admin löscht (nur solange ohne Beiträge) |
| active → frozen | Zähler erreicht 0 (automatisch, atomar) |
| active/frozen → draft | Admin zurück in Entwurf (nur solange keine Contributions) |
| frozen → completed | **Philipp „Fertig erklären"** (atomar, Audit F2) |
| completed → archived | Admin-Button (nach Abschluss) |

```
ACTIVE ── Zähler erreicht 0 ──> FROZEN („erreicht") ── Philipp „Fertig erklären" ──> COMPLETED ──> ARCHIVED
  │                                     │                              │
  │ Beiträge zählen,                   │ keine neuen Beiträge,        │ Bonus wird AUTOMATISCH
  │ Credits laufend                    │ Badge „wartet auf             │ gutgeschrieben an ALLE
  │                                    │  Fertig-Erklärung"           │ Mitwirkenden (≥1 Beitrag)
```

- **Zähler zählt runter:** Anzeige „Noch X von Y".
- **„Fertig erklären"** nur Philipp (Admin), Bestätigungs-Dialog + Bonus-Vorschau.
- **Edit-Regeln zur Laufzeit (Audit F12):** `credits_per_unit`/`bonus_credits`/`bonus_mode` änderbar bis
  „Fertig erklären" — wirken **nur auf neue Contributions** (keine Rückwirkung; `credits_awarded` ist Snapshot).
  `target` nur im `draft` änderbar. Nach COMPLETED nur noch Archivierung.
- Nach COMPLETED: Challenge bleibt als Archiv/Rückblick sichtbar.

---

## 5. Datenmodell (Ziel-Architektur)

### `team_challenge` (umbauen — Migration alter Felder)
Titel, Beschreibung, **typ** (`content` | `social`), **content_types** (Liste, nur Typ content),
**social_format** (`post` | `reel` | `story`, nur Typ social), **target**, **credits_per_unit**,
**bonus_credits**, **bonus_mode** (`equal` | `proportional`), status (`draft` | `active` | `frozen` | `completed` | `archived`),
month, created_by, created/changed.
*Migration (Audit E1):* Alt-Felder `metric`, `difficulty`, `is_template` entfernen, `credits` → `credits_per_unit`.
Alt-Status `draft/active/expired` → neue Matrix (`expired` → `archived`). Update-Hooks mit Revisions-Parität.

### `team_contribution` (NEU — Nachweis + Zähler)
challenge_id, user_id, **ref_type** (`node` | `social_submission`), ref_id,
**credits_awarded** (Snapshot), created (= Freigabe/Veröffentlichung).
- **UNIQUE (ref_type, ref_id) (Audit F1):** pro Beitrag existiert **genau eine** Contribution —
  Re-Publish erzeugt nie eine zweite (idempotenter Insert mit Existenz-Check + Unique-Constraint).
- Zähler = `target − COUNT(contributions)` (runterzählend „Noch X von Y").
- „Mitwirkende" = DISTINCT user_id über Contributions der Challenge.
- Indizes: (challenge_id), (user_id), UNIQUE (ref_type, ref_id).

### `team_social_submission` (NEU — Content-Material)
challenge_id, user_id, **images** (Datei-Referenzen, **private://**, mehrere), **video** (optional, **private://**),
**text** (Plain-Text, max. 500 Z.), status (`pending` | `approved` | `rejected`),
**admin_note** (Grund bei Ablehnung), created, reviewed_at, reviewed_by.
- Teamer darf **eigene `pending`-Einreichungen löschen** (Audit F13) — Datei mit löschen.
- Doppel-Submit-Schutz (Audit F3): One-Time-Form-Token; nur **eine `pending`-Einreichung pro User pro Challenge**.

### `team_credit` (Bleibt — Kontobuch/Ledger)
user_id, amount, source, challenge_id, expires_at, created. Quellen: `challenge_unit` | `challenge_bonus` | `social_unit` | `redeem_debit` | `redeem_refund`.
Guthaben = `SUM(Gutschriften) − SUM(Einlösungen)`; negatives Guthaben unmöglich (atomarer Guthaben-Check).

### `team_reward` (bleibt — Gutschein/Rabatt-Prämie)
Titel, Beschreibung, **credits_cost**, **is_active** (bestehendes Feld — kein neuer Status-String, Audit E1), sort_weight.

### `team_redemption` (bleibt — Semantik verbindlich, Audit F5)
user_id, reward_id, credits_cost (Snapshot), status (`pending` | `approved` | `rejected`),
resolved_at, admin_note.
**Semantik (verbindlich):**
1. **Einlösen = SOFORTIGE Abbuchung** (Transaktion: Guthaben-Check + `redeem_debit`-Eintrag + `pending`-Redemption).
2. **approve = NUR Statuswechsel** (`resolved_at`) + Gutschein-Übergabe — **KEINE zweite Abbuchung**.
3. **reject = Rückbuchung** (`redeem_refund`) **in derselben Transaktion** wie der Statuswechsel.
4. *Code-Hinweis (Audit F4):* **flache Transaktionen** — `subtractCredits()` öffnet KEINE eigene Transaktion,
   wenn es Teil eines größeren Vorgangs ist (Transaktion nur in der jeweils äußeren Methode).

### Rangliste
`SUM(credits)` pro User aus `team_credit`, dargestellt mit **User-Namen** (+ Anzahl Beiträge).

### Architektur-Bausteine (Audit E1 — Services/Routen/Hooks/Permissions)
- **Services:** `CreditService` (bleibt, Ledger), `NotificationService` (bleibt), `LeaderboardService` (bleibt),
  **NEU** `ContributionService` (Beitrag→Contribution+Credit+Zähler), **NEU** `SocialSubmissionService` (Upload/Prüfung/Download),
  **NEU** `ChallengeLifecycleService` (Freeze + Fertig erklären + Bonus). **ENTFALLEN:** `ChallengeProgressService`, `ChallengeCompletionService` (per-user, Cron).
- **Permissions:** bestehende + `submit social content` (Teamer). Downloads/Admin = `administer team challenges`.
- **Routen (NEU):** Teamer-Upload-Formular, Social-Prüf-Übersicht + Einzelprüfung (Freigeben/Ablehnen),
  Datei-Download, ZIP je Einreichung, Challenge-Sammel-ZIP, „Fertig erklären" (POST, CSRF), Teamer-Dashboard,
  Einlösen-Formular. Bestehende CRUD-Routen bleiben (umgebaut).
- **Hooks:** `hook_node_insert/update` (Veröffentlichungs-Erkennung + Challenge-Auswahl), `hook_entity_insert/update`
  für `team_social_submission` (Mails), `hook_cron` (Credit-Ablauf + Aufbewahrungs-Löschung). Alt: `node_presave`-Completion + Cron-Progress **entfernen**.

---

## 6. Flows im Detail

### A) Content-Beitrag → Credits
1. Teamer schreibt Beitrag → wählt **passende aktive Challenge** (Pflicht bei laufender passender Challenge) → reicht ein (Needs Review).
2. Admin veröffentlicht (Moderations-Flow / Dashboard-Button).
3. **Post-Save erkennt Veröffentlichung** (unpublished→published): Contribution anlegen
   (**idempotent, UNIQUE ref**) + `credits_per_unit` gutschreiben + Zähler prüfen. **Sofort — nicht per Cron.**
   - **Atomarität (Audit F15):** Contribution + Credit in **einer** Transaktion. Bei Fehler:
     **kein Rollback der Veröffentlichung** — Watchdog-Error + Mail an Philipp + manuelle Nachtrag-Möglichkeit
     (bestehendes Admin-Credit-Formular). Keine „verlorenen" Credits ohne Spur.
4. Bei Zähler 0: **atomarer Statuswechsel** active→frozen (UPDATE mit Status-Prüfung, siehe C), Mail an Philipp + Badge.

### B) Social-Einreichung → Prüfung → Credits + Download
1. Teamer: Upload-Formular (Challenge wählen → Bild(er) [+ Video bei Reel] + Text + **Rechte-Checkbox**) → `pending`.
   Absicherung: Magic-Byte-MIME, EXIF-Strip, private://, Honeypot, Rate-Limit 10/h, Text-Strip.
2. Mail an Philipp: „Neue Social-Einreichung zur Prüfung".
3. Admin-Panel → **„Social-Media-Prüfungen"**: Vorschau (Bilder/Video + Text + User),
   **Freigeben/Übernehmen** oder **Ablehnen** (mit Begründung). **Lösch-Button** (Einreichung + Datei).
4. Freigabe: `approved` + Contribution (UNIQUE ref) + Credits + Zähler −1 + Mail an User.
   Ablehnung: `rejected` + Grund-Mail an User (bleibt im Verlauf; neue Einreichung = neuer Eintrag).
5. **Download für echte Posts:** pro Datei, **Einreichung als ZIP** (Bilder/Video + Textdatei),
   **Challenge-Sammel-ZIP** (alle freigegebenen Einreichungen). **ZIP-Absicherung (Audit F8):**
   Streaming/Chunked-Erzeugung, Maximalgröße (empfohlen 150 MB / 20 Einreichungen), nur `approved` im Sammel-ZIP.
6. Zähler 0 → `frozen` wie Typ A.

### C) Fertig erklären → Bonus (atomar, Audit F2)
1. **Erster Schritt der Transaktion:** `UPDATE team_challenge SET status='completed' WHERE id=:id AND status='frozen'`
   — nur bei **affected rows = 1** weiter (verhindert Doppel-Bonus bei doppeltem Klick/2 Admins).
2. Bonus berechnen (**Audit F6**):
   - 0 Mitwirkende → **kein Bonus**, Challenge direkt `completed`, Hinweis an Philipp.
   - `equal`: `bonus_credits` für jeden DISTINCT-Mitwirkenden (≥ 1 Contribution).
   - `proportional`: Anteil = `floor(bonus_credits × eigene Contributions ÷ Gesamt-Contributionen)`,
     **Rest-Credits reihum** verteilen (größte-Reste-Methode), Summe = exakt `bonus_credits`.
3. Alle Bonus-Gutschriften (`challenge_bonus`) **in derselben Transaktion**.
4. **Mails erst NACH Transaktions-Commit** (Audit F8): Bonus-Mail an alle Mitwirkenden (Watchdog bei SMTP-Fehler).

### D) Einlösen (bleibt — sauber neu)
1. Teamer: Reward wählen → „Einlösen" (One-Time-Form-Token gegen Doppel-Submit):
   **sofortige Abbuchung** + `pending`-Redemption in einer Transaktion (Guthaben-Check atomar).
2. Mail an Philipp („Neue Einlösung"), Bestätigung an User.
3. Admin bestätigt (Gutschein übergeben) `approved` (nur Statuswechsel) — oder `rejected` (Grund) →
   **Rückbuchung in derselben Transaktion**. **Differenzierte Fehlermeldungen** (Reward nicht gefunden /
   Guthaben reicht nicht / technischer Fehler) — nie nur „Vorgang fehlgeschlagen" (Audit F14).

### E) Verhalten bei Fehlern (Audit E2)
- Gutschrift schlägt fehl → Beitrag bleibt veröffentlicht, Mail+Watchdog an Philipp, Nachtrag per Admin-Credit.
- Upload scheitert → klare Validierungsmeldung (Dateityp/Größe/Ratenlimit), nichts halb gespeichert.
- Challenge frozen/„erreicht" → Uploads/Beiträge im UI deaktiviert mit Hinweis „Challenge erreicht – wartet auf Fertig-Erklärung".
- Alle Fehlermeldungen **auf Deutsch**, mit Grund (keine generischen Meldungen).

---

## 7. Admin „Challenges Panel" (Umbau)

- **Übersicht:** alle Challenges (Typ, Format/Inhaltstyp, Zähler „Noch X von Y", Status, Credits/Bonus),
  Aktionen: bearbeiten (Edit-Regeln §4), **aktivieren**, **„Fertig erklären"** (nur frozen), archivieren.
- **Challenge anlegen/bearbeiten:** Typ A oder B, Ziel, Credit-Wert, Bonus + Modus, Format bzw. Inhaltstyp(en).
- **„Social-Media-Prüfungen":** pending-Liste, Prüf-View (Bild/Video/Text/User), **Freigeben / Ablehnen mit Begründung**,
  **Lösch-Button**, **Download** (Datei, ZIP, Challenge-Sammel-ZIP — nur `approved`).
- **Einlösungen:** offene Redemptions bestätigen/ablehnen (inkl. Rückbuchung bei Ablehnung).
- **Rangliste** (User-Namen). **Manuelle Credit-Gutschrift** (bestehendes Formular — Korrektur-Pfad).
- Alle Admin-Routen: `_permission: administer team challenges` + CSRF (Form API / POST-Routen).

## 8. Teamer-UI

- Teamer-Dashboard: laufende globale Challenges mit Zähler („Noch X von Y") + eigene Beiträge,
  **Upload-Button** bei aktiven Social-Challenges (mit Rechte-Checkbox), Status eigener Einreichungen
  (pending/freigegeben/abgelehnt + Grund, **Löschen bei pending**), eigenes Guthaben,
  **Einlösen-Button** (Rewards), Rangliste.
- Challenge-Übersicht: alle aktiven Challenges global sichtbar (nicht persönlich).

## 9. Mails (Notification — wird vollständig verdrahtet; Audit F9: Aufrufer explizit je Flow)

| Ereignis | Empfänger | Auslöser-Ort |
|----------|-----------|--------------|
| Beitrag veröffentlicht → Credits | User | Flow A.3 |
| Neue Social-Einreichung | **Philipp (Admin)** | Flow B.1 |
| Social freigegeben / abgelehnt (+Grund) | User | Flow B.4 |
| Challenge erreicht (frozen) | Philipp + alle Mitwirkenden | Flow A.4 |
| Bonus gutgeschrieben (nach „Fertig") | alle Mitwirkenden | Flow C.4 (nach Commit) |
| Neue Einlösung | Philipp | Flow D.1 |
| Einlösung bestätigt / abgelehnt (+Rückbuchung) | User | Flow D.3 |

**Regel (Audit F8):** Mails werden **nie innerhalb** einer DB-Transaktion versendet — immer nach Commit,
mit Watchdog-Logging; SMTP-Fehler blockiert die fachliche Aktion nie.

## 10. Ablösung Alt-System

- Persönliche Metrik-Challenges (`metric`, `nodes_published` …) + Cron-Completion → ersetzt durch globalen Contribution-Zähler (Post-Save, sofort).
- `ChallengeProgressService` + `ChallengeCompletionService` **entfernen**; `node_presave`-Completion-Hook **entfernen**.
- Alte Tabelle `aeo_challenge_completions`: **per Update-Hook archivieren** (mit Timestamp umbenennen — Muster aus `aeo_challenges_uninstall()`), nicht blind löschen.
- Alt-Defekte (E2E-Beweise 09.10.): Einlösen-Formular (#markup gefiltert — künftig echtes Form API),
  Feldnamen-Fehler (`uid`/`approved_time`/`rejected_reason`), Notification = 0 Aufrufer, Presave-Timing — werden sauber neu gebaut.
- 2 uncommittete Legacy-Fixes im Worktree (CreditService + services.yml) gehen in P1 als Basis ein (§5-Code-Hinweise einarbeiten).

## 11. Phasenplan (P0 extern SOFORT + P1–P7, Aufwände ×1.5, Audit F11)

| Phase | Inhalt | Aufwand (×1.5) | Ziel-Termin |
|-------|--------|----------------|-------------|
| **P0 (SOFORT)** | **Externe Klärungen — Hoster-Vorlauf 1–3 Werktage!** (a) PROD-Web-PHP-Version + Limits (`upload_max_filesize`, `post_max_size`, `memory_limit`, `max_execution_time`) via phpinfo/SSH verifizieren; (b) SMTP-Echtversand PROD prüfen (Konfiguration + Echt-Mail an externen Posteingang); (c) Rechtstext-Check (Einwilligungsnachweis Upload-Nutzung) | 0.5 Tag | **heute, 09.10.** |
| **P1** | Datenmodell: `team_challenge` migrieren, `team_contribution` + `team_social_submission` anlegen (Update-Hooks + Unique-Constraints), `team_redemption`-Semantik, CreditService flache Transaktionen/Logger, Altdaten-Archiv | 1.5 Tage | 10./11.10. |
| **P2** | Typ-A-Flow: Post-Save-Hook, Challenge-Auswahl im Node-Formular, Gutschrift atomar, Zähler, Freeze | 1.5 Tage | 11.10. |
| **P3** | Typ-B-Flow: Teamer-Upload (MIME/EXIF/private/Honeypot/Rate-Limit/Checkbox) + Admin-Prüf-Bereich + Downloads/ZIP (streaming) | **2–3 Tage** | 12.–13.10. |
| **P4** | „Fertig erklären" (atomar) + Bonus (equal/proportional, Restverteilung) + Mail-Verdrahtung komplett | 1 Tag | 13.10. |
| **P5** | Einlösen (Sofort-Abbuchung/Rückbuchung) + Rangliste + Teamer-Dashboard-UI | 1.5 Tage | 14.10. |
| **P6** | E2E (Redakteur+Admin) + **Race-Tests** (doppelter Klick, parallele Freigaben, Re-Publish) + **Upload-Fuzzing** (falsche Endung, 0-Byte, übergroß) + **Mail-Echtzustellung** + **Backup-Restore (inkl. private://)** + Deploy-Rollback-Übung | 1 Tag | 14.10. |
| **P7** | PROD-Deploy (Backup → Deploy → md5-Verify → drush cr → Render-Probes → Beta-Gate-Readback) | 0.5 Tag | 14.10. spät |

- **QA-Gates:** pro Phase phpstan 0 + php -l + drush cr + Funktionsbeweis (DB/DOM) vor „erledigt".
- **Risiko/Fallback (Audit F11):** Zeitplan ist **straff**. Wenn P7 kippt → **Präsentation am 15.10. zeigt den DEV-Stand**
  (fertiges Feature, nur nicht deployed). Kein „halb deployt" für die Präsentation.
- **Externe Puffer** laufen unter P0 und blockieren P1–P7 NICHT (Feature-Bau parallel zur Hoster-Klärung).

## 12. Audit-Historie & Traceability (Runde 1, 09.10.)

**Experten R1:** E1 Datenmodell/Entity-Architektur (SOLL/IST-Mapping) · E2 Business-Logik (15 Funde, PLAN: AENDERN 92 %) · E3 Operations/Security/DSGVO (13 Funde, PLAN: AENDERN 95 %).
Verifiziert und einsortiert (Fund → Abschnitt):

| Fund | Thema | → Abschnitt |
|---|---|---|
| E2-F1 | Unique-Schutz Contributions (Doppel-Credits) | §5, §6A |
| E2-F2 | Race „Fertig erklären" (Doppel-Bonus) | §6C |
| E2-F3 | Doppel-Submit Upload | §5, §6B |
| E2-F4 | Verschachtelte Transaktionen | §5, §10 |
| E2-F5 | Einlösen: Abbuchungs-Semantik verbindlich | §5, §6D |
| E2-F6 | Bonus-Rundung / 0-Mitwirkende | §6C |
| E2-F7 | Node→Challenge-Zuordnung fehlte | §3A, §6A |
| E2-F8 | Mails aus Transaktionen raus | §6C, §9 |
| E2-F9 | Notification-Aufrufer explizit | §9 |
| E2-F10 | rejected = Verlauf, neue Einreichung | §3B, §5 |
| E2-F11 | Status draft + Archiv-Übergang | §4 |
| E2-F12 | Edit-Regeln zur Laufzeit | §4 |
| E2-F13 | Teamer löscht eigene pending | §5, §8 |
| E2-F14 | Differenzierte Fehlermeldungen | §6D |
| E2-F15 | Gutschrift-Fehler ohne Verlust-Spur | §6A |
| E3-F1 | MIME-Magic-Bytes + EXIF-Strip + Text-Strip | §3B, §6B |
| E3-F2 | Uploads nur private:// | §2, §5 |
| E3-F3 | Rechte-Hinweis/Checkbox (DSGVO) | §2, §6B |
| E3-F4 | Aufbewahrung 6 Monate + Löschung | §2, §5 |
| E3-F5/F13 | Honeypot + Rate-Limit | §6B |
| E3-F6 | SMTP-Echtversand-Test als Puffer | §11 P0 |
| E3-F7 | PHP-Version PROD prüfen *(korrigiert: PHP-CLI 7.2 ≠ Web-PHP; Hubs laufen auf D11 — Web-Version+Limits prüfen, keine Deploy-Sperre)* | §11 P0 |
| E3-F8 | ZIP-Speicher/Limits (Streaming) | §6B |
| E3-F9 | Upload-Limits SOFORT (Hoster-Vorlauf) | §11 P0 |
| E3-F10 | Backup private:// + Restore-Test | §11 P6 |
| E3-F11 | Termin-Realismus ×1.5 + Fallback DEV-Demo | §11 |
| E3-F12 | Testplan: Race/Fuzzing/Mail/Restore/Rollback | §11 P6 |
| E1 | Feld-Migration, neue Entities/Services/Routen/Hooks/Permissions | §5, §10 |

## 13. Offene Punkte (Restfragen)

- **Defaults (anpassbar):** max. 10 Bilder/Einreichung (je 10 MB), Reel zusätzlich Video (mp4/mov, Limit = PROD-Limit), Text max. 500 Z., Aufbewahrung 6 Monate.
- **Incentive-Abstimmung:** Credit-Wertigkeiten (200/Blog-Post, Bonus-Höhen, Reward-Preise) sollen zur Präsentationsidee „Incentives für Team-Content" (15.10.) passen — beim Aufsetzen der ersten echten Challenges gemeinsam festlegen.
