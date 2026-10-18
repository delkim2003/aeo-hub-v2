# SPEC „Meine Einreichungen" — Teamer-Statusübersicht + Nachbesserungs-Flow (Block 1)

> Stand 17.10.2026 · Umsetzung via OpenCode-Delegation (Regel 2) · DEV-Build → PROD-Deploy-Prozedur
> Grundlage: PLAN_BLOCKREIHENFOLGE.md Block 1 („Statusübersicht Social-Submissions, Nachbesserungs-Flow nach Ablehnung, Paritäts-Check, Task-Aufteilung + Abnahmekriterien") + Block 0 Isolations-Pflichten.

## 1. Bewiesene Ausgangslage (Faktenstand)

- **Entity `team_social_submission`**: Felder `challenge_id`, `user_id`, `images`, `video`, `text`, `status` (`pending|approved|rejected`), `admin_note`, `consent_given`, `consent_at`, `terms_version`, `created`, `changed`, `reviewed_at`, `reviewed_by`.
- **Review-Wege live**: `SocialSubmissionApproveForm` (atomar, F7-härtet), `SocialSubmissionRejectForm` (setzt `status='rejected'`, `reviewed_at`, `reviewed_by` atomar + `admin_note = $reason` + Notification `social_submission_rejected` mit `reason`) — der Ablehnungsgrund ist also **für den Einreicher bestimmt** (geht ihm ohnehin per Notification zu).
- **Teamer-Status quo**: `/teamer/social-submit` (Einreichen), `/teamer/social-submission/{id}/delete` (nur pending), Panel „Deine offenen Social-Einreichungen" (`ChallengeTeamerController::socialSubmissionLinks()`, zeigt NUR pending + Löschen-Links). **Keine Übersicht über approved/rejected, kein Nachbesserungsweg.**
- **Isolation (Block 0, live)**: `aeo_challenges_entity_query_alter` (Nicht-Admins: nur eigene `team_social_submission`-Entities) + `hook_entity_access` (T22.4-Muster) + user-scoped Queries mit `accessCheck(FALSE)`-Kommentar (Muster `socialSubmissionLinks()`).

## 2. Paritäts-Check (wie zeigen Blog-Beiträge ihren Status?)

**Bewiesen** (`TeamerDashboardController::dashboard()`, Zeilen 258–289): eigene Blog-/FAQ-Nodes als Tabelle mit Spalte **Status** = `moderation_state`/`isPublished()` → `✅ Live` / `⏳ Entwurf`, plus Score + „✏️ Bearbeiten"-Link. Das ist das Paritäts-Muster: **Status-Spalte mit Emoji-Kürzel + Aktionslink je Zeile.** „Meine Einreichungen" übernimmt dieses Muster 1:1.

## 3. Seite „Meine Einreichungen" (Statusübersicht)

- **Route** `aeo_challenges.teamer_submissions` → `/teamer/einreichungen`, Title „Meine Einreichungen", Controller: `ChallengeTeamerController::mySubmissions()` (bestehender Controller), Route-Requirements identisch zu `aeo_challenges.teamer_challenges`.
- **Query**: `team_social_submission`, `user_id = current uid`, sort `created DESC`, `accessCheck(FALSE)` MIT Kommentar (user-scoped, Muster `socialSubmissionLinks()`). Query-Alter-Whitelist beachten (kein Cron-Tag nötig, reine Front-Query).
- **Inhalt** (Tabelle Desktop / Karten Mobil via `data-labels`, Muster PATCH-2026-10-16-004):

| Spalte | Inhalt |
|---|---|
| # | Einreichungs-ID |
| Challenge | Challenge-Titel (geladene `team_challenge`) |
| Typ | Bild / Video / Text (aus vorhandenen Assets) |
| Eingereicht | `created` (Format d.m.Y) |
| Status | `⏳ Prüfung` (pending) · `✅ Freigegeben` (approved) · `❌ Zurückgewiesen` (rejected) |
| Hinweis | `admin_note` (nur Zeile rejected; als Klartext — Grund der Ablehnung) |
| Aktionen | pending: „🗑 Löschen" (bestehende Delete-Route) · rejected: „✏️ Nachbessern" (Edit-Route) · approved: „—"/readonly |

- **Empty-State**: „Noch keine Einreibungen." + Button „📱 Social einreichen →".
- **Link-Integration**: Teamer-Dashboard Button „📱 Meine Einreibungen →" neben „Social einreichen"; auf `/teamer/challenges` im `socialSubmissionLinks()`-Panel Fußzeile „Alle meine Einreibungen ansehen →".

## 4. Nachbesserungs-Flow (rejected → erneut einreichen)

- **Route** `aeo_challenges.teamer_social_edit` → `/teamer/einreichungen/{team_social_submission}/nachbessern`, Form: ContentEntityForm-FormBase-Muster für `team_social_submission` (Felder `text`, `images`, `video` — Consent/Challenge/Typ bleiben unverändert).
- **Zugriff hart**: nur Eigentümer (`user_id` = current uid) **UND** `status = 'rejected'`; sonst 403-Redirect (kein Existenz-Orakel, Muster Delete-Form). `hook_entity_access`-Muster ergänzen, falls das Formular-Entity-Access erzwingt.
- **Submit „Erneut einreichen"**: `status='pending'`, `reviewed_at=NULL`, `reviewed_by=NULL`, `changed=now` — **atomar per DB-UPDATE + Felder explizit vor `save()` setzen** (Lektion 412, static-cache-write-back). `admin_note` bleibt unverändert (Verlauf der bisherigen Prüfung).
- Erfolgsmeldung + Redirect auf `/teamer/einreibungen` (Route-Redirect, kein `toUrl('collection')` — AGENTS.md).
- Notification an Reviewer optional (Phase 2, nicht Teil dieses Baus).
- **Kein „Löschen bei rejected"** — der Weg heißt nachbessern; Löschen bleibt für pending (bei rejected: erst nachbessern, dann ggf. neu; Delete-Route bleibt technisch erreichbar, wird aber nicht verlinkt — bewusste Reduktion der UI-Fläche).

## 5. Design-Entscheidung (Regel-3-Abwägung)

Stitch ist die Design-Quelle für **Hub-/Kunden-Flächen (SDC)**. „Meine Einreibungen" ist eine **Teamer-Verwaltungsoberfläche** im etablierten Panel-Muster (Claro + `aeo_theme/admin-css`, Klassen `teamer-challenges*`, mobile `data-labels` wie PATCH-2026-10-16-004, rotes Warn-Panel-Prinzip). **Kein neuer Stitch-Screen** — die Design-Quelle ist das bestehende `/teamer/challenges`-Panel (Konsistenz), dokumentiert hier zur Abgrenzung.

## 6. Isolations-Pflichten (Block 0 → Abnahmekriterien des Baus)

1. Jede Query `team_social_submission` **user-scoped** (`user_id = current uid`) — auch im Edit-Form.
2. Two-Teamer-Klick-Delta: Teamer A sieht ausschließlich eigene Einreibungen (auch keine IDs/Notizen von B).
3. `admin_note` nur Eigentümer + Admin sichtbar.
4. Keine neuen Raw-SQL-Stellen (die offene Ausnahme `aeo_challenges.module:332` nicht verbreitern).
5. Query-Alter-/Access-Hooks decken die neuen Routen ab (bisheriger Schutz greift automatisch — mit Probe belegen).

## 7. Task-Aufteilung

| Task | Inhalt | Weg |
|---|---|---|
| T1 | Route + `mySubmissions()` + Übersicht (Tabelle/Karten, data-labels) | OpenCode-Build (Dateien komplett) |
| T2 | Edit-Form „Nachbessern" + erneut-einreichen-Logik (atomar) | OpenCode-Build |
| T3 | Link-Integration (Dashboard + challenges-Panel) | OpenCode-Build (klein, mit T1) |
| T4 | Verify DEV: `php -l`, `drush cr`, PHPStan 0, Browser-E2E (Klick-Delta, State-Wechsel pending→rejected→nachgebessert→pending), Two-Teamer-Isolationsprobe | Hermes (Verify-Protokoll) |
| T5 | PROD-Deploy (Backup → rsync → md5 → drush cr → Render-Proben → Beta-Gate-Readback) + PATCHLOG + Prozessdateien | Hermes |

## 8. Abnahmekriterien (Checkliste, alle grün vor „fertig")

- [ ] `/teamer/einreibungen` zeigt NUR eigene Einreibungen (Two-Teamer-Klick-Delta PROD-bewiesen)
- [ ] Statusanzeige 3 Zustände mit Emoji-Kürzel (Parität zu Blog-Status)
- [ ] rejected zeigt `admin_note` als Hinweis; approved/pending zeigen keine fremden Notizen
- [ ] „Nachbessern" nur für rejected + nur Eigentümer; Formular zeigt Text/Assets, speichert atomar
- [ ] „Erneut einreichen": DB-Beweis `status='pending'`, `reviewed_at/reviewed_by = NULL`
- [ ] pending: Löschen-Link (bestehend, weiter funktional)
- [ ] Mobile Karten-Ansicht (data-labels) wie `/teamer/challenges`
- [ ] PHPStan `[OK] No errors`, `php -l` alle Dateien, `drush cr` + Render-Probe ohne Warnings
- [ ] PROD: MD5-Abgleich, Render-Probe, Beta-Gate-Readback (403 anonym = by Design)
