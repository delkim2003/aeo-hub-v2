# AEO Hub v2 — Frontpage-Konfiguration & Admin-Workflow Plan

> **Stand:** 30.08.2026 | **Status:** ZUM AUDIT
> **Autor:** Hermes | **Für:** Philipp + Experten-Review

---

## PROBLEM

Philipp kann aktuell NICHT:
1. Kontakt-Info (Email/Telefon) im Footer ändern → hardcoded
2. Sektionen auf der Startseite ein-/ausblenden → alles hardcoded
3. Menü pro Hub ändern → hardcoded im Template
4. Hero-Bild ändern → Widget fehlt

---

## LÖSUNG: 3 BAUSTEINE

### B1: Footer-Kontakt aus Hub-Entity

**Was:** Email + Telefon aus Hub-Feldern statt Hardcoded

**Änderungen:**
1. **Hub-Entity** (`Hub.php`): 2 neue BaseFields
   - `footer_email` (string) — "Kontakt-Email für Footer"
   - `footer_phone` (string) — "Telefonnummer für Footer"

2. **HubForm** (`HubForm.php`): Footer-Tab erweitern
   - `moveFieldInto($form, 'footer_email', 'group_footer')`
   - `moveFieldInto($form, 'footer_phone', 'group_footer')`

3. **hook_update_N** (`aeo_multihub.install`): Update 8022
   - `footer_email` + `footer_phone` Felder installieren

4. **Preprocess** (`aeo_theme.theme`): Variablen übergeben
   - `$variables['footer_email']` aus Hub
   - `$variables['footer_phone']` aus Hub

5. **Template** (`_footer_shared.html.twig`): Hub-Daten nutzen
   - `footer_email` und `footer_phone` aus Variablen

6. **Frontpage-Template** (`page--front.html.twig`): Contact-Section entfernen
   - Kontakt-Info ist jetzt IM Footer, nicht mehr separate Section

---

### B2: Frontpage-Sektionen konfigurierbar

**Was:** Philipp kann im Hub-Edit einstellen welche Sektionen sichtbar sind

**Änderungen:**
1. **Hub-Entity** (`Hub.php`): 5 neue BaseFields (Boolean)
   - `show_products` — "Produkte anzeigen" (default: TRUE für Sub-Hubs, FALSE für default)
   - `show_promotions` — "Aktionen anzeigen" (default: TRUE)
   - `show_features` — "Warum-Wir-Sektion anzeigen" (default: TRUE)
   - `show_blog` — "Blog-Beiträge anzeigen" (default: TRUE)
   - `show_instagram` — "Instagram-Feed anzeigen" (default: TRUE)

2. **HubForm** (`HubForm.php`): "Startseite"-Tab befüllen
   - Alle 5 Boolean-Felder in `group_startseite` verschieben
   - Beschreibungen: "Zeigt die Produkte-Sektion auf der Startseite an"

3. **hook_update_N**: Update 8023
   - Alle 5 Boolean-Felder installieren

4. **Preprocess** (`aeo_theme.theme`): Variablen aus Hub lesen
   - `$variables['show_products']` = Hub-Feld (statt hardcoded `$hub_id !== 'default'`)
   - `$variables['show_promotions']` = Hub-Feld
   - `$variables['show_features']` = Hub-Feld
   - `$variables['show_blog']` = Hub-Feld
   - `$variables['show_instagram']` = Hub-Feld

5. **Template** (`page--front.html.twig`): Bedingte Sektionen
   - `{% if show_products %}` um Product-Section
   - `{% if show_promotions %}` um Promotion-Slider
   - `{% if show_features %}` um Feature-Section
   - `{% if show_blog %}` um Blog-Section
   - `{% if show_instagram %}` um Instagram-Block

---

### B3: Menü pro Hub konfigurierbar

**Was:** Philipp kann im Hub-Edit die Navigation-Links ändern

**Änderungen:**
1. **Hub-Entity** (`Hub.php`): 1 neues BaseField
   - `menu_items_json` (string_long) — "Hauptmenü-Links als JSON"
   - Format: `[{"label": "Home", "url": "/"}, {"label": "Produkte", "url": "/produkte"}]`

2. **HubForm** (`HubForm.php`): "Identity"-Tab erweitern
   - `moveFieldInto($form, 'menu_items_json', 'group_identity')`
   - Hilfetext: "JSON-Format: [{\"label\": \"Text\", \"url\": \"/pfad\"}]"

3. **hook_update_N**: Update 8024
   - `menu_items_json` Feld installieren

