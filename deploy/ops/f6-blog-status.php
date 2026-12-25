<?php

/**
 * @file
 * F6: Widerspruechlichen Status von 11 Blogs je Blog entscheiden.
 *
 * Lage: Moderation 'published', aber Node nicht veroeffentlicht. Beim naechsten
 * Speichern koennen die Blogs unbeabsichtigt online gehen.
 *
 * Bedienung:
 *   1. Unten je Blog 'offen' ersetzen durch 'publizieren' oder 'entwurf'.
 *   2. Probelauf (aendert nichts):
 *        drush php:script deploy/ops/f6-blog-status.php
 *   3. Ausfuehren:
 *        drush php:script deploy/ops/f6-blog-status.php -- --ausfuehren
 *
 * 'publizieren' = Blog geht online. 'entwurf' = bleibt offline, Moderation wird
 * auf Entwurf gesetzt. 'offen' = wird nie angefasst. Bearbeitet werden nur
 * Blogs, die den Widerspruch noch haben. Ein zweiter Lauf aendert nichts.
 */

declare(strict_types=1);

use Drupal\node\NodeInterface;

$entscheidungen = [
  315 => 'entwurf',
  316 => 'entwurf',
  317 => 'entwurf',
  318 => 'entwurf',
  319 => 'entwurf',
  321 => 'entwurf',
  322 => 'entwurf',
  323 => 'entwurf',
  324 => 'entwurf',
  325 => 'entwurf',
  327 => 'entwurf',
];

$ausfuehren = in_array('--ausfuehren', $extra ?? [], TRUE);
$ziele = ['publizieren' => 'published', 'entwurf' => 'draft'];
$storage = \Drupal::entityTypeManager()->getStorage('node');
$fehler = 0;

print $ausfuehren ? "AUSFUEHRUNG\n" : "PROBELAUF, es wird nichts geaendert\n";
foreach ($entscheidungen as $nid => $entscheidung) {
  $node = $storage->loadUnchanged($nid);
  if (!$node instanceof NodeInterface || $node->bundle() !== 'blog') {
    print "$nid  uebersprungen: kein Blog\n";
    continue;
  }
  $moderation = (string) $node->get('moderation_state')->value;
  $lage = sprintf('%d  "%s"  Moderation=%s, veroeffentlicht=%s', $nid, $node->label(), $moderation, $node->isPublished() ? 'ja' : 'nein');
  if ($moderation !== 'published' || $node->isPublished()) {
    print "$lage  -> kein Widerspruch, nichts zu tun\n";
    continue;
  }
  if ($entscheidung === 'offen') {
    print "$lage  -> OFFEN, Entscheidung fehlt\n";
    continue;
  }
  if (!isset($ziele[$entscheidung])) {
    print "$lage  -> FEHLER: unbekannte Entscheidung '$entscheidung'\n";
    $fehler++;
    continue;
  }
  print "$lage  -> $entscheidung\n";
  if (!$ausfuehren) {
    continue;
  }

  $node->set('moderation_state', $ziele[$entscheidung]);
  $node->setNewRevision(TRUE);
  $node->setRevisionCreationTime(\Drupal::time()->getRequestTime());
  $node->setRevisionLogMessage("F6: Status nach Entscheidung angeglichen ($entscheidung).");
  $node->save();

  // Gegenlesen: Moderation und Status muessen zusammenpassen.
  $neu = $storage->loadUnchanged($nid);
  $ok = $neu instanceof NodeInterface
    && $neu->get('moderation_state')->value === $ziele[$entscheidung]
    && $neu->isPublished() === ($entscheidung === 'publizieren');
  print '      ' . ($ok ? 'OK, gegengelesen' : 'FEHLER: Status stimmt nicht') . "\n";
  $fehler += $ok ? 0 : 1;
}
if ($fehler > 0) {
  throw new \RuntimeException("$fehler Blog(s) mit Fehler, siehe Ausgabe.");
}
