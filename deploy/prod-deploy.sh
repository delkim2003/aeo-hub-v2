#!/bin/bash
# =============================================================================
# AEO Hub V2 — Production Deploy (World4You Shared Hosting)
#
# Führt ein vollständiges Deployment durch:
#   1. Pre-Backup (Dateien + DB-Dump)
#   2. rsync der Dateien
#   3. MD5-Abgleich lokal vs. remote
#   4. drush cr + Bootstrap-Prüfung
#   5. Health-Probes aller 3 Hubs (Beta-Gate-403-Logik)
#   6. Bei Fehlschlag: automatisches Rollback
# =============================================================================
set -euo pipefail

# ---------------------------------------------------------------------------
# DRY_RUN-Modus: DRY_RUN=1 setzen für gefahrlosen Trockenlauf
# ---------------------------------------------------------------------------
DRY_RUN="${DRY_RUN:-0}"

# ---------------------------------------------------------------------------
# Pfade und Konfiguration
# ---------------------------------------------------------------------------
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SOURCE_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
EXCLUDE_FILE="$SCRIPT_DIR/rsync-exclude.txt"

# Secrets aus Umgebung — NIE in Logs ausgeben!
DEPLOY_HOST="${DEPLOY_HOST:-}"
DEPLOY_USER="${DEPLOY_USER:-}"
DEPLOY_PATH="${DEPLOY_PATH:-}"
SSH_KEY_FILE="${SSH_KEY_FILE:-}"

# Cookie-Jar für authentifizierte Health-Probes (optional)
JAR_PATH="${JAR_PATH:-}"

# Timestamp für Backup-Ordner
TIMESTAMP="$(date +%Y%m%d_%H%M%S)"
BACKUP_DIR="backup_web_${TIMESTAMP}"

# Temp-Dateien (werden via trap aufgeräumt)
TMPDIR="${TMPDIR:-/tmp}"
FILELIST="${TMPDIR}/deploy_files_$$.txt"
MD5_LOCAL="${TMPDIR}/deploy_md5_local_$$.txt"
MD5_REMOTE="${TMPDIR}/deploy_md5_remote_$$.txt"
HEALTH_LOG="${TMPDIR}/deploy_health_$$.log"
MD5_COUNT_FILE="${TMPDIR}/deploy_md5_count_$$.txt"

# SSH-Basisbefehl (optionale Identity-Datei)
SSH_BASE="ssh"
SCP_BASE="scp"
if [ -n "$SSH_KEY_FILE" ] && [ -f "$SSH_KEY_FILE" ]; then
    SSH_BASE="ssh -i $SSH_KEY_FILE -o IdentitiesOnly=yes"
    SCP_BASE="scp -i $SSH_KEY_FILE -o IdentitiesOnly=yes"
fi
REMOTE="${DEPLOY_USER}@${DEPLOY_HOST}"

# Hubs für Health-Probes (via curl)
HUBS=(
    "www.watercraft-fishing.com"
    "tackle.watercraft-fishing.com"
    "boilies.watercraft-fishing.com"
)

# Content-Marker gegen White-Screen-Fehl-Erfolg
CONTENT_MARKER="navbar"

# ---------------------------------------------------------------------------
# Hilfsfunktionen
# ---------------------------------------------------------------------------
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m'

log_info()  { echo -e "${GREEN}[INFO]${NC}  $(date '+%H:%M:%S') $*"; }
log_warn()  { echo -e "${YELLOW}[WARN]${NC}  $(date '+%H:%M:%S') $*"; }
log_error() { echo -e "${RED}[ERROR]${NC} $(date '+%H:%M:%S') $*"; }
log_step()  { echo -e "\n${BLUE}╔══════════════════════════════════════════════════════════╗${NC}"; echo -e "${BLUE}║${NC} ${GREEN}$*${NC}"; echo -e "${BLUE}╚══════════════════════════════════════════════════════════╝${NC}"; }

# Trockenlauf-Prüfung
dry_run() {
    if [ "$DRY_RUN" = "1" ]; then
        echo -e "  ${YELLOW}[DRY-RUN]${NC} $*"
        return 0
    fi
    return 1
}

