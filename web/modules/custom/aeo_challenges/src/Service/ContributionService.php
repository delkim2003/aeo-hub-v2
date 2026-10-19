<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Service;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\aeo_challenges\Entity\TeamChallenge;
use Drupal\node\NodeInterface;
use Psr\Log\LoggerInterface;

/**
 * Service for managing challenge contributions (Typ A: Content-Beitrag).
 */
final class ContributionService implements ContributionServiceInterface {

  /**
   * The logger channel for this module.
   *
   * @var \Psr\Log\LoggerInterface
   */
  private readonly LoggerInterface $logger;

  /**
   * Constructs a ContributionService.
   */
  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly Connection $database,
    private readonly CreditServiceInterface $creditService,
    private readonly TimeInterface $time,
    LoggerInterface $logger,
    private readonly ?NotificationServiceInterface $notificationService = NULL,
  ) {
    $this->logger = $logger;
  }

  /**
   * {@inheritdoc}
   */
  public function grantForPublishedNode(NodeInterface $node): array {
    $result = ['status' => 'skipped', 'contribution_id' => NULL, 'credits' => 0];

    if (!$node->isPublished()) {
      return $result;
    }

    if ($node->get('team_challenge_id')->isEmpty()) {
      // PATCH-2026-10-19-003: challenge-frei → Standardvergütung laut
      // Regelblatt, ohne Challenge-Bonus. Challenge-Entity unangetastet.
      return $this->grantStandardCompensation($node);
    }

    /** @var \Drupal\Core\Field\FieldItemListInterface $challenge_items */
    $challenge_items = $node->get('team_challenge_id');
    /** @var \Drupal\Core\Field\Plugin\Field\FieldType\EntityReferenceItem $challenge_item */
    $challenge_item = $challenge_items->first();
    $challenge_id = (int) $challenge_item->get('target_id')->getValue();

    $challenge_storage = $this->entityTypeManager->getStorage('team_challenge');
    $challenge = $challenge_storage->load($challenge_id);
    if (!$challenge instanceof TeamChallenge) {
      $this->logger->warning('Challenge @cid für Beitrag @nid nicht mehr vorhanden – keine Gutschrift.', [
        '@cid' => $challenge_id,
        '@nid' => $node->id(),
      ]);
      return $result;
    }
    if ($challenge->get('status')->value !== 'active') {
      $this->logger->warning('Challenge @cid ist nicht aktiv (Status @status) – Beitrag @nid wird nicht gutgeschrieben.', [
        '@cid' => $challenge_id,
        '@status' => $challenge->get('status')->value,
        '@nid' => $node->id(),
      ]);
      return $result;
    }

    $contribution_storage = $this->entityTypeManager->getStorage('team_contribution');
    $existing_ids = $contribution_storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('ref_type', 'node')
      ->condition('ref_id', $node->id())
      ->range(0, 1)
      ->execute();
    if (!empty($existing_ids)) {
      $result['status'] = 'exists';
      $result['contribution_id'] = (int) reset($existing_ids);
      return $result;
    }

    if (!$challenge->get('content_types')->isEmpty()) {
      $allowed = explode(',', (string) $challenge->get('content_types')->value);
      $bundle = (string) $node->bundle();
      $matched = FALSE;
      foreach ($allowed as $ct) {
        if (mb_strtolower(trim($ct)) === mb_strtolower($bundle)) {
          $matched = TRUE;
          break;
        }
      }
      if (!$matched) {
        $this->logger->warning('Challenge @cid: Content-Typ @bundle ist nicht in content_types (@ct) – Beitrag @nid wird nicht gutgeschrieben.', [
          '@cid' => $challenge_id,
          '@bundle' => $bundle,
          '@ct' => $challenge->get('content_types')->value,
          '@nid' => $node->id(),
        ]);
        $result['status'] = 'skipped_type';
        return $result;
      }
    }

    // Fenster-Check: Gutschrift nur innerhalb [start_date, end_date].
    // Feldwerte sind Datums-Strings (Y-m-d\TH:i:s) -> strtotime(), nie (int)-Cast.
    $now = $this->time->getRequestTime();
    $start_raw = $challenge->get('start_date')->value;
    $end_raw = $challenge->get('end_date')->value;
    $start_ts = $start_raw ? strtotime((string) $start_raw) : FALSE;
    $end_ts = $end_raw ? strtotime((string) $end_raw) : FALSE;
    if (($start_ts !== FALSE && $now < $start_ts) || ($end_ts !== FALSE && $now > $end_ts)) {
      $this->logger->warning('Challenge @cid: Beitrag @nid liegt ausserhalb des Zeitfensters – keine Gutschrift.', [
        '@cid' => $challenge_id,
        '@nid' => $node->id(),
      ]);
      $result['status'] = 'skipped_window';
      return $result;
    }

    $credits = (int) $challenge->get('credits_per_unit')->value;
    $author_id = (int) $node->getOwnerId();

    $transaction = $this->database->startTransaction('aeo_challenges_contribution');
    try {
      $contribution = $contribution_storage->create([
        'ref_type' => 'node',
        'ref_id' => $node->id(),
        'user_id' => $author_id,
        'challenge_id' => $challenge_id,
        'credits_awarded' => $credits,
        'created' => $this->time->getRequestTime(),
      ]);
      $contribution->save();

      $this->creditService->addCredits($author_id, $challenge_id, $credits, 'Beitrag #' . $node->id());

      if ($challenge->get('total_credits')->value === NULL) {
        $challenge->set('total_credits', (int) $challenge->get('target_units')->value * (int) $challenge->get('credits_per_unit')->value);
      }
      $remaining = (int) $challenge->get('total_credits')->value - $credits;
      $remaining_before = (int) $challenge->get('total_credits')->value;
      $challenge->set('total_credits', $remaining);
      $frozen = FALSE;
      if ($remaining_before > 0 && $remaining <= 0 && $challenge->get('status')->value === 'active') {
        $challenge->set('status', 'frozen');
        $challenge->set('frozen_at', $this->time->getRequestTime());
        $frozen = TRUE;
      }
      $challenge->save();
    }
    catch (\Throwable $e) {
      $transaction->rollBack();
      $challenge_storage->resetCache([$challenge_id]);
      $contribution_storage->resetCache();

      $existing_ids = $contribution_storage->getQuery()
        ->accessCheck(FALSE)
        ->condition('ref_type', 'node')
        ->condition('ref_id', $node->id())
        ->range(0, 1)
        ->execute();
      if (!empty($existing_ids)) {
        $result['status'] = 'exists';
        $result['contribution_id'] = (int) reset($existing_ids);
        return $result;
      }

      $this->logger->error('Gutschrift für Beitrag @nid (Challenge @cid) fehlgeschlagen: @message', [
        '@nid' => $node->id(),
        '@cid' => $challenge_id,
        '@message' => $e->getMessage(),
      ]);
      if ($this->notificationService !== NULL) {
        $this->notificationService->notifyCreditGrantFailed((int) $node->id(), $challenge_id, $e->getMessage());
      }
      $result['status'] = 'credit_failed';
      return $result;
    }

    if ($frozen) {
      $this->logger->warning('Challenge frozen: Challenge @cid durch Beitrag @nid auf den Zählerstand 0 gesetzt.', [
        '@cid' => $challenge_id,
        '@nid' => $node->id(),
      ]);
      if ($this->notificationService !== NULL) {
        try {
          $this->notificationService->notifyAdmin('challenge_frozen', [
            'challenge_id' => $challenge_id,
            'title' => (string) $challenge->label(),
            'trigger' => 'Beitrag #' . $node->id(),
          ]);
        }
        catch (\Throwable $e) {
          $this->logger->error('Freeze-Mail für Challenge @cid fehlgeschlagen: @message', [
            '@cid' => $challenge_id,
            '@message' => $e->getMessage(),
          ]);
        }
      }
    }

    return ['status' => 'granted', 'contribution_id' => (int) $contribution->id(), 'credits' => $credits];
  }

  /**
   * Awards the standard compensation for a published node without challenge.
   *
   * Only the bundle 'blog' is compensated (Standardvergütung laut Regelblatt);
   * all other bundles are skipped. No challenge is touched, so nothing counts
   * towards Ziel/total_credits/Freeze. Idempotent per node like the challenge
   * path (ref_type 'node' + ref_id).
   */
  private function grantStandardCompensation(NodeInterface $node): array {
    $result = ['status' => 'skipped', 'contribution_id' => NULL, 'credits' => 0];

    if ($node->bundle() !== 'blog') {
      return $result;
    }

    $credits = StandardCompensation::forType('blog');
    $contribution_storage = $this->entityTypeManager->getStorage('team_contribution');
    $existing_ids = $contribution_storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('ref_type', 'node')
      ->condition('ref_id', $node->id())
      ->range(0, 1)
      ->execute();
    if (!empty($existing_ids)) {
      $result['status'] = 'exists';
      $result['contribution_id'] = (int) reset($existing_ids);
      return $result;
    }

    $author_id = (int) $node->getOwnerId();
    $transaction = $this->database->startTransaction('aeo_challenges_contribution');
    try {
      $contribution = $contribution_storage->create([
        'ref_type' => 'node',
        'ref_id' => $node->id(),
        'user_id' => $author_id,
        'challenge_id' => 0,
        'credits_awarded' => $credits,
        'created' => $this->time->getRequestTime(),
      ]);
      $contribution->save();

      $this->creditService->addCredits($author_id, 0, $credits, 'Standardvergütung (ohne Challenge) — Beitrag #' . $node->id());
    }
    catch (\Throwable $e) {
      $transaction->rollBack();
      $contribution_storage->resetCache();

      $existing_ids = $contribution_storage->getQuery()
        ->accessCheck(FALSE)
        ->condition('ref_type', 'node')
        ->condition('ref_id', $node->id())
        ->range(0, 1)
        ->execute();
      if (!empty($existing_ids)) {
        $result['status'] = 'exists';
        $result['contribution_id'] = (int) reset($existing_ids);
        return $result;
      }

      $this->logger->error('Standardvergütung für Beitrag @nid fehlgeschlagen: @message', [
        '@nid' => $node->id(),
        '@message' => $e->getMessage(),
      ]);
      if ($this->notificationService !== NULL) {
        $this->notificationService->notifyCreditGrantFailed((int) $node->id(), 0, $e->getMessage());
      }
      $result['status'] = 'credit_failed';
      return $result;
    }

    return ['status' => 'credited_standard', 'contribution_id' => (int) $contribution->id(), 'credits' => $credits];
  }

}
