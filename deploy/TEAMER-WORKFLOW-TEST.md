# Teamer-Workflow: Abdeckungsmatrix (S25)

Stand: 30.12.2026. Alles lokal (Kernel-Test, SQLite, Mail-Collector).

```
vendor/bin/phpunit -c phpunit.xml web/modules/custom/aeo_teamer_data/tests/src/Kernel/TeamerWorkflowEndToEndTest.php
```

## Vor der Freigabe entscheiden

1. **Rolle:** Teamer brauchen `content_editor`. Die Rolle `influencer` allein
   erreicht weder Challenges, Einreichung, Credits, Einlösung noch Termine.
2. **Konto:** „Abgearbeitet“ in den Teamer-Daten legt kein Konto an, vergibt keine
   Rolle und schickt dem Teamer keine Mail. Alles drei ist Handarbeit.
3. **Storno bei Social-Einreichungen ist nicht auf 0 begrenzt.** Löscht der Admin
   eine freigegebene Einreichung, deren Credits schon eingelöst sind, wird der Saldo
   negativ (im Test: 50 → -150). Die S24-Grenze gilt nur für Beiträge (Nodes):
   `ContributionService::revoke()`, Bedingung `$ref_type === 'node'`.
4. **Leaderboard:** Die Gesamt-Rangliste hat kein 730-Tage-Fenster. Sie zählt den
   Verdienst über die ganze Laufzeit; die 730 Tage betreffen nur den Credit-Verfall.

## Matrix

Methoden ohne Klassenangabe stehen in `TeamerWorkflowEndToEndTest`. Andere
Klassennamen verweisen auf schon vorhandene Tests.

| Teamer-Funktion | Testmethode | Beweis |
|---|---|---|
| Anmeldung mit Pflicht-Einwilligung | `testAbschnitt01Anmeldung` | ohne Haken 400, mit Haken 303 und Datensatz |
| Admin-Mail ohne Personendaten | `testAbschnitt01Anmeldung` | Name und Adresse fehlen in der Mail |
| Honeypot, Cookie, Content-Type, Rate-Limit | `TeamerSubmitRouteTest` | je eigener Fall |
| Admin: Übersicht, Status umschalten, CSV | `testAbschnitt02AdminFreigabeDerAnmeldung` | offen ↔ abgearbeitet, Teamer ohne Zugriff |
| Rollen und Seitenzugriff | `testAbschnitt03RollenUndZugriff` | Rechte aus `config/sync`, 10 Routen |
| Einreichung mit Bild | `testAbschnitt04Einreichung` | pending, Datei dauerhaft, Admin-Mail |
| Falscher Typ, falscher MIME, Duplikat | `testAbschnitt04Einreichung` | Formularfehler, nichts gespeichert |
| Video-Dauer-Warnung | `testAbschnitt04Einreichung` | 10 s: angenommen mit Warnung |
| Bild und Video zusammen | `TeamerFlowKernelTest` | beide dauerhaft |
| Nur laufende Challenges wählbar | `TeamerFlowKernelTest` | beendete und künftige fehlen |
| Nachbesserung verlangen (Admin) | `testAbschnitt05Nachbesserung` | Status, Grund, Mail an Teamer |
| Nachbessern und Datei ersetzen | `testAbschnitt05Nachbesserung` | alte Datei weg, verwaiste `file_usage` = 0, Admin-Mail |
| Annahme mit Gutschrift und Mediathek-Kopie | `testAbschnitt06Annahme` | 200 Credits, Mail nennt Betrag, Doppelklick bucht nicht |
| Annahme außerhalb des Zeitfensters | `testAbschnitt06Annahme` | keine Buchung, Mail ohne Zusage |
| Gutschrift für veröffentlichte Beiträge | `testAbschnitt11Abschluss`, `TeamerFlowKernelTest` | Standardvergütung bzw. Challenge |
| Saldo, Sperre, Rollback, Verfall 730 Tage | `testAbschnitt07Credits` | echte DB-Sperre, keine halbe Buchung |
| Ablauf-Warnung per Cron | `FixPackage19KernelTest` | Mail nennt den Restbetrag |
| Einlösen: nur aktive, zeitgültige Rewards | `testAbschnitt08Einloesung` | nur gültige Knöpfe, zu teuer = gesperrt |
| Einlösung, Admin-Mail, zweite abgelehnt | `testAbschnitt08Einloesung` | eine pending, Saldo nur einmal belastet |
| Rückbuchung verlangen | `testAbschnitt08Einloesung`, `RedemptionNotificationKernelTest` | Mail an Admin; Knopf und Token im zweiten Test |
| Admin: bestätigen, ablehnen, löschen | `testAbschnitt09AdminEinloesungen` | idempotent, pending nicht löschbar, Buchungen bleiben |
| Admin: Einlösung von Hand anlegen | `RedemptionEntityFormKernelTest` | bucht wie das Teamer-Formular |
| Leaderboard | `testAbschnitt10Leaderboard` | Einlösung und Verfall senken den Verdienst nicht |
| Storno bei Beitrags-Löschung bis 0 | `testAbschnitt11Abschluss` | 10 → 0 |
| Storno bei Social-Löschung | `testAbschnitt11bSocialStornoNachAdminLoeschung` | **hält den negativen Saldo fest, siehe Punkt 3** |
| Löschfrist Anmeldedaten 30 Tage | `testAbschnitt11Abschluss` | Tag 29 bleibt, Tag 31 gelöscht |
| DSGVO-Statusliste | `testAbschnitt11Abschluss` | nur offene Status im Cockpit |
| Seiten: Challenges, Credits, Einreichungen, Regelblatt, Katalog | `testTeamerSeitenUndEigeneLoeschung` | Challenge gelistet, Seiten rendern |
| Eigene offene Einreichung löschen | `testTeamerSeitenUndEigeneLoeschung` | Datei weg, Saldo unverändert |
| Termine: anlegen, Block, zu-/absagen, Rechte | `testTeamerTermine` | fremder Teamer darf nicht ändern |
| Termine: Zeitzone, Monatsansicht, Ende nach Beginn | `TeamerTerminTimeKernelTest` | lokale Zeit |
| Challenge abschließen, Bonus | `BookingAtomicityKernelTest` | Service-Ebene, nicht das Formular |
| Aufbewahrung Social-Dateien, ZIP, Metadaten-CSV | `SubmissionCopiesKernelTest`, `FixPackage20KernelTest`, `SocialCsvExportKernelTest` | vorhanden |
| Ganze Reise am Stück | `testReiseInEinemFluss` | 7 Mails in Reihenfolge, Saldo 50 |

## Nicht automatisiert, bitte selbst klicken

- Statische Seite `/teamer-anmeldung/`: JavaScript setzt das Cookie, Danke-Seite.
- Login als Teamer: Weiterleitung, Dashboard, Menü und Toolbar.
- Datei-Upload im Browser: Ajax-Upload, „Entfernen“-Knopf, große Videos (100 MB).
- Darstellung auf dem Handy: Tabellen, Termin-Kalender, Modale, Claro-Theme.
- Echte Mail-Zustellung (Postfach und Spam-Ordner).
- Termin bearbeiten und löschen über die Formulare (getestet sind nur die Rechte).

## Ohne eigenen Test

- Mix-Bonus (`aeo_challenges_apply_mix_bonus()`).
- Admin-Formulare: Challenge, Reward und Credit anlegen, ändern, löschen;
  Abschluss-Formular der Challenge.