# Cleanup bei Script-Ende
cleanup() {
    local exit_code=$?
    rm -f "$FILELIST" "$MD5_LOCAL" "$MD5_REMOTE" "$HEALTH_LOG" "$MD5_COUNT_FILE" 2>/dev/null || true
    # Remote-Temp aufräumen
    if [ "$DRY_RUN" != "1" ] && [ -n "${DEPLOY_HOST:-}" ] && [ -n "${DEPLOY_USER:-}" ]; then
        $SSH_BASE "$REMOTE" "rm -f /tmp/deploy_filelist_$$.txt" 2>/dev/null || true
    fi
    exit $exit_code
}
trap cleanup EXIT

# Rollback auslösen
do_rollback() {
    local reason="${1:-Unbekannter Fehler}"
    log_error "ROLLBACK ausgelöst: $reason"

    if dry_run; then
        log_info "[DRY-RUN] Rollback würde '$BACKUP_DIR' zurückspielen"
        exit 1
    fi

    if [ -f "$SCRIPT_DIR/prod-rollback.sh" ]; then
        log_info "Führe prod-rollback.sh aus..."
        # Exportiere benötigte Variablen für das Rollback-Skript
        export DEPLOY_HOST DEPLOY_USER DEPLOY_PATH SSH_KEY_FILE JAR_PATH
        bash "$SCRIPT_DIR/prod-rollback.sh" "$BACKUP_DIR" || {
            log_error "ROLLBACK FEHLGESCHLAGEN! Manueller Eingriff erforderlich."
            exit 99
        }
    else
        log_error "prod-rollback.sh nicht gefunden — manuelles Rollback nötig!"
        log_error "Backup liegt auf dem Server unter: ~/$BACKUP_DIR"
    fi
    exit 1
}

# SSH-Kommando mit Fehlerbehandlung
run_ssh() {
    if $SSH_BASE "$REMOTE" "$@"; then
        return 0
    else
        return 1
    fi
}

# Verbindungstest mit Retry
test_connection() {
    local max_retries="${1:-3}"
    local attempt=1
    while [ $attempt -le "$max_retries" ]; do
        log_info "Verbindungstest (Versuch $attempt/$max_retries)..."
        if $SSH_BASE -o ConnectTimeout=10 -o BatchMode=yes "$REMOTE" "echo OK" 2>/dev/null; then
            log_info "SSH-Verbindung zu $REMOTE erfolgreich"
            return 0
        fi
        log_warn "Verbindung fehlgeschlagen, warte 5s..."
        sleep 5
        attempt=$((attempt + 1))
    done
    log_error "SSH-Verbindung zu $REMOTE nach $max_retries Versuchen gescheitert"
    return 1
}

# CURL-Basis-Befehl für Health-Probes
curl_probe() {
    local url="$1"
    local jar="${2:-}"
    if [ -n "$jar" ] && [ -f "$jar" ]; then
        curl -s -L --max-redirs 5 -o /dev/null -w '%{http_code}' -b "$jar" --max-time 10 "$url"
    else
        curl -s -L --max-redirs 5 -o /dev/null -w '%{http_code}' --max-time 10 "$url"
    fi
}

curl_probe_body() {
    local url="$1"
    local jar="${2:-}"
    if [ -n "$jar" ] && [ -f "$jar" ]; then
        curl -s -b "$jar" --max-time 10 "$url"
    else
        curl -s --max-time 10 "$url"
    fi
}

# ===========================================================================
# Hauptablauf
# ===========================================================================

echo ""
log_info "=============================================="
log_info "  AEO Hub V2 — Production Deploy"
log_info "  $(date '+%Y-%m-%d %H:%M:%S')"
log_info "  DRY_RUN=$DRY_RUN"
log_info "=============================================="
echo ""

# ---------------------------------------------------------------------------
# Vorbedingungen prüfen
# ---------------------------------------------------------------------------
log_step "Vorbedingungen prüfen"

if [ ! -f "$EXCLUDE_FILE" ]; then
    log_error "rsync-exclude.txt nicht gefunden: $EXCLUDE_FILE"
    exit 2
fi

if [ ! -d "$SOURCE_DIR" ]; then
    log_error "Quellverzeichnis nicht gefunden: $SOURCE_DIR"
    exit 2
fi

if [ "$DRY_RUN" != "1" ]; then
    if [ -z "$DEPLOY_HOST" ]; then
        log_error "DEPLOY_HOST nicht gesetzt"
        exit 2
    fi
    if [ -z "$DEPLOY_USER" ]; then
        log_error "DEPLOY_USER nicht gesetzt"
        exit 2
    fi
    if [ -z "$DEPLOY_PATH" ]; then
        log_error "DEPLOY_PATH nicht gesetzt"
        exit 2
    fi

    # Verbindungstest
    test_connection 3 || exit 3
