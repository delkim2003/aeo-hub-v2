#!/bin/bash
# AEO Hub v2 — Backup-Script
# Erstellt: 30.08.2026
# Usage: bash scripts/backup.sh [tag]

set -e

TAG=${1:-"manual"}
DATE=$(date +%Y%m%d_%H%M%S)
BACKUP_DIR="/mnt/projekte/vault/02_SYSTEM/BACKUPS/aeo-hub-v2"
PROJECT_DIR="/mnt/projekte/aeo-hub-v2"

mkdir -p "$BACKUP_DIR"

echo "=== AEO Hub v2 Backup ($TAG) ==="
echo "Datum: $DATE"

# 1. DB-Backup
echo "1. DB-Backup..."
cd "$PROJECT_DIR/web"
../vendor/bin/drush sql:dump --result-file="$BACKUP_DIR/db_${DATE}_${TAG}.sql" 2>&1 | tail -2
echo "   DB: $(ls -lh "$BACKUP_DIR/db_${DATE}_${TAG}.sql" | awk '{print $5}')"

# 2. Files-Backup
echo "2. Files-Backup..."
tar czf "$BACKUP_DIR/files_${DATE}_${TAG}.tar.gz" \
  -C "$PROJECT_DIR" \
  web/sites/default/files \
  web/themes/custom/aeo_theme \
  web/modules/custom \
  config/sync \
  2>/dev/null
echo "   Files: $(ls -lh "$BACKUP_DIR/files_${DATE}_${TAG}.tar.gz" | awk '{print $5}')"

# 3. Git-Tag
echo "3. Git-Tag..."
cd "$PROJECT_DIR"
git tag "backup-${DATE}-${TAG}" 2>/dev/null || echo "   Tag existiert bereits"
echo "   Tag: backup-${DATE}-${TAG}"

echo ""
echo "=== Backup komplett ==="
echo "DB:    $BACKUP_DIR/db_${DATE}_${TAG}.sql"
echo "Files: $BACKUP_DIR/files_${DATE}_${TAG}.tar.gz"
echo "Tag:   backup-${DATE}-${TAG}"
