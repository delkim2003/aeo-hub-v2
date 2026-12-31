#!/bin/bash
# T35 (P42): Render-Proben — gruen bei 3 Hubs x 1 Pfad, rot bei 403 und bei
# zu wenigen 200ern. Kein Netz (curl- und php-Stub).
set -euo pipefail

SIM_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
REPO_ROOT="$(cd "$SIM_DIR/../.." && pwd)"
FIX="/tmp/aeo-dep-sim-t35-$$"
LOG_FILE="$SIM_DIR/logs/T35_probe_render.log"
mkdir -p "$SIM_DIR/logs" "$FIX/bin" "$FIX/curlbin" "$FIX/deploy" "$FIX/web/_deploy/current/drush"
touch "$FIX/web/_deploy/current/drush/probe-render.php"

cat > "$FIX/bin/php" << 'STUB'
#!/bin/bash
case "$*" in
    *probe-render*) printf '<main>SIM</main>\n---HTTP:%s' "$(cat "$HOME/render_code")" ;;
    *) echo "0" ;;
esac
STUB
cat > "$FIX/curlbin/curl" << 'STUB'
#!/bin/bash
printf 'SIM-STUB\n---HTTP:200'
STUB
chmod +x "$FIX/bin/php" "$FIX/curlbin/curl"

# $1 = render_min, $2 = Code des Renderings; Rueckgabe = Exit von dep.
probe() {
    printf 'path /de\nmarker SIM-STUB\n*: 200\nrender /de <main\nrender_min %s\n' "$1" > "$FIX/deploy/probe-expectations.txt"
    echo "$2" > "$FIX/render_code"
    ( cd "$FIX" && HOME="$FIX" PATH="$FIX/curlbin:$PATH" "$REPO_ROOT/tools/vendor/bin/dep" probe:post \
        -f "$SIM_DIR/deployer/sim_wrapper.php" sim -o deploy_path="$FIX/web/_deploy" -o probe_stub=0 ) 2>&1
}

{
    FAIL=0
    OUT="$(probe 3 200)" || { echo "FAIL: 3x200 muss gruen sein"; FAIL=1; }
    echo "$OUT"
    [ "$(grep -c 'Render OK:' <<<"$OUT")" = "3" ] || { echo "FAIL: nicht 3 Render-Proben"; FAIL=1; }
    if probe 3 403; then echo "FAIL: 403 muss rot sein"; FAIL=1; fi
    if probe 4 200; then echo "FAIL: render_min 4 muss rot sein"; FAIL=1; fi
    if [ "$FAIL" = "0" ]; then
        echo "RESULT: PASS — T35: Render-Proben (gruen 3/3, rot bei 403 und unter Minimum)"
    else
        echo "RESULT: FAIL — T35"
    fi
} 2>&1 | tee "$LOG_FILE"

rm -rf "$FIX"