fi

log_info "Quellverzeichnis : $SOURCE_DIR"
log_info "Zielserver       : ${DEPLOY_HOST:-<DRY_RUN>}"
log_info "Zielpfad         : ${DEPLOY_PATH:-<DRY_RUN>}"
log_info "Backup-Ordner    : ~/$BACKUP_DIR"
log_info "Cookie-Jar       : ${JAR_PATH:-<keiner (anonyme Probes)>}"
echo ""

# ---------------------------------------------------------------------------
# Schritt 1: Pre-Backup auf dem Server
# ---------------------------------------------------------------------------
log_step "Schritt 1: Pre-Backup auf dem Server"

if dry_run; then
    :
else
    # Backup-Verzeichnis anlegen
    log_info "Lege Backup-Verzeichnis an: ~/$BACKUP_DIR"
    run_ssh "mkdir -p ~/$BACKUP_DIR/files" || {
        log_error "Konnte Backup-Verzeichnis nicht anlegen"
        exit 3
    }

    # Dateien vom aktuellen Deployment-Stand sichern
    log_info "Sichere Dateien von $DEPLOY_PATH → ~/$BACKUP_DIR/files/"
    run_ssh "rsync -a $DEPLOY_PATH/ ~/$BACKUP_DIR/files/" || {
        log_error "Datei-Backup fehlgeschlagen"
        exit 3
    }
    log_info "Datei-Backup abgeschlossen"

    # DB-Dump via drush sql:dump
    log_info "Erstelle DB-Dump via drush sql:dump..."
    DB_DUMP_OK=0
    if run_ssh "cd ~/web && ~/bin/php vendor/drush/drush/drush.php sql:dump --result-file=~/$BACKUP_DIR/db_dump.sql 2>&1"; then
        log_info "DB-Dump erfolgreich: ~/$BACKUP_DIR/db_dump.sql"
        DB_DUMP_OK=1
    else
        log_warn "drush sql:dump fehlgeschlagen"
        log_warn "→ DB-Dump NICHT verfügbar — Rollback stellt nur Dateien wieder her"
    fi

    # Backup-Größe anzeigen
    log_info "Backup-Größe:"
    run_ssh "du -sh ~/$BACKUP_DIR" || true
fi

log_info "Schritt 1 abgeschlossen ✓"

# ---------------------------------------------------------------------------
# Schritt 2: rsync der Dateien
# ---------------------------------------------------------------------------
log_step "Schritt 2: rsync der Dateien"

if dry_run; then
    log_info "[DRY-RUN] rsync -avz --exclude-from=$EXCLUDE_FILE --timeout=300 --partial --delete"
    log_info "[DRY-RUN]   $SOURCE_DIR/ → $REMOTE:$DEPLOY_PATH/"
else
    log_info "Starte rsync..."
    rsync -avz \
        --exclude-from="$EXCLUDE_FILE" \
        --timeout=300 \
        --partial \
        --delete \
        "$SOURCE_DIR/" \
        "$REMOTE:$DEPLOY_PATH/"

    RSYNC_EXIT=$?
    if [ "$RSYNC_EXIT" != "0" ]; then
        log_error "rsync fehlgeschlagen mit Exit-Code $RSYNC_EXIT"
        do_rollback "rsync fehlgeschlagen (Exit-Code $RSYNC_EXIT)"
    fi
    log_info "rsync erfolgreich abgeschlossen ✓"
fi

# ---------------------------------------------------------------------------
# Schritt 3: MD5-Abgleich beider Seiten
# ---------------------------------------------------------------------------
log_step "Schritt 3: MD5-Abgleich (lokal vs. remote)"

if dry_run; then
    log_info "[DRY-RUN] Dateiliste via rsync -n generieren, MD5 lokal + remote, diff"
