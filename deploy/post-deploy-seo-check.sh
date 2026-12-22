#!/bin/bash
# Post-Deploy-SEO-Check — stiller body-/JSON-LD-Verlust soll AUFFALLEN.
# Aufruf NACH dem Deploy (read-only): bash deploy/post-deploy-seo-check.sh [BASE_URL]
# Exit 0 = alles ok, Exit 1 = Abweichung (sofort bewerten/ggf. Rollback).
# Baseline (22.12.2026): blog=41 alle mit body, page=5 mit body, product=173 ohne body
# (nutzt field_shopify_body_html), team_challenge=1 team_reward=12.
set -u
BASE_URL="${1:-https://www.watercraft-fishing.com}"
cd "$(dirname "$0")/.." || exit 1

# Drush-Pfad: lokal (DEV/Repo) oder PROD-Release.
if [ -x ./vendor/bin/drush ]; then DRUSH="./vendor/bin/drush"; PHP="php";
else W=~/web/_deploy/current; DRUSH="vendor/drush/drush/drush.php"; PHP="$HOME/bin/php -d memory_limit=512M"; fi
run_drush() { if [ "$DRUSH" = "./vendor/bin/drush" ]; then $DRUSH "$@"; else (cd $W && $PHP $DRUSH "$@"); fi; }

FAIL=0
echo "=== SEO Post-Deploy-Check gegen $BASE_URL ==="

echo "--- 1. body-Read-Back (Blog-Nodes: KEIN Leerwert toleriert) ---"
EMPTY=$(run_drush sqlq "SELECT COUNT(*) FROM node n JOIN node__body b ON n.nid=b.entity_id AND b.deleted=0 WHERE n.type='blog' AND (b.body_value IS NULL OR b.body_value='')" 2>/dev/null)
BLOGS=$(run_drush sqlq "SELECT COUNT(*) FROM node WHERE type='blog'" 2>/dev/null)
echo "blogs=$BLOGS ohne_body=$EMPTY"
if [ "${EMPTY:-99}" != "0" ]; then echo "FAIL: $EMPTY Blog-Nodes ohne body!"; FAIL=1; fi

echo "--- 2. JSON-LD-Description via drush (ohne HTTP: PROD hat Beta-Gate 403) ---"
# Blogs: description aus body -> Pflicht (Regression = body-Verlust).
# Produkte: generateProductJsonLd hat KEINE description-Eigenschaft (bekanntes
# Defizit Stand 22.12.2026) -> hier wird die DATENQUELLE geprueft.
run_drush ev '
$storage = \Drupal::entityTypeManager()->getStorage("node");
$fail = 0;
$ids = $storage->getQuery()->accessCheck(FALSE)->condition("type","blog")->sort("nid","DESC")->range(0,3)->execute();
foreach ($ids as $id) {
  $n = $storage->load($id);
  $json = (string) \Drupal::service("aeo_hub.jsonld_generator")->generateForNode($n);
  $has = (strpos($json, "\"description\":\"") !== false) && !preg_match("/\"description\":\"\"/", $json);
  echo ($has ? "OK  " : "FAIL") . " blog/{$n->id()} " . $n->label() . PHP_EOL;
  if (!$has) { $fail = 1; }
}
$ids = $storage->getQuery()->accessCheck(FALSE)->condition("type","product")->sort("nid","DESC")->range(0,3)->execute();
foreach ($ids as $id) {
  $n = $storage->load($id);
  $src = $n->hasField("field_shopify_body_html") && !$n->get("field_shopify_body_html")->isEmpty();
  echo ($src ? "OK  " : "FAIL") . " product/{$n->id()} Quelle field_shopify_body_html " . ($src ? "befuellt" : "LEER") . PHP_EOL;
  if (!$src) { $fail = 1; }
}
echo "SEOJSONLD_RESULT=" . ($fail ? "FAIL" : "OK") . PHP_EOL;
' | tee /tmp/seo_check_out.txt
grep -q 'SEOJSONLD_RESULT=FAIL' /tmp/seo_check_out.txt && FAIL=1
# Sentinel: drush ev muss die RESULT-Zeile erzeugt haben (sonst stiller Fehlschlag).
grep -q 'SEOJSONLD_RESULT=' /tmp/seo_check_out.txt || { echo 'FAIL: drush ev nicht gelaufen (kein SEOJSONLD_RESULT)'; FAIL=1; }

echo "--- 3. Counts-Referenz ---"
run_drush sqlq "SELECT 'team_challenge', COUNT(*) FROM team_challenge UNION SELECT 'team_reward', COUNT(*) FROM team_reward" 2>/dev/null

echo "=== ERGEBNIS: $([ $FAIL -eq 0 ] && echo OK || echo FAIL) ==="
exit $FAIL
