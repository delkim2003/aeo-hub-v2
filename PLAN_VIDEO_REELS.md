# PLAN VIDEO-REELS — Social-Upload-Upgrade (ab 15.10.2026, abends)

## Ziel (Philipp, 15.10.)
1. Videos werden EXTRA gewertet.
2. Eigene Challenges für Videos.
3. Regelblatt: Videos müssen 30–60 Sek. lang sein, um als Reels verarbeitet werden zu können.

## Entscheidungen (Sammelfrage 15.10., Philipp)
- Extra-Wertung = **eigener `credits_per_unit` je Video-Challenge** (kein globaler Multiplikator).
- 30–60s = **NUR Warnung**, Upload geht durch (keine harte Ablehnung).
- Credit-Schutz bleibt hart: `type_allowed`-Check (PATCH-027-Prinzip) respektiert `video`.

## Blöcke
### V1 Datenmodell + Filter
- `content_types` bekommt Wert `video` (wie `social`, `blog`).
- ChallengeForm + TeamChallenge-Spickzettel: `video (Video-Einreichungen)`.
- SocialSubmissionForm-Dropdown: Challenge-Auswahl respektiert `video` (Video-Challenges erscheinen für Video-Einreichungen; PATCH-027-Filter wird erweitert).
- SocialSubmissionApproveForm `$type_allowed`-Check beachtet `video` (Credit-Schutz).

### V2 Dauer-Warnung 30–60s
- Video-Duration messen: MP4/MOV `mvhd`-Box-Parser (reines PHP, KEINE Vendor-Dep — ffmpeg/getID3 auf Shared Hosting nicht vorhanden).
- Beim Submit: Warnung via Messenger (KEIN form_error — Upload geht durch): "Video ist Xs — Reels brauchen 30–60 Sek.".
- Nicht-MP4/MOV (Duration nicht lesbar): keine Warnung, Log-Eintrag.

### V3 Wertung Video-Challenges
- Eigene Video-Challenge mit eigenem `credits_per_unit` anlegen (Inhalt, kein Code).
- Freigabe-Vergabe nutzt `credits_per_unit` der Challenge (existierende Approve-Logik) — E2E-Beweis mit Video-Challenge.

### V4 Regelblatt
- RulesController: Bullet "Video-Reels: 30–60 Sekunden" + Hinweis auf Warnung beim Upload + Hinweis eigene Video-Challenges.
- Text-Vorschlag an Philipp zur Abnahme.

### V5 E2E + Deploy
- DEV-E2E: Upload lang/kurz/gut (Warnung sichtbar), Video-Challenge-Freigabe mit eigenem Credit-Wert.
- PROD-Deploy PATCH-2026-10-15-033 ff., MD5, Read-Back, Beta-Gate.

## Regeln
- Regel 2: Code via Subagent/OpenCode; <20 Zeilen via patch.
- Beweise statt Behauptungen (Klick-Deltas, DB-Read-Back, naturalWidth, Duration-Messwerte ausgeben).
- Kein Commit ohne User-Go.