4. **Preprocess** (`aeo_theme.theme`): Menü-Items parsen
   - JSON dekodieren → Array
   - `$variables['menu_items']` = geparste Items
   - Fallback: Standard-Menü wenn leer

5. **Template** (`page--front.html.twig`): Menü aus Hub
   - `items: menu_items|default([])` statt hardcoded

---

## ABHÄNGIGKEITEN

```
B1 (Footer-Kontakt) ← unabhängig
B2 (Sektionen) ← unabhängig  
B3 (Menü) ← unabhängig
Alle 3 können parallel gebaut werden.
```

---

## REIHENFOLGE

1. **B1** zuerst (einfachster Fix, sofort sichtbar)
2. **B2** als zweites (größter UX-Impact)
3. **B3** als drittes (Menü-Konfiguration)

---

## OFFENE FRAGEN (für Experten)

1. Soll `menu_items_json` ein einfaches JSON-Feld sein oder besser ein Entity-Reference auf ein Menu-Entity?
2. Soll `show_products` default TRUE oder FALSE sein für den default-Hub?
3. Braucht es eine Vorschau-Funktion ("Vorschau" Button im Hub-Formular)?
4. Soll die Hero-Section auch konfigurierbar sein (show_hero)?
5. Footer-Links (`footer_links_json`) — ist das das gleiche wie Navigation oder separate Links?
6. Braucht es eine "Sektionen-Reihenfolge" Konfiguration (Drag & Drop)?

---

## TECHNISCHE DETAILS

### Hub-Entity BaseFields (neu)

```php
// Footer Kontakt
$fields['footer_email'] = BaseFieldDefinition::create('string')
  ->setLabel(t('Kontakt-Email'))
  ->setDescription(t('Email-Adresse die im Footer angezeigt wird.'))
  ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => 5])
  ->setDisplayOptions('view', ['type' => 'string', 'label' => 'above']);

$fields['footer_phone'] = BaseFieldDefinition::create('string')
  ->setLabel(t('Telefonnummer'))
  ->setDescription(t('Telefonnummer die im Footer angezeigt wird.'))
  ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => 6])
  ->setDisplayOptions('view', ['type' => 'string', 'label' => 'above']);

// Frontpage Sektionen
$fields['show_products'] = BaseFieldDefinition::create('boolean')
  ->setLabel(t('Produkte anzeigen'))
  ->setDescription(t('Zeigt die Produkte-Sektion auf der Startseite an.'))
  ->setDisplayOptions('form', ['type' => 'boolean_checkbox', 'weight' => 10])
  ->setDefaultValue(TRUE);

$fields['show_promotions'] = BaseFieldDefinition::create('boolean')
  ->setLabel(t('Aktionen anzeigen'))
  ->setDescription(t('Zeigt den Aktionen-Slider auf der Startseite an.'))
  ->setDisplayOptions('form', ['type' => 'boolean_checkbox', 'weight' => 11])
  ->setDefaultValue(TRUE);

$fields['show_features'] = BaseFieldDefinition::create('boolean')
  ->setLabel(t('Warum-Wir-Sektion anzeigen'))
  ->setDescription(t('Zeigt die Feature-Sektion auf der Startseite an.'))
  ->setDisplayOptions('form', ['type' => 'boolean_checkbox', 'weight' => 12])
  ->setDefaultValue(TRUE);

$fields['show_blog'] = BaseFieldDefinition::create('boolean')
  ->setLabel(t('Blog-Beiträge anzeigen'))
  ->setDescription(t('Zeigt die Blog-Sektion auf der Startseite an.'))
  ->setDisplayOptions('form', ['type' => 'boolean_checkbox', 'weight' => 13])
  ->setDefaultValue(TRUE);

$fields['show_instagram'] = BaseFieldDefinition::create('boolean')
  ->setLabel(t('Instagram-Feed anzeigen'))
  ->setDescription(t('Zeigt den Instagram-Block auf der Startseite an.'))
  ->setDisplayOptions('form', ['type' => 'boolean_checkbox', 'weight' => 14])
  ->setDefaultValue(TRUE);

// Menü
$fields['menu_items_json'] = BaseFieldDefinition::create('string_long')
  ->setLabel(t('Hauptmenü-Links'))
  ->setDescription(t('Navigation-Links als JSON: [{"label":"Home","url":"/"}]'))
  ->setDisplayOptions('form', ['type' => 'string_textarea', 'weight' => 2])
  ->setDisplayOptions('view', ['type' => 'basic_string', 'label' => 'above']);
```

---

*Erstellt: 30.08.2026 | Bereit für Experten-Audit*
