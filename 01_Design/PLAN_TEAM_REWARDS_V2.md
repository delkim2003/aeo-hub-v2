# PLAN — TEAM REWARDS v2: Globale Challenges + Social-Media-Challenges

> Stand: 09.10.2026 · Konzept-Entscheidungen Philipp (09.10.) · Ziel: 100 % funktionsfähig für Team-Präsentation **15.10.2026**
> Ersetzt das alte `aeo_challenges`-Konzept (persönliche Metrik-Challenges) vollständig — Komplett-Umbau.

---

## 1. Grundidee

Challenges sind **globale Gemeinschaftsaufgaben** (z. B. „50 Blog Posts", „20 Social-Media-Beiträge"),
die das ganze Team gemeinsam abarbeitet. Jeder Beitrag zählt, senkt den Zähler und wird direkt
gutgeschrieben. Ist das Ziel erreicht, bekommen alle Mitwirkenden einen Bonus — ausbezahlt,
wenn Philipp die Challenge als „fertig" erklärt.

---

## 2. Entscheidungen (Philipp, 09.10. — verbindlich)

| # | Thema | Entscheidung |
|---|-------|--------------|
| 1 | Gutschrift der Beitrag-Credits | **erst nach Veröffentlichung/Freigabe** (keine Credits bei Einreichung/Entwurf) |
| 2 | Credit-Wert pro Beitrag | **pro Challenge einstellbar** (z. B. 200 Credits/Blog-Post) |
| 3 | Bonus bei Zielerreichung | **Höhe pro Challenge einstellbar** (Verteilungsmodus siehe offene Punkte O-2) |
| 4 | Beitragstypen (Content) | **alle Content-Arten möglich** (Blog, Produkt, Aktion … pro Challenge wählbar) |
| 5 | Zustand nach Zielerreichung | **Challenge friert ein** — keine neuen Beiträge mehr, bis Philipp „fertig" erklärt |
| 6 | Parallelität | **beliebig viele Challenges parallel aktiv** |
| 7 | Social-Media-Challenges | **JA — 2. Challenge-Typ:** Social-Media-Beitrag / Reel / Story. Teamer reichen **Bilder + kurzen Text** ein, **Philipp prüft im Admin-Panel und gibt frei** → Credits werden gutgeschrieben |
| 8 | Admin-Challenges-Panel | bekommt einen **eigenen Bereich für Social-Media-Prüfungen** |
| 9 | Rangliste | jeder erscheint mit **User-Namen** (+ Credits) |

---

## 3. Challenge-Typen

### Typ A — Content-Challenge
- Konfiguration: **Inhaltstyp(en)** (blog / product / promotion / …), **Zielanzahl** (z. B. 50),
  **Credits pro Beitrag** (z. B. 200), **Bonus** (z. B. 5.000), optional Monat.
- Gutschrift: beim **Veröffentlichen** des Beitrags (Moderations-Workflow unverändert:
  Teamer reicht ein → Needs Review → Admin veröffentlicht → **200 Credits + Zähler −1**).

### Typ B — Social-Media-Challenge
- Konfiguration: **Format** (Beitrag / Reel / Story), **Zielanzahl**, **Credits pro Freigabe**,
  **Bonus**, optional Monat.
- **Upload-Möglichkeit für Teammitglieder:** Bild(er) hochladen + **kurzer Text** (z. B. max. 500 Zeichen)
  + optional Link zum veröffentlichten Post.
- **Prüfflow:** Einreichung = `pending` → **Philipp prüft im Admin-Panel** →
  **freigegeben** = Credits + Zähler −1 · **abgelehnt** = mit Begründung, keine Credits
  (Teamer kann korrigiert erneut einreichen).
- Formate sind getrennte Challenge-Typen, damit „50 Beiträge", „10 Reels", „30 Stories"
  als eigene globale Challenges laufen können.

---

## 4. Challenge-Lifecycle (global)

```
ACTIVE ── Zähler erreicht 0 ──> FROZEN („erreicht") ── Philipp klickt „Fertig erklären" ──> COMPLETED
  │                                     │                              │
  │ Beiträge zählen,                   │ keine neuen Beiträge,        │ Bonus wird AUTOMATISCH
  │ Credits laufend                    │ Anzeige „wartet auf          │ gutgeschrieben an ALLE
  │                                    │  Fertig-Erklärung"           │ Mitwirkenden (≥1 Beitrag)
```

