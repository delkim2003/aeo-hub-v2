#!/bin/sh
set -e
cd "$(dirname "$0")"
pandoc teamer-handbuch-v3.md --standalone --embed-resources --css=brand.css --toc --toc-depth=2 --metadata toc-title=Inhalt --include-before-body=cover.html -o teamer-handbuch-v3.html
google-chrome --headless --disable-gpu --no-sandbox --print-to-pdf=teamer-handbuch-v3.pdf --no-pdf-header-footer "file://$PWD/teamer-handbuch-v3.html" 2>/dev/null
