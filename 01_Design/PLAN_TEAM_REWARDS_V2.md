# PLAN — TEAM REWARDS v2: Globale Challenges + Social-Media-Content + Einlösen

> Stand: 09.10.2026 (R2 — nach Idee-Runde 2, Entscheidungen Philipp 09.10.) · Ziel: 100 % funktionsfähig für Team-Präsentation **15.10.2026**
> Ersetzt das alte `aeo_challenges`-Konzept vollständig — Komplett-Umbau.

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
| 3 | Bonus bei Zielerreichung | **Höhe pro Challenge einstellbar**, **Verteilungsmodus einstellbar** (gleich / anteilig) |
| 4 | Beitragstypen (Content) | **alle Content-Arten möglich** (Blog, Produkt, Aktion … pro Challenge wählbar) |
| 5 | Zustand nach Zielerreichung | **Challenge friert ein** — keine neuen Beiträge, bis Philipp „fertig" erklärt |
| 6 | Parallelität | **beliebig viele Challenges parallel aktiv** |
| 7 | Social-Media-Challenges | **JA — 2. Challenge-Typ** (Beitrag / Reel / Story): Teamer laden **Content hoch (Bilder + kurzer Text, bei Reel zusätzlich Video)**, **Philipp prüft im Admin Panel, lädt den Content herunter und verwendet ihn für echte Posts** |
| 8 | Admin-Challenges-Panel | eigener Bereich **„Social-Media-Prüfungen"** inkl. **Download-Funktion** |
| 9 | Rangliste | jeder erscheint mit **User-Namen** (+ Credits) |
| 10 | Einlösen von Credits | **BLEIBT** (Runde 2): Gutscheine/Rabatt einlösen, sauber neu gebaut |
| 11 | Zweck Social-Uploads | **Content-Produktion/Materiallieferung** (KEINE Nachweise eigener Posts): Teamer erstellen Post-Material, Philipp nutzt es für echte Posts |

**Defaults (nicht ausdrücklich gesetzt, anpassbar):** bis **10 Bilder** je Einreichung (jpg/png/webp, je max 10 MB);
Reel zusätzlich **Video-Upload** (mp4/mov; max. Größe = PROD-Upload-Limit, P3 verifiziert); Text max. 500 Zeichen.

---

## 3. Challenge-Typen

### Typ A — Content-Challenge
- Konfiguration: **Inhaltstyp(en)** (blog / product / promotion / …), **Zielanzahl** (z. B. 50),
  **Credits pro Beitrag** (einstellbar), **Bonus** + **Bonus-Modus**, optional Monat.
- Gutschrift: beim **Veröffentlichen** des Beitrags (Moderation unverändert:
  Teamer reicht ein → Needs Review → Admin veröffentlicht → **Credits + Zähler −1**).

### Typ B — Social-Media-Challenge (Content-Produktion)
- Konfiguration: **Format** (`post` | `reel` | `story`), **Zielanzahl**, **Credits pro Freigabe**,
  **Bonus** + **Bonus-Modus**, optional Monat.
- **Upload für Teammitglieder:** Bild(er) + **kurzer Text** (+ bei Reel zusätzlich **Video**).
- **Prüfflow:** Einreichung = `pending` → **Philipp prüft im Admin Panel**:
  - **freigegeben/übernommen** = Credits + Zähler −1 · Material wird von Philipp **heruntergeladen
    und für echte Posts verwendet**
  - **abgelehnt** = mit Begründung, keine Credits (korrigiert erneut einreichbar)
- Formate sind getrennte Challenges („50 Beiträge", „10 Reels", „30 Stories" laufen parallel).

---

## 4. Challenge-Lifecycle (global)

```
ACTIVE ── Zähler erreicht 0 ──> FROZEN („erreicht") ── Philipp klickt „Fertig erklären" ──> COMPLETED
  │                                     │                              │
  │ Beiträge zählen,                   │ keine neuen Beiträge,        │ Bonus wird AUTOMATISCH
  │ Credits laufend                    │ Badge „wartet auf             │ gutgeschrieben an ALLE
  │                                    │  Fertig-Erklärung"           │ Mitwirkenden (≥1 Beitrag)
```

- **Zähler zählt runter:** Anzeige „Noch X von Y".
- **„Fertig erklären"** nur Philipp (Admin), Bestätigungs-Dialog + Bonus-Vorschau
  (Mitwirkende × Bonus bzw. Summe anteilig).
- Nach COMPLETED: Challenge bleibt als Archiv/Rückblick sichtbar.

---

## 5. Datenmodell (Ziel-Architektur)

### `team_challenge` (umbauen)
Titel, Beschreibung, **typ** (`content` | `social`), **content_types** (Liste, nur Typ content),
**social_format** (`post` | `reel` | `story`, nur Typ social), **target**, **credits_per_unit**,
**bonus_credits**, **bonus_mode** (`equal` | `proportional`), status (`active` | `frozen` | `completed` | `archived`),
month, created_by, created/changed.

### `team_contribution` (NEU — Nachweis + Zähler)
challenge_id, user_id, **ref_type** (`node` | `social_submission`), ref_id,
**credits_awarded**, created (= Freigabe/Veröffentlichung).
- Zähler = `target − COUNT(contributions)` (runterzählend „Noch X von Y").
- „Mitwirkende" = DISTINCT user_id über Contributions der Challenge.

### `team_social_submission` (NEU — Content-Material)
challenge_id, user_id, **images** (Datei-Referenzen, mehrere), **video** (optional, Reel),
**text** (kurzer Text, max. 500 Z.), status (`pending` | `approved` | `rejected`),
**admin_note** (Grund bei Ablehnung), created, reviewed_at, reviewed_by.

### `team_credit` (Bleibt — Kontobuch/Ledger)
user_id, amount, source, challenge_id, expires_at. Jede Gutschrift =1 Zeile
(`challenge_unit` | `challenge_bonus` | `social_unit` | `redeem_debit` …).
Guthaben = `SUM(Gutschriften) − SUM(Einlösungen)`.

### `team_reward` (bleibt — Gutschein/Rabatt-Prämie)
Titel, Beschreibung, **credits_cost**, status (active/inactive).

### `team_redemption` (bleibt — Felder sauber neu)
user_id, reward_id, credits_cost (Snapshot), status (`pending` | `approved` | `rejected`),
resolved_at, admin_note. **Flow:** Teamer löst ein → Guthaben wird sofort abgebucht (`pending`) →
Admin bestätigt (Gutschein ausgehändigt) `approved` · oder `rejected` + **automatische Rückbuchung**.

### Rangliste
`SUM(credits)` pro User aus `team_credit`, dargestellt mit **User-Namen** (+ Anzahl Beiträge).

---

## 6. Flows im Detail

### A) Content-Beitrag → Credits
1. Teamer schreibt Beitrag → reicht ein (Needs Review).
2. Admin veröffentlicht (bestehender Moderations-Flow / Dashboard-Button).
3. **Post-Save-Hook erkennt Veröffentlichung** (unpublished→published):
   Contribution + Credits (`credits_per_unit`) + Zähler prüfen. **Sofort — nicht per Cron.**
4. Bei Zähler 0: Status → `frozen`, Mail an Philipp + Badge im Panel.

### B) Social-Einreichung → Prüfung → Credits + Download
1. Teamer: Upload-Formular (Challenge wählen → Bild(er) [+ Video bei Reel] + Text) → `pending`.
2. Mail an Philipp: „Neue Social-Einreichung zur Prüfung".
3. Admin-Panel → **„Social-Media-Prüfungen":** Vorschau (Bilder/Video + Text + User),
   **Freigeben/Übernehmen** oder **Ablehnen** (mit Begründung).
4. Freigabe: `approved` + Contribution + Credits + Zähler −1 + Mail an User.
   Ablehnung: `rejected` + Grund-Mail an User.
5. **Download für echte Posts:** pro Datei, **Einreichung als ZIP** (Bilder/Video + Textdatei),
   **„Material einer Challenge als ZIP"** (alle freigegebenen Einreichungen).
6. Zähler 0 → `frozen` wie Typ A.

### C) Fertig erklären → Bonus
1. Philipp klickt „Fertig erklären" (Bestätigung + Bonus-Vorschau).
2. **Automatisch in EINER Transaktion:** Bonus an alle DISTINCT-Mitwirkenden
   (Modus `equal` = jeder gleich viel / `proportional` = nach Anzahl seiner Beiträge),
   Status → `completed`, Mail an alle Mitwirkenden.

### D) Einlösen (bleibt — sauber neu)
1. Teamer: Reward wählen (Gutschein/Rabatt) → „Einlösen" → Guthaben wird abgebucht, Status `pending`.
2. Mail an Philipp („Neue Einlösung"), Mail an User (Bestätigung).
3. Admin bestätigt (Gutschein übergeben) `approved` — oder `rejected` (Grund) → **Rückbuchung automatisch**.

---

## 7. Admin „Challenges Panel" (Umbau)

- **Übersicht:** alle Challenges (Typ, Format/Inhaltstyp, Zähler „Noch X von Y", Status, Credits/Bonus),
  Aktionen: bearbeiten, **„Fertig erklären"** (nur frozen), archivieren.
- **Challenge anlegen/bearbeiten:** Typ A oder B, Ziel, Credit-Wert, Bonus + Modus, Format bzw. Inhaltstyp(en).
- **NEU: „Social-Media-Prüfungen":** pending-Liste, Prüf-View (Bild/Video/Text/User),
  **Freigeben / Ablehnen mit Begründung**, **Download** (Datei, ZIP, Challenge-Sammel-ZIP).
- **Einlösungen:** offene Redemptions bestätigen/ablehnen (bleibt, sauber neu).
- **Rangliste** (User-Namen).

## 8. Teamer-UI

- Teamer-Dashboard: laufende globale Challenges mit Zähler („Noch X von Y") + eigene Beiträge,
  **Upload-Button** bei aktiven Social-Challenges, Status eigener Einreichungen
  (pending/freigegeben/abgelehnt + Grund), eigenes Guthaben, **Einlösen-Button** (Rewards), Rangliste.
- Challenge-Übersicht: alle aktiven Challenges global sichtbar (nicht persönlich).

## 9. Mails (Notification — wird vollständig verdrahtet)

| Ereignis | Empfänger |
|----------|-----------|
| Beitrag veröffentlicht → Credits | User |
| Neue Social-Einreichung | **Philipp (Admin)** |
| Social freigegeben / abgelehnt (+Grund) | User |
| Challenge erreicht (frozen) | Philipp + alle Mitwirkenden |
| Bonus gutgeschrieben (nach „Fertig") | alle Mitwirkenden |
| Neue Einlösung / bestätigt-abgelehnt | Philipp / User |

## 10. Ablösung Alt-System

- Persönliche Metrik-Challenges (`nodes_published`, `blog_posts` pro User …) + Cron-Completion → ersetzt durch globalen Contribution-Zähler (Post-Save, sofort).
- Alter per-User-Progress (`ChallengeProgressService`) → entfällt.
- Alt-Defekte (E2E-Beweise 09.10.): Einlösen-Formular (#markup gefiltert), Feldnamen-Fehler
  (`uid`/`approved_time`/`rejected_reason`), Notification = 0 Aufrufer — werden sauber neu gebaut.
- 2 uncommittete Legacy-Fixes im Worktree (CreditService + services.yml) gehen in P1 als Basis ein.

## 11. Phasenplan (bis Präsentation 15.10.)

| Phase | Inhalt | Ziel-Termin |
|-------|--------|-------------|
| **P1** | Datenmodell: `team_challenge` umbauen, `team_contribution` + `team_social_submission` anlegen, `team_reward`/`team_redemption` sauber ziehen (Update-Hooks, installFieldStorageDefinition-Muster), CreditService = Ledger (Transaktionen/Logger) | 10.10. |
| **P2** | Typ-A-Flow: Post-Save-Veröffentlichungs-Hook, Gutschrift, Zähler, Freeze | 10./11.10. |
| **P3** | Typ-B-Flow: Teamer-Upload (Bilder + Text + Video-Option) + Admin-Bereich „Social-Media-Prüfungen" (Freigeben/Ablehnen + Downloads). **P3-Check: PROD-Upload-Limits (`upload_max_filesize`/`post_max_size`) verifizieren und Video-Max ableiten.** | 11./12.10. |
| **P4** | „Fertig erklären" + Bonus (Transaktion) + Mail-Verdrahtung komplett | 12.10. |
| **P5** | **Einlösen (Rewards/Redemption)** + Rangliste (Username) + Teamer-Dashboard-UI + Zähler-Anzeigen | 13.10. |
| **P6** | E2E-Test als Redakteur + Admin (echte Beweise, wie 09.10.), Testdaten-Aufräumen | 13./14.10. |
| **P7** | PROD-Deploy (Backup → Deploy → Verify) — **Philipp testet auf PROD** | 14.10. (Puffer) |

Pro Phase: 1 Fix = 1 Commit · php -l + phpstan 0 + drush cr vor Commit · Funktionsbeweis (DB/DOM).

## 12. Entschiedene Restfragen (Runde 2, 09.10.)

- **Einlösen:** bleibt (Gutschein/Rabatt) ✅
- **Bonus-Modus:** einstellbar (`equal` / `proportional`) ✅
- **Social-Zweck:** Content-Produktion — Philipp lädt Material herunter für echte Posts ✅
- **Defaults (anpassbar):** max. 10 Bilder/Einreichung (je 10 MB), Reel zusätzlich Video (mp4/mov, Limit = PROD-Limit), Text max. 500 Z.