- **Zähler zählt runter:** Anzeige „Noch X von Y" (Beitrag senkt um 1).
- **„Fertig erklären"** nur durch Philipp (Admin), mit Bestätigungs-Dialog + Bonus-Vorschau
  (Anzahl Mitwirkende × Bonus).
- Nach COMPLETED: Challenge bleibt als Archiv/Rückblick sichtbar.

---

## 5. Datenmodell (Ziel-Architektur)

### `team_challenge` (umbauen)
Titel, Beschreibung, **typ** (`content` | `social`), **content_types** (Liste, nur Typ content),
**social_format** (`post` | `reel` | `story`, nur Typ social), **target** (50),
**credits_per_unit** (200), **bonus_credits** (einstellbar), **bonus_mode** (`equal` | `proportional`),
status (`active` | `frozen` | `completed` | `archived`), month, created_by, created/changed.

### `team_contribution` (NEU — Nachweis + Zähler)
challenge_id, user_id, **ref_type** (`node` | `social_submission`), ref_id,
**credits_awarded**, created (= Zeitpunkt der Freigabe/Veröffentlichung).
- Zähler = `target − COUNT(contributions)` der Challenge (runterzählend dargestellt).
- „Mitwirkende" = DISTINCT user_id über Contributions der Challenge.

### `team_social_submission` (NEU — Social-Uploads)
challenge_id, user_id, **images** (Datei-Referenzen, siehe offene Punkte O-3),
**text** (kurzer Text), **post_url** (optional), status (`pending` | `approved` | `rejected`),
**admin_note** (Grund bei Ablehnung), created, reviewed_at, reviewed_by.

### `team_credit` (Bleibt — Kontobuch/Ledger)
user_id, amount, source, challenge_id, expires_at. Jede Gutschrift =1 Zeile
(`challenge_unit` / `challenge_bonus` / `social_unit`), Abzug/Einlösung wie bisher vorgesehen.

### Rangliste
`SUM(credits)` pro User aus `team_credit`, **dargestellt mit User-Namen** (+ ggf. Anzahl Beiträge).

---

## 6. Flows im Detail

### A) Content-Beitrag → Credits
1. Teamer schreibt Beitrag → reicht ein (Needs Review).
2. Admin veröffentlicht (bestehender Moderations-Flow / Dashboard-Button).
3. **Post-Save-Hook erkennt Veröffentlichung** (unpublished→published):
   Contribution anlegen + `credits_per_unit` gutschreiben + Zähler prüfen.
4. Bei Zähler 0: Status → `frozen`, Info an Philipp (Mail + Badge im Panel).
> Hinweis (Alt-Defekt): Credits kommen SOFORT beim Veröffentlichungs-Ereignis —
> NICHT erst per Cron (altes `presave`-Timing wird ersetzt).

### B) Social-Einreichung → Freigabe → Credits
1. Teamer: Upload-Formular (Challenge wählen → Bild(er) + Text + optional Link) → `pending`.
2. Mail an Philipp: „Neue Social-Einreichung zur Prüfung".
3. Admin-Panel → Bereich **„Social-Media-Prüfungen"**: Vorschau (Bild + Text + User),
   **Freigeben** / **Ablehnen** (mit Begründung).
4. Freigabe: `approved` + Contribution + Credits + Zähler −1 + Mail an User.
   Ablehnung: `rejected` + Grund-Mail an User (keine Credits).
5. Zähler 0 → `frozen` wie bei Typ A.

### C) Fertig erklären → Bonus
1. Philipp klickt „Fertig erklären" (Bestätigung mit Bonus-Vorschau).
2. **Automatisch:** Bonus an alle DISTINCT-Mitwirkenden gutschreiben (Modus equal/proportional),
   Status → `completed`, Mail an alle Mitwirkenden.
3. Alles in **einer Transaktion** (kein Teil-Gutschrift-Chaos).

---

## 7. Admin „Challenges Panel" (Umbau)

