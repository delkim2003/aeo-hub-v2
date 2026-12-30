#!/bin/bash
# =============================================================================
# T25: probe:post — stub-getrieben, KEIN NETZ.
# R3-Funde F1/F3/F10 (2026-11-17): curl-Stub wurde nie gefunden (PATH fehlte),
# das ---HTTP:-Format fehlte im Stub, die Assertion war >=4 statt exakt und die
# Erwartungsdatei kam CWD-relativ AUS DEM REPO statt aus der Fixture — der Test
# schickte 20 echte Requests an PROD und wertete 403/301 als OK.
# Jetzt: PATH-Stub + Sentinel (beweist Stub-Nutzung), Fixture-Erwartungen
# strikt `*: 200` (jeder Netzleck macht den Test ROT), exakte Zahl 4
# (4 Domains x 1 Pfad), Assertionen nach dem Lauf (keine tee-Race).
# =============================================================================
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SIM_DIR="$(cd "$SCRIPT_DIR/.." && pwd)"
REPO_ROOT="$(cd "$SIM_DIR/../.." && pwd)"
DEP_PATH="/tmp/aeo-dep-sim-t25-$$"
LOG_FILE="$SIM_DIR/logs/T25_probe_post_stub.log"
DEP_BIN="$REPO_ROOT/tools/vendor/bin/dep"
WRAPPER="$SIM_DIR/deployer/sim_wrapper.php"

mkdir -p "$SIM_DIR/logs"

{
    echo "=== T25: probe:post — curl-Stub via PATH + Fixture-Erwartungen (kein Netz) ==="

    # Fixture
    rm -rf "$DEP_PATH"
    mkdir -p "$DEP_PATH/bin"
    mkdir -p "$DEP_PATH/web/_deploy/releases/rel_new/vendor"
    mkdir -p "$DEP_PATH/web/_deploy/releases/rel_new/watercrafthub/sites/default"
    mkdir -p "$DEP_PATH/web/_deploy/.dep"
    mkdir -p "$DEP_PATH/deploy"

    # bin/php-Stub (fuer watchdog:post + after-hooks ueber HOME/bin/php)
    cat > "$DEP_PATH/bin/php" << 'STUB'
#!/bin/bash
case "$*" in
    *state:set*) echo "[SIM] state:set -- success"; exit 0 ;;
    *sqlq*)      echo "0"; exit 0 ;;
    *sql:query*) echo "0"; exit 0 ;;
    *cr*)        echo "[SIM] cr -- success"; exit 0 ;;
    *updatedb*)  echo "[SIM] updatedb -- success"; exit 0 ;;
    *) echo "[SIM-STUB] php $*"; exit 0 ;;
esac
STUB
    chmod +x "$DEP_PATH/bin/php"

    # curl-Stub: Body + ---HTTP:200 (Format wie deploy.php es parst) +
    # Sentinel — beweist, dass der STUB lief und kein echtes Netz.
    # Ligt in curlbin/ (nicht bin/!), damit er NICHT den PHP-Interpreter
    # abfaengt, den dep ueber #!/usr/bin/env php sucht.
    mkdir -p "$DEP_PATH/curlbin"
    cat > "$DEP_PATH/curlbin/curl" << CURLSTUB
#!/bin/bash
echo USED > "$DEP_PATH/curl_stub_used"
HAS_W=0
for arg in "\$@"; do
    case "\$arg" in
        -w|-w*|--write-out|--write-out*) HAS_W=1;;
    esac
done
echo '<html><body><nav class="navbar">SIM-STUB</nav></body></html>'
if [ "\$HAS_W" = "1" ]; then
    printf '\n---HTTP:200'
fi
exit 0
CURLSTUB
    chmod +x "$DEP_PATH/curlbin/curl"

    echo '<?php // index' > "$DEP_PATH/web/_deploy/releases/rel_new/watercrafthub/index.php"
    echo '<?php // vendor' > "$DEP_PATH/web/_deploy/releases/rel_new/vendor/autoload.php"
    ln -sfn releases/rel_new "$DEP_PATH/web/_deploy/current"

    # Fixture-Erwartungen: NUR 200 erlaubt, Marker Pflicht. Jeder Netzleck
    # (echtes curl: 403/301/DNS) laesst die Proben scheitern -> Test ROT.
    cat > "$DEP_PATH/deploy/probe-expectations.txt" << 'EXPEOF'
# SIM probe-expectations (T25): strikt 200, Marker verpflichtend
path /de
marker SIM-STUB
*: 200
EXPEOF

    echo "Fixture probe-expectations.txt: $(wc -l < "$DEP_PATH/deploy/probe-expectations.txt") lines"

    # CWD = Fixture-Root: 'deploy/probe-expectations.txt' ist CWD-relativ und
    # muss die FIXTURE lesen, nicht die Repo-Datei (R3-Fund F1).
    # PATH stellt NUR den curl-Stub voran (curlbin/); der php-Stub wird von
    # deploy.php ueber HOME/bin/php erreicht. Exit-Code in Datei (Scope).
    echo 0 > "$DEP_PATH/dep_exit"
    # KEIN zweites tee auf dieselbe Log-Datei (R4-Nachfund: das innere tee
    # trunkiert die Datei des Block-Tees, Probe-Zeilen fielen dem Ueber-
    # schreiben zum Opfer — 3 statt 4). Ausgabe fliesst in den Block-Stream.
    if ! ( cd "$DEP_PATH" && HOME="$DEP_PATH" PATH="$DEP_PATH/curlbin:$PATH" \
        "$DEP_BIN" probe:post -f "$WRAPPER" sim \
        -o deploy_path="$DEP_PATH/web/_deploy" -o probe_stub=0 ) 2>&1; then
        echo 1 > "$DEP_PATH/dep_exit"
    fi
    echo "dep Exit: $(cat "$DEP_PATH/dep_exit")"
} 2>&1 | tee "$LOG_FILE"

# --- Assertionen NACH dem Pipeline-Lauf (keine tee-Race, R3-Fund F4) ---
STUB_USED=0
if [ -f "$DEP_PATH/curl_stub_used" ]; then STUB_USED=1; fi
PROBE_OK=$(grep -c "Probe OK:" "$LOG_FILE" 2>/dev/null || true)
PROBE_OK=${PROBE_OK:-0}
DEPLOY_EXIT=$(cat "$DEP_PATH/dep_exit" 2>/dev/null || echo 1)
{
    echo "Sentinel=$STUB_USED (soll 1) | Probe-OK=$PROBE_OK (soll EXAKT 4 = 4 Domains x 1 Pfad) | Exit=$DEPLOY_EXIT (soll 0)"
    if [ "$STUB_USED" = "1" ] && [ "$PROBE_OK" = "4" ] && [ "$DEPLOY_EXIT" = "0" ]; then
        echo "RESULT: PASS — T25: probe:post stub-getrieben (Sentinel=1, 4/4 Proben, Exit=0)"
    else
        echo "RESULT: FAIL — T25: STUB_USED=$STUB_USED PROBE_OK=$PROBE_OK EXIT=$DEPLOY_EXIT (erwartet 1/4/0)"
    fi
} | tee -a "$LOG_FILE"

rm -rf "$DEP_PATH"
