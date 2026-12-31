#!/bin/bash
# =============================================================================
# DEAKTIVIERT (16.11.2026) — ersetzt durch deploy-releases.yml (Capistrano-Pipeline).
# Dieses Skript deployt per rsync IN PLACE ohne Wartungsmodus, ohne DB-Updates und
# ohne atomaren Release-Switch (Audit-Funde C1/C2/C13). Ausfuehrbar bleibt es NUR
# fuer die Simulator-Testsuite (SIM=1) — alles andere haert ab.
if [ "${SIM:-0}" != "1" ]; then
  echo "DEAKTIVIERT: prod-deploy.sh ist ersetzt durch deploy-releases.yml (Capistrano)." >&2
  echo "Echte Deploys laufen ueber 'gh workflow run deploy-releases.yml -f confirm=deploy'." >&2
  exit 1
fi
# ==============================================================================
# AEO Hub V2 — Production Deploy (World4You Shared Hosting)
#
# Führt ein gehärtetes Zwei-Transfer-Deployment durch:
#   1. Pre-Backup (Dateien + DB-Dump) + BACKUP-VERIFIKATION (Barriere 1)
#   2. DELETION-GUARD: Dry-Run-Analyse VOR jedem Transfer (Barriere 2)
#   3. MD5-Dateilisten VOR Transfers aus Dry-Runs generieren
#   4. rsync R1: Repo-Root OHNE web/ → ~/web/ (--delete mit Schutz-Excludes)
#   5. rsync R2: Repo web/ → ~/web/watercrafthub/ (--delete)
#   6. MD5-Abgleich lokal vs. remote (beide Listen)
#   7. drush cr + Bootstrap-Prüfung
#   8. Health-Probes aller 3 Hubs (Beta-Gate-403-Logik)
#   9. ERR-TRAP mit Auto-Rollback (Barriere 3)
#
# VORFALL 23.10.2026: rsync --delete löschte watercrafthub/ weil das Mapping
# Repo-Root → ~/web das Docroot nicht als separates Ziel kannte.
# DIESE VERSION HAT DREI SICHERHEITSBARRIEREN (siehe deploy/README.md).
# =============================================================================
set -euo pipefail

# ---------------------------------------------------------------------------
# Test/Safe-Modi
# ---------------------------------------------------------------------------
DRY_RUN="${DRY_RUN:-0}"
GUARD_TEST_MODE="${GUARD_TEST_MODE:-0}"
ERR_SIMULATE="${ERR_SIMULATE:-0}"

# ---------------------------------------------------------------------------
# SIM-Modus: Betrieb gegen lokalen Simulator-Baum statt echten Server
# SIM=1 aktiviert lokale Ausführung. SIM_PATH = Wurzel des Simulator-Baums.
# ---------------------------------------------------------------------------
SIM="${SIM:-0}"
SIM_PATH="${SIM_PATH:-/tmp/aeo-hub-sim}"

# RSYNC_TARGET: zentrale Variable für alle rsync/ssh-Ziele.
# Default: user@host:path (wie bisher). Bei SIM=1: lokaler Pfad.
# Explizit gesetzt überschreibt sie immer.
if [ -n "${RSYNC_TARGET:-}" ]; then
    :  # explizit gesetzt, unverändert übernehmen
elif [ "$SIM" = "1" ]; then
    RSYNC_TARGET="$SIM_PATH"
elif [ -n "${DEPLOY_HOST:-}" ] && [ -n "${DEPLOY_USER:-}" ] && [ -n "${DEPLOY_PATH:-}" ]; then
    RSYNC_TARGET="${DEPLOY_USER}@${DEPLOY_HOST}:${DEPLOY_PATH}"
else
    RSYNC_TARGET=""
fi

# Bei SIM=1: Pfade auf den lokalen Simulator umbiegen
if [ "$SIM" = "1" ]; then
    : "${DEPLOY_PATH:=$SIM_PATH}"
    : "${DEPLOY_HOST:=sim-host}"
    : "${DEPLOY_USER:=sim-user}"
fi

# ---------------------------------------------------------------------------
# Pfade und Konfiguration
# ---------------------------------------------------------------------------
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SOURCE_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
EXCLUDE_FILE="$SCRIPT_DIR/rsync-exclude.txt"
EXCLUDE_DOCROOT_FILE="$SCRIPT_DIR/rsync-exclude-docroot.txt"

# Secrets aus Umgebung — NIE in Logs ausgeben!
DEPLOY_HOST="${DEPLOY_HOST:-}"
DEPLOY_USER="${DEPLOY_USER:-}"
DEPLOY_PATH="${DEPLOY_PATH:-}"
SSH_KEY_FILE="${SSH_KEY_FILE:-}"

# Docroot-Pfad (abgeleitet von DEPLOY_PATH)
DOCROOT_PATH="${DEPLOY_PATH}/watercrafthub"

# Cookie-Jar für authentifizierte Health-Probes (optional)
JAR_PATH="${JAR_PATH:-}"

# Timestamp für Backup-Ordner
TIMESTAMP="$(date +%Y%m%d_%H%M%S)"
BACKUP_DIR="backup_web_${TIMESTAMP}"
# Backup-Basis (Re-Audit Runde 2): PROD = ~, also eine Ebene UEBER dem Deploy-Ziel
# ~/web. SIM: eigenes Geschwister-Verzeichnis AUSSERHALB des Ziel-Baums — die alte
# SIM-Verzerrung (Backups INSIDE des Ziels) liess --delete-Restores Junk nicht
# aufraeumen und verfaelschte Hash-Beweise (T8-Vorfall 25.10.).
if [ "$SIM" = "1" ]; then
    BACKUP_BASE="${SIM_PATH}-backups"
    mkdir -p "$BACKUP_BASE"
else
    BACKUP_BASE='~'
fi

# Temp-Dateien (werden via trap aufgeräumt)
TMPDIR="${TMPDIR:-/tmp}"
FILELIST_R1="${TMPDIR}/deploy_files_r1_$$.txt"
FILELIST_R2="${TMPDIR}/deploy_files_r2_$$.txt"
FILELIST_R1_REMOTE="${TMPDIR}/deploy_files_r1_remote_$$.txt"
FILELIST_R2_REMOTE="${TMPDIR}/deploy_files_r2_remote_$$.txt"
MD5_LOCAL_R1="${TMPDIR}/deploy_md5_local_r1_$$.txt"
MD5_REMOTE_R1="${TMPDIR}/deploy_md5_remote_r1_$$.txt"
MD5_LOCAL_R2="${TMPDIR}/deploy_md5_local_r2_$$.txt"
MD5_REMOTE_R2="${TMPDIR}/deploy_md5_remote_r2_$$.txt"
HEALTH_LOG="${TMPDIR}/deploy_health_$$.log"
GUARD_LOG="${TMPDIR}/deploy_guard_$$.log"
GUARD_TEST_R1="${SCRIPT_DIR}/guard-test-r1-dryrun.txt"

# SSH-Basisbefehl (optionale Identity-Datei)
# E1-F02 (Audit 25.10.): Arrays statt Strings — unquoted String-Worttrennung
# bricht bei Leerzeichen im Schluesselpfad; Arrays sind robust.
SSH_BASE=(ssh)
SCP_BASE=(scp)
if [ -n "$SSH_KEY_FILE" ] && [ -f "$SSH_KEY_FILE" ]; then
    SSH_BASE=(ssh -i "$SSH_KEY_FILE" -o IdentitiesOnly=yes)
    SCP_BASE=(scp -i "$SSH_KEY_FILE" -o IdentitiesOnly=yes)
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

# Rekursionsschutz für ERR-Trap → do_rollback
ROLLBACK_TRIGGERED=0

# DUMP-GATE: minimale Dump-Größe in Bytes (Task 2)
MIN_DUMP_BYTES="${MIN_DUMP_BYTES:-1024}"

