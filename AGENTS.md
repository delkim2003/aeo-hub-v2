# AGENTS.md — AEO Hub V2 (Drupal 11.4.7)

Regeln für automatisierte Builds (OpenCode/Subagenten) in diesem Repo. Verbindlich.

## Datenbank / Entities
- **Neue Base-Field-Spalten:** `installFieldStorageDefinition()` in `hook_update_N` (Muster: `aeo_multihub_update_8026` / `aeo_challenges_update_8002`). NIE `updateFieldStorageDefinition()` für neue Felder — wirft `TypeError: Argument #2 ($original) must be FieldStorageDefinitionInterface, null given`.
- **Typ-Wechsel bei vorhandenen Daten (z. B. `string` → `list_string`), Spaltentyp bleibt gleich:** NIE `updateFieldStorageDefinition()` — wirft „The SQL storage cannot change the schema for an existing field … with data". Stattdessen Schema-Mapping ohne DDL nachtragen:
  ```php
  \Drupal::service('entity.last_installed_schema.repository')
    ->setLastInstalledFieldStorageDefinition($fields['feldname']);
  ```
  Danach `drush cr`. Beweis: `\Drupal::entityDefinitionUpdateManager()->getChangeList()` muss für die Entity leer sein.
- **NIE Entity-Felder per rohem SQL anlegen** (`db_add_field`, `Schema::addField`) — Entity-Storage ignoriert sie still. Immer FieldStorageConfig/BaseFieldDefinition + Update-Hook.
- `entity_reference`-Felder: `->target_id` / `referencedEntities()`, NIE `->value`.
- `$query->count()->execute()` mutiert die Query — Count und IDs mit zwei getrennten Query-Objekten holen.
- `hook_update_N` nur mit `$sandbox`-Batch, wenn viele Zeilen; vorher Schema-Version prüfen (`key_value`, collection `system.schema`) — bei Exception ist das Update NICHT markiert und läuft beim nächsten `updb` erneut.
- **Daten-Update-Hooks (Inhalte ändern) brauchen eine Post-Condition:** am Ende gegenlesen (Count/Value) und bei Abweichung `throw new \RuntimeException(...)` — die Exception verhindert, dass der Lauf still als erledigt markiert wird (Vorfall 16.11.2026: `updb` markierte `aeo_hub_update_8002` ohne Effekt; `update_do_one` markiert auch No-Op-Läufe, wenn `$context['finished']` gesetzt ist). Zusätzlich immer `$sandbox['#finished'] = 1` setzen. Jedes Daten-Update braucht nach dem Deploy einen Read-Back (SQL/Wert) — „updb abgeschlossen" beweist keine Datenänderung; die `updatedb:status`-Assertion im `drush:deploy`-Task fängt abgebrochene Updates ab, nur die Post-Condition im Hook fängt stille No-Op-Markierungen.

## Hooks & Formulare
- **Hooks MIT Return-Type-Deklaration** (z. B. `: void`, `: array`) — das CI-Gate (PHPStan Level 6) verlangt sie (`missingType.return`); Drupal erkennt die Hooks trotzdem einwandfrei (bewiesen: `aeo_hub_form_node_form_alter(): void` läuft live). Der frühere Glaube „Hooks OHNE Return-Type" war falsch und ließ die Pipeline rot laufen.
- `#after_build` MUSS `$form` an JEDEM Exit-Point returnieren — sonst bricht das gesamte Formular still.
- Drupal-11-Form-IDs: `node_blog_form` (Create) / `node_blog_edit_form` (Edit) — Guard mit `str_starts_with($form_id, 'node_')`.
- Feld-Widgets existieren in `hook_form_alter` NOCH NICHT — `isset($form['field_x'])` dort immer FALSE.
- `ContentEntityForm::save()`: Erfolgsmeldung + Redirect; `toUrl('collection')` crasht ohne `collection`-Link-Template → Route-Redirect nutzen.
- View-/Form-Display-Components: `setComponent()` / `removeComponent()` — `unset($display->content[...])` persistiert NIE. Display-IDs = `{entity_type}.{bundle}.{mode}` (z. B. `team_challenge.team_challenge.default`).
- Buttons in Claro: `$form['actions']`, nicht in Widget-Deltas.

## Verify (nach JEDEM Edit)
1. `php -l <Datei>` — muss „No syntax errors" melden.
2. `drush cr` vor Funktions-Tests.
3. DB/Config-Beweis: geänderten Zustand per `drush sqlq` / `drush ev` / Read-Back prüfen — „updb durchgelaufen" beweist nur Lauf, nicht Korrektheit.
4. Browser-Probe für Formulare (Vollständiges HTML, Klick-Delta), nicht nur curl.
5. Erst wenn alle Beweise grün: Commit (eine fachliche Änderung pro Commit, gezielt stagen, kein `git add -A`).
6. **Vor JEDEM Push die CI-Gates lokal laufen lassen** — `php -l`, `vendor/bin/phpcs --standard=phpcs.xml.dist` (0 Errors!), `php vendor/phpstan/phpstan/phpstan.phar analyse --no-progress --memory-limit=1G` (0 Fehler) — und erst danach pushen. **Zusätzlich CI-Parität für phpcs:** die CI nutzt `--standard=Drupal,DrupalPractice` und meldet Fehler (z. B. „array declaration extends to column 120"), die `phpcs.xml.dist` lokal verschluckt — vor Push auch `vendor/bin/phpcs --standard=Drupal,DrupalPractice web/modules/custom/...` auf geänderte Dateien laufen lassen (Lektion 21.12.2026). **Pipeline-Läufe müssen von Anfang an grün sein** (Regel Philipp, 28.11.2026): kein „pushen und dann in der CI reparieren". Typische PHPCS-Errors: fehlende Docblock-Parameter-Kommentare, Inline-Kommentare ohne Satzpunkt, FQCN statt `use`-Statement, Kurz-Ternary `?:`. Typischer PHPStan-Error: fehlender Return-Type (s. o.).

## Projekt-Gegebenheiten
- DEV: `100.93.250.103:8088`, DB `aeo_hub_v2`. PROD: www94.world4you.com (MariaDB 10.11, PHP-CLI 8.5 — gemessen 11/2026; `cd ~/web && ~/bin/php vendor/drush/drush/drush.php`).
- Hubs: `www.` + `tackle.` + `boilies.` + `schnuere.` (4 Domains, tackle → schnuere 301) — Beta-Sperre (403 anonym) ist by Design, kein Bug.
- `vendor/bin/php` existiert NICHT — PHPStan: `php vendor/phpstan/phpstan/phpstan.phar analyse --no-progress --memory-limit=1G`. `drush` = `./vendor/bin/drush`.
- DEV = Sandbox ohne Shopify-Daten (leere `field_shopify_*`); PROD = 166 belebte Produkt-Nodes.
- **PROD `settings.php` = Symlink auf `web/_deploy/shared/watercrafthub/sites/default/settings.php`** (chmod 444, überlebt alle Releases). LLM-/SoV-Overrides (`chat_model`, `scorer_model`, `aeo_sov.settings`) stehen dort — NIE nur in config/sync (`config:import` löscht unverwaltete Config). Redigiertes Template + Drift-Check: `deploy/settings.prod.redacted.php` + `bash deploy/check-settings-drift.sh` (muss „KEINE“ melden). Nach bewussten settings.php-Änderungen auf PROD: Template mit dem Skript nachziehen und committen.
