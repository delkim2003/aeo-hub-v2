# Secret-Exposure-Playbook — AEO Hub V2 (P0.7)

**Gilt bei:** Verdacht oder Beweis, dass ein Secret (Deploy-Key, Shopify-App-Secret, DB-Passwort, API-Token) in Git-History, Logs, Chat oder öffentlich zugänglicher Datei aufgetaucht ist.
**Grundregel:** Key rotieren schlägt History säubern — der alte Key wird wertlos, das ist die eigentliche Schadensbegrenzung. History-Cleanup ist Kosmetik und kommt (wenn überhaupt) zuletzt.

## Ablauf (9 Schritte, Ziel < 60 Min)

1. **Eskalation stoppen:** Betroffenes Secret identifizieren (welcher Key/Token? seit wann? in welcher Datei/Repo?).
2. **Exposure-Quelle schließen:** Datei aus dem aktiven Code entfernen (Commit), Cache/Varnish/CDN flushen falls live ausgeliefert.
3. **Neuen Key/Token generieren** (immer mit gleichem Typ/Rechten wie der alte).
4. **Neuen Wert HINTERLEGEN, ohne den alten sofort zu löschen:**
   - Deploy-Key: GitHub Secret (`gh secret set SSH_DEPLOY_KEY < datei`) + World4You-Panel (Authorized-Key ersetzen).
   - Shopify-App-Secret: Shopify Admin → App → neues Secret → dann erst Drupal `aeo_hub.shopify_api_secret` anpassen.
   - DB-Passwort: neues Passwort vergeben, `settings.php` + Backups prüfen.
5. **Funktionsprobe MIT dem neuen Key** (z. B. Test-Deploy, Webhook-Test-Signatur, DB-Login) — beweisen, dass alles läuft.
6. **Alten Key/Token invalidieren** (im jeweiligen Panel löschen/rotieren). Erst NACH der Funktionsprobe.
7. **Vorfall dokumentieren** (Datum, betroffenes Secret, Rotation-Zeitpunkte, Wer hat was getan) — in `docs/security-incidents.md`.
8. **Weiterverwendung prüfen:** War der alte Wert woanders kopiert (Vault, CI-Variablen, alte Dumps)? Dort mitrotieren.
9. **Nachbereitung:** Exposure-Pfad in die CI-Scans aufnehmen (Gitleaks-Pattern, Allowlist prüfen), betroffenen Konfigurationspunkt härten.

## Für AEO Hub V2 konkret
- **Deploy-Key (World4You):** SSH-Keys sind NUR über das World4You-Kundenpanel registrierbar (authorized_keys ist authentifizierungswirksam). Rotation = neues Schlüsselpaar erzeugen → GitHub-Secret `SSH_DEPLOY_KEY` setzen → im Panel alten Eintrag durch neuen ersetzen → `gh workflow run deploy-releases.yml -f confirm=deploy` als Funktionsprobe.
- **Shopify-App-Secret:** liegt in `aeo_hub.shopify_api_secret` (DB, default+boilies). Webhook-Signaturen hängen daran — Wert-Wechsel = alle laufenden Webhooks brechen bis Drupal den neuen Wert kennt. Deshalb zuerst Drupal, dann Shopify (oder Grace-Period mit Dual-Validierung, siehe Expertenplan P2.4).
- **Nie im Chat/Log:** Secret-Werte werden nie ausgegeben (auch nicht teilweise). Beweise laufen über Fingerprints/Längen/Prefix.