else
    # Dateiliste via rsync dry-run generieren (respektiert dieselben Excludes)
    log_info "Generiere Dateiliste (respektiert rsync-exclude.txt)..."
    rsync -avn --exclude-from="$EXCLUDE_FILE" --out-format='%n' \
        "$SOURCE_DIR/" "$REMOTE:$DEPLOY_PATH/" 2>/dev/null \
        | grep -v '^$' | grep -v '/$' | sort > "$FILELIST"

    FILE_COUNT=$(wc -l < "$FILELIST" | tr -d ' ')
    echo "$FILE_COUNT" > "$MD5_COUNT_FILE"
    log_info "$FILE_COUNT Dateien für MD5-Abgleich identifiziert"

    if [ "$FILE_COUNT" -eq 0 ]; then
        log_warn "Keine Dateien zum Vergleichen — überspringe MD5-Abgleich"
    else
        # Lokale MD5-Summen berechnen
        log_info "Berechne lokale MD5-Summen..."
        (cd "$SOURCE_DIR" && xargs -d'\n' -a "$FILELIST" md5sum 2>/dev/null | sort) > "$MD5_LOCAL"
        LOCAL_MD5_COUNT=$(wc -l < "$MD5_LOCAL" | tr -d ' ')

        # Remote MD5-Summen berechnen (Dateiliste auf Server kopieren)
        log_info "Berechne remote MD5-Summen..."
        $SCP_BASE "$FILELIST" "$REMOTE:/tmp/deploy_filelist_$$.txt"
        $SSH_BASE "$REMOTE" "cd '$DEPLOY_PATH' && xargs -d'\n' -a /tmp/deploy_filelist_$$.txt md5sum 2>/dev/null | sort" > "$MD5_REMOTE"
        $SSH_BASE "$REMOTE" "rm -f /tmp/deploy_filelist_$$.txt"
        REMOTE_MD5_COUNT=$(wc -l < "$MD5_REMOTE" | tr -d ' ')

        log_info "Lokale Hashes : $LOCAL_MD5_COUNT"
        log_info "Remote Hashes : $REMOTE_MD5_COUNT"

        # Vergleich
        if [ "$LOCAL_MD5_COUNT" != "$REMOTE_MD5_COUNT" ]; then
            log_error "MD5-Anzahl unterschiedlich: lokal=$LOCAL_MD5_COUNT remote=$REMOTE_MD5_COUNT"
            do_rollback "MD5-Anzahl weicht ab (lokal=$LOCAL_MD5_COUNT remote=$REMOTE_MD5_COUNT)"
        fi

        if diff -q "$MD5_LOCAL" "$MD5_REMOTE" > /dev/null 2>&1; then
            log_info "MD5-Abgleich: ALLE Dateien identisch (${FILE_COUNT} geprüft) ✓"
        else
            DIFF_LINES=$(diff "$MD5_LOCAL" "$MD5_REMOTE" | grep '^[<>]' | wc -l | tr -d ' ')
            log_error "MD5-Abweichung bei $DIFF_LINES Einträgen!"
            log_error "Erste Abweichungen:"
            diff "$MD5_LOCAL" "$MD5_REMOTE" | head -20
            do_rollback "MD5-Abweichung ($DIFF_LINES Einträge)"
        fi
    fi
fi

log_info "Schritt 3 abgeschlossen ✓"

# ---------------------------------------------------------------------------
# Schritt 4: drush cr + Bootstrap-Prüfung
# ---------------------------------------------------------------------------
log_step "Schritt 4: drush cache:rebuild + Bootstrap-Prüfung"

if dry_run; then
    log_info "[DRY-RUN] drush cr + drush status --fields=bootstrap auf dem Server"
else
    log_info "Führe drush cache:rebuild aus..."
    DRUSH_OUT=$(run_ssh "cd ~/web && ~/bin/php vendor/drush/drush/drush.php cache:rebuild 2>&1")
    DRUSH_EXIT=$?
    echo "$DRUSH_OUT"

    if [ "$DRUSH_EXIT" != "0" ]; then
        log_error "drush cr fehlgeschlagen (Exit-Code $DRUSH_EXIT)"
        do_rollback "drush cr fehlgeschlagen"
    fi

    log_info "Prüfe Bootstrap-Status..."
    BOOTSTRAP_OUT=$(run_ssh "cd ~/web && ~/bin/php vendor/drush/drush/drush.php status --fields=bootstrap 2>&1")
    echo "$BOOTSTRAP_OUT"

    if ! echo "$BOOTSTRAP_OUT" | grep -qi 'Successful'; then
        log_error "Drupal Bootstrap fehlgeschlagen (erwartet: 'Successful')"
        do_rollback "Drupal Bootstrap nicht erfolgreich"
    fi

    log_info "drush cr + Bootstrap-Prüfung erfolgreich ✓"
fi

