# Art.-30-Verzeichnis — Hinweis zur Ablage

**Single Source:** `web/modules/custom/aeo_gdpr_center/art30.md`
**Sichtbar im GDPR-Center:** `/admin/datenschutz/art30` (Reiter „Art.-30-Verzeichnis" am Datenschutz-Center)

Das Verzeichnis von Verarbeitungstätigkeiten (Art. 30 DSGVO) wird aus der Modul-Datei
`aeo_gdpr_center/art30.md` per Markdown-Renderer (league/commonmark) dargestellt. Diese Datei
hier ist nur ein Verweis, um Redundanz zu vermeiden — die inhaltliche Pflege erfolgt in der
Modul-Datei. Bei Änderungen dort ist das GDPR-Center automatisch aktuell.

*Grund der Ablage im Modul: selbst-enthalten auslieferbar, keine fragile Pfad-Abhängigkeit auf `deploy/`.*

---

## Nachtrag 2026-12-29: Teamer-Anmeldung (VT-11)

- **Verarbeitung:** Teamer-Anmeldung (Formular `/teamer-anmeldung/`)
- **Zweck:** Einrichtung des Teamer-Kontos
- **Datenkategorien:** Name, E-Mail, Zeitpunkt, Bearbeitungsstatus; IP-Adresse (nur Rate-Limit, 1 Stunde)
- **Betroffene:** Anmelde-Interessenten (Teamer)
- **Empfänger:** Admins im Hub (selbst), World4You (Hoster, AT); Benachrichtigungs-Mail ohne Personendaten
- **Drittland:** nein (AT/EU)
- **Löschfrist:** 30 Tage nach „Abgearbeitet“ (Cron, `TeamerDataStore::purgeExpired`); offene Anmeldungen bis zur Bearbeitung; bei Widerruf manuelle Löschung durch den Administrator
- **Rechtsgrundlage:** Art. 6 Abs. 1 lit. a DSGVO (Einwilligung, Pflicht-Checkbox)
