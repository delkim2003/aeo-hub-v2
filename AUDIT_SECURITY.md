# Sicherheitsaudit — AEO Hub V2

**Datum:** 2026-09-17
**Umfang:** Alle `*.routing.yml` und `*.permissions.yml` in `web/modules/custom/`
**Module:** `aeo_hub`, `aeo_analytics`, `aeo_challenges`, `aeo_multihub`

---

## 1) Routen ohne Access Control

### KRITISCH — `_access: 'TRUE'` (jeder Zugriff, ohne Authentifizierung)

| Route | Pfad | Status |
|---|---|---|
| `aeo_hub.jsonld` | `/jsonld` | ⚠️ Öffentlich, aber **beabsichtigt** (SEO/strukturierte Daten) |
| `aeo_hub.jsonld_node` | `/jsonld/node/{node}` | ⚠️ Öffentlich, aber beabsichtigt |
| `aeo_hub.llms_txt` | `/llms.txt` | ⚠️ Öffentlich, aber beabsichtigt |
| `aeo_hub.sitemap` | `/sitemap.xml` | ⚠️ Öffentlich, aber beabsichtigt |
| `aeo_hub.robots_txt` | `/robots.txt` | ⚠️ Öffentlich, aber beabsichtigt |
| `aeo_hub.shopify_webhook` | `/aeo-api/shopify/webhook` | ⚠️ **POST-Endpoint öffentlich** — HMAC-Validierung im Controller vorhanden (siehe Abschnitt 2) |

**Bewertung:** Die öffentlichen GET-Endpunkte (`jsonld`, `llms.txt`, `sitemap.xml`, `robots.txt`) sind für SEO/Crawler-Crawling notwendig und liefern keine sensiblen Daten. Der Shopify-Webhook ist nur für Shopify-Server gedacht und schützt sich über HMAC-SHA256-Validierung — **allerdings fehlt eine IP-Whitelist oder Rate-Limiting**.

### Empfehlungen

- **P1 (Shopify-Webhook):** Shopify-Webhook-IPs whitelisten oder zusätzlich Rate-Limiting implementieren (aktuell nur HMAC-Prüfung).
- **P2 (jsonld_node):** Prüfen, ob unveröffentlichte Nodes (`$node->isPublished()`) wirklich keine sensiblen Metadaten preisgeben — aktuell wird `404` für unpublished zurückgegeben, was korrekt ist.

---

## 2) CSRF-Schutz in Controllern

### Übersicht

| Controller | Methode | CSRF-Schutz | Bewertung |
|---|---|---|---|
| `ChatApiController::handle()` | POST | `csrfOrAnonymousAccess()` — CSRF nur für eingeloggte User; Anonyme ohne Token | ✅ OK (dokumentierte Entscheidung: Rate-Limit + Budget schützen Chat) |
| `ChatApiController::consent()` | POST | Gleiche Logik wie `handle()` | ✅ OK |
| `AnswerController::generate()` | POST | `validateCsrf()` — X-CSRF-Token Header | ✅ OK |
| `AnswerController::generateFromForm()` | POST | `validateCsrf()` — X-CSRF-Token Header | ✅ OK |
| `LiveScoreController::analyze()` | POST | `csrfTokenGenerator->validate()` | ✅ OK |
| `ShopifyWebhookController::receive()` | POST | HMAC-SHA256 (`X-Shopify-Hmac-Sha256`) | ✅ OK |
| `ChallengeTeamerController::redeem()` | POST | `csrfToken()->validate($token, 'aeo_challenges_redeem')` | ✅ OK |
| `DashboardController::refreshChatReport()` | GET | **Kein CSRF-Token** | ⚠️ **WARNUNG** |
| `ChallengeAdminController::redemptionApprove()` | GET | **Kein CSRF-Token** | ⚠️ **WARNUNG** |
| `ChallengeAdminController::redemptionReject()` | GET | **Kein CSRF-Token** | ⚠️ **WARNUNG** |

### Kritische Funde

**F-S0.1: Zustandsverändernde GET-Requests ohne CSRF**

Drei Routen führen Zustandsänderungen über GET aus und haben keinen CSRF-Schutz:

1. **`/admin/team-challenges/redemptions/{team_redemption}/approve`** — Genehmigt eine Redemption (Credit-Gutschrift)
2. **`/admin/team-challenges/redemptions/{team_redemption}/reject`** — Lehnt eine Redemption ab
3. **`/admin/aeo/dashboard/chat-refresh`** — Löst LLM-Report-Generierung aus (API-Kostenrisiko)

