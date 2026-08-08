# 🎣 USER-HANDBUCH — Watercraft Content-Team

> **Version:** 2.0 (08.08.2026) · **System:** Drupal 11 · **URL:** http://100.93.250.103 (Produktion: watercraft.einfach-online.dev)
> **Zielgruppe:** **Teammitglieder (Redakteure, Influencer)** — alle, die Blogbeiträge, FAQ oder Inhalte erstellen
> **Wichtig:** Dieses Handbuch beschreibt den ALLTAG: Einloggen → Beitrag schreiben → Bild hochladen → Speichern. Alles Schritt für Schritt.

---

## 📑 INHALT

1. [Deine Rolle & Rechte](#1-deine-rolle--rechte)
2. [Einloggen](#2-einloggen)
3. [Die Werkzeugleiste (Toolbar)](#3-die-werkzeugleiste-toolbar)
4. [NEUEN BLOG-BEITRAG ERSTELLEN (Schritt für Schritt)](#4-neuen-blog-beitrag-erstellen-schritt-für-schritt)
5. [Beitrag weiterbearbeiten](#5-beitrag-weiterbearbeiten)
6. [Beitrag veröffentlichen (Nur Admin)](#6-beitrag-veröffentlichen-nur-admin)
7. [FAQ-Eintrag erstellen](#7-faq-eintrag-erstellen)
8. [Bilder hochladen & Alt-Texte](#8-bilder-hochladen--alt-texte)
9. [Kategorien (Tags) vergeben](#9-kategorien-tags-vergeben)
10. [Autor zuordnen](#10-autor-zuordnen)
11. [Hub zuordnen](#11-hub-zuordnen)
12. [Häufige Fehler & Lösungen](#12-häufige-fehler--lösungen)

---

## 1. DEINE ROLLE & RECHTE

| Rolle | Was du darfst | Was du NICHT darfst |
|-------|---------------|---------------------|
| **Redakteur (content_editor)** | Blog/FAQ/Videos/Autoren/Artikel anlegen, eigene Beiträge bearbeiten + löschen, Entwürfe → „Zur Überprüfung" schicken | **Nicht veröffentlichen** (nur Admin), fremde Beiträge nur lesen |
| **Influencer (Teamer)** | Blog + FAQ anlegen, eigene Beiträge bearbeiten + löschen | Nicht veröffentlichen, keine Videos/Autoren/Artikel |

**Der Workflow ist immer gleich:**
```
Entwurf → „Zur Überprüfung" → Admin veröffentlicht
```

**Was bedeutet das für dich?** Du schreibst den Beitrag, speicherst ihn, schickst ihn zur Überprüfung. Der Admin (Philipp) schaut ihn an und veröffentlicht. Das verhindert, dass unfertige Inhalte live gehen.

---

## 2. EINLOGGEN

1. Öffne: **http://100.93.250.103/de/user/login**
2. **Benutzername** eintragen (z.B. `teamer1` oder `teamer2`)
3. **Passwort** eintragen
4. **„Anmelden"** klicken

![Login](screens/vp-login.png)

**Nach dem Login:**
- Oben erscheint die **schwarze Drupal-Werkzeugleiste** (Toolbar)
- Als Influencer wirst du automatisch zum **Teamer-Dashboard** geleitet
- Als Redakteur bleibst du auf der Seite, die Werkzeugleiste ist sichtbar

---

## 3. DIE WERKZEUGLEISTE (TOOLBAR)

Nach dem Login siehst du oben die schwarze Leiste:

![Toolbar](screens/vp-admin-toolbar.png)

| Element | Funktion |
|---------|----------|
| **WATERCRAFT** (links) | Zur Website-Startseite |
| **Verwalten** | Admin-Bereich (Inhalte, Struktur, Konfiguration) |
| **Bearbeiten** | Aktuelle Seite direkt im Editor öffnen |
| **Ankündigungen** | Drupal-Systemmeldungen |
| **Konto** (rechts) | Abmelden, eigenes Profil |

**Dein wichtigster Klick:** **Verwalten → Inhalt** (oder direkt `/admin/content`) → dort siehst du alle Beiträge und den Button **„+ Inhalt hinzufügen"**.

---

## 4. NEUEN BLOG-BEITRAG ERSTELLEN (Schritt für Schritt)

### Schritt 1: „Inhalt hinzufügen" öffnen
1. **Verwalten → Inhalt** klicken (oder `/admin/content`)
2. Button **„+ Inhalt hinzufügen"** klicken
3. Content-Typ **„Blog"** wählen

![Content-Übersicht](screens/vp-admin-content.png)

### Schritt 2: Formular ausfüllen

Das Blog-Formular hat diese Felder (in dieser Reihenfolge):

| Feld | Was eintragen | Pflicht? |
|------|---------------|----------|
| **Titel** | Überschrift des Artikels (wird als H1 + Such-Titel) | ✅ Ja |
| **Kurze Antwort (field_aeo_answer)** | 1-3 Sätze, die die Kernfrage beantworten — **wichtig für KI-Suche** (ChatGPT/Perplexity) | ✅ Ja |
| **Text (body)** | Der eigentliche Artikel-Inhalt | ✅ Ja |
| **Bild (field_image)** | Titelbild des Beitrags | Empfohlen |
| **Kategorien (field_tags)** | Chips: ANGELTIPPS, KÖDER, TACKLE, TECHNIK | ✅ Ja |
| **Autor (field_autor_reference)** | Wer schreibt? (Dich selbst oder ein Teammitglied) | ✅ Ja |
| **Hub (field_hub_reference)** | Wo erscheint der Beitrag? (default = Hauptseite) | ✅ Ja |
| **FAQ-Elemente (field_faq_items)** | Optional: Zusatzfragen zum Artikel | Nein |
| **Social-Bild (field_og_image)** | Bild für Social-Media-Vorschau (WhatsApp/Facebook) | Empfohlen |

![Node-Edit](screens/vp-admin-node-edit.png)

### Schritt 3: Speichern
Ganz unten im Formular:

| Button | Wirkung |
|--------|---------|
| **„Speichern"** | Speichert als **Entwurf** (noch nicht sichtbar) |
| **„Speichern und veröffentlichen"** | ❌ **Nur für Admin sichtbar** — du hast diese Option nicht |

**Tipp:** Speichere ruhig oft als Entwurf — nichts geht live, bis der Admin veröffentlicht.

### Schritt 4: Zur Überprüfung schicken
1. Speichere den Beitrag (Entwurf)
2. Der Status-Bereich (Moderation) zeigt: **Entwurf**
3. Ändere den Status auf **„Zur Überprüfung"** (Needs Review)
4. Erneut **„Speichern"** klicken

Jetzt weiß der Admin: „Es gibt etwas zum Freischalten." Er veröffentlicht es nach Prüfung.

---

## 5. BEITRAG WEITERBEARBEITEN

1. **Verwalten → Inhalt** → deinen Beitrag finden (Filter: „Eigene" oder Typ „Blog")
2. Klick auf **„Bearbeiten"** (Stift-Icon) beim Beitrag
3. Änderungen machen → **„Speichern"**

**Nur eigene Beiträge** kannst du bearbeiten. Fremde Beiträge sind für dich gesperrt (nur lesen).

---

## 6. BEITRAG VERÖFFENTLICHEN (NUR ADMIN)

**Das machst nur du als Admin** (siehe Admin-Handbuch, Abschnitt 4):

1. **Verwalten → Inhalt**
2. Beitrag mit Status **„Zur Überprüfung"** finden
3. **„Bearbeiten"** → Moderation auf **„Veröffentlicht"** stellen
4. **„Speichern und veröffentlichen"**

**Als Teammitglied:** Sobald der Admin veröffentlicht hat, ist dein Beitrag auf `/de/blog` und der Startseite sichtbar.

---

## 7. FAQ-EINTRAG ERSTELLEN

1. **Verwalten → Inhalt → + Inhalt hinzufügen → FAQ**
2. Formular:
   - **Titel** = die Frage (z.B. „Welche Boilies sind am besten für Karpfen?")
   - **field_aeo_answer** = die Antwort (1-3 Sätze, klar und direkt)
   - **Hub** = default
3. **Speichern** → zur Überprüfung

**Tipp:** Die FAQ-Antworten erscheinen auch in KI-Suchmaschinen — formuliere sie so, dass sie allein verständlich sind (Antwort zuerst!).

---

## 8. BILDER HOCHLADEN & ALT-TEXTE

### Titelbild (field_image)
1. Im Blog-Formular bei **„Bild"** auf **„Datei auswählen"** klicken
2. Bild von deinem Computer wählen
3. **Alt-Text** eintragen — beschreibt das Bild (wichtig für Barrierefreiheit + SEO):
   - ✅ Gut: „Karpfen beim Abhaken an einem See"
   - ❌ Schlecht: „IMG_1234.jpg"
4. **„Hochladen"** klicken

### Social-Bild (field_og_image)
Gleiches Vorgehen — dieses Bild erscheint, wenn der Beitrag in WhatsApp/Facebook geteilt wird. **Empfehlung: 1200×630 px.**

---

## 9. KATEGORIEN (TAGS) VERGEBEN

Im Feld **„Kategorien"**:
1. Tippen (z.B. „Boilies") → bestehende Kategorie erscheint → auswählen
2. Oder neue Kategorie anlegen (als Redakteur erlaubt)

**Verfügbare Kategorien (Chips auf der Blog-Seite):**
`ANGELTIPPS · KÖDER · TACKLE · TECHNIK`

**Mehrere Kategorien:** Halte Strg (Windows) / Cmd (Mac) gedrückt und klicke.

---

## 10. AUTOR ZUORDNEN

Im Feld **„Autor"**:
1. In das Feld klicken
2. Deinen Namen (oder den richtigen Autor) aus der Liste wählen
3. Falls der Autor fehlt: **Verwalten → Inhalt → + Inhalt hinzufügen → Autor** anlegen (Name, Bio, Bild, Social-Links)

**Tipp:** Der Autor erscheint auf der Team-Seite (`/de/autoren`) und im Artikel — pflege Bio + Bild, das stärkt die Glaubwürdigkeit.

---

## 11. HUB ZUORDNEN

Im Feld **„Hub"** wählst du, wo der Beitrag erscheint:

| Hub | Sichtbarkeit |
|-----|--------------|
| **default** (Base) | Startseite + `/de/blog` (Haupt-Hub) |
| **boilies** | Nur Boilies-Bereich |
| **tackle** | Nur Tackle-Bereich |
| **bekleidung** | Nur Bekleidung-Bereich |

**Standard für Blogbeiträge: `default`** — so erscheinen sie auf der Hauptseite.

**⚠️ Wichtig:** Ein Beitrag ist NUR im gewählten Hub sichtbar. Falscher Hub = Beitrag „verschwindet" (er ist da, nur woanders). Bei Unsicherheit: `default`.

---

## 12. HÄUFIGE FEHLER & LÖSUNGEN

| Problem | Ursache | Lösung |
|---------|---------|--------|
| **„Speichern und veröffentlichen" fehlt** | Keine Admin-Rechte | Normal — als Entwurf speichern, zur Überprüfung schicken |
| **Beitrag ist nicht auf der Website** | Status = Entwurf / nicht veröffentlicht | Moderation auf „Zur Überprüfung" → Admin muss freischalten |
| **Beitrag „verschwunden"** | Falscher Hub gewählt | Bearbeiten → Hub auf `default` setzen → speichern |
| **Bild wird nicht angezeigt** | Nur hochgeladen, nicht eingefügt | Im Body-Editor: Bild anklicken → „Einfügen" |
| **Kategorie nicht gefunden** | Neue Kategorie nötig | Beim Tippen „+ Neue Kategorie erstellen" wählen |
| **Kann fremden Beitrag nicht bearbeiten** | Nur eigene Beiträge editierbar (Rolle) | Admin bitten, die Änderung zu machen |
| **Ausgeloggt nach langer Pause** | Session-Timeout | Neu einloggen (Abschnitt 2) |

---

## ✅ DEIN TAGESABLAUF (Kurz)

```
1. Einloggen (/de/user/login)
2. Verwalten → Inhalt → + Inhalt hinzufügen → Blog
3. Titel + Kurze Antwort + Text + Bild + Kategorien + Autor + Hub (default)
4. Speichern (Entwurf)
5. Moderation → „Zur Überprüfung" → Speichern
6. Fertig — Admin veröffentlicht
```

---

*Handbuch v2.0 · 08.08.2026 · Erstellt aus dem verifizierten System (Rollen/Permissions/Formular-Felder live geprüft)*
