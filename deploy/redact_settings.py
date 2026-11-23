#!/usr/bin/env python3
"""Redaktion von Drupal settings.php: Secret-Werte nach '='/'=>' durch Platzhalter ersetzen.

Nutzung: python3 redact_settings.py <input> <output>
Wird von check-settings-drift.sh genutzt (identische Logik fuer Repo-Template und Live).
"""
import re
import sys

SECRET_KEYWORDS = re.compile(
    r'api_key|password|hash_salt|secret|token|private', re.IGNORECASE
)
# Quoted-String nach einem Zuweisungszeichen = Wertposition
VALUE_REGION = re.compile(r'=(?:>)?')


def redact_line(line: str) -> str:
    if not SECRET_KEYWORDS.search(line):
        return line
    m = VALUE_REGION.search(line)
    if not m:
        return line  # Kommentar o.ae. ohne Zuweisung
    head, tail = line[:m.end()], line[m.end():]
    tail = re.sub(r"'[^']*'|\"[^\"]*\"", "'[REDACTED]'", tail)
    return head + tail


def main() -> None:
    src, dst = sys.argv[1], sys.argv[2]
    with open(src, encoding='utf-8', errors='surrogateescape') as f:
        lines = f.read().splitlines(keepends=True)
    out = [redact_line(l) for l in lines]
    text = ''.join(out)
    # Sicherheitsnetz: typische Secret-Patterns duerfen nirgends mehr vorkommen
    leaks = re.findall(r"sk-[A-Za-z0-9]{8,}|shpat_[A-Za-z0-9]+|BEGIN [A-Z ]*PRIVATE KEY", text)
    if leaks:
        raise SystemExit(f'ABORT: moegliche Secrets nach Redaktion: {leaks[:3]}')
    with open(dst, 'w', encoding='utf-8', errors='surrogateescape') as f:
        f.write(text)
    print(f'REDACT_OK lines={len(out)} bytes={len(text.encode("utf-8", "surrogateescape"))}')


if __name__ == '__main__':
    main()
