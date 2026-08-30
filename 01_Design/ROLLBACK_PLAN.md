# 🔄 ROLLBACK-PLAN — AEO Hub v2

> **Erstellt:** 30.08.2026 | **Skill:** `safe-build-verify-test`

## Notfall-Prozedur (bei 500 oder kaputt)

### Sofort-Maßnahmen (in dieser Reihenfolge)

```bash
# 1. Git-Rollback zum letzten sicheren Tag
cd /mnt/projekte/aeo-hub-v2
git reset --hard pre-{step}
# ODER: git reset --hard alpha-pre-audit

# 2. DB-Restore
cd web
../vendor/bin/drush sql:cli < /tmp/backup-{step}.sql
# ODER: ../vendor/bin/drush sql:cli < /tmp/backup-alpha.sql

# 3. Cache leeren
../vendor/bin/drush cr

# 4. Verifizieren
curl -sL -o /dev/null -w "%{http_code}" http://100.93.250.103/de
# MUSS 200 sein

# 5. Watchdog prüfen
../vendor/bin/drush watchdog:show --severity=error --count=5
```

## Backup-Orte

| Backup | Ort | Größe |
|--------|-----|-------|
| Alpha-Pre-Audit | `/tmp/backup-alpha.sql` | 17.9 MB |
| Git-Tag | `alpha-pre-audit` | — |
| Automatisch | `/mnt/projekte/vault/02_SYSTEM/BACKUPS/aeo-hub-v2/` | — |

## Verantwortlichkeiten

| Aktion | Wer | Wann |
|--------|-----|------|
| Backup erstellen | Hermes (automatisch) | Vor jedem Fix |
| Git-Tag setzen | Hermes (automatisch) | Vor jedem Fix |
| Rollback ausführen | Hermes (automatisch) | Bei 500 |
| Philipp informieren | Hermes | Nach jedem Rollback |
| Manuelles Testing | Philipp | Nach Rollback |

## Eskalation

1. **Bei 500 nach Fix:** Sofort rollback (oben)
2. **Bei 500 nach Rollback:** DB aus Vault-Backup wiederherstellen
3. **Bei Datenverlust:** `mysqldump` aus `/mnt/projekte/vault/02_SYSTEM/BACKUPS/mysql/`
4. **Bei Totalausfall:** Server-Neustart + Docker-Stack prüfen
