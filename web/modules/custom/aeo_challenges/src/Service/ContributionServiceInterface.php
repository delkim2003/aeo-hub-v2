<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Service;

use Drupal\node\NodeInterface;

/**
 * Interface for the contribution service.
 */
interface ContributionServiceInterface {

  /**
   * Awards challenge credits for a published node assigned to a challenge.
   *
   * Idempotent per node: at most one contribution (ref_type 'node' + ref_id)
   * is ever created, regardless of how often this is called.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The node to grant credits for.
   *
   * @return array
   *   Array with keys:
   *   - status: 'granted', 'granted_overshoot', 'credited_standard', 'exists',
   *     'skipped', 'skipped_type', 'skipped_window', 'submitted_after_freeze',
   *     'no_teamer_owner' or 'credit_failed'.
   *   - contribution_id: The team_contribution ID, or NULL.
   *   - credits: The awarded credits, 0 if none were awarded.
   */
  public function grantForPublishedNode(NodeInterface $node): array;

  /**
   * Reverses the booking of a deleted social submission (Orphan-Protection).
   *
   * When an approved team_social_submission is deleted, its contribution and
   * credit booking must not survive as orphans (Fund P2-3, Audit 20.12.2026:
   * contribution ref 'social' #19 + 50 credits outlived their submission).
   * Creates a mirror (negative) credit booking and removes the contribution,
   * both in one transaction. No-op when no contribution exists.
   *
   * @param int $submission_id
   *   The deleted team_social_submission ID.
   * @param int $user_id
   *   The user the original booking was credited to.
   *
   * @return array{status: string, credits: int}
   *   Array with keys:
   *   - status: 'reversed', 'nothing_to_reverse' or 'reversal_failed'.
   *   - credits: The reversed credit amount (0 if none).
   */
  public function revokeForDeletedSubmission(int $submission_id, int $user_id): array;

  /**
   * Reverses the booking of a deleted content node.
   *
   * The original ledger rows stay, a negative mirror booking is added. The
   * booking is capped at the current balance, which therefore never drops
   * below 0. The remainder (credits already spent) is waived and logged.
   *
   * @param int $node_id
   *   The deleted node ID.
   * @param int $user_id
   *   Fallback user ID if the contribution has none.
   *
   * @return array<string, mixed>
   *   Array with 'status' and 'credits'.
   */
  public function revokeForDeletedNode(int $node_id, int $user_id): array;

}
