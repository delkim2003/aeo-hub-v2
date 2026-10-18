# PLAN — SDC-Schema-Nachrüstung (Watchdog-Warnings = 0)

**STATUS: GELÖST mit 1 Datei statt 33 (16.10.) — Ursache war eine falsche Hypothese, hier die belegte Wahrheit:**

## Wahrheit (bewiesen, Core-Quelle gelesen)
Drupal-11-SDC liest **`props:`** als YAML-Key (`ComponentValidator:73`, `ComponentMetadata:163`), darin den Subkey `properties`. `props:` → `properties:` umzubenennen ist FALSCH (wirft `InvalidComponentException`). Die Warning „Undefined array key properties" entsteht, wenn eine YML `props:` OHNE `properties`-Subkey hat. **Einzige betroffene YML: `autor-card`** (klassischer Stil) → in den JSON-Schema-Stil gebracht (`props: {type: object, properties: {...}}`). Beweis: 0 Komponenten ohne Subkey, Watchdog-Delta 0, Render 403/404 statt 500.

## Gelernt (für künftige SDC-Arbeit)
- **NIE `props:` umbenennen** — `properties:` ist der Subkey, nicht der Key.
- Nach YML-Änderungen reicht `drush cr` nicht immer: `cache.discovery->deleteAll()` + `plugin.manager.sdc->clearCachedDefinitions()` erzwingen den frischen Read.
- Neues SDC = IMMER Schema-Stil: `props: {type: object, required: [...], properties: {name: {type: string, title: ..., description: ...}}}`.
- Definition-Check-Beweis: `isset($def['props']['properties'])` — nicht `isset($def['properties'])`.

## Parallel: ai-Module entschärfen (Watchdog ai 3×)
- Befund: `ai`, `ai_ckeditor`, `ai_provider_openai` installiert, 17 Configs, KEINE Referenzen in custom-Code/Theme, OpenAI-Key fehlt (DeepSeek = genutzter LLM-Pfad).
- Aktion: `drush pm:uninstall ai_ckeditor ai_provider_openai ai` (DEV zuerst, Site-Check, dann PROD) + Watchdog-Read-Back 0 ai-Einträge.