# ---------------------------------------------------------------------------
# Schritt 5: Health-Probes für alle 3 Hubs
# ---------------------------------------------------------------------------
log_step "Schritt 5: Health-Probes für alle 3 Hubs"

# Health-Probe-Log initialisieren
echo "Health-Probe Report — $(date)" > "$HEALTH_LOG"
echo "Cookie-Jar: ${JAR_PATH:-<anonym>}" >> "$HEALTH_LOG"
echo "" >> "$HEALTH_LOG"

HEALTH_FAILURES=0
TOTAL_PROBES=0

for hub in "${HUBS[@]}"; do
    log_info "Prüfe Hub: $hub"

    # Pfade zum Prüfen: Hauptseite + statische Marker
    PROBE_PATHS=(
        "/de"         # Hauptseite (Content-Marker prüfen)
        "/llms.txt"   # LLM-Index
        "/robots.txt" # Robots
        "/sitemap.xml" # Sitemap
    )

    for path in "${PROBE_PATHS[@]}"; do
        TOTAL_PROBES=$((TOTAL_PROBES + 1))
        URL="https://${hub}${path}"

        HTTP_CODE=$(curl_probe "$URL" "$JAR_PATH")

        # Beta-Gate-Logik: 200 (mit Cookie) oder 403 (anonym) = OK
        if [ "$HTTP_CODE" = "200" ] || [ "$HTTP_CODE" = "403" ]; then
            STATUS="OK"
        else
            STATUS="FAIL"
            HEALTH_FAILURES=$((HEALTH_FAILURES + 1))
        fi

        # Für Hauptseite: Content-Marker prüfen (nur bei 200)
        CONTENT_CHECK="SKIPPED"
        if [ "$path" = "/de" ] && [ "$HTTP_CODE" = "200" ]; then
            BODY=$(curl_probe_body "$URL" "$JAR_PATH")
            if echo "$BODY" | grep -qi "$CONTENT_MARKER"; then
                CONTENT_CHECK="OK"
            else
                CONTENT_CHECK="FAIL (Marker '$CONTENT_MARKER' fehlt → White-Screen?)"
                if [ "$STATUS" = "OK" ]; then
                    HEALTH_FAILURES=$((HEALTH_FAILURES + 1))
                    STATUS="FAIL"
                fi
            fi
        fi

        printf "  %-25s HTTP %-3s  %-4s  Content: %s\n" \
            "$path" "$HTTP_CODE" "$STATUS" "$CONTENT_CHECK" | tee -a "$HEALTH_LOG"
    done
    echo "" | tee -a "$HEALTH_LOG"
done

# Zusammenfassung
echo "" | tee -a "$HEALTH_LOG"
echo "----------------------------------------" | tee -a "$HEALTH_LOG"
echo "Health-Probes: $((TOTAL_PROBES - HEALTH_FAILURES))/$TOTAL_PROBES bestanden" | tee -a "$HEALTH_LOG"

if [ "$HEALTH_FAILURES" -gt 0 ]; then
    log_error "$HEALTH_FAILURES Health-Probe(s) fehlgeschlagen!"
    cat "$HEALTH_LOG"
    do_rollback "Health-Probes fehlgeschlagen ($HEALTH_FAILURES/$TOTAL_PROBES)"
fi

log_info "Health-Probes: alle $TOTAL_PROBES bestanden ✓"
echo ""
log_info "Health-Report:"
cat "$HEALTH_LOG"

# ===========================================================================
# Abschluss
# ===========================================================================
log_step "Deployment erfolgreich abgeschlossen"

MD5_FINAL_COUNT="N/A"
if [ -f "$MD5_COUNT_FILE" ]; then
    MD5_FINAL_COUNT=$(cat "$MD5_COUNT_FILE")
fi

echo ""
echo "  ✓ Backup       : ~/$BACKUP_DIR"
echo "  ✓ rsync        : $SOURCE_DIR → $REMOTE:$DEPLOY_PATH"
echo "  ✓ MD5-Abgleich : $MD5_FINAL_COUNT Dateien identisch"
echo "  ✓ drush cr      : Bootstrap 'Successful'"
echo "  ✓ Health-Probes : $TOTAL_PROBES/$TOTAL_PROBES bestanden"
echo ""

if dry_run; then
    log_info "DRY_RUN abgeschlossen — keine Änderungen vorgenommen"
else
    log_info "DEPLOYMENT ERFOLGREICH — $(date '+%Y-%m-%d %H:%M:%S')"
fi

exit 0