#!/bin/bash
# =============================================================================
# T30: deploy:cleanup — Filtert Releases MIT vendor/.
#   - Releases OHNE vendor/ werden ignoriert (nie geloescht).
#   - Nur die letzten N Releases MIT vendor/ bleiben.
#   - Dump-Rotation: nur die letzten keep_dumps Dumps bleiben.
# Baut 8 Releases (5 mit vendor, 3 ohne) und 13 Dump-Dateien.
# keep_releases=3, keep_dumps=10 → 2 aelteste vendor-Releases + 3 aelteste Dumps geloescht.
# =============================================================================
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SIM_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
REPO_ROOT="$(cd "$SIM_DIR/../.." && pwd)"
DEP_PATH="/tmp/aeo-dep-sim-t30-$$"
LOG_FILE="$SIM_DIR/logs/T30_cleanup_filter.log"
DEP_BIN="$REPO_ROOT/tools/vendor/bin/dep"
WRAPPER="$SIM_DIR/deployer/sim_wrapper.php"

mkdir -p "$SIM_DIR/logs"

{
    echo "=== T30: deploy:cleanup — Filtert Releases mit vendor/ ==="

    rm -rf "$DEP_PATH"
    mkdir -p "$DEP_PATH/bin" "$DEP_PATH/web/_deploy/.dep" "$DEP_PATH/web/_deploy/releases"

    # bin/php-Stub (minimal — cleanup braucht kein php, aber dep startet evtl. welches)
    cat > "$DEP_PATH/bin/php" << 'STUB'
#!/bin/bash
echo "[SIM-STUB] php $*"
exit 0
STUB
    chmod +x "$DEP_PATH/bin/php"

    # ─── Releases aufbauen (mit mtime fuer ls -t) ──────────────────────────
    # rel_01: mit vendor — alt
    # rel_02: OHNE vendor — wird ignoriert
    # rel_03: mit vendor
    # rel_04: OHNE vendor — wird ignoriert
    # rel_05: mit vendor
    # rel_06: mit vendor
    # rel_07: OHNE vendor — wird ignoriert
    # rel_08: mit vendor — am neusten
    # ⇒ ls -t: rel_08, rel_07, rel_06, rel_05, rel_04, rel_03, rel_02, rel_01
    # ⇒ complete (mit vendor, newest-first): [rel_08, rel_06, rel_05, rel_03, rel_01]
    # ⇒ keep=3 → toDelete = array_slice(complete, 3) = [rel_03, rel_01]
    for rel in rel_01 rel_02 rel_03 rel_04 rel_05 rel_06 rel_07 rel_08; do
        if [ "$rel" = "rel_01" ] || [ "$rel" = "rel_03" ] || [ "$rel" = "rel_05" ] || [ "$rel" = "rel_06" ] || [ "$rel" = "rel_08" ]; then
            mkdir -p "$DEP_PATH/web/_deploy/releases/$rel/vendor"
            echo "stub" > "$DEP_PATH/web/_deploy/releases/$rel/index.php"
        else
            mkdir -p "$DEP_PATH/web/_deploy/releases/$rel"
            echo "stub" > "$DEP_PATH/web/_deploy/releases/$rel/index.php"
        fi
    done
    # mtimes setzen (chronologisch, rel_01=aelteste, rel_08=juengste)
    touch -t 202601010100 "$DEP_PATH/web/_deploy/releases/rel_01"
    touch -t 202602010100 "$DEP_PATH/web/_deploy/releases/rel_02"
    touch -t 202603010100 "$DEP_PATH/web/_deploy/releases/rel_03"
    touch -t 202604010100 "$DEP_PATH/web/_deploy/releases/rel_04"
    touch -t 202605010100 "$DEP_PATH/web/_deploy/releases/rel_05"
    touch -t 202606010100 "$DEP_PATH/web/_deploy/releases/rel_06"
    touch -t 202607010100 "$DEP_PATH/web/_deploy/releases/rel_07"
    touch -t 202608010100 "$DEP_PATH/web/_deploy/releases/rel_08"

    # ─── releases_log (wird von Deployers releases_list benoetigt) ──────────
    # Format: {"created_at":<ts>,"release_name":"<name>","user":"sim","target":"sim"}
    # Reihenfolge: aufsteigend (aelteste zuerst) → array_reverse = neue zuerst
    cat > "$DEP_PATH/web/_deploy/.dep/releases_log" << 'LOGEOF'
{"created_at":1700000000,"release_name":"rel_01","user":"sim","target":"sim"}
{"created_at":1700000001,"release_name":"rel_02","user":"sim","target":"sim"}
{"created_at":1700000002,"release_name":"rel_03","user":"sim","target":"sim"}
{"created_at":1700000003,"release_name":"rel_04","user":"sim","target":"sim"}
{"created_at":1700000004,"release_name":"rel_05","user":"sim","target":"sim"}
{"created_at":1700000005,"release_name":"rel_06","user":"sim","target":"sim"}
{"created_at":1700000006,"release_name":"rel_07","user":"sim","target":"sim"}
{"created_at":1700000007,"release_name":"rel_08","user":"sim","target":"sim"}
LOGEOF

    # ─── Dumps anlegen (13 Stueck, ~/ entspricht HOME = DEP_PATH) ──────────
    for i in $(seq 1 13); do
        ts=$(printf "202611%02d0100" "$i")
        touch -t "$ts" "$DEP_PATH/backup_web_pre_$(printf "%02d" "$i").sql"
        echo "dump content $i" > "$DEP_PATH/backup_web_pre_$(printf "%02d" "$i").sql"
    done
    echo "Dumps before: $(ls "$DEP_PATH"/backup_web_pre_*.sql 2>/dev/null | wc -l)"

    # ─── Releases vor Cleanup dokumentieren ─────────────────────────────────
    echo "Releases before: $(ls -d "$DEP_PATH/web/_deploy/releases/"*/ | wc -l)"
    echo "Complete with vendor (ls -t):"
    for d in $(cd "$DEP_PATH/web/_deploy/releases" && ls -t -1 -d */); do
        r=$(basename "$d" /)
        v=$(test -d "$DEP_PATH/web/_deploy/releases/$r/vendor" && echo VENDOR || echo no-vendor)
        echo "  $r ($v)"
    done

    # ─── deploy:cleanup mit keep_releases=3 ─────────────────────────────────
    echo "--- deploy:cleanup (keep_releases=3, keep_dumps=10) ---"
    set +e
    HOME="$DEP_PATH" "$DEP_BIN" deploy:cleanup -f "$WRAPPER" sim \
        -o deploy_path="$DEP_PATH/web/_deploy" \
        -o keep_releases=3 \
        -o keep_dumps=10 2>&1
    CLEANUP_EXIT=$?
    set -e
    echo "CLEANUP_EXIT=$CLEANUP_EXIT"
    echo "$CLEANUP_EXIT" > "$DEP_PATH/exit_code"

    # ─── Releases nach Cleanup dokumentieren ────────────────────────────────
    echo "Releases after: $(ls -d "$DEP_PATH/web/_deploy/releases/"*/ 2>/dev/null | wc -l)"
    for d in $(cd "$DEP_PATH/web/_deploy/releases" && ls -t -1 -d */ 2>/dev/null); do
        r=$(basename "$d" /)
        v=$(test -d "$DEP_PATH/web/_deploy/releases/$r/vendor" && echo VENDOR || echo no-vendor)
        echo "  $r ($v)"
    done
    echo "Dumps after: $(ls "$DEP_PATH"/backup_web_pre_*.sql 2>/dev/null | wc -l)"

} 2>&1 | tee "$LOG_FILE"

