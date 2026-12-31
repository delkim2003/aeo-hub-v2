#!/bin/bash
# =============================================================================
# DEAKTIVIERT (16.11.2026) — Rollback laeuft NUR noch ueber die Capistrano-Pipeline
# (deploy/deployer/deploy.php: rollback-Task mit PREVIOUS_RELEASE-Anker).
# Dieses Skript spielt per rsync --delete OHNE Deletion-Guard zurueck (Audit-Fund C3).
# Ausfuehrbar bleibt es NUR fuer die Simulator-Testsuite (SIM=1).
if [ "${SIM:-0}" != "1" ]; then
  echo "DEAKTIVIERT: prod-rollback.sh ist ersetzt durch die Capistrano-Pipeline." >&2
  echo "Rollback: 'dep rollback production -f deploy/deployer/deploy.php' bzw. deploy:failed-Auto-Rollback." >&2
  exit 1
fi
# ==============================================================================
# AEO Hub V2 — Production Rollback (World4You Shared Hosting)
#
# Stellt ein Backup wieder her (Dateien + DB) und prüft die Gesundheit.
# Aufruf: bash deploy/prod-rollback.sh <backup-ordner-auf-server>
#
# Voraussetzungen:
#   - DEPLOY_HOST, DEPLOY_USER, DEPLOY_PATH als Umgebungsvariablen
#   - Optional: JAR_PATH für authentifizierte Health-Probes
#   - SIM=1: lokaler Simulator-Modus (keine SSH-Aufrufe)
# =============================================================================
set -euo pipefail
# E1-F10 (Audit 25.10., geprueft): dieses Skript legt KEINE Temp-Dateien an (kein mktemp,
# keine /tmp-Schreibvorgaenge) — ein cleanup-Trap waere ein No-Op. Beim ersten zukuenftigen
# Temp-File-HIER ist ZUSAETZLICH 'trap cleanup EXIT' einzubauen.
# R01-k (Re-Audit Runde 2): Abbruch mitten im Restore muss erklaerbar enden — der
# rsync-Restore ist IDEMPOTENT und kann einfach erneut gestartet werden (prod-rollback.sh
# nochmals ausfuehren); kein atomarer Swap, da mv auf Shared Hosting die Site komplett
# waehrend des Restores offline legen wuerde.
trap 'log_error "Rollback durch Signal (TERM/INT/HUP) abgebrochen. KEIN halber Zustand-Fatal: prod-rollback.sh erneut ausfuehren (Restore ist idempotent)."; exit 4' SIGTERM SIGINT SIGHUP

# ---------------------------------------------------------------------------
# DRY_RUN-Modus
# ---------------------------------------------------------------------------
DRY_RUN="${DRY_RUN:-0}"

# ---------------------------------------------------------------------------
# SIM-Modus (parallel zu prod-deploy.sh)
# ---------------------------------------------------------------------------
SIM="${SIM:-0}"
SIM_PATH="${SIM_PATH:-/tmp/aeo-hub-sim}"
if [ "$SIM" = "1" ]; then
    : "${DEPLOY_PATH:=$SIM_PATH}"
    : "${DEPLOY_HOST:=sim-host}"
    : "${DEPLOY_USER:=sim-user}"
fi

# ---------------------------------------------------------------------------
# Konfiguration
# ---------------------------------------------------------------------------

DEPLOY_HOST="${DEPLOY_HOST:-}"
DEPLOY_USER="${DEPLOY_USER:-}"
DEPLOY_PATH="${DEPLOY_PATH:-}"
SSH_KEY_FILE="${SSH_KEY_FILE:-}"
JAR_PATH="${JAR_PATH:-}"

# SSH-Basisbefehl
# E1-F02 (Audit 25.10.): Array statt String (robust gegen Leerzeichen im Pfad).
SSH_BASE=(ssh)
if [ -n "$SSH_KEY_FILE" ] && [ -f "$SSH_KEY_FILE" ]; then
    SSH_BASE=(ssh -i "$SSH_KEY_FILE" -o IdentitiesOnly=yes)