# BACKUP-RETENTION: Anzahl zu behaltender Backups pro Typ (Task 4)
KEEP_BACKUPS="${KEEP_BACKUPS:-4}"
# E1-F12 (Audit 25.10.): numerische Validierung — nicht-numerische Werte wuerden den
# arithmetischen Retention-Vergleich mit einem Syntaxfehler abbrechen lassen.
[[ "$KEEP_BACKUPS" =~ ^[0-9]+$ ]] || { echo "FEHLER: KEEP_BACKUPS muss numerisch sein (war: $KEEP_BACKUPS)" >&2; exit 2; }

# Empfohlen: mindestens 1 valides Backup muss übrig bleiben
MIN_KEPT_VALID_BACKUPS="${MIN_KEPT_VALID_BACKUPS:-1}"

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
log_step()  {
    echo -e "\n${BLUE}╔══════════════════════════════════════════════════════════╗${NC}"
    echo -e "${BLUE}║${NC} ${GREEN}$*${NC}"
    echo -e "${BLUE}╚══════════════════════════════════════════════════════════╝${NC}"
}

# Trockenlauf-Prüfung (true bei DRY_RUN, GUARD_TEST_MODE oder ERR_SIMULATE)
# shellcheck disable=SC2120 # Argumente sind optional (Log-Text)
dry_run() {
    if [ "$DRY_RUN" = "1" ] || [ "${GUARD_TEST_MODE:-0}" = "1" ] || [ "${ERR_SIMULATE:-0}" = "1" ]; then
        echo -e "  ${YELLOW}[DRY-RUN]${NC} $*"
        return 0
    fi
    return 1
}

# Cleanup bei Script-Ende
cleanup() {
    local exit_code=$?
    rm -f "$FILELIST_R1" "$FILELIST_R2" \
          "$FILELIST_R1_REMOTE" "$FILELIST_R2_REMOTE" \
          "$MD5_LOCAL_R1" "$MD5_REMOTE_R1" \
          "$MD5_LOCAL_R2" "$MD5_REMOTE_R2" \
          "$HEALTH_LOG" "$GUARD_LOG" 2>/dev/null || true
    # Remote-Temp aufräumen
    if [ "$SIM" != "1" ] && [ "$DRY_RUN" != "1" ] && [ "${GUARD_TEST_MODE:-0}" != "1" ] && [ "${ERR_SIMULATE:-0}" != "1" ] && [ -n "${DEPLOY_HOST:-}" ] && [ -n "${DEPLOY_USER:-}" ]; then
        "${SSH_BASE[@]}" "$REMOTE" "rm -f /tmp/deploy_filelist_r1_$$.txt /tmp/deploy_filelist_r2_$$.txt" 2>/dev/null || true
    fi
    exit $exit_code
}
trap cleanup EXIT

# ---------------------------------------------------------------------------
# ERR-TRAP (Barriere 3): Auto-Rollback bei unerwarteten Fehlern
# ---------------------------------------------------------------------------
handle_err() {
    if [ "$ROLLBACK_TRIGGERED" = "0" ]; then
        ROLLBACK_TRIGGERED=1
        do_rollback "Unerwarteter Fehler/Signal (Trap, Zeile ${LINENO:-?})"
    fi
}
trap handle_err ERR
# E1-F04 (Audit 25.10.): Kill/Abbruch (SIGTERM/SIGINT/SIGHUP) waehrend des Deploys
# muss ROLLBACK ausloesen — sonst raeumt nur cleanup() auf und das Ziel bleibt
# halb deployt (rsync unterbrochen = inkonsistenter Zustand ohne Auto-Rollback).
trap 'handle_err' SIGTERM SIGINT SIGHUP

# Rollback auslösen
do_rollback() {
    # R01 (Re-Audit Runde 2, 25.10.): Rekursionsschutz SOFORT setzen — auch fuer
    # direkte Aufrufe (18 Stellen). Ohne das startet ein Signal/ERR WAEHREND eines
    # laufenden Rollbacks einen ZWEITEN parallelen Rollback (beide rsync --delete).
    ROLLBACK_TRIGGERED=1
    local reason="${1:-Unbekannter Fehler}"
    log_error "ROLLBACK ausgelöst: $reason"

    if [ "${ERR_SIMULATE:-0}" = "1" ]; then
        log_warn "[ERR_SIMULATE] do_rollback() wurde korrekt aufgerufen — Simulation erfolgreich"
        log_info "[ERR_SIMULATE] KEIN echtes Rollback — Ende mit Exit 1"
        exit 1
    fi

    if dry_run; then
        log_info "[DRY-RUN] Rollback würde '$BACKUP_DIR' zurückspielen"
        exit 1
    fi

    if [ -f "$SCRIPT_DIR/prod-rollback.sh" ]; then
        log_info "Führe prod-rollback.sh aus (Backup: $BACKUP_DIR)..."
        export DEPLOY_HOST DEPLOY_USER DEPLOY_PATH SSH_KEY_FILE JAR_PATH
        bash "$SCRIPT_DIR/prod-rollback.sh" "$BACKUP_DIR" || {
            log_error "ROLLBACK FEHLGESCHLAGEN! Manueller Eingriff erforderlich."
            exit 99
        }
    else
        log_error "prod-rollback.sh nicht gefunden — manuelles Rollback nötig!"
        log_error "Backup liegt auf dem Server unter: $BACKUP_BASE/$BACKUP_DIR"
    fi
    exit 1
}

# SSH-Kommando mit Fehlerbehandlung
run_ssh() {
    if [ "$SIM" = "1" ]; then
        # E1-F06 (Audit 25.10.): "$*" bildet EXAKT sshs Argumenten-Join ab (die Remote-Shell
        # sieht denselben String) — bewusst so; printf %q wuerde SIM untreuer zum Original.
        HOME="$SIM_PATH" bash -c "$*"
    else
        "${SSH_BASE[@]}" "$REMOTE" "$@"
    fi
}

# Verbindungstest mit Retry
test_connection() {
    if [ "$SIM" = "1" ]; then
        log_info "SIM-Modus: Verbindungstest übersprungen (lokale Ausführung)"
        return 0
    fi
    local max_retries="${1:-3}"
    local attempt=1
    while [ $attempt -le "$max_retries" ]; do
        log_info "Verbindungstest (Versuch $attempt/$max_retries)..."
        if "${SSH_BASE[@]}" -o ConnectTimeout=10 -o BatchMode=yes "$REMOTE" "echo OK" 2>/dev/null; then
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
        curl -s -L --max-redirs 5 -b "$jar" --max-time 10 "$url"
    else
        curl -s -L --max-redirs 5 --max-time 10 "$url"
    fi
}

# ---------------------------------------------------------------------------
# DELETION-GUARD (Barriere 2): Dry-Run vor jedem Transfer auf geschützte
# Löschungen prüfen. Blockt sofort, wenn protected paths betroffen sind.
# ---------------------------------------------------------------------------
# Geschützte Pfade — relativ zum jeweiligen Transfer-Ziel
# Hinweis: vendor/ ist composer-verwaltet und darf ersetzt werden (Integrität wird
# nach R1 per Post-Check erzwungen). Wasserzeichen der Plattform (www-/www94-Symlinks)
# und das echte Docroot sind UNANTASTBAR (Vorfall 23.10.2026).
# shellcheck disable=SC2034 # per Name an run_deletion_guard uebergeben
PROTECTED_PATHS_R1=(
    "watercrafthub"
    "web"
    "www"
    "www94.site181098.web02.robhost.net"
    "backups"
    ".ssh"
    "composer.json"
    "composer.lock"
    "imunify-antivirus"
    "stats"
)

# shellcheck disable=SC2034 # per Name an run_deletion_guard uebergeben
PROTECTED_PATHS_R2=(
    "../vendor"
    "../composer.json"
    "../.ssh"
    "../backups"
    "../web"
    "sites/default/.env"
    "sites/default/settings.php"
    "sites/default/services.yml"
    "pub"
)