# ——— Assertionen NACH dem Pipeline-Lauf ———
# Erwartet: rel_01 geloescht, rel_03 geloescht.
# rel_02, rel_04, rel_07 (ohne vendor) bleiben.
# rel_08, rel_06, rel_05 (vendor, 3 juengste) bleiben.
# rel_01, rel_03 sind vendor-tragende alte > keep → geloescht.
REL01_GONE=$(test -d "$DEP_PATH/web/_deploy/releases/rel_01" && echo 0 || echo 1)
REL03_GONE=$(test -d "$DEP_PATH/web/_deploy/releases/rel_03" && echo 0 || echo 1)
REL05_KEPT=$(test -d "$DEP_PATH/web/_deploy/releases/rel_05" && echo 1 || echo 0)
REL06_KEPT=$(test -d "$DEP_PATH/web/_deploy/releases/rel_06" && echo 1 || echo 0)
REL08_KEPT=$(test -d "$DEP_PATH/web/_deploy/releases/rel_08" && echo 1 || echo 0)
NOVEN_REL02=$(test -d "$DEP_PATH/web/_deploy/releases/rel_02" && echo 1 || echo 0)
NOVEN_REL04=$(test -d "$DEP_PATH/web/_deploy/releases/rel_04" && echo 1 || echo 0)
NOVEN_REL07=$(test -d "$DEP_PATH/web/_deploy/releases/rel_07" && echo 1 || echo 0)
DUMPS_LEFT=$(ls "$DEP_PATH"/backup_web_pre_*.sql 2>/dev/null | wc -l)
CLEANUP_EXIT=$(cat "$DEP_PATH/exit_code" 2>/dev/null || echo 1)
SKIPPED_MSG=$(grep -c "unvollständig.*übersprungen\|ohne vendor.*übersprungen\|unvollständige" "$LOG_FILE" 2>/dev/null || true)
CLEANUP_DEL=$(grep -c "Cleanup.*gelöscht" "$LOG_FILE" 2>/dev/null || true)

{
    echo "rel01=$(echo $REL01_GONE) rel03=$(echo $REL03_GONE) rel05=$REL05_KEPT rel06=$REL06_KEPT rel08=$REL08_KEPT | novendor: rel02=$NOVEN_REL02 rel04=$NOVEN_REL04 rel07=$NOVEN_REL07 | dumps=$DUMPS_LEFT (soll=10) skipped=$SKIPPED_MSG cleanup_del=$CLEANUP_DEL exit=$CLEANUP_EXIT"
    if [ "$REL01_GONE" = "1" ] && [ "$REL03_GONE" = "1" ] && \
       [ "$REL05_KEPT" = "1" ] && [ "$REL06_KEPT" = "1" ] && [ "$REL08_KEPT" = "1" ] && \
       [ "$NOVEN_REL02" = "1" ] && [ "$NOVEN_REL04" = "1" ] && [ "$NOVEN_REL07" = "1" ] && \
       [ "$DUMPS_LEFT" = "10" ] && [ "$SKIPPED_MSG" -ge 1 ]; then
        echo "RESULT: PASS — T30: vendor-Filter korrekt (rel_01+03 geloescht), no-vendor ignoriert, dumps=10, skipped-Meldung"
    else
        echo "RESULT: FAIL — T30: rel01=$REL01_GONE(1) rel03=$REL03_GONE(1) rel05=$REL05_KEPT(1) rel06=$REL06_KEPT(1) rel08=$REL08_KEPT(1) novendor=$NOVEN_REL02/$NOVEN_REL04/$NOVEN_REL07(alle 1) dumps=$DUMPS_LEFT(10) skipped=$SKIPPED_MSG(>=1) del=$CLEANUP_DEL exit=$CLEANUP_EXIT"
    fi
} | tee -a "$LOG_FILE"

rm -rf "$DEP_PATH"