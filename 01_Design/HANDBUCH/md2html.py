#!/usr/bin/env python3
"""Konvertiert Admin-/User-Handbuch (Markdown) in HTML mit Cover + TOC + eingebetteten Screenshots."""
import re, subprocess, sys, html as html_mod

BASE = '/mnt/projekte/aeo-hub-v2/01_Design/HANDBUCH'
OUT = BASE

def md_to_html(md_file, extra_title=''):
    """pandoc: Markdown → HTML-Fragment"""
    r = subprocess.run(['pandoc', md_file, '-f', 'gfm', '-t', 'html'],
                       capture_output=True, text=True)
    if r.returncode != 0:
        print('PANDOC-Fehler:', r.stderr[:200]); sys.exit(1)
    return r.stdout

def build_cover(kind, title, desc, badge, subtitle):
    """Cover-HTML (Admin, User oder Template)"""
    ver = 'Version 1.0 · 08.08.2026'
    return f'''<div class="cover">
  <div class="logo">WATERCRAFT</div>
  <div class="subtitle">{subtitle}</div>
  <div class="title">{title}</div>
  <div class="meta">
    {desc}<br>
    {ver}<br>
    Drupal 11 · AEO Hub V2 · Verifiziert im Großaudit 08.08.2026
  </div>
  <div class="badge">{badge}</div>
</div>'''

def build_toc(html, kind):
    """TOC aus h1/h2-Überschriften generieren"""
    headings = re.findall(r'<h([12])[^>]*>(.*?)</h\1>', html, re.DOTALL)
    items = []
    for lvl, txt in headings:
        clean = re.sub(r'<[^>]+>', '', txt).strip()
        if not clean: continue
        indent = '  ' if lvl == '2' else ''
        items.append(f'<li>{indent}{html_mod.escape(clean)}</li>')
    toc_items = '\n'.join(items[:40])
    return f'''<div class="toc">
  <h2>Inhaltsverzeichnis</h2>
  <ul>{toc_items}</ul>
</div>'''

def main():
    import argparse
    ap = argparse.ArgumentParser()
    ap.add_argument('kind', choices=['admin', 'user', 'template'])
    args = ap.parse_args()

    mapping = {
        'admin': ('ADMIN_HANDBUCH', 'ADMIN-HANDBUCH', 'Verwaltung, Inhalte, Hubs, KI-Chat, Crawler, Drupal-System (Watchdog, Cron, Cache, Rollen)', 'Für Admin · Vollzugriff', 'AEO Hub V2 Watercraft'),
        'user': ('USER_HANDBUCH', 'USER-HANDBUCH', 'Blogbeiträge erstellen, Bilder, Kategorien, Workflow Entwurf → Review → Veröffentlichen', 'Für Teammitglieder · Redakteure & Influencer', 'Watercraft — Premium Köder & Tackle'),
        'template': ('TEMPLATE_DOKU', 'TEMPLATE-DOKU', 'Alle Templates, SDC-Komponenten, Fields & Erweiterungsmöglichkeiten', 'Für Entwickler & Theme-Arbeit', 'AEO Hub V2 Watercraft'),
    }
    file_stem, title, desc, badge, subtitle = mapping[args.kind]

    md_file = f'{BASE}/{file_stem}.md'
    body = md_to_html(md_file)

    # Screenshot-Pfade relativ machen (für HTML im selben Ordner)
    # PDF nutzt Viewport-Versionen (vp-*) — lesbar. Fallback auf Full-Page.
    def vp(m):
        name = m.group(1)
        import os
        # Kandidaten: exakt vp-<name>, oder vp-<name ohne front->
        candidates = [f'vp-{name}']
        if name.startswith('front-'):
            candidates.append('vp-' + name[len('front-'):])
        for c in candidates:
            if os.path.exists(f'{BASE}/screens/{c}'):
                return f'screens/{c}'
        return f'screens/{name}'
    body = re.sub(r'screens/([a-z0-9-]+\.png)', vp, body)

    cover = build_cover(args.kind, title, desc, badge, subtitle)
    toc = build_toc(body, args.kind)
    css = open(f'{BASE}/pdf-style.css').read()

    # relative Bild-Pfade → absolut (Playwright lädt von file://)
    body = re.sub(r'src="screens/', f'src="file://{BASE}/screens/', body)

    footer = '<div class="footer-note">Watercraft · AEO Hub V2 · Handbuch v1.0 · 08.08.2026</div>'

    html_doc = f'''<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="utf-8">
<title>{args.kind.upper()} Handbuch — Watercraft</title>
<style>{css}</style>
</head>
<body>
{cover}
{toc}
{body}
{footer}
</body>
</html>'''

    out_html = f'{BASE}/{file_stem}.pdf.html'
    with open(out_html, 'w') as f:
        f.write(html_doc)
    print(f'HTML geschrieben: {out_html} ({len(html_doc)} bytes)')

if __name__ == '__main__':
    main()
