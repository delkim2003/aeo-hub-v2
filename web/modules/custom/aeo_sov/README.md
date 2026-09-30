# AEO Share-of-Voice (SoV) Modul

## Zweck
Automatisierte Share-of-Voice-Messung (P14): Misst, wie häufig die eigene Marke in KI-generierten Antworten erscheint.

## Methodik
Siehe `01_Design/P14_SHARE_OF_VOICE_MESSPLAN.md`.

## Commands

```bash
# Messlauf starten
drush aeo:sov-run [--engines=gemini,perplexity] [--prompts=P01,P02] [--n=3] [--dry-run]

# Scoring ausführen
drush aeo:sov-score [--run=N] [--limit=N]
```

## Cron-Verhalten
- Drupal-Cron prüft `aeo_sov_run.started`
- Letzter Lauf älter als 6 Tage → Wochenlauf (Run + Score)
- Jünger als 6 Tage → Debug-Log, kein Lauf

## Modellversionen
- **Engines**: Aus Config (`aeo_sov.settings.yml`): ChatGPT, Perplexity, Claude, Gemini
- **Scorer**: `xiaomi/mimo-v2.5-pro@klassifikator-v1`, max_tokens 3000

## Kosten
~$4.60 je Voll-Lauf (alle Engines, n=5).

## Report
`/admin/reports/share-of-voice`
