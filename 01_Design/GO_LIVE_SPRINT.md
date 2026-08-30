# AEO Hub v2 — Go-Live Sprint (Audit → Fix → Wartungsmodus-Launch)

> **Stand:** 30.08.2026 | **Status:** NEU
> **Ziel:** Kompletter Audit → alle Fixes → Go-Live im Wartungsmodus

---

## PHASE 1: KOMPLETT-AUDIT (sequenziell, 3 Experten)

### A1: Backend-Audit
- [ ] Hub-Entity: Alle 50+ BaseFields korrekt?
- [ ] hook_update_N: Alle Updates sauber (8001-8024)?
- [ ] Cache-Invalidierung: Tags korrekt?
- [ ] Hub-Resolver: Multi-Hub-Isolation funktioniert?
- [ ] Content-Types: product, promotion, blog korrekt?
- [ ] Views: Alle Views funktional?
- [ ] Permissions: admin vs teamer1 korrekt?
- [ ] Services: Alle DI-Services ladbar?
- [ ] Module: Alle Custom-Module aktiv + keine Fehler?

### A2: Frontend-Audit
- [ ] Frontpage: Alle Sektionen sichtbar (Hero, Products, Promotions, Features, Blog, Instagram, Footer)?
- [ ] Frontpage: show_* Checkboxen funktionieren?
- [ ] Frontpage: *_title Variablen werden übernommen?
- [ ] Footer: 4 Spalten (Navigation, Rechtliches, Get in Touch, Newsletter)?
- [ ] Footer: Kontakt-Daten aus Hub?
- [ ] Navbar: Menü aus Hub?
- [ ] Promotion-Slider: Splide.js lädt + funktioniert?
- [ ] Product-Cards: Werden angezeigt?
- [ ] Blog-Section: Werden Posts angezeigt?
- [ ] Instagram-Block: Wird gerendert?
- [ ] Responsive: Mobile korrekt?
- [ ] Klaro Cookie-Consent: Funktioniert?

### A3: Admin/UX-Audit
- [ ] Hub-Edit: Alle Tabs sichtbar (Identity, Branding, Hero, CTA, Social, Footer, Startseite, Advanced)?
- [ ] Hub-Edit: Hero Image Widget funktioniert?
- [ ] Hub-Edit: Footer-Kontakt-Felder sichtbar?
- [ ] Hub-Edit: Frontpage show_* + *_title Felder sichtbar?
- [ ] Hub-Edit: Menü-Dropdown funktioniert?
- [ ] Content erstellen: Promotion möglich?
- [ ] Content erstellen: Product möglich?
- [ ] Content erstellen: Blog möglich?
- [ ] Teamer1 Login: Funktioniert?
- [ ] Teamer1 Permissions: Kann Content erstellen, aber NICHT Hub bearbeiten?

### A4: Sicherheits-Audit
- [ ] XSS: Keine unescaped Outputs?
- [ ] CSRF: Alle Forms geschützt?
- [ ] SQL-Injection: Keine direkten Queries?
- [ ] File-Upload: Nur erlaubte Typen?
- [ ] Permissions: Keine Lücken?
- [ ] HTTPS: Funktioniert (oder nur HTTP)?

### A5: Performance-Audit
- [ ] Cache: Alle Tags korrekt?
- [ ] DB-Queries: Keine N+1 Probleme?
- [ ] Bilder: Optimiert (WebP)?
- [ ] CSS/JS: Geminified?
- [ ] Lighthouse: Score > 90?

---

## PHASE 2: FIX-SPRINT (sequenziell, 1 Fix = 1 Commit)

Alle Findings aus Phase 1 werden hier gesammelt und sequenziell gefixt.

**Regel:** 1 Fix = 1 Commit = 1 Test = Philipp OK → nächster Fix

---

## PHASE 3: GO-LIVE (WARTUNGSMODUS)

### Vorbereitung
1. `drush state:set system.maintenance_mode 1` — Wartungsmodus aktivieren
2. `drush cr` — Cache leeren
3. Alle Datenbank-Updates laufen lassen
4. Config exportieren: `drush cex -y`

### Go-Live Checks
- [ ] Frontpage lädt (200 OK)
- [ ] Wartungsmodus-Seite wird angezeigt (nicht admin)
- [ ] Admin kann sich einloggen
- [ ] Hub-Edit funktioniert
- [ ] Content erstellen funktioniert
- [ ] Footer zeigt Kontakt-Daten
- [ ] Promotion-Slider funktioniert

### Nach Go-Live
- Philipp testet alle Hubs im Wartungsmodus
- Bei Problemen: Fix → Commit → Deploy
- Wenn alles OK: `drush state:set system.maintenance_mode 0` — Live schalten

---

## ABHÄNGIGKEITEN

```
Phase 1 (Audit) → Phase 2 (Fixes) → Phase 3 (Go-Live)
```

Keine Parallelisierung. Sequenziell.

---

## OFFENE FRAGEN

1. Live-Server = aktueller Server (100.93.250.103) oder anderer?
2. Domain = watercraft.at oder Subdomain?
3. SSL-Zertifikat vorhanden?
4. Backup vor Go-Live?

---

*Erstellt: 30.08.2026*
