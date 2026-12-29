# Art.-30-Verzeichnis — Verzeichnis von Verarbeitungstätigkeiten (DSGVO)
**Verantwortlicher:** RRS Fishing GmbH · **Stand:** 2026-12-23 · **Erstellt:** watercraftagent
**Rechtsgrundlage dieses Dokuments:** Art. 30 Abs. 1 DSGVO (Führungspflicht des Verantwortlichen)

> **Hinweis:** Technische Bestandsaufnahme + Dokumentation, KEINE Rechtsberatung. Inhaltliche/
> rechtliche Freigabe bleibt Philipp (RRS Fishing GmbH) vorbehalten. Quelle: `GDPR-KONZEPT-2026-12-23.md`
> (Code-/Live-Beweise). Scope: AEO Hub `watercraft-fishing.com` (Drupal). Der Shopify-Shop ist ein
> getrenntes System (eigene Verarbeitung, hier nicht erfasst — bei Bedarf separat ergänzen).

---

## 0. Verantwortlicher (Art. 30 Abs. 1 lit. a)
- **RRS Fishing GmbH**, FN 694182g (LG Graz), UID ATU84000714
- **Geschäftsführer:** Markus Rosenberger
- **Anschrift:** Gadystraße 5, 8501 Lieboch, AT
- **Datenschutzbeauftragter:** nicht bestellt (Art. 38 DSGVO — Verhältnismäßigkeit; in der DSE korrekt erklärt)

---

## 1. Verzeichnis der Verarbeitungstätigkeiten

| # | Verarbeitungstätigkeit | Zweck | Daten (Kategorien) | Betroffene | Empfänger | Drittland + Garantie | Löschfrist | Rechtsgrundlage |
|---|---|---|---|---|---|---|---|---|
| **VT-01** | **Server-Logs** (World4You, AT) | Betrieb + Sicherheit der Website | IP, User-Agent, Timestamp, URL, Referrer | Website-Besucher | World4You (Hoster, AT) | nein (AT/EU) | 14 Tage (Hoster-Rotation) | Art. 6 Abs. 1 lit. **f** |
| **VT-02** | **Matomo Web-Analyse** (self-hosted `matomo.einfach-online.dev`) | Reichweitenmessung, Saisonvergleiche | pseudonymisierte Nutzungsdaten (Aufrufe, Referrer, Browser; IP gekürzt) | Besucher (nach Einwilligung) | selbst (self-hosted, kein Dritter) | nein (self-hosted) | **24 Monate** (Logs 730 T / Reports 24 M — verifiziert) | Art. 6 Abs. 1 lit. **a** (Einwilligung, Consent-Gate) |
| **VT-03** | **KI-Chat** (OpenRouter, USA) | KI-Assistent im Hub | Chat-Inhalte, Eingaben | Chat-Nutzer | OpenRouter (USA) | **JA (USA) — SCC (Standardvertragsklauseln) + Kopie auf Anfrage** | 30 Tage (`ChatLoggerService`, PII-Anonym.) | Art. 6 Abs. 1 lit. **a** (Einwilligung, `/aeo-api/chat-consent`) |
| **VT-04** | **Redaktions-KI** (OpenRouter) | interne Content-Erstellung | Inhaltsentwürfe | keine Betroffenen (interne Inhalte) | OpenRouter (USA) | **JA (USA) — SCC** | – | Art. 6 Abs. 1 lit. **f** |
| **VT-05** | **Kontakt/Feedback** (Zoho, EU) | Bearbeitung von Anfragen | Name, E-Mail, Nachricht | Anfragende | Zoho (EU) | nein (EU) | 12 Monate / 7 Jahre (§ 207 UGB) | Art. 6 Abs. 1 lit. **b/f** |
| **VT-06** | **Social-Submissions** | Community-Inhalte | eingereichte Inhalte | einreichende Nutzer | selbst | nein | 180 Tage (`purge_expired_social_submissions`) | Art. 6 Abs. 1 lit. **a** (Einwilligung) |
| **VT-07** | **Benutzerkonten** (kein öffentl. Registrieren) | Mitgliedschaft/Community | Account-Daten, PII | Mitglieder | selbst | nein | bis zur Löschung | Art. 6 Abs. 1 lit. **b/f** |
| **VT-08** | **YouTube/OSM-Embeds** | eingebettete Medien/Karten | (nur nach Einwilligung) Verbindungsdaten zu YouTube/OSM | Besucher | YouTube / OpenStreetMap | YouTube: ggf. USA — Einwilligung + 2-Klick + `youtube-nocookie` | – | Art. 6 Abs. 1 lit. **a** (2-Klick) |
| **VT-09** | **Klaro** (Einwilligungs-Verwaltung) | Consent-Management + Art.-7-Nachweis | Consent-Status (Cookie `klaro`) | Besucher | selbst | nein | 180 Tage (`cookieExpiresAfterDays`) | Art. 6 Abs. 1 lit. **f/c** |
| **VT-10** | **Schriften (lokal)** | Darstellung | keine extern (self-hosted) | Besucher | selbst | nein | – | – (keine Verarbeitung durch Dritte) |
| **VT-11** | **Teamer-Anmeldung** (Formular `/teamer-anmeldung/`) | Einrichtung des Teamer-Kontos | Name, E-Mail, Zeitpunkt, Bearbeitungsstatus; IP-Adresse (nur Rate-Limit, 1 Stunde) | Anmelde-Interessenten (Teamer) | selbst (Admins im Hub), World4You (Hoster, AT); Benachrichtigungs-Mail ohne Personendaten | nein (AT/EU) | **30 Tage nach „Abgearbeitet“** (Cron, `TeamerDataStore::purgeExpired`); offene Anmeldungen bis zur Bearbeitung; bei Widerruf manuelle Löschung durch den Administrator | Art. 6 Abs. 1 lit. **a** (Einwilligung, Pflicht-Checkbox) |

