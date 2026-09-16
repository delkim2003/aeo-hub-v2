#!/bin/bash
# Backup custom module tables BEFORE any module reinstall
# Usage: bash scripts/backup-custom-tables.sh

BACKUP_DIR="/mnt/projekte/aeo-hub-v2/backups"
mkdir -p "$BACKUP_DIR"
TIMESTAMP=$(date +%Y%m%d_%H%M%S)

TABLES=$(vendor/bin/drush sql:query "SHOW TABLES" 2>/dev/null | grep -E "^(aeo_|team_|hub_)" | tr '\n' ' ')

if [ -z "$TABLES" ]; then
  echo "No custom tables found."
  exit 0
fi

echo "Backing up custom tables: $TABLES"
vendor/bin/drush sql:dump --tables-list="$TABLES" > "$BACKUP_DIR/custom_tables_${TIMESTAMP}.sql"

if [ $? -eq 0 ]; then
  SIZE=$(du -h "$BACKUP_DIR/custom_tables_${TIMESTAMP}.sql" | cut -f1)
  echo "✅ Backup saved: $BACKUP_DIR/custom_tables_${TIMESTAMP}.sql ($SIZE)"
else
  echo "❌ Backup FAILED!"
  exit 1
fi
