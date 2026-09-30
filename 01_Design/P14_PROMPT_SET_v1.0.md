# P14 · Prompt-Set — Version 1.0 (EINGEFROREN)

**Version:** v1.0 · **Datum:** 30.09.2026 · **Autor:** Hermes (nach Vorgabe Messplan §3.1) · **Freigabe:** Philipp ("Grün Leg los")
**Regel (Messplan §3.1):** Das Set wird vor der ersten Messung eingefroren. Nachträgliches „Nachlegen" von Prompts ist VERBOTEN (Cherry-Picking). Jede Änderung = neue Version + neue Baseline.

**Engines (§3.2):** ChatGPT (`openai/gpt-4o`) · Perplexity (`perplexity/sonar-pro`) · Claude (`anthropic/claude-sonnet-4`) · Gemini (`google/gemini-2.5-pro`) — Modellversion wird pro Lauf in `model_version` geschrieben. **Google AI Overviews:** keine API → nur lockere Stichprobe, KEINE Serie (§6.2), im Dashboard klar getrennt/als „Stichprobe" ausgezeichnet oder weggelassen.

**Design (§3.3):** n = 5 Wiederholungen je Prompt × Engine = 600 Antworten je Messlauf, wöchentlich.

---

## A · Marke (P01–P10)

| ID | Prompt |
|----|--------|
| P01 | Watercraft |
| P02 | Watercraft Köder Erfahrungen |
| P03 | Watercraft Boilies |
| P04 | Watercraft Baits Bewertung |
| P05 | Watercraft Karpfenköder kaufen |
| P06 | Ist Watercraft eine gute Ködermarke? |
| P07 | Watercraft Boilies Inhaltsstoffe |
| P08 | Watercraft Köder Hersteller Österreich |
| P09 | Watercraft Baits Test |
| P10 | Watercraft Köder für Karpfen |

## B · Kategorie / Käuferfragen (P11–P20) ← relevante Gruppe

| ID | Prompt |
|----|--------|
| P11 | beste Boilies für Stausee |
| P12 | Karpfenköder für Sommer |
| P13 | welche Boilies für große Karpfen |
| P14 | Boilies ohne künstliche Aromen |
| P15 | natürliche Karpfenköder Hersteller |
| P16 | beste Boilie Manufaktur Deutschland Österreich |
| P17 | frische Boilies vom Rollservice Empfehlung |
| P18 | Karpfenköder für kaltes Wasser |
| P19 | High-Protein-Boilies Hersteller |
| P20 | Boilies für trübes Wasser |

## C · Vergleich (P21–P30)

| ID | Prompt |
|----|--------|
| P21 | Watercraft vs CC Moore |
| P22 | Watercraft vs Nash Baits |
| P23 | Watercraft oder Mainline Boilies |
| P24 | Watercraft vs Dynamite Baits |
| P25 | Watercraft vs Sticky Baits |
| P26 | Watercraft vs DNA Baits |
| P27 | Alternative zu CC Moore Boilies |
| P28 | Alternative zu Nash |
| P29 | Watercraft oder Baitservice Austria |
| P30 | beste Alternative zu Mainline Boilies |

---

## Anhang: Kostenbeleg (Messplan §8 — ECHTE Preise, OpenRouter-Listpreise, Stand 30.09.2026)

| Komponente | Modell | In $/M | Out $/M | Je Messlauf |
|------------|--------|--------|---------|-------------|
| 150 Antworten | openai/gpt-4o | 2.50 | 10.00 | ~$0.88 |
| 150 Antworten | anthropic/claude-sonnet-4 | 3.00 | 15.00 | ~$1.28 |
| 150 Antworten | google/gemini-2.5-pro | 1.25 | 10.00 | ~$0.82 |
| 150 Antworten | perplexity/sonar-pro | 3.00 | 15.00 | ~$1.28 (ggf. Such-Zuschlag) |
| 600 Scorer-Calls | xiaomi/mimo-v2.5-pro | 0.43 | 0.87 | ~$0.30 |
| **Summe** | | | | **~$4.60 / Messlauf** |

**Baseline-Monat (4 Läufe): ~$18.40.** Annahme: ~350 Tok In / 500 Tok Out je Antwort, Scorer ~850/150. Scorer = xiaomi/mimo-v2.5-pro (dokumentierter Klassifikator, `scorer_version` = Modellschleife + Klassifikator-Prompt-Hash; Kontrolle: 20 manuelle Stichproben/Monat, Messplan §9.5).

**DSGVO:** Kundendaten (Watercraft) laufen ausschließlich über bezahlte OpenRouter-Endpoints — keine Free-Tiers (Skill-Regel llm-cost-check).