fi
REMOTE="${DEPLOY_USER}@${DEPLOY_HOST}"
# Backup-Basis (Re-Audit Runde 2): PROD = ~ (eine Ebene ueber dem Deploy-Ziel),
# SIM = Geschwister-Verzeichnis ausserhalb des Ziel-Baums (Verzerrung behoben).
if [ "$SIM" = "1" ]; then
    BACKUP_BASE="${SIM_PATH}-backups"
    mkdir -p "$BACKUP_BASE"
else
    BACKUP_BASE='~'
fi

# Farben
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m'

log_info()  { echo -e "${GREEN}[INFO]${NC}  $*"; }
log_warn()  { echo -e "${YELLOW}[WARN]${NC}  $*"; }
log_error() { echo -e "${RED}[ERROR]${NC} $*"; }
log_step()  { echo -e "\n${BLUE}=== $* ===${NC}"; }

# shellcheck disable=SC2120 # Argumente sind optional (Log-Text)
dry_run() {
    if [ "$DRY_RUN" = "1" ]; then
        echo -e "  ${YELLOW}[DRY-RUN]${NC} $*"
        return 0
    fi
    return 1
}

run_ssh() {
    if [ "$SIM" = "1" ]; then
        # E1-F06 (Audit 25.10.): "$*" bildet EXAKT sshs Argumenten-Join ab — bewusst so.
        HOME="$SIM_PATH" bash -c "$*"
    else
        "${SSH_BASE[@]}" "$REMOTE" "$@"
    fi
}

# Health-Probes (gleiche Logik wie prod-deploy.sh)
HUBS=("www.watercraft-fishing.com" "tackle.watercraft-fishing.com" "boilies.watercraft-fishing.com")
CONTENT_MARKER="navbar"

