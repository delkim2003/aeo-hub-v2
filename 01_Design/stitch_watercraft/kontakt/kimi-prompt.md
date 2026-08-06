# KONTAKT — Kimi K3 Template-Bau-Auftrag (Sprint 7)

## AUFGABE
Baue die Watercraft Kontaktseite als Drupal-Template. Exaktes 1:1-Matching mit Google Stitch Design.

## STITCH-DESIGN (Quelle der Wahrheit)
- **Screenshot:** `/mnt/projekte/aeo-hub-v2/01_Design/stitch_watercraft/kontakt/screen.png`
- **HTML-Referenz:** `/mnt/projekte/aeo-hub-v2/01_Design/stitch_watercraft/kontakt/code.html`

## DESIGN.md REGELN (BINDEND)
- **Container:** max-width 1280px, margin-desktop 48px, gutter 24px
- **Grid:** 2-Spalten (grid-cols-1 md:grid-cols-2), gap-16
- **Titel:** Bebas Neue, 48px, uppercase, letter-spacing 0.01em
- **Body:** Inter 18px, line-height 28px
- **Labels:** Inter 12px Bold, letter-spacing 0.1em, uppercase, color on-surface-variant
- **Inputs:** 8px radius, 1px Anthracite-Border (10-15% opacity), Focus: 2px Neon Green (#66B032) Ring, Sand-Hintergrund
- **Buttons:** Primary = Solid Neon Green (#66B032) + Anthracite (#181d14) Text, Bold
- **Cards:** 8px Radius, 1px Hairline Border, Hover: shadow-xl + scale-105
- **Keine schweren Schatten** — nur Tonal Layers + Hairlines
- **Spacing:** 8px-Basis, keine Crowding

## ZIEL-DATEIEN (NUR DIESE BAUEN)
1. `web/themes/custom/aeo_theme/templates/form/contact.html.twig` — Kontaktformular (NEU)
2. `web/themes/custom/aeo_theme/templates/layout/page--contact.html.twig` — Page-Wrapper (NEU)

## DRUPAL-DATEN
**Contact Form ID:** `feedback`
**Verfügbare Felder:**
- `name` (text) — Absender-Name
- `mail` (email) — E-Mail
- `subject[0][value]` (text) — Betreff
- `message[0][value]` (textarea) — Nachricht
- `field_dsgvo_consent[value]` (checkbox) — DSGVO

**Formular-URL:** `/de/contact` (Drupal Core Contact, kein Webform)
**Empfänger:** info@einfach-online.dev

## EXISTIERENDE SDCs (wiederverwenden per include)
- `aeo_theme:navbar` — Navbar (Navbar automatisch via page.html.twig)
- `aeo_theme:footer` — Footer (Footer automatisch via page.html.twig)
- `aeo_theme:button` — Button (Primary Variant, Neon Green)

## page--contact.html.twig STRUKTUR
```twig
{% extends 'page.html.twig' %}
{% block content %}
  <main class="page__content">
    <section class="max-w-container-max mx-auto px-margin-mobile md:px-margin-desktop w-full pt-32 pb-24">
      {# Stitch: H1 "KONTAKT" + Subtitle #}
      <h1 class="font-display-hero text-display-hero mb-4">KONTAKT</h1>
      <p class="font-body-lg text-body-lg text-on-surface-variant mb-16 max-w-2xl">
        {{ page.content }}
      </p>
    </section>
  </main>
{% endblock %}
```
⚠️ page.html.twig rendert bereits Navbar + Footer — NUR Content-Block überschreiben.

## contact.html.twig STRUKTUR (Stitch-Styling)
- 2-Spalten: Links Formular, Rechts Kontaktinfo-Karte
- Form-Felder exakt wie Stitch: NAME, EMAIL, SUBJECT, MESSAGE
- Labels: Inter 12px Bold UPPERCASE
- Inputs: Full-width, 8px Radius, Hairline Border
- Submit-Button: `{% include 'aeo_theme:button' with { label: 'SEND MESSAGE', url: '#', variant: 'primary' } only %}`
  ⚠️ Der Button muss das Formular absenden — NICHT als Link!
- DSGVO-Checkbox: Kleiner Text, Link zu /datenschutz
- Rechte Spalte: Kontaktinfo-Karte (Adresse, Telefon, E-Mail als harte Demo-Daten bis Drupal-Felder existieren)
- Responsive: Mobile = untereinander, Desktop = 2-Spalten

## REGELN
1. Tailwind v4 Utility-Klassen (KEIN custom CSS)
2. KEINE harten deutschen Texte außer Kontaktinfo-Demo (Adresse/Telefon)
3. Form-Labels aus Drupal-Form (nicht hardcoden)
4. DSGVO-Checkbox mit Link zu /datenschutz
5. Form-Action MUSS auf Drupal-Contact-Form zeigen
6. Responsive: mobile-first
7. page.html.twig NICHT überschreiben — nur Content-Block
8. Bestehende SDCs includen, nicht neu bauen
9. Nach Bau: `drush cr` ausführen
