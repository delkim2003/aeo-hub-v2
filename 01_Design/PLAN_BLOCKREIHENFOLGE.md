# PLAN: Blockreihenfolge — UX-Spec „Meine Einreichungen" vs. Content-Isolation-Hardening

> **Stand:** 13.10.2026 | **Status:** AUDIT R1+R2 ABGESCHLOSSEN — Plan v3 liegt zur ENTSCHEIDUNG vor
> **Grundlage:** Architektur-Handbuch Re-Validierung 13.10.2026 (Vault-Commit `d61de72`)

## 0. Audit-Ergebnis Runde 1 (13.10.2026, 3 Experten via delegate_task)

| Experte | Votum | Verwertbar? |
|---|---|---|
| 1 — Backend-Architektur/Drupal | **PLAN: AENDERN** (Konfidenz 95 %) | ✅ ja, Kern-Fund SELBST per grep verifiziert |
| 2 — Risiko/Sprint | — | ❌ derailed („no task attached"), Transcript zeigt: Plan + MASTER_SPRINT gelesen, dann abgebrochen |
| 3 — Devil's Advocate | — | ❌ derailed (Web-Recherche LLM-Eval-Frameworks, Antwort „Paris.") |

**Verifizierter Kern-Fund (Experte 1, gegengeprüft):**
- `aeo_challenges.module:154` — Whitelist in `aeo_challenges_entity_query_alter` deckt NUR `team_credit` + `team_redemption` ab. **`team_social_submission` (hat `user_id`, TeamSocialSubmission.php:71) hat KEINEN Query-Filter** → jeder Teamer-Query auf Einreiblungen liefert ohne explizite Bedingung ALLE Einreiblungen aller Teamer.
- F1/F2/F3 (`aeo_multihub.module:231/728/825`) sind node-only — für `team_social_submission` aber **irrelevant** (Entity ist nicht hub-scoped: kein Hub-Feld). Das Leak ist ein **User-Isolation-Problem**, nicht Hub-Isolation. (Präzisierung ggü. Experten-Report.)
- Nicht live ausnutzbar HEUTE: es gibt noch keine Teamer-Listen-Route (nur Admin-Routen `/admin/team-challenges/social-reviews/*` + Teamer-Delete mit Ownership-Guard). Die Lücke wird **beim Bau von „Meine Einreichungen" aktiv** — genau der Block-1-Scope.
- Präzendenzfall: T22.4 hatte DIESELBE Fehlerklasse („User-Isolation tot": `hook_query_alter` war Dead Code → auf `hook_entity_query_alter` gefixt).
- Gegenprobe zum Experten-🟡 (ChallengeTeamerController:86-93): `team_challenge`-Queries ohne Filter sind **by design** (Challenges sind geteilte Aufgaben, kein Leak-Kanal).
- Vom Experten geprüfter Raw-SQL-Pfad `aeo_challenges.module:332` ist bewusste Cron-Ausnahme (Kommentar :332-333) — kartiert, keine Änderung nötig.

**Sprint-Realität (Selbst-Check MASTER_SPRINT, L1038-1043):** T22.4–T22.6 ✅ fertig, PROD live (PATCH-2026-10-12-002). Prüf-Panel (Admin) + Upload + Reject-Flow stehen. **Fehlt:** die Teamer-Seite „Meine Einreichungen" selbst (Statusübersicht + Nachbesserungs-Flow) — die Block-1-Spec definiert diesen noch nicht gebauten Teil.

## 0b. Plan v2 (nach Runde 2 ÜBERHOLT — siehe 0c)

⚠️ Korrektur aus Runde 2: Die Behauptung „Kein Verhalten bricht heute (… kein Cron-Query)" war **falsch** — `aeo_challenges_purge_expired_social_submissions()` queryt `team_social_submission` im Cron-Kontext (aeo_challenges.module:62, :414-418). Block 0 wie in v2 beschrieben hätte die Aufbewahrungslöschung STILL gebrochen.

## 0c. Audit-Ergebnis Runde 2 (13.10.2026, 2 Experten auf deepseek-v4-pro)

Beide **PLAN: AENDERN (je 90 %)**, alle Kern-Funde durch Hermes per grep verifiziert:

| # | Sev | Fund (verifiziert) | Beweis |
|---|-----|--------------------|--------|
| R2-1 | 🔴 | **Block 0 bricht Cron-Purge:** `hook_cron` (aeo_challenges.module:62) ruft `aeo_challenges_purge_expired_social_submissions()` auf; deren Query (:414-418) geht OHNE `user_id`-Bedingung an den Speicher. Whitelist-Aufnahme würde `user_id=0` (Cron=Anonymous) injizieren → Purge liefert 0 Zeilen → Aufbewahrungslöschung verstummt still, Dateien+DB akkumulieren. | sed :55-66 + :405-425 |
| R2-2 | 🔴 | **Kein `entity_access`:** TeamSocialSubmission-Annotation hat KEINEN access-Handler (nur DefaultHtmlRouteProvider/Forms); `grep function aeo_challenges_entity_access` → 0 Treffer. Direct-Loads (`load()`, Route-Upcasting) umgehen den Query-Filter — T22.4-Lektion wiederholt. | Annotation :10-50, grep |
| R2-3 | 🔴 | **Existenz-Orakel LIVE (schwach):** Route `teamer_social_delete` (:286-292) hat nur `_permission: 'view own challenges'`, KEIN `_entity_access`. ParamConverter lädt die Entity vor dem Form; Ownership-Check erst in `buildForm` (SocialSubmissionTeamerDeleteForm.php:87-91). Unterschiedliche Meldungen („nicht gefunden" vs. „gehört nicht zu Ihrem Konto") = ID-Existenz-Probe. | routing.yml :283-295, Form :78-100 |
| R2-4 | 🔴 | **Deadline übersehen: Präsentation 15.10.2026 (in 2 Tagen), DEV-Stand** (MASTER_SPRINT.md:1034). T22.7 (P5 Einlösen+Ranglisten+Dashboard+UI-Texte) + T22.8 (P6 Regelblatt+Reward-Katalog) sind NOCH OFFEN (:1044-1045). Block-1-Spec konkurriert um dieselbe Restzeit. | MASTER_SPRINT :1030-1048 |
| R2-5 | 🟠 | PROD-Deploy ist kein „sofort": 3 Hotfixes nach letztem Deploy (PATCH-003/004/005), PATH-Pitfall für updb-Subprozesse. Block 0 sollte mit T22.9 gebündelt werden, nicht allein deployt. | MASTER_SPRINT :1065-1069 |
| R2-6 | 🟡 | `loadMultiple()`-Pfade umgehen `entity_query_alter` — als Randbedingung für Block-1-Code-Review notieren. Cross-Hub-Intent über Challenge-Eltern (Challenge ohne Hub-Feld) als Restrisiko dokumentiert. | — |

## 0d. Plan v3 (ENTWURF zur Entscheidung — R2-Funde eingearbeitet)

| Block | Inhalt | Umfang |
|---|---|---|
| **Block 0 — User-Isolation KOMPLETT** | (a) `team_social_submission` in Whitelist `aeo_challenges_entity_query_alter` **MIT Cron-Ausnahme** (Query-Tag `aeo_challenges_purge` setzen und im Alter aussteigen, oder `$account->isAnonymous()` → return); (b) **`hook_entity_access`** für `team_social_submission` (owner ODER 'administer team challenges') — T22.4-Muster, schließt Direct-Loads + Route-Upcasting; (c) Meldungen im Delete-Form vereinheitlichen (kein Existenz-Orakel). | ~20-30 Zeilen (patch), DEV sofort, **PROD mit T22.9 bündeln** |
| **Sprint-Priorität bis 15.10.** | T22.7 + T22.8 vor Block 1 — Präsentations-Deadline schlägt Feature-Spec. | präsentationskritisch |
| **Block 1 — UX-Spec „Meine Einreichungen"** | nach/nächsten Sprint — mit Isolations-Abnahmekriterien (uid-Queries + Two-Teamer-Klick-Delta) | Spec |
| **Block 2 — Content-Isolation-Hardening** | Hub-Ebene + Kernel-Tests | Code-Build |

## 1. Ausgangslage

Zwei offene Arbeitsblöcke, beide aus der Architektur-Analyse vom 13.10.2026 abgeleitet:

| Block | Inhalt | Umfang |
|-------|--------|--------|
| **Block 1 — UX-Spec „Meine Einreichungen"** | Teamer-Seite: Statusübersicht Social-Submissions, Nachbesserungs-Flow nach Ablehnung, **Paritäts-Check** (wie zeigen Blog-Beiträge ihren Status pending/in Review?), Task-Aufteilung + Abnahmekriterien | Spec/Doku, kein Code |
| **Block 2 — Content-Isolation-Hardening** | Zweite Verteidigungslinie gegen Cross-Hub-Content-Leak (über F1/F2/F3 hinaus) + Kernel-Tests „Node aus Hub A erscheint nie in Hub B" | Code-Build (OpenCode) |

## 2. Empfehlung (Hermes, 13.10. — Gegenstand dieser Prüfung)

**Block 1 zuerst, Block 2 direkt danach.**

1. **Offener Auftrag + laufender Bau:** Block 1 ist ein ausstehender Kundenauftrag. Der zugehörige Bau ist bereits im Gange (T22.5 SOCIAL-ZIP, Route `teamer_social_delete` live auf PROD, Panel-Grundgerüst ohne Einreichungen).
2. **Synergie:** Die Spec schreibt Isolations-Pflichten in die Abnahmekriterien des Feature-Baus. Ein Query-Formender Feature-Bau ist genau der Weg, wie Cross-Hub-Leak entsteht — die Spec verhindert die Verbreiterung der Lücke.
3. **Risikoabwägung:** Die Isolations-Rest-Lücke ist kartiert (Raw-SQL in `aeo_challenges.module:332`, bewusst dokumentierte Ausnahme) und die Layer F1/F2/F3 decken die Hauptpfade ab — kein akuter blinder Fleck. Ein bis zwei Tage Verzug verkraftet das; ein halb gebautes Teamer-Panel nicht.

## 3. Bekannte Fakten (bewiesen, Handbuch 13.10., Commit `d61de72`)

- **Isolation 3-Layer** in `aeo_multihub.module`: F1 `entity_query_alter` (Zeile 215), F2 `views_query_alter` (Zeile 723), F3 `entity_access` (Zeile 824) — F2/F3 kamen nach Hub-Tests B und C dazu.
- **Raw-SQL-Rest-Lücke:** `aeo_challenges.module:332` (team_credit-Queries umgehen alle 3 Layer).
- **Testlücke:** 3 Unit-Tests gesamt, keine Kernel-/Functional-Tests, keine Isolations-Tests.
- **Feature-Kontext:** `aeo_challenges` hat bereits `aeo_challenges.contribution` (Beitrags-/Einreichungs-Logik), Teamer-Frontend unter `/teamer/challenges` und `/teamer/rules`.
- Stack: Drupal 11.4.x, 5 Custom-Module, 33 SDCs, 3 Hubs live (www/tackle/boilies.watercraft-fishing.com), PROD = World4you Shared Hosting.

## 4. Prüffragen an die Experten (Runde 1)

1. Ist die Reihenfolge 1 → 2 risikotechnisch vertretbar?
2. Verzögert Block 1 den Schutz sensibler Daten unverantwortlich?
3. Ist die „Synergie"-Annahme real (Spec verhindert Lücken-Verbreiterung) oder Wunschdenken?
4. Gibt es Sprint-/Deploy-Abhängigkeiten die 2 → 1 erzwingen?
5. Gibt es eine dritte Option, die beide Blöcke sinnvoller verbindet?

## 5. Entscheidungslogik nach dem Audit

- 2+ Experten `PLAN: OK` → Reihenfolge 1→2 bestätigt, Block 1 startet.
- Experte mit `PLAN: AENDERN` → Funde prüfen (verifizieren!), Plan v2 schreiben, ggf. Runde 2.
- Jeder 🔴-Fund wird vor der Entscheidung selbst verifiziert (read_file/grep), nicht blind übernommen.
