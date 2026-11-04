<?php
/**
 * Content-Update-Skript: Firmenname → RRS GmbH
 *
 * Wird via `./vendor/bin/drush scr scripts/update_content_rrs.php` ausgeführt.
 * NUR auf DEV ausführen (PROD: separat deployen und dort ausführen).
 *
 * Änderungen:
 * - Node nid 48 (Impressum): "Carphunter & Co" → "RRS GmbH",
 *   "Inhaber: Philipp Schlemmer" → "Geschäftsführer: Philipp Schlemmer"
 * - Kontakt-Node (Titel "Kontakt"): Falschen AEO/GEO-Text durch Watercraft-Kontakttext ersetzen
 *
 * Idempotent: überspringt Nodes, die bereits den Zieltext enthalten.
 * PHP 7.2-kompatibel (kein named argument, kein union type, kein match).
 */

use Drupal\node\Entity\Node;

// ── Hilfsfunktion: Read-Back (gekürzt) ──────────────────────────────────────
function rrs_readback($nid, $label) {
  $node = Node::load($nid);
  if (!$node) {
    printf("  %s (nid %d): NICHT GEFUNDEN\n", $label, $nid);
    return;
  }
  $body = $node->get('body')->value;
  // Auf 300 Zeichen kürzen
  $short = mb_strlen($body) > 300 ? mb_substr($body, 0, 300) . '…' : $body;
  printf("  %s (nid %d): %s\n", $label, $nid, $short);
}

// ── Node 48: Impressum ──────────────────────────────────────────────────────
$node48 = Node::load(48);
if (!$node48) {
  echo "FEHLER: Node 48 (Impressum) nicht gefunden.\n";
  exit(1);
}

$body48 = $node48->get('body')->value;
$body48_orig = $body48;
$changed48 = false;

// Ersetzung 1: Firmenname
if (strpos($body48, 'RRS GmbH') === false) {
  $body48 = str_replace('Carphunter &amp; Co', 'RRS GmbH', $body48);
  $body48 = str_replace('Carphunter & Co', 'RRS GmbH', $body48);
  if ($body48 !== $body48_orig) {
    $changed48 = true;
    echo "  [Node 48] Firmenname → RRS GmbH\n";
  }
} else {
  echo "  [Node 48] Firmenname bereits RRS GmbH — übersprungen\n";
}

// Ersetzung 2: Inhaber → Geschäftsführer (Assumption: Philipp bleibt Geschäftsführer)
if (strpos($body48, 'Geschäftsführer: Philipp Schlemmer') === false) {
  $before = $body48;
  $body48 = str_replace('Inhaber: Philipp Schlemmer', 'Geschäftsführer: Philipp Schlemmer', $body48);
  if ($body48 !== $before) {
    $changed48 = true;
    echo "  [Node 48] Inhaber → Geschäftsführer: Philipp Schlemmer (Assumption)\n";
  }
} else {
  echo "  [Node 48] Geschäftsführer bereits gesetzt — übersprungen\n";
}

if ($changed48) {
  $node48->set('body', ['value' => $body48, 'format' => $node48->get('body')->format]);
  $node48->save();
  echo "  [Node 48] Gespeichert.\n";
} else {
  echo "  [Node 48] Keine Änderung nötig.\n";
}

// ── Kontakt-Node: Titel "Kontakt" ───────────────────────────────────────────
$kontakt_nids = \Drupal::entityQuery('node')
  ->condition('type', 'page')
  ->condition('title', 'Kontakt')
  ->accessCheck(false)
  ->execute();

if (empty($kontakt_nids)) {
  echo "WARNUNG: Kein Kontakt-Node gefunden.\n";
} else {
  $kontakt_nid = reset($kontakt_nids);
  $kontakt_node = Node::load($kontakt_nid);
  if (!$kontakt_node) {
    echo "FEHLER: Kontakt-Node (nid $kontakt_nid) nicht ladbar.\n";
  } else {
    $kontakt_body = $kontakt_node->get('body')->value;
    $kontakt_target = '<p>Haben Sie Fragen zu WATERCRAFT, unserem Shop oder der la famiglia Community? Wir helfen gerne weiter!</p><p><strong>RRS GmbH</strong><br>Gadystrasse 5<br>8501 Lieboch, Österreich</p><p>Telefon: <a href="tel:+43313661878">+43 3136 61878</a><br>E-Mail: <a href="mailto:info@carphunterco.com">info@carphunterco.com</a></p>';

    // Idempotenz: Prüfen ob bereits der Zieltext oder ein Teil davon vorhanden ist
    if (strpos($kontakt_body, 'WATERCRAFT') !== false && strpos($kontakt_body, 'la famiglia') !== false) {
      echo "  [Kontakt nid $kontakt_nid] Bereits Watercraft-Text — übersprungen\n";
    } else {
      $kontakt_node->set('body', [
        'value' => $kontakt_target,
        'format' => $kontakt_node->get('body')->format,
      ]);
      $kontakt_node->save();
      echo "  [Kontakt nid $kontakt_nid] AEO/GEO-Text → Watercraft-Kontakttext (ENTWURF — Philipp prüft Text)\n";
    }
  }
}

// ── Read-Backs ──────────────────────────────────────────────────────────────
echo "\n═══ Read-Backs ═══\n";
rrs_readback(48, 'Impressum');
if (!empty($kontakt_nids)) {
  rrs_readback($kontakt_nid, 'Kontakt');
}

echo "\nFertig.\n";