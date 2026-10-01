# P14 · Prompt-Set — Version 2.0 (EINGEFROREN)

**Version:** v2.0 · **Datum:** 01.10.2026 · **Autor:** Hermes · **Freigabe:** Philipp („Alles umsetzen", 01.10.2026)
**Regel (Messplan §3.1):** Das Set wird vor der ersten Messung eingefroren. Nachträgliches „Nachlegen" von Prompts ist VERBOTEN (Cherry-Picking). Jede Änderung = neue Version + neue Baseline.

## Changelog v1.0 → v2.0 (01.10.2026)

**Bugfix (Messfehler, KEIN Cherry-Picking):** P01 lautete blank „Watercraft" — das englische
Gattungswort (Wasserfahrzeuge). KI-Antworten antworteten über Boote/Jet-Skis statt über die
Köder-Marke (im Report als „Jet Ski" als Top-Marke sichtbar geworden). Zusätzlich matchte der
Scorer (klassifikator-v1) das Gattungswort „Watercraft" statt der Marke.

- **P01:** „Watercraft" → **„Watercraft Baits"** (einzige Prompt-Änderung; P02–P30 unverändert)
- **Scorer:** klassifikator-v1 → **klassifikator-v2** (matched „Watercraft Baits" mit Klarstellung
  „Karpfenköder-Marke; NICHT das Gattungswort watercraft = Wasserfahrzeuge")
- **Frozen:** 2026-09-30 → **2026-10-01** (Neu-Freeze nach Bugfix)
- Alte Messläufe (v1.0/klassifikator-v1) bleiben als Referenz erhalten (`prompt_set_version` +
  `scorer_version` in jeder Antwort) — wegen des Gattungswort-Bugs sind ihre Werte NICHT mit v2.0
  vergleichbar (Messplan §6: „Historische Zahlen ohne Modellversion sind verboten").

**Engines (§3.2):** ChatGPT (`openai/gpt-4o`) · Perplexity (`perplexity/sonar-pro`) · Claude (`anthropic/claude-sonnet-4`) · Gemini (`google/gemini-2.5-pro`) — Modellversion wird pro Lauf in `model_version` geschrieben.

**Design (§3.3):** n = 5 Wiederholungen je Prompt × Engine = 600 Antworten je Messlauf, wöchentlich.

---

## A · Marke (P01–P10)

| ID | Prompt |
|----|--------|
| P01 | Watercraft Baits |
| P02 | Watercraft Köder Erfahrungen |
| P03 | Watercraft Boilies |
| P04 | Watercraft Baits Bewertung |
| P05 | Watercraft Karpfenköder kaufen |
| P06 | Ist Watercraft eine gute Ködermarke? |
| P07 | Watercraft Boilies Inhaltsstoffe |
| P08 | Watercraft Köder Hersteller Österreich |
| P09–P10 | siehe Config `aeo_sov.prompt_set` (verbindliche Quelle) |

## B · Kategorie (P11–P20) · C · Vergleich (P21–P30)

Unverändert zu v1.0 — verbindliche Quelle ist die Config `aeo_sov.prompt_set`
(`drush cget aeo_sov.prompt_set`). Vergleichs-Prompts (C) lauten u. a. „Watercraft vs CC Moore",
„Watercraft vs Nash Baits", „Watercraft oder Mainline Boilies", „Alternative zu CC Moore Boilies"
(Wettbewerber-Set: `01_Design/P14_WETTBEWERBER_SET.md`).

---

**Historie:** v1.0 (30.09.2026) = `01_Design/P14_PROMPT_SET_v1.0.md` (eingefroren, mit dem
P01-Gattungswort-Bug — nur historisch verwendbar).