**Risiko:** Ein präparierter Link (z.B. in einem Kommentar oder per E-Mail) könnte von einem eingeloggten Admin unwissentlich geklickt werden (CSRF-Angriff). Obwohl die Drupal-Permission `administer team challenges` bzw. `view aeo dashboard` greift, ist ein CSRF-Token dennoch erforderlich — die Drupal-Sicherheitsrichtlinie empfiehlt für alle state-mutating-Aktionen POST + CSRF-Token.

### Empfehlungen

- **P0: Approve/Reject-Redemption:** Auf POST umstellen und Drupal-Form-API mit `FormBase` (inkl. CSRF-Token) verwenden. Alternativ: mindestens `CsrfTokenGenerator` im Controller validieren.
- **P1: refreshChatReport:** Auf POST umstellen oder CSRF-Token prüfen. Aktuell kann ein Admin durch Besuch einer präparierten Seite den LLM-Report neu generieren lassen (API-Kosten).
- **P2: Chat-API (anonym):** Die fehlende CSRF-Prüfung für anonyme User ist akzeptabel, da keine privilegierte Aktion ausgeführt wird und Rate-Limiting + Budget greifen. **Empfehlung:** Entscheidung in Code-Kommentar beibehalten (bereits vorhanden).

---

## 3) SQL-Injection-Risiken

### Geprüfte Dateien

Alle `database->query()`-Aufrufe wurden auf parametrisierte Queries geprüft:

| Datei | Verwendete Methode | Parameterisiert | Bewertung |
|---|---|---|---|
| `ChatAnalyticsService.php` | `$this->database->query('... WHERE ... :start AND ... :end', [':start' => ..., ':end' => ...])` | ✅ Ja | ✅ Sicher |
| `LlmTracker.php` | `$db->query('SELECT ... FROM {aeo_llm_tracker}')` | ✅ Keine Parameter nötig (statisches Query) | ✅ Sicher |
| `LlmTracker.php` | `$db->insert('aeo_llm_tracker')->fields([...])` | ✅ Drupal DB-API | ✅ Sicher |
| `ChallengeProgressService.php` | `$this->database->select('...')->condition(...)` | ✅ Drupal DB-API (Query Builder) | ✅ Sicher |
| `CreditService.php` | `$this->database->select('...')->condition(...)` | ✅ Drupal DB-API | ✅ Sicher |
| `ChallengeCompletionService.php` | `$this->database->select('...')->condition(...)` | ✅ Drupal DB-API | ✅ Sicher |
| `LeaderboardService.php` | `$this->database->select('...')->condition(...)` | ✅ Drupal DB-API | ✅ Sicher |
| `DashboardDataService.php` | Entity Query API mit `->condition()` | ✅ Drupal Entity Query | ✅ Sicher |

**Bewertung:** Keine SQL-Injection-Risiken gefunden. Alle Queries verwenden entweder parametrisierte Platzhalter (`:param`) oder Drupals Query-Builder / Entity-Query-API.

### Empfehlung

- Keine Maßnahmen erforderlich.

---

## 4) Permission-Definitionen

### Übersicht aller Permissions

#### `aeo_challenges.permissions.yml`

| Permission | `restrict access` | Beschreibung | Bewertung |
|---|---|---|---|
| `administer team challenges` | ✅ `true` | — | ⚠️ Beschreibung fehlt |
| `view own challenges` | ❌ | — | ⚠️ `restrict access` fehlt, Beschreibung fehlt |
| `redeem credits` | ❌ | — | ⚠️ `restrict access` fehlt, Beschreibung fehlt |

#### `aeo_analytics.permissions.yml`

| Permission | `restrict access` | Beschreibung | Bewertung |
|---|---|---|---|
| `use aeo live score` | ❌ | ✅ Vorhanden | ⚠️ `restrict access` fehlt |
| `access teamer dashboard` | ❌ | ✅ Vorhanden | ⚠️ `restrict access` fehlt |

#### `aeo_multihub.permissions.yml`

| Permission | `restrict access` | Beschreibung | Bewertung |
|---|---|---|---|
| `administer aeo hub` | ✅ `true` | ✅ Vorhanden | ✅ OK |
| `view aeo dashboard` | ❌ | ❌ Fehlt | ⚠️ `restrict access` und Beschreibung fehlt |
| `create promotion content` | ❌ | ✅ Vorhanden | ⚠️ `restrict access` fehlt |
| `edit any promotion content` | ❌ | ✅ Vorhanden | ⚠️ `restrict access` fehlt |
| `mark product as featured` | ❌ | ✅ Vorhanden | ⚠️ `restrict access` fehlt |

#### `aeo_hub.permissions.yml`