---

## 2. Drittland-Übermittlungen (Art. 30 Abs. 1 lit. e)
- **OpenRouter (USA)** — VT-03 (KI-Chat) + VT-04 (Redaktions-KI): Absicherung durch
  **Standardvertragsklauseln (SCC)**; **Kopie der Garantien auf Anfrage** (in der DSE zugesagt).
  Keine US-Behörden-Drittland-Verarbeitung ohne SCC. **Offen (→ G2):** sind die SCC/DPA mit
  OpenRouter gezeichnet + hinterlegt?
- **YouTube (USA, Embeds)** — VT-08: nur nach Einwilligung (2-Klick) + `youtube-nocookie`-Einbindung
  (kein Abruf ohne Consent).
- Alle übrigen Verarbeitungen sind **AT/EU** (World4You AT, Zoho EU, self-hosted Matomo) → kein Drittland.

---

## 3. Technische + organisatorische Maßnahmen (Art. 32 — TOMs)
- **Transport:** TLS/HTTPS erzwungen (sichere Übertragung).
- **Zugriffsschutz:** Drupal-Rollen-/Berechtigungskonzept, Admin-Gate (Beta-Gate), CSRF-Schutz
  (Form-API; Request-Routen CSRF-validiert — G4-Test bewiesen).
- **Einwilligung:** Consent-Gates (Klaro) für Matomo/YouTube/OSM/Social/KI-Chat — keine Verarbeitung
  ohne Opt-in (`setConsentGiven`, `data-klaro-consent`, `/aeo-api/chat-consent` 403 ohne Consent).
- **Datenminimierung:** PII-Anonymisierung in Chat-Logs; gekürzte IP in Matomo; Honeypot im Kontaktformular.
- **Löschung:** automatisierte Retention-Jobs (Chat 30 T, Social 180 T, Teamer-Anmeldung 30 T nach Abschluss, Klaro 180 T, Matomo 24 M,
  Server-Logs 14 T) — beweisbar im Code/der Matomo-Config.
- **Betroffenenrechte:** Auskunft/Löschung via `gdpr_tasks`-Engine + UI (Art. 15/17) — funktionsfähig
  (G4, Ende-zu-Ende verifiziert); 30-Tage-Frist (Art. 12 Abs. 3) im Cockpit.
- **Vertraulichkeit/Integrität:** Backups (World4You), Berechtigungstrennung, keine Secrets im Code.
  *(G5 offen: Server-Log-Rotation 14 T beim Hoster World4You bestätigen.)*

---

## 4. Offene Punkte (aus `GDPR-KONZEPT`, Lückenbericht)
- **G2 (Vertrag):** AVV/SCC mit **World4You / Zoho / OpenRouter** gezeichnet + hinterlegt? (VT-01/05/03).
- **G5 (Hoster):** Server-Log-Löschung **14 Tage** bei World4You bestätigen.
- **Bonus:** `product-detail.css` Google-Fonts-`@import` prüfen (falls live geladen → Lücke zu VT-10 „Schriften lokal").

---

## 5. Pflege dieses Verzeichnisses
- **Auslöser für Aktualisierung:** neue Verarbeitungstätigkeit, neuer Empfänger/Drittland,
  geänderte Löschfrist, neue TOM. Bei Änderung diesen Eintrag anpassen + `GDPR-KONZEPT` nachziehen.
- **Verantwortlich für Führung:** RRS Fishing GmbH (Philipp). **Stand-Review:** bei jeder wesentlichen
  System-/Vertragsänderung, mindestens jährlich.

---
*Abgeleitet aus Code- + Live-Beweisen (`GDPR-KONZEPT-2026-12-23.md`). Keine Behauptung ohne Beleg.*