run_deletion_guard() {
    local label="$1"          # "R1" oder "R2"
    local target_path="$2"    # Remote-Zielpfad
    local cmd_name="$3"         # NAME der Kommando-Array-Variable (E1-F05, kein eval)
    local -n dry_run_cmd="$cmd_name"
    local protected_paths_name="$4"  # Name des Protected-Arrays (PROTECTED_PATHS_R1[_idx])

    log_info "[GUARD $label] Starte Deletion-Guard für Ziel: $target_path"
    echo "Guard-Report $label — $(date)" > "$GUARD_LOG"
    echo "Ziel: $target_path" >> "$GUARD_LOG"
    echo "" >> "$GUARD_LOG"

    local dry_run_output
    local deletions_file="${TMPDIR}/deploy_guard_deletions_${label}_$$.txt"

    if [ "$GUARD_TEST_MODE" = "1" ] && [ "$label" = "R1" ]; then
        # GUARD_TEST_MODE: verwende gespeicherte Test-Datei
        if [ -f "$GUARD_TEST_R1" ]; then
            log_warn "[GUARD $label] TEST-MODE: lese Dry-Run aus $GUARD_TEST_R1"
            dry_run_output=$(cat "$GUARD_TEST_R1")
        else
            log_error "[GUARD $label] GUARD_TEST_MODE=1 aber $GUARD_TEST_R1 fehlt"
            exit 10
        fi
    elif [ "$GUARD_TEST_MODE" = "1" ] && [ "$label" = "R2" ]; then
        log_warn "[GUARD $label] TEST-MODE: simuliere leeren Dry-Run (keine Deletions)"
        dry_run_output=""
    elif [ "$DRY_RUN" = "1" ] && [ -z "${DEPLOY_HOST:-}" ]; then
        # DRY_RUN ohne Server-Zugang: Guard nur simulieren
        log_info "[GUARD $label] DRY_RUN ohne Server — Guard wird simuliert (passed)"
        echo "DRY_RUN ohne Server — Guard simuliert" >> "$GUARD_LOG"
        return 0
    else
        log_info "[GUARD $label] Führe rsync --dry-run aus..."
        dry_run_output=$("${dry_run_cmd[@]}" 2>/dev/null) || {
            log_error "[GUARD $label] rsync --dry-run fehlgeschlagen"
            exit 11
        }
    fi

    # Alle "deleting "-Zeilen extrahieren
    echo "$dry_run_output" | grep '^deleting ' > "$deletions_file" 2>/dev/null || true
    local total_deletions
    total_deletions=$(wc -l < "$deletions_file" 2>/dev/null | tr -d ' ' || echo "0")

    if [ "$total_deletions" -eq 0 ]; then
        log_info "[GUARD $label] Keine Löschungen im Dry-Run — Guard passed ✓"
        echo "Deletions: 0 (keine)" >> "$GUARD_LOG"
        rm -f "$deletions_file"
        return 0
    fi

    log_info "[GUARD $label] $total_deletions Löschungen im Dry-Run — prüfe gegen geschützte Pfade..."
    echo "Deletions total: $total_deletions" >> "$GUARD_LOG"

    local blocked=0
    local allowed=0
    local blocked_lines=""
    local allowed_lines=""

    # Zugriff auf das geschützte Array über indirekte Referenz
    local -n protected_ref="$protected_paths_name"

    while IFS= read -r line; do
        # line = "deleting path/relative/to/target"
        local rel_path="${line#deleting }"
        rel_path="${rel_path#/}"  # führenden Slash entfernen

        local is_blocked=0
        for protected in "${protected_ref[@]}"; do
            # Match: rel_path beginnt mit protected ODER rel_path == protected
            if [ "$rel_path" = "$protected" ] || [[ "$rel_path" == "$protected"/* ]]; then
                is_blocked=1
                break
            fi
        done

        if [ "$is_blocked" -eq 1 ]; then
            blocked=$((blocked + 1))
            blocked_lines+="  BLOCKED: $line"$'\n'
        else
            allowed=$((allowed + 1))
            allowed_lines+="  allowed: $line"$'\n'
        fi
    done < "$deletions_file"

    # Ergebnisse loggen
    {
        echo "Geschützte Pfade: ${protected_ref[*]}"
        echo ""
        echo "Erlaubte Löschungen: $allowed"
        echo "$allowed_lines"
        echo "Blockierte Löschungen: $blocked"
        echo "$blocked_lines"
    } >> "$GUARD_LOG"

    rm -f "$deletions_file"

    if [ "$blocked" -gt 0 ]; then
        log_error "╔══════════════════════════════════════════════════════════════╗"
        log_error "║  DELETION-GUARD $label BLOCKIERT!                                ║"
        log_error "║  $blocked Löschung(en) würden geschützte Pfade treffen.          ║"
        log_error "╚══════════════════════════════════════════════════════════════╝"
        echo ""
        echo "BLOCKIERTE Löschungen (Guard $label):"
        echo "$blocked_lines"
        echo ""
        echo "Vollständiger Guard-Report: $GUARD_LOG"
        cat "$GUARD_LOG"
        exit 12
    fi

    log_info "[GUARD $label] Alle $total_deletions Löschungen sind unkritisch — Guard passed ✓"
    echo "  → $total_deletions Löschungen, $blocked blockiert, $allowed erlaubt"
    return 0
}

# ---------------------------------------------------------------------------
# MD5-Dateiliste aus Dry-Run generieren (VOR dem Transfer)
# ---------------------------------------------------------------------------
generate_md5_list() {
    local label="$1"           # "R1" oder "R2"
    local source_dir="$2"      # Lokales Quellverzeichnis
    local cmd_name="$3"         # NAME der Kommando-Array-Variable (E1-F05, kein eval)
    local -n dry_run_cmd="$cmd_name"
    local output_file="$4"     # Wohin die Dateiliste schreiben

    log_info "[MD5 $label] Generiere Dateiliste aus Dry-Run..."

    if [ "$DRY_RUN" = "1" ] && [ -z "${DEPLOY_HOST:-}" ]; then
        log_info "[MD5 $label] DRY_RUN ohne Server — erzeuge Dateiliste lokal aus $source_dir"
        # Lokale Dateiliste erzeugen (find, dann durch rsync-Excludes filtern wäre komplex)
        # Für DRY_RUN: leere Liste, MD5 wird später übersprungen
        touch "$output_file"
        return 0
    fi

    local raw_output
    raw_output=$("${dry_run_cmd[@]}" 2>/dev/null) || {
        log_error "[MD5 $label] Dry-Run zur Dateilisten-Erzeugung fehlgeschlagen"
        return 1
    }

    # rsync -n mit --out-format='%n' gibt eine Datei pro Zeile.
    # Filter: keine Leerzeilen, keine Verzeichnisse (enden auf /), keine "deleting "-Zeilen
    echo "$raw_output" \
        | grep -v '^$' \
        | grep -v '^deleting ' \
        | grep -v '/$' \
        | grep -v '^sending incremental file list' \
        | grep -v '^sent ' \
        | grep -v '^total size' \
        | grep -v '^created directory' \
        | sort > "$output_file"

    local file_count
    file_count=$(wc -l < "$output_file" 2>/dev/null | tr -d ' ' || echo "0")

    log_info "[MD5 $label] $file_count Dateien für Abgleich identifiziert"
    return 0
}

# ---------------------------------------------------------------------------
# BACKUP-RETENTION (Task 4): Alte Backups aufräumen
# Behält die N neuesten pro Typ + jedes Verzeichnis mit KEEP-Datei.
# Nur nach erfolgreichem Backup. Löscht NICHTS wenn kein valides Backup übrig bliebe.
# ---------------------------------------------------------------------------
run_backup_retention() {
    log_info "BACKUP-RETENTION: Räume alte Backups auf (behalte $KEEP_BACKUPS pro Typ)..."

    # Backup-Wurzelverzeichnis: ~ im realen Modus, $SIM_PATH im SIM-Modus
    local backup_root
    if [ "$SIM" = "1" ]; then
        backup_root="$SIM_PATH-backups"
    else
        backup_root=$(run_ssh "echo ~" | tr -d '\r\n')
    fi

    # Listen-Funktion (SIM-aware)
    list_backup_dirs() {
        local pattern="$1"
        if [ "$SIM" = "1" ]; then
            find "$backup_root" -maxdepth 1 -type d -name "$pattern" 2>/dev/null | sort -r
        else
            run_ssh "find $BACKUP_BASE -maxdepth 1 -type d -name '$pattern' 2>/dev/null" | sort -r
        fi
    }

    # Lösch-Funktion (SIM-aware)
    remove_backup_dir() {
        local dir="$1"
        if [ "$SIM" = "1" ]; then
            log_info "  Lösche: $dir"
            rm -rf "$dir" || log_warn "  Konnte $dir nicht löschen"
        else
            log_info "  Lösche: $dir"
            run_ssh "rm -rf '$dir'" || log_warn "  Konnte $dir nicht löschen"
        fi
    }

    # Dump-Größen-Prüfung für einen Backup-Ordner
    has_valid_dump() {
        local dir="$1"
        local size
        if [ "$SIM" = "1" ]; then
            size=$(stat -c%s "$dir/db_dump.sql" 2>/dev/null || echo "0")
        else
            size=$(run_ssh "stat -c%s '$dir/db_dump.sql' 2>/dev/null || echo 0" | tr -d ' ')
        fi
        [ "${size:-0}" -ge "$MIN_DUMP_BYTES" ]
    }

    # R03 (Re-Audit Runde 2): 'gueltig' = wiederherstellbar. Seit dem Policy-DB-Restore
    # (Fix B) reicht files/watercrafthub fuer den Rollback-Restore; der Dump ist nur
    # fuer ROLLBACK_DB=1 noetig. So werden BEIDE Backup-Typen korrekt bewertet —
    # pre_rollback_* hat keinen Dump und war vorher strukturell immer 'ungueltig'.
    has_valid_backup() {
        local dir="$1"
        local fcount
        if [ "$SIM" = "1" ]; then
            fcount=$(find "$dir/files/watercrafthub" -type f 2>/dev/null | wc -l | tr -d ' ')
        else
            fcount=$(run_ssh "find '$dir/files/watercrafthub' -type f 2>/dev/null | wc -l" | tr -d ' ')
        fi
        if [ "${fcount:-0}" -ge "${BACKUP_VALID_MIN_FILES:-50}" ]; then
            return 0
        fi
        has_valid_dump "$dir"
    }

    local total_deleted=0
    local total_kept=0

    for pattern in "backup_web_*" "pre_rollback_*"; do
        log_info "BACKUP-RETENTION: Verarbeite $pattern..."

        # Alle passenden Verzeichnisse (neueste zuerst)
        local all_dirs
        all_dirs=$(list_backup_dirs "$pattern") || all_dirs=""

        if [ -z "$all_dirs" ]; then
            log_info "  Keine $pattern Verzeichnisse gefunden"
            continue
        fi

        local dir_array=()
        while IFS= read -r d; do
            [ -n "$d" ] && dir_array+=("$d")
        done <<< "$all_dirs"

        local total_count=${#dir_array[@]}
        log_info "  $total_count Verzeichnisse gefunden"

        # Durchlaufen: KEEP-Markierungen und die N neuesten sammeln
        local keep_count=0
        local -a to_keep=()
        local -a to_delete=()

        for dir in "${dir_array[@]}"; do
            local has_keep=0
            if [ "$SIM" = "1" ]; then
                [ -f "$dir/KEEP" ] && has_keep=1
            else
                run_ssh "test -f '$dir/KEEP'" 2>/dev/null && has_keep=1
            fi

            if [ "$has_keep" = "1" ]; then
                to_keep+=("$dir")
                keep_count=$((keep_count + 1))
                log_info "  KEEP  $dir (KEEP-Datei)"
            elif [ "${#to_keep[@]}" -lt "$KEEP_BACKUPS" ]; then
                to_keep+=("$dir")
                log_info "  KEEP  $dir (neueste $(( ${#to_keep[@]} - keep_count + 1 ))/$KEEP_BACKUPS)"
            else
                to_delete+=("$dir")
            fi
        done

        # Verifikation: mindestens 1 wiederherstellbares Backup muss übrig bleiben
        local valid_kept=0
        for dir in "${to_keep[@]}"; do
            if has_valid_backup "$dir"; then
                valid_kept=$((valid_kept + 1))
            fi
        done

        if [ "$valid_kept" -lt "$MIN_KEPT_VALID_BACKUPS" ]; then
            log_warn "BACKUP-RETENTION: Nur $valid_kept valide Backups würden übrig bleiben (< $MIN_KEPT_VALID_BACKUPS)"
            log_warn "BACKUP-RETENTION: Überspringe Löschung für $pattern (Sicherheits-Barriere)"
            continue
        fi

        # Löschen
        for dir in "${to_delete[@]}"; do
            remove_backup_dir "$dir"
            total_deleted=$((total_deleted + 1))
        done
        total_kept=$((total_kept + ${#to_keep[@]}))
    done

    log_info "BACKUP-RETENTION abgeschlossen: $total_kept behalten, $total_deleted gelöscht ✓"
}

# ===========================================================================
# Hauptablauf
# ===========================================================================

echo ""
log_info "=============================================="
log_info "  AEO Hub V2 — Production Deploy (GEHÄRTET)"
log_info "  $(date '+%Y-%m-%d %H:%M:%S')"
log_info "  DRY_RUN=$DRY_RUN"
log_info "  GUARD_TEST_MODE=$GUARD_TEST_MODE"
log_info "  ERR_SIMULATE=$ERR_SIMULATE"
log_info "  SIM=$SIM"
log_info "  RSYNC_TARGET=${RSYNC_TARGET:-<default>}"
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

if [ ! -f "$EXCLUDE_DOCROOT_FILE" ]; then
    log_error "rsync-exclude-docroot.txt nicht gefunden: $EXCLUDE_DOCROOT_FILE"
    exit 2
fi

if [ ! -d "$SOURCE_DIR" ]; then
    log_error "Quellverzeichnis nicht gefunden: $SOURCE_DIR"
    exit 2
fi

if [ ! -d "$SOURCE_DIR/web" ]; then
    log_error "web/-Verzeichnis nicht gefunden unter $SOURCE_DIR"
    exit 2
fi

if [ "$DRY_RUN" != "1" ] && [ "$GUARD_TEST_MODE" != "1" ] && [ "$ERR_SIMULATE" != "1" ] && [ "$SIM" != "1" ]; then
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

log_info "Quellverzeichnis  : $SOURCE_DIR"
log_info "Zielserver        : ${DEPLOY_HOST:-<DRY_RUN>}"
log_info "Composer-Root     : ${DEPLOY_PATH:-<DRY_RUN>}"
log_info "Docroot           : ${DOCROOT_PATH:-<DRY_RUN>}"
log_info "Backup-Ordner     : $BACKUP_BASE/$BACKUP_DIR"
log_info "Cookie-Jar        : ${JAR_PATH:-<keiner (anonyme Probes)>}"
echo ""

# =========================================================================
# G2 DB-Pendenz-Gate (Pre-Flight VOR dem ersten Transfer)
# Prüft via drush updatedb:status ob offene DB-Updates existieren.
# SIM_UPDB_PENDING=1 (Default aus) simuliert offene Updates im SIM-Modus.
# =========================================================================
SIM_UPDB_PENDING="${SIM_UPDB_PENDING:-0}"
log_step "G2 DB-Pendenz-Gate: Prüfe offene DB-Updates"

UPDB_OUTPUT=$(run_ssh "cd ~/web && ~/bin/php vendor/drush/drush/drush.php updatedb:status 2>&1" || true)
echo "$UPDB_OUTPUT"

if ! grep -qi 'No database updates required' <<<"$UPDB_OUTPUT"; then
    log_error "╔══════════════════════════════════════════════════════════════╗"
    log_error "║  G2 DB-PENDENZ-GATE: Offene DB-Updates!                     ║"
    log_error "║  Offene DB-Updates müssen VOR dem Deploy einzeln erledigt   ║"
    log_error "║  werden. Breche ab.                                         ║"
    log_error "╚══════════════════════════════════════════════════════════════╝"
    exit 13
fi
log_info "G2 DB-Pendenz-Gate: Keine offenen Updates ✓"

# ---------------------------------------------------------------------------
# Schritt 1: Pre-Backup auf dem Server + Backup-Verifikation (Barriere 1)
# ---------------------------------------------------------------------------
log_step "Schritt 1: Pre-Backup auf dem Server"

if dry_run; then
    log_info "[DRY-RUN] Backup würde nach $BACKUP_BASE/$BACKUP_DIR angelegt"
else
    if [ "$ERR_SIMULATE" = "1" ]; then
        log_info "[ERR_SIMULATE] Backup-Schritt wird übersprungen"
    else
        # Backup-Verzeichnis anlegen
        log_info "Lege Backup-Verzeichnis an: $BACKUP_BASE/$BACKUP_DIR"
        run_ssh "mkdir -p $BACKUP_BASE/$BACKUP_DIR/files" || {
            log_error "Konnte Backup-Verzeichnis nicht anlegen"
            exit 3
        }

        # Dateien vom aktuellen Deployment-Stand sichern
        log_info "Sichere Dateien von $DEPLOY_PATH → $BACKUP_BASE/$BACKUP_DIR/files/"
        run_ssh "rsync -a $DEPLOY_PATH/ $BACKUP_BASE/$BACKUP_DIR/files/" || {
            log_error "Datei-Backup fehlgeschlagen"
            exit 3
        }
        log_info "Datei-Backup abgeschlossen"

        # DB-Dump via drush sql:dump
        log_info "Erstelle DB-Dump via drush sql:dump..."
        DB_DUMP_OK=0
        if [ "$SIM" = "1" ]; then
            # SIM: kein drush vorhanden — Stub-Dump erzeugen (Test des DUMP-GATEs
            # braucht eine füllige Datei). SIM_DUMP_BAD=1 erzwingt 0 Bytes (T8).
            if [ "${SIM_DUMP_BAD:-0}" = "1" ]; then
                run_ssh ": > $BACKUP_BASE/$BACKUP_DIR/db_dump.sql"
                log_warn "SIM: 0-Byte-Stub-Dump erzeugt (SIM_DUMP_BAD=1 — für T8)"
            else
                run_ssh "head -c 4096 /dev/zero > $BACKUP_BASE/$BACKUP_DIR/db_dump.sql"
                log_info "SIM: Stub-Dump erzeugt (4096 Bytes)"
            fi
            DB_DUMP_OK=1
        elif run_ssh "cd ~/web && ~/bin/php vendor/drush/drush/drush.php sql:dump --result-file=$BACKUP_BASE/$BACKUP_DIR/db_dump.sql 2>&1"; then
            log_info "DB-Dump erfolgreich: $BACKUP_BASE/$BACKUP_DIR/db_dump.sql"
            # shellcheck disable=SC2034 # reiner Zustandsmarker, derzeit nicht ausgewertet
            DB_DUMP_OK=1
        else
            log_warn "drush sql:dump fehlgeschlagen"
            log_warn "→ DB-Dump NICHT verfügbar — Rollback stellt nur Dateien wieder her"
        fi

        # -------------------------------------------------------------------
        # DUMP-GATE: Dump muss existieren und Mindestgröße haben (Task 2)
        # Abbruch VOR Transfers, wenn Dump fehlt/leer/zu klein.
        # -------------------------------------------------------------------
        log_info "DUMP-GATE: Prüfe DB-Dump $BACKUP_BASE/$BACKUP_DIR/db_dump.sql..."
        DUMP_SIZE=$(run_ssh "stat -c%s $BACKUP_BASE/$BACKUP_DIR/db_dump.sql 2>/dev/null || echo 0" | tr -d ' ')
        if [ "${DUMP_SIZE:-0}" -lt "$MIN_DUMP_BYTES" ]; then
            log_error "╔══════════════════════════════════════════════════════════════╗"
            log_error "║  DUMP-GATE FEHLGESCHLAGEN!                                   ║"
            log_error "║  $BACKUP_BASE/$BACKUP_DIR/db_dump.sql ist ${DUMP_SIZE} Bytes            ║"
            log_error "║  Minimum: ${MIN_DUMP_BYTES} Bytes                            ║"
            log_error "╚══════════════════════════════════════════════════════════════╝"
            do_rollback "DB-Dump zu klein oder fehlt (${DUMP_SIZE} < ${MIN_DUMP_BYTES} Bytes)"
        fi
        log_info "DUMP-GATE passed: ${DUMP_SIZE} Bytes ✓"

        # -------------------------------------------------------------------
        # BACKUP-VERIFIKATION (Barriere 1): Docroot muss im Backup sein
        # -------------------------------------------------------------------
        log_info "Verifiziere Backup-Integrität..."

        if ! run_ssh "[ -d $BACKUP_BASE/$BACKUP_DIR/files/watercrafthub ]"; then
            log_error "╔══════════════════════════════════════════════════════════════╗"
            log_error "║  BACKUP-VERIFIKATION FEHLGESCHLAGEN!                         ║"
            log_error "║  watercrafthub/ fehlt im Backup — Abbruch!                   ║"
            log_error "╚══════════════════════════════════════════════════════════════╝"
            exit 3
        fi

        backup_file_count=$(run_ssh "find $BACKUP_BASE/$BACKUP_DIR/files/watercrafthub -type f | wc -l" | tr -d ' ')
        BACKUP_MIN_FILES="${BACKUP_MIN_FILES:-1000}"
        if [ "${backup_file_count:-0}" -lt "$BACKUP_MIN_FILES" ]; then
            log_error "╔══════════════════════════════════════════════════════════════════╗"
            log_error "║  BACKUP-VERIFIKATION FEHLGESCHLAGEN!                             ║"
            log_error "║  watercrafthub/ hat nur $backup_file_count Dateien (< $BACKUP_MIN_FILES) — Abbruch! ║"
            log_error "╚══════════════════════════════════════════════════════════════════╝"
            exit 3
        fi

        log_info "Backup-Verifikation: watercrafthub/ mit $backup_file_count Dateien ✓"

        # Backup-Größe anzeigen
        run_ssh "du -sh $BACKUP_BASE/$BACKUP_DIR" || true
    fi
fi

log_info "Schritt 1 abgeschlossen ✓"

# ---------------------------------------------------------------------------
# ERR_SIMULATE Checkpoint (nach Backup, vor Transfers)
# ---------------------------------------------------------------------------
if [ "${ERR_SIMULATE:-0}" = "1" ]; then
    log_step "ERR_SIMULATE: Löse simulierten Fehler aus"
    log_warn "[ERR_SIMULATE] Führe 'false' aus um ERR-Trap zu testen..."
    # Das false triggert handle_err → do_rollback → ERR_SIMULATE-Check → exit 1
    false
fi

# ---------------------------------------------------------------------------
# Schritt 2: DELETION-GUARD (Barriere 2) — VOR jedem Transfer
# ---------------------------------------------------------------------------
log_step "Schritt 2: DELETION-GUARD (Dry-Run-Analyse VOR Transfers)"

# --- R1 Guard ---
# E1-F05 (Audit 25.10.): Arrays statt eval-faehiger Kommando-Strings — kein Shell-eval
# mehr noetig; Pfade mit Sonderzeichen koennen das Kommando nicht mehr sprengen.
# shellcheck disable=SC2034 # per Nameref (local -n) gelesen
R1_DRY_CMD=(rsync -avn --delete
    --exclude=web
    --exclude=watercrafthub
    --exclude-from="$EXCLUDE_FILE"
    --out-format=%n
    "$SOURCE_DIR/"
    "${RSYNC_TARGET}/")

run_deletion_guard "R1" "$DEPLOY_PATH" R1_DRY_CMD "PROTECTED_PATHS_R1"

# --- R2 Guard ---
# shellcheck disable=SC2034 # per Nameref (local -n) gelesen
R2_DRY_CMD=(rsync -avn --delete
    --exclude-from="$EXCLUDE_DOCROOT_FILE"
    --out-format=%n
    "$SOURCE_DIR/web/"
    "${RSYNC_TARGET}/watercrafthub/")

run_deletion_guard "R2" "$DOCROOT_PATH" R2_DRY_CMD "PROTECTED_PATHS_R2"

log_info "Schritt 2 abgeschlossen (Guard passed) ✓"

# ---------------------------------------------------------------------------
# Schritt 3: MD5-Dateilisten VOR den Transfers aus Dry-Runs generieren
# ---------------------------------------------------------------------------
log_step "Schritt 3: MD5-Dateilisten (aus Dry-Runs, VOR Transfers)"

MD5_R1_SKIP=0
MD5_R2_SKIP=0

# R1: Dry-Run für Dateiliste (Repo-Root → ~/web, selbe Excludes wie R1-Transfer)
# shellcheck disable=SC2034 # per Nameref (local -n) gelesen
R1_LIST_DRY_CMD=(rsync -avn
    --exclude=web
    --exclude=watercrafthub
    --exclude-from="$EXCLUDE_FILE"
    --out-format=%n
    "$SOURCE_DIR/"
    "${RSYNC_TARGET}/")

generate_md5_list "R1" "$SOURCE_DIR" R1_LIST_DRY_CMD "$FILELIST_R1" "$DEPLOY_PATH" || {
    log_warn "[MD5 R1] Konnte Dateiliste nicht generieren — überspringe R1-MD5-Abgleich"
    MD5_R1_SKIP=1
}

R1_FILE_COUNT=$(wc -l < "$FILELIST_R1" 2>/dev/null | tr -d ' ' || echo "0")
log_info "[MD5 R1] $R1_FILE_COUNT Dateien in R1-Liste"

# R2: Dry-Run für Dateiliste (Repo web/ → ~/web/watercrafthub)
# shellcheck disable=SC2034 # per Nameref (local -n) gelesen
R2_LIST_DRY_CMD=(rsync -avn
    --exclude-from="$EXCLUDE_DOCROOT_FILE"
    --out-format=%n
    "$SOURCE_DIR/web/"
    "${RSYNC_TARGET}/watercrafthub/")

generate_md5_list "R2" "$SOURCE_DIR/web" R2_LIST_DRY_CMD "$FILELIST_R2" "$DOCROOT_PATH" || {
    log_warn "[MD5 R2] Konnte Dateiliste nicht generieren — überspringe R2-MD5-Abgleich"
    MD5_R2_SKIP=1
}

R2_FILE_COUNT=$(wc -l < "$FILELIST_R2" 2>/dev/null | tr -d ' ' || echo "0")
log_info "[MD5 R2] $R2_FILE_COUNT Dateien in R2-Liste"

log_info "Schritt 3 abgeschlossen ✓"

# ---------------------------------------------------------------------------
# Schritt 4: rsync R1 — Repo-Root → ~/web (OHNE web/, watercrafthub/)
# ---------------------------------------------------------------------------
log_step "Schritt 4: rsync R1 (Repo-Root → Composer-Root)"

if dry_run; then
    log_info "[DRY-RUN] rsync R1: $SOURCE_DIR/ → ${RSYNC_TARGET}/"
    log_info "[DRY-RUN]   Excludes: web/, watercrafthub/, + rsync-exclude.txt"
else
    if [ "$ERR_SIMULATE" = "1" ]; then
        log_info "[ERR_SIMULATE] rsync R1 wird übersprungen"
    else
        log_info "Starte rsync R1..."
        rsync -avz \
            --exclude='web' \
            --exclude='watercrafthub' \
            --exclude-from="$EXCLUDE_FILE" \
            --timeout=300 \
            --partial \
            --delete \
            "$SOURCE_DIR/" \
            "${RSYNC_TARGET}/"

        RSYNC_EXIT=$?
        if [ "$RSYNC_EXIT" != "0" ]; then
            log_error "rsync R1 fehlgeschlagen mit Exit-Code $RSYNC_EXIT"
            do_rollback "rsync R1 fehlgeschlagen (Exit-Code $RSYNC_EXIT)"
        fi
        log_info "rsync R1 erfolgreich abgeschlossen ✓"
    fi
fi

# Nachweis-Pflicht nach R1: vendor/ muss funktionsfähig sein (Ersatz für die
# gelockerte Lösch-Sperre — vendor darf ersetzt werden, aber nie unvollständig sein).
if ! dry_run; then
    vendor_count=$(run_ssh "test -f $DEPLOY_PATH/vendor/autoload.php && find $DEPLOY_PATH/vendor -type f | wc -l || echo 0" | tr -d ' ')
    if [ "${vendor_count:-0}" -lt 500 ]; then
        do_rollback "vendor/ nach R1 unvollständig (${vendor_count:-0} Dateien, autoload.php fehlt?)"
    fi
    log_info "vendor-Integrität nach R1: ${vendor_count} Dateien + autoload.php ✓"
fi

# ---------------------------------------------------------------------------
# G3 Upload-Integrität: pub/ Dateizahl VOR R2-Transfer zählen
# (ohne volatile Dirs: css, js, styles, translations, languages, php/twig —
#  php/twig = Twig-Compiled-Cache, wird bei jedem drush cr regeneriert und
#  verfaelschte sonst die Zahl zwischen Laeufen, Forensik 25.10.)
# ---------------------------------------------------------------------------
if ! dry_run; then
    PUB_PRE=$(run_ssh "find $DOCROOT_PATH/pub -type f \
        -not -path '*/css/*' \
        -not -path '*/js/*' \
        -not -path '*/styles/*' \
        -not -path '*/translations/*' \
        -not -path '*/languages/*' \
        -not -path '*/php/twig/*' \
        2>/dev/null | wc -l" | tr -d ' ')
    PUB_PRE="${PUB_PRE:-0}"
    log_info "G3 Upload-Integrität: pub/ Dateien vor R2 = $PUB_PRE"

    # Assert pub/ existiert am Ziel
    if ! run_ssh "test -d $DOCROOT_PATH/pub"; then
        log_error "G3 Upload-Integrität: pub/ existiert NICHT am Ziel!"
        do_rollback "G3: pub/ fehlt am Ziel vor R2-Transfer"
    fi
    log_info "G3: pub/ existiert am Ziel ✓"
fi

# ---------------------------------------------------------------------------
# Schritt 5: rsync R2 — Repo web/ → ~/web/watercrafthub/
# ---------------------------------------------------------------------------
log_step "Schritt 5: rsync R2 (Repo web/ → Docroot)"

if dry_run; then
    log_info "[DRY-RUN] rsync R2: $SOURCE_DIR/web/ → ${RSYNC_TARGET}/watercrafthub/"
    log_info "[DRY-RUN]   Excludes: rsync-exclude-docroot.txt"
else
    if [ "$ERR_SIMULATE" = "1" ]; then
        log_info "[ERR_SIMULATE] rsync R2 wird übersprungen"
    else
        log_info "Starte rsync R2..."
        rsync -avz \
            --exclude-from="$EXCLUDE_DOCROOT_FILE" \
            --timeout=300 \
            --partial \
            --delete \
            "$SOURCE_DIR/web/" \
            "${RSYNC_TARGET}/watercrafthub/"

        RSYNC_EXIT=$?
        if [ "$RSYNC_EXIT" != "0" ]; then
            log_error "rsync R2 fehlgeschlagen mit Exit-Code $RSYNC_EXIT"
            do_rollback "rsync R2 fehlgeschlagen (Exit-Code $RSYNC_EXIT)"
        fi
        log_info "rsync R2 erfolgreich abgeschlossen ✓"
    fi
fi

# ---------------------------------------------------------------------------
# G3 Upload-Integrität: pub/ Dateizahl NACH R2-Transfer zählen + vergleichen
# ---------------------------------------------------------------------------
if ! dry_run; then
    PUB_POST=$(run_ssh "find $DOCROOT_PATH/pub -type f \
        -not -path '*/css/*' \
        -not -path '*/js/*' \
        -not -path '*/styles/*' \
        -not -path '*/translations/*' \
        -not -path '*/languages/*' \
        -not -path '*/php/twig/*' \
        2>/dev/null | wc -l" | tr -d ' ')
    PUB_POST="${PUB_POST:-0}"
    log_info "G3 Upload-Integrität: pub/ Dateien nach R2 = $PUB_POST"

    # SIM_PUB_COUNT_MISMATCH=1 simuliert eine gesunkene pub/-Zahl
    if [ "${SIM_PUB_COUNT_MISMATCH:-0}" = "1" ]; then
        PUB_POST=$((PUB_PRE - 50))
        log_warn "G3 SIM: SIM_PUB_COUNT_MISMATCH=1 — simuliere gesunkene pub/-Zahl ($PUB_POST < $PUB_PRE)"
    fi

    if [ "$PUB_POST" -lt "$PUB_PRE" ]; then
        log_error "╔══════════════════════════════════════════════════════════════╗"
        log_error "║  G3 UPLOAD-INTEGRITÄT FEHLGESCHLAGEN!                       ║"
        log_error "║  pub/ Dateien vor R2: $PUB_PRE, nach R2: $PUB_POST          ║"
        log_error "╚══════════════════════════════════════════════════════════════╝"
        do_rollback "G3: pub/ Dateizahl gesunken (pre=$PUB_PRE, post=$PUB_POST)"
    fi
    log_info "G3 Upload-Integrität passed: $PUB_PRE → $PUB_POST ✓"
fi

# ---------------------------------------------------------------------------
# Schritt 6: MD5-Verifikation (nach beiden Transfers)
# ---------------------------------------------------------------------------
log_step "Schritt 6: MD5-Verifikation (lokal vs. remote)"

run_md5_verify() {
    local label="$1"
    local filelist="$2"
    local local_base="$3"
    local remote_target="$4"
    local skip_flag="$5"

    if [ "$skip_flag" = "1" ]; then
        log_warn "[MD5 $label] Übersprungen (keine Dateiliste)"
        return 0
    fi

    local file_count
    file_count=$(wc -l < "$filelist" 2>/dev/null | tr -d ' ' || echo "0")

    if [ "$file_count" -eq 0 ]; then
        log_info "[MD5 $label] 0 Dateien — überspringe Abgleich"
        return 0
    fi

    log_info "[MD5 $label] $file_count Dateien — berechne Hashes..."

    # Lokale MD5-Summen
    local local_md5_file="${TMPDIR}/deploy_md5_local_${label}_$$.txt"
    local remote_md5_file="${TMPDIR}/deploy_md5_remote_${label}_$$.txt"
    local remote_filelist="/tmp/deploy_filelist_${label}_$$.txt"

    # xargs mit Fehlerbehandlung: getesteter Kontext (||), damit kein set -e-Kill erfolgt
    # E1-F08 (Audit 25.10.): fehlendes Basisverzeichnis frueh und KORREKT melden —
    # frueher verschluckte der Subshell-Exit den cd-Fehler als 'xargs fehlgeschlagen'.
    if [ ! -d "$local_base" ]; then
        log_error "[MD5 $label] Basisverzeichnis $local_base existiert nicht (kein xargs-, sondern cd-Fehler)"
        do_rollback "MD5 $label: lokales Basisverzeichnis fehlt"
    fi
    local xargs_exit=0
    (cd "$local_base" && xargs -d'\n' -a "$filelist" md5sum 2>/dev/null | sort) > "$local_md5_file" || xargs_exit=$?
    if [ "$xargs_exit" != "0" ]; then
        log_error "[MD5 $label] xargs (lokal) fehlgeschlagen mit Exit-Code $xargs_exit"
        do_rollback "MD5 $label: lokale Hash-Berechnung fehlgeschlagen"
    fi

    local local_count
    local_count=$(wc -l < "$local_md5_file" 2>/dev/null | tr -d ' ' || echo "0")

    # Remote MD5-Summen
    if [ "$SIM" = "1" ]; then
        # SIM: Ziel ist lokal — kopiere Dateiliste und führe lokal aus
        cp "$filelist" "$remote_filelist" || {
            log_error "[MD5 $label] Konnte Dateiliste nicht kopieren (SIM)"
            do_rollback "MD5 $label: lokale Dateilisten-Kopie fehlgeschlagen (SIM)"
        }
        local remote_xargs_exit=0
        (cd "$remote_target" && xargs -d'\n' -a "$remote_filelist" md5sum 2>/dev/null | sort) > "$remote_md5_file" || remote_xargs_exit=$?
        rm -f "$remote_filelist" 2>/dev/null || true
    else
        "${SCP_BASE[@]}" "$filelist" "$REMOTE:$remote_filelist" || {
            log_error "[MD5 $label] Konnte Dateiliste nicht auf Server kopieren"
            do_rollback "MD5 $label: SCP der Dateiliste fehlgeschlagen"
        }
        local remote_xargs_exit=0
        "${SSH_BASE[@]}" "$REMOTE" "cd '$remote_target' && xargs -d'\n' -a '$remote_filelist' md5sum 2>/dev/null | sort" > "$remote_md5_file" || remote_xargs_exit=$?
        "${SSH_BASE[@]}" "$REMOTE" "rm -f '$remote_filelist'" 2>/dev/null || true
    fi

    if [ "$remote_xargs_exit" != "0" ]; then
        log_error "[MD5 $label] xargs (remote) fehlgeschlagen mit Exit-Code $remote_xargs_exit"
        do_rollback "MD5 $label: remote Hash-Berechnung fehlgeschlagen"
    fi

    local remote_count
    remote_count=$(wc -l < "$remote_md5_file" 2>/dev/null | tr -d ' ' || echo "0")

    log_info "[MD5 $label] Lokal: $local_count | Remote: $remote_count"

    # Zeilenanzahl prüfen
    if [ "$local_count" != "$remote_count" ]; then
        log_error "[MD5 $label] Hash-Anzahl unterschiedlich: lokal=$local_count remote=$remote_count"
        do_rollback "MD5 $label: Anzahl weicht ab"
    fi

    # Diff prüfen
    if diff -q "$local_md5_file" "$remote_md5_file" > /dev/null 2>&1; then
        log_info "[MD5 $label] ALLE $file_count Dateien identisch ✓"
    else
        local diff_lines
        diff_lines=$(diff "$local_md5_file" "$remote_md5_file" | grep '^[<>]' | wc -l | tr -d ' ')
        log_error "[MD5 $label] MD5-Abweichung bei $diff_lines Einträgen!"
        log_error "[MD5 $label] Erste Abweichungen:"
        diff "$local_md5_file" "$remote_md5_file" | head -20
        do_rollback "MD5 $label: $diff_lines Einträge abweichend"
    fi

    rm -f "$local_md5_file" "$remote_md5_file"
    return 0
}

run_md5_verify "R1" "$FILELIST_R1" "$SOURCE_DIR" "$DEPLOY_PATH" "$MD5_R1_SKIP"
run_md5_verify "R2" "$FILELIST_R2" "$SOURCE_DIR/web" "$DOCROOT_PATH" "$MD5_R2_SKIP"

log_info "Schritt 6 abgeschlossen ✓"

# ---------------------------------------------------------------------------
# POST-DEPLOY-CHECK: Kritische Dateien am Ziel + Bootstrap (Task 3)
# ---------------------------------------------------------------------------
log_step "POST-DEPLOY-CHECK: Kritische Dateien am Ziel verifizieren"

# G5 SIM_CRITICAL_MISSING: simuliert fehlende kritische Datei → Auto-Rollback
SIM_CRITICAL_MISSING="${SIM_CRITICAL_MISSING:-0}"
if [ "$SIM_CRITICAL_MISSING" = "1" ]; then
    log_warn "G5 SIM: SIM_CRITICAL_MISSING=1 — verstecke .env für Rollback-Test"
    if run_ssh "test -f $DOCROOT_PATH/sites/default/.env"; then
        run_ssh "mv $DOCROOT_PATH/sites/default/.env $DOCROOT_PATH/sites/default/.env.sim_hidden_g5"
    fi
fi

CRITICAL_TARGET_FILES=(
    "$DOCROOT_PATH/sites/default/.env"
    "$DOCROOT_PATH/sites/default/settings.php"
    "$DOCROOT_PATH/sites/default/services.yml"
)

POST_DEPLOY_MISSING=0
for crit_file in "${CRITICAL_TARGET_FILES[@]}"; do
    if run_ssh "test -f $crit_file"; then
        log_info "  ✓ $crit_file existiert am Ziel"
    else
        log_error "  ✗ $crit_file FEHLT am Ziel!"
        POST_DEPLOY_MISSING=$((POST_DEPLOY_MISSING + 1))
    fi
done

if [ "$POST_DEPLOY_MISSING" -gt 0 ]; then
    log_error "╔══════════════════════════════════════════════════════════════╗"
    log_error "║  POST-DEPLOY-CHECK FEHLGESCHLAGEN!                           ║"
    log_error "║  $POST_DEPLOY_MISSING kritische Datei(en) fehlen am Ziel     ║"
    log_error "╚══════════════════════════════════════════════════════════════╝"
    do_rollback "POST-DEPLOY-CHECK: $POST_DEPLOY_MISSING kritische Datei(en) fehlen"
fi

log_info "POST-DEPLOY-CHECK: Alle kritischen Dateien vorhanden ✓"

# Bootstrap-Prüfung (nur im echten Modus; SIM überspringt als Stub)
if [ "$SIM" = "1" ]; then
    log_info "POST-DEPLOY-BOOTSTRAP: SIM-Modus — Bootstrap-Prüfung übersprungen (Stub)"
else
    log_info "POST-DEPLOY-BOOTSTRAP: Prüfe Drupal Bootstrap..."
    # E1-F11 (Audit 25.10.): SSH-Fehler NICHT mit || true verschlucken — Ursache
    # (Verbindung weg vs. Bootstrap kaputt) muss im Log unterscheidbar bleiben.
    BOOTSTRAP_SSH_OK=1
    BOOTSTRAP_POST=$(run_ssh "cd ~/web && ~/bin/php vendor/drush/drush/drush.php status --fields=bootstrap 2>&1") || BOOTSTRAP_SSH_OK=0
    if [ "$BOOTSTRAP_SSH_OK" != "1" ]; then
        log_warn "POST-DEPLOY-BOOTSTRAP: SSH-Aufruf fehlgeschlagen (Verbindungsproblem?) — Auswertung unten bleibt fail-safe"
    fi
    echo "$BOOTSTRAP_POST"
    if ! grep -qi 'Successful' <<<"$BOOTSTRAP_POST"; then
        log_error "POST-DEPLOY-BOOTSTRAP: Drupal Bootstrap NICHT erfolgreich!"
        do_rollback "POST-DEPLOY-BOOTSTRAP: Bootstrap nicht erfolgreich"
    fi
    log_info "POST-DEPLOY-BOOTSTRAP: 'Successful' ✓"
fi

# ---------------------------------------------------------------------------
# Schritt 7: drush cr + Bootstrap-Prüfung
# ---------------------------------------------------------------------------
log_step "Schritt 7: drush cache:rebuild + Bootstrap-Prüfung"

if dry_run; then
    log_info "[DRY-RUN] drush cr + drush status --fields=bootstrap auf dem Server"
else
    if [ "$ERR_SIMULATE" = "1" ]; then
        log_info "[ERR_SIMULATE] drush cr wird übersprungen"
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
        # Vorfall 25.10. 16:37: ein einzelner transienter SSH-/Drush-Fehler hier
        # schickte den ganzen Lauf in den ERR-Trap (Auto-Rollback). Zwei Versuche,
        # KLARE Ursache im Log — fail-safe bleibt: kein 'Successful' => Rollback.
        BOOTSTRAP_OUT=""
        for _try in 1 2; do
            BOOTSTRAP_OUT=$(run_ssh "cd ~/web && ~/bin/php vendor/drush/drush/drush.php status --fields=bootstrap 2>&1") && break
            log_warn "Bootstrap-Status-Versuch $_try fehlgeschlagen (SSH- oder Drush-Fehler)"
            BOOTSTRAP_OUT=""
            sleep 3
        done
        echo "$BOOTSTRAP_OUT"

        if ! grep -qi 'Successful' <<<"$BOOTSTRAP_OUT"; then
            log_error "Drupal Bootstrap fehlgeschlagen (erwartet: 'Successful')"
            do_rollback "Drupal Bootstrap nicht erfolgreich"
        fi

        log_info "drush cr + Bootstrap-Prüfung erfolgreich ✓"
    fi
fi

# ---------------------------------------------------------------------------
# Schritt 8: Health-Probes für alle 3 Hubs
# ---------------------------------------------------------------------------
log_step "Schritt 8: Health-Probes für alle 3 Hubs"

# Health-Probe-Log initialisieren
echo "Health-Probe Report — $(date)" > "$HEALTH_LOG"
echo "Cookie-Jar: ${JAR_PATH:-<anonym>}" >> "$HEALTH_LOG"
echo "" >> "$HEALTH_LOG"

HEALTH_FAILURES=0
TOTAL_PROBES=0

for hub in "${HUBS[@]}"; do
    log_info "Prüfe Hub: $hub"

    PROBE_PATHS=(
        "/de"
        "/llms.txt"
        "/robots.txt"
        "/sitemap.xml"
    )

    for path in "${PROBE_PATHS[@]}"; do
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
                CONTENT_CHECK="FAIL (Marker '$CONTENT_MARKER' fehlt → White-Screen?)"
                if [ "$STATUS" = "OK" ]; then
                    HEALTH_FAILURES=$((HEALTH_FAILURES + 1))
                    STATUS="FAIL"
                fi
            fi
        fi

        printf "  %-25s HTTP %-3s  %-4s  Content: %s\n" \
            "$path" "$HTTP_CODE" "$STATUS" "$CONTENT_CHECK" | tee -a "$HEALTH_LOG" || true
    done
    echo "" | tee -a "$HEALTH_LOG" || true
done

echo "" | tee -a "$HEALTH_LOG" || true
echo "----------------------------------------" | tee -a "$HEALTH_LOG" || true
echo "Health-Probes: $((TOTAL_PROBES - HEALTH_FAILURES))/$TOTAL_PROBES bestanden" | tee -a "$HEALTH_LOG" || true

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

echo ""
echo "  ✓ Backup         : $BACKUP_BASE/$BACKUP_DIR"
echo "  ✓ Guard R1+R2    : passed (keine geschützten Löschungen)"
echo "  ✓ rsync R1       : $SOURCE_DIR → ${RSYNC_TARGET}"
echo "  ✓ rsync R2       : $SOURCE_DIR/web/ → ${RSYNC_TARGET}/watercrafthub"
echo "  ✓ MD5 R1         : $R1_FILE_COUNT Dateien identisch"
echo "  ✓ MD5 R2         : $R2_FILE_COUNT Dateien identisch"
echo "  ✓ drush cr        : Bootstrap 'Successful'"
echo "  ✓ Health-Probes   : $TOTAL_PROBES/$TOTAL_PROBES bestanden"
echo ""

if dry_run; then
    log_info "DRY_RUN abgeschlossen — keine Änderungen vorgenommen"
elif [ "${ERR_SIMULATE:-0}" = "1" ]; then
    log_info "ERR_SIMULATE: Diese Zeile sollte nicht erreicht werden (false hätte trap ausgelöst)"
    exit 1
else
    log_info "DEPLOYMENT ERFOLGREICH — $(date '+%Y-%m-%d %H:%M:%S')"

    # BACKUP-RETENTION nach erfolgreichem Deployment (Task 4)
    run_backup_retention
fi

exit 0