| Permission | `restrict access` | Beschreibung | Bewertung |
|---|---|---|---|
| `use aeo answer generator` | ❌ | ✅ Vorhanden | ⚠️ `restrict access` fehlt |

### Funde

**P-0.1: Fehlende `restrict access: true` für nicht-administrative Permissions**

Die Permissions `view own challenges`, `redeem credits`, `use aeo live score`, `access teamer dashboard`, `view aeo dashboard`, `create promotion content`, `edit any promotion content`, `mark product as featured` und `use aeo answer generator` haben kein `restrict access: true`. In Drupal bedeutet dies, dass **jeder Benutzer mit dem Recht "Administer permissions" diese Permissions vergeben kann** — auch an Rollen, die sie eigentlich nicht haben dürften.

**P-0.2: Fehlende Beschreibungen**

Die Permissions `administer team challenges`, `view own challenges`, `redeem credits` und `view aeo dashboard` haben keine `description`. Beschreibungen helfen Administratoren bei der korrekten Rollenkonfiguration.

### Empfehlungen

- **P0:** Für alle Permissions, die nur bestimmte Rollen zugewiesen werden dürfen, `restrict access: true` setzen. Dies verhindert, dass Permissions-Admins diese Permissions an andere Rollen vergeben können. Mindestens für:
  - `view aeo dashboard`
  - `use aeo live score`
  - `use aeo answer generator`
  - `create promotion content`
  - `edit any promotion content`
  - `mark product as featured`
- **P1:** Für alle Permissions eine aussagekräftige `description` hinzufügen.

---

## 5) Weitere Funde

### F-XSS-01: `#markup` mit dynamischen Werten

Mehrere Controller verwenden `#markup` mit dynamischen Inhalten. Die meisten escapen korrekt mit `htmlspecialchars()`, aber folgende Stellen verdienen Aufmerksamkeit:

| Datei | Zeile | Fund | Risiko |
|---|---|---|---|
| `DashboardController.php` | 150 | `($g['stem'] ?? '')` in `#markup` ohne `htmlspecialchars()` | ⚠️ Mittel — `$g['stem']` kommt aus DB (Chat-Logs), könnte XSS enthalten |
| `DashboardController.php` | 871 | Hardcoded URLs in `#markup` | ✅ OK (statisch) |
| `CrawlerReportController.php` | 78 | `htmlspecialchars($card['label'])` | ✅ OK |
| `ChallengeAdminController.php` | 86-87 | `t()` für Übersetzung, `$approveUrl`/`$rejectUrl` hardcoded | ✅ OK |

### Empfehlung

- **P1:** In `DashboardController.php:150` — `$g['stem']` mit `htmlspecialchars()` escapen, auch wenn die Daten aus der eigenen DB kommen (Defense-in-Depth).

### F-INFO-01: Fehlermeldungen泄露 interne Details

| Datei | Zeile | Fund |
|---|---|---|
| `AnswerController.php` | 67 | `$e->getMessage()` wird direkt in JSON-Response ausgegeben |

**Risiko:** Niedrig — Exceptions können interne Pfade oder Stacktraces enthalten. In Produktion sollte eine generische Fehlermeldung zurückgegeben werden.

### Empfehlung

- **P2:** In Produktion `$e->getMessage()` durch generische Meldung ersetzen oder nur loggen.

---

## Zusammenfassung der Prioritäten

| Priorität | Fund | Maßnahme |
|---|---|---|
| **P0** | Zustandsverändernde GET-Requests (Approve/Reject/Refresh) ohne CSRF | Auf POST + Form-API umstellen |
| **P0** | Fehlende `restrict access: true` bei kritischen Permissions | In `*.permissions.yml` ergänzen |
| **P1** | Shopify-Webhook ohne Rate-Limiting (nur HMAC) | Rate-Limit oder IP-Whitelist ergänzen |
| **P1** | XSS in `DashboardController.php:150` (`$g['stem']` unescaped) | `htmlspecialchars()` ergänzen |
| **P1** | Fehlende Permission-Beschreibungen | `description` in `*.permissions.yml` ergänzen |
| **P2** | Exception-Messages in API-Responses | Generische Fehlermeldung in Produktion |
| **Info** | Chat-API ohne CSRF für Anonyme | Akzeptabel — Rate-Limit + Budget greifen |
| **Info** | Öffentliche SEO-Endpunkte (`jsonld`, `sitemap`, etc.) | Beabsichtigt, keine Maßnahme nötig |

---

*Automatisiert erstellt am 2026-09-17. Empfehlungen vor Umsetzung mit dem Team besprechen.*