curl_probe() {
    local url="$1"
    local jar="${2:-}"
    if [ -n "$jar" ] && [ -f "$jar" ]; then
        curl -s -o /dev/null -w '%{http_code}' -b "$jar" --max-time 10 "$url"
    else
        curl -s -o /dev/null -w '%{http_code}' --max-time 10 "$url"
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

# ---------------------------------------------------------------------------
# Validierung
# ---------------------------------------------------------------------------
BACKUP_DIR="${1:-}"

if [ -z "$BACKUP_DIR" ]; then
    log_error "Aufruf: $0 <backup-ordner-auf-server>"
    log_error "  Der Backup-Ordner liegt auf dem Server unter ~/backup_web_<timestamp>"
    exit 2
fi

if [ "$DRY_RUN" != "1" ] && [ "$SIM" != "1" ]; then
    [ -n "$DEPLOY_HOST" ] || { log_error "DEPLOY_HOST nicht gesetzt"; exit 2; }
    [ -n "$DEPLOY_USER" ] || { log_error "DEPLOY_USER nicht gesetzt"; exit 2; }
    [ -n "$DEPLOY_PATH" ] || { log_error "DEPLOY_PATH nicht gesetzt"; exit 2; }
fi

log_info "Rollback von Backup: $BACKUP_BASE/$BACKUP_DIR"
log_info "Zielpfad:            $DEPLOY_PATH"
log_info "DRY_RUN:             $DRY_RUN"
echo ""

# ---------------------------------------------------------------------------
# Schritt 1: Backup-Existenz prüfen
# ---------------------------------------------------------------------------
log_step "Schritt 1: Backup-Integrität prüfen"

if dry_run; then
    log_info "[DRY-RUN] Prüfe Existenz von $BACKUP_BASE/$BACKUP_DIR auf dem Server"
else
    if run_ssh "[ -d $BACKUP_BASE/$BACKUP_DIR/files ]"; then
        log_info "Backup-Verzeichnis gefunden: $BACKUP_BASE/$BACKUP_DIR"
        FILE_COUNT=$(run_ssh "find $BACKUP_BASE/$BACKUP_DIR/files -type f | wc -l" | tr -d ' ')
        log_info "Dateien im Backup: $FILE_COUNT"
    else
        log_error "Backup-Verzeichnis $BACKUP_BASE/$BACKUP_DIR existiert nicht oder enthält kein files/-Verzeichnis"
        exit 3
    fi

    if run_ssh "[ -f $BACKUP_BASE/$BACKUP_DIR/db_dump.sql ]"; then
        DB_SIZE=$(run_ssh "du -h $BACKUP_BASE/$BACKUP_DIR/db_dump.sql | cut -f1")
        log_info "DB-Dump gefunden: $BACKUP_BASE/$BACKUP_DIR/db_dump.sql ($DB_SIZE)"
    else
        log_warn "Kein DB-Dump im Backup — nur Dateien werden wiederhergestellt"
    fi
fi

# ---------------------------------------------------------------------------
# Schritt 2: Aktuellen Stand sichern (Rollback-vom-Rollback)
# ---------------------------------------------------------------------------
log_step "Schritt 2: Sicherheits-Backup des aktuellen Stands"

PRE_ROLLBACK_BACKUP="pre_rollback_$(date +%Y%m%d_%H%M%S)"

if dry_run; then
    log_info "[DRY-RUN] Sichere aktuellen Stand nach $BACKUP_BASE/$PRE_ROLLBACK_BACKUP"
else
    run_ssh "mkdir -p $BACKUP_BASE/$PRE_ROLLBACK_BACKUP" || log_warn "Konnte Pre-Rollback-Backup nicht anlegen"
    run_ssh "rsync -a $DEPLOY_PATH/ $BACKUP_BASE/$PRE_ROLLBACK_BACKUP/files/ 2>&1" || \
        log_warn "Pre-Rollback-Dateisicherung fehlgeschlagen — Rollback wird trotzdem fortgesetzt"
    log_info "Pre-Rollback-Backup: $BACKUP_BASE/$PRE_ROLLBACK_BACKUP"
fi

# ---------------------------------------------------------------------------
# Schritt 3: Dateien zurückspielen
# ---------------------------------------------------------------------------
log_step "Schritt 3: Dateien aus Backup wiederherstellen"

if dry_run; then
    log_info "[DRY-RUN] rsync $BACKUP_BASE/$BACKUP_DIR/files/ → $DEPLOY_PATH/"
else
    log_info "Stelle Dateien wieder her..."
    # R02 (Re-Audit Runde 2): pub/ ist deploy-seitig UNANTASTBAR (R2-Exclude, Guard,
    # T14) — der Rollback darf es genauso wenig per --delete anfassen. Sonst löscht
    # der Restore User-Uploads, die NACH dem Backup entstanden sind (Vorfall-Klasse
    # 25.10. — diesmal aus dem Rollback selbst). Symmetrie-Regel: kein Deploy-/
    # Rollback-Befehl beruehrt pub/ je.
    run_ssh "rsync -a --delete --exclude='watercrafthub/pub' $BACKUP_BASE/$BACKUP_DIR/files/ $DEPLOY_PATH/" || {
        log_error "Wiederherstellung der Dateien fehlgeschlagen!"
        exit 4
    }
    log_info "Dateien wiederhergestellt ✓"
fi

# ---------------------------------------------------------------------------
# Schritt 4: DB wiederherstellen — STANDARDMÄSSIG AUS (Policy seit 25.10.)
# ---------------------------------------------------------------------------
# Begründung (Re-Audit Runde 2, R05): Das G2-DB-Pendenz-Gate erzwingt, dass ein
# Deploy NUR bei KEINEN offenen DB-Updates laeuft — der Deploy aendert die DB
# also prinzipbedingt NIE. Ein DB-Restore hat damit keinen Nutzen (Schema hat
# sich nicht bewegt), revertiert aber LIVE-CONTENT aus dem Fenster zwischen
# Backup und Rollback (Shopify-Webhooks, Eintragungen) = Datenverlust.
# Ausnahme: ROLLBACK_DB=1 erzwingt den Restore bewusst (z.B. wenn ein Lauf mit
# deaktiviertem G2 DB-Aenderungen gemacht hat).
log_step "Schritt 4: Datenbank (Policy: uebersprungen — G2 garantiert DB-Unveraendert)"

if dry_run; then
    log_info "[DRY-RUN] DB-Restore nur bei ROLLBACK_DB=1"
elif [ "${ROLLBACK_DB:-0}" = "1" ]; then
    if run_ssh "[ -f $BACKUP_BASE/$BACKUP_DIR/db_dump.sql ]"; then
        log_info "ROLLBACK_DB=1: Spiele DB-Dump ein..."
        run_ssh "cd ~/web && ~/bin/php vendor/drush/drush/drush.php sql:query --file=$BACKUP_BASE/$BACKUP_DIR/db_dump.sql 2>&1" || {
            log_error "DB-Wiederherstellung fehlgeschlagen!"
            exit 4
        }
        log_info "DB wiederhergestellt ✓"
    else
        log_warn "ROLLBACK_DB=1, aber kein DB-Dump vorhanden — DB bleibt unveraendert"
    fi
else
    log_info "DB-Restore uebersprungen (G2-Invariant: Deploy aendert DB nie). Für erzwungenen Restore: ROLLBACK_DB=1"
fi

# ---------------------------------------------------------------------------
# Schritt 5: drush cr
# ---------------------------------------------------------------------------
log_step "Schritt 5: drush cache:rebuild"

if dry_run; then
    log_info "[DRY-RUN] drush cr auf dem Server"
else
    DRUSH_OUT=$(run_ssh "cd ~/web && ~/bin/php vendor/drush/drush/drush.php cache:rebuild 2>&1")
    DRUSH_EXIT=$?
    echo "$DRUSH_OUT"
    if [ "$DRUSH_EXIT" != "0" ]; then
        log_error "drush cr nach Rollback fehlgeschlagen!"
        exit 5
    fi
    log_info "drush cr erfolgreich ✓"
fi

# ---------------------------------------------------------------------------
# Schritt 6: Health-Probe
# ---------------------------------------------------------------------------
log_step "Schritt 6: Health-Probe nach Rollback"

HEALTH_FAILURES=0
TOTAL_PROBES=0

for hub in "${HUBS[@]}"; do
    log_info "Prüfe Hub: $hub"

    for path in "/de" "/llms.txt" "/robots.txt" "/sitemap.xml"; do
        TOTAL_PROBES=$((TOTAL_PROBES + 1))
        URL="https://${hub}${path}"
        HTTP_CODE=$(curl_probe "$URL" "$JAR_PATH")

        # Weiterleitungs-Hub tackle → schnuere: 3xx ist der erwartete Zustand, da das
        # Redirect-Ziel aus dem CI-Netz nicht sauber verfolgbar ist (23.10.2026).
        case "$hub" in
            tackle.*) EXPECT_OK=(200 301 302 403) ;;
            *)        EXPECT_OK=(200 403) ;;
        esac
        STATUS="FAIL"
        for _code in "${EXPECT_OK[@]}"; do
            [ "$HTTP_CODE" = "$_code" ] && STATUS="OK"
        done
        if [ "$STATUS" != "OK" ]; then
            HEALTH_FAILURES=$((HEALTH_FAILURES + 1))
        fi

        CONTENT_CHECK="SKIPPED"
        if [ "$path" = "/de" ] && [ "$HTTP_CODE" = "200" ]; then
            BODY=$(curl_probe_body "$URL" "$JAR_PATH")
            if grep -qi "$CONTENT_MARKER" <<<"$BODY"; then
                CONTENT_CHECK="OK"
            else
                CONTENT_CHECK="FAIL"
                HEALTH_FAILURES=$((HEALTH_FAILURES + 1))
                STATUS="FAIL"
            fi
        fi

        printf "  %-25s HTTP %-3s  %-4s  Content: %s\n" \
            "$path" "$HTTP_CODE" "$STATUS" "$CONTENT_CHECK"
    done
    echo ""
done

echo "Health-Probes nach Rollback: $((TOTAL_PROBES - HEALTH_FAILURES))/$TOTAL_PROBES bestanden"

if [ "$HEALTH_FAILURES" -gt 0 ]; then
    log_error "ACHTUNG: $HEALTH_FAILURES Health-Probe(s) nach Rollback fehlgeschlagen!"
    log_error "Backup möglicherweise defekt — manuelle Prüfung erforderlich!"
    exit 6
fi

# ---------------------------------------------------------------------------
# Abschluss
# ---------------------------------------------------------------------------
log_step "Rollback erfolgreich abgeschlossen"

echo ""
echo "  ✓ Backup wiederhergestellt : $BACKUP_BASE/$BACKUP_DIR"
echo "  ✓ Pre-Rollback-Sicherung   : $BACKUP_BASE/$PRE_ROLLBACK_BACKUP"
echo "  ✓ Health-Probes            : $TOTAL_PROBES/$TOTAL_PROBES bestanden"
echo ""

log_info "ROLLBACK ERFOLGREICH — $(date '+%Y-%m-%d %H:%M:%S')"
exit 0