- **Übersicht:** alle Challenges (Typ, Format/Inhaltstyp, Zähler „Noch X von Y", Status, Credits/Bonus),
  Aktionen: bearbeiten, **„Fertig erklären"** (nur frozen), archivieren.
- **Challenge anlegen/bearbeiten:** Typ A oder B, Ziel, Credit-Wert, Bonus (+Modus), Format bzw. Inhaltstyp(en).
- **NEU: Bereich „Social-Media-Prüfungen":** Liste der Einreichungen (pending zuerst),
  Prüf-View mit Bild(er) + Text + User, **Freigeben / Ablehnen mit Begründung**.
- **Rangliste** (User-Namen).
- Bestehende Seiten Credits/Redemptions: siehe offene Punkt O-1 (Einlögen).

## 8. Teamer-UI

- Teamer-Dashboard: laufende globale Challenges mit Zähler („Noch X von Y") + eigener Beitrag,
  **Upload-Button** bei aktiven Social-Challenges, Status eigener Einreichungen
  (pending/freigegeben/abgelehnt + Grund), eigenes Guthaben, Rangliste.
- Challenge-Übersicht: alle aktiven Challenges global sichtbar (nicht persönlich).

## 9. Mails (Notification — wird vollständig verdrahtet)

| Ereignis | Empfänger |
|----------|-----------|
| Beitrag veröffentlicht → Credits | User |
| Social-Einreichung eingegangen | **Philipp (Admin)** |
| Social freigegeben / abgelehnt (+Grund) | User |
| Challenge erreicht (frozen) | Philipp + alle Mitwirkenden |
| Bonus gutgeschrieben (nach „Fertig") | alle Mitwirkenden |

## 10. Ablösung Alt-System (was ersatzlos wegfällt)

- Persönliche Metrik-Challenges (`nodes_published`, `blog_posts` pro User …) + Cron-Completion.
- Alter per-User-Progress (`ChallengeProgressService`) → ersetzt durch globalen Contribution-Zähler.
- Totstand Alt-Code (E2E-Beweise 09.10.): Einlösen-Formular (#markup gefiltert), Feldnamen-Fehler
  (`uid`/`approved_time`/`rejected_reason`), Notification = 0 Aufrufer — wird im Umbau sauber neu gebaut.
- 2 uncommittete Legacy-Fixes im Worktree (CreditService + services.yml) gehen in P1 als Basis ein.

## 11. Phasenplan (bis Präsentation 15.10.)

| Phase | Inhalt | Ziel-Termin |
|-------|--------|-------------|
| **P1** | Datenmodell: `team_challenge` umbauen, `team_contribution` + `team_social_submission` anlegen (Update-Hooks, installFieldStorageDefinition-Muster), CreditService = Ledger sauber (Transaktionen/Logger) | 10.10. |
| **P2** | Typ-A-Flow: Post-Save-Veröffentlichungs-Hook, Gutschrift, Zähler, Freeze | 10./11.10. |
| **P3** | Typ-B-Flow: Teamer-Upload (Bild+Text) + Admin-Bereich „Social-Media-Prüfungen" (Freigeben/Ablehnen) | 11./12.10. |
| **P4** | „Fertig erklären" + Bonus (Transaktion) + Mail-Verdrahtung komplett | 12.10. |
| **P5** | Teamer-Dashboard-UI + Rangliste (Username) + Zähler-Anzeigen | 13.10. |
| **P6** | E2E-Test als Redakteur + Admin (echte Beweise, wie 09.10.), Testdaten-Aufräumen | 13./14.10. |
| **P7** | PROD-Deploy (Backup → Deploy → Verify) — **Philipp testet auf PROD** | 14.10. (Puffer) |

Pro Phase: 1 Fix = 1 Commit · php -l + phpstan 0 + drush cr vor Commit · Funktionsbeweis (DB/DOM).

## 12. Offene Punkte (kleine Restfragen)

- **O-1** Einlösen von Credits gegen Rewards (Gutschein/Rabatt) — **bleibt bestehen oder raus?** (Frage 09.10. unbeantwortet.)
- **O-2** Bonus-Verteilung: **gleich** für jeden Mitwirkenden oder **anteilig** nach Beitragsanzahl? (Vorschlag: beides als Modus einstellbar, Default `equal`.)
- **O-3** Social-Upload: **max. wie viele Bilder** pro Einreichung? (Vorschlag: 1–3, max 5 MB, jpg/png/webp.)
- **O-4** Reel = **Video-Upload** oder reicht **Cover-Bild + Text + Link**? (Video-Upload auf Shared Hosting = aufwendig; Vorschlag Cover + Link, Video liegt auf der Plattform.)
- **O-5** Zweck der Einreichung: **Nachweis des eigenen Posts** (Link) oder **Content-Vorschlag zur Freigabe vor dem Posten**? (Betrifft nur Texte im UI — Datenmodell deckt beides ab.)
