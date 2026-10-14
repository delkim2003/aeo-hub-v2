<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Service;

use Drupal\aeo_challenges\Entity\TeamChallenge;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Service that completes team challenges and distributes the bonus pot.
 */
final class ChallengeCompletionService implements ChallengeCompletionServiceInterface {

  /**
   * The logger channel for this module.
   *
   * @var \Psr\Log\LoggerInterface
   */
  private readonly LoggerInterface $logger;

  /**
   * Constructs a ChallengeCompletionService.
   */
  public function __construct(
    private readonly CreditServiceInterface $creditService,
    private readonly ChallengeProgressServiceInterface $progressService,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly Connection $database,
    private readonly TimeInterface $time,
    LoggerInterface $logger,
    private readonly ?NotificationServiceInterface $notificationService = NULL,
  ) {
    $this->logger = $logger;
  }

  /**
   * {@inheritdoc}
   */
  public function checkAndComplete(int $userId): int {
    $storage = $this->entityTypeManager->getStorage('team_challenge');
    $query = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('status', 'active');
    $ids = $query->execute();

    if (empty($ids)) {
      return 0;
    }

    $completed = 0;
    $entities = $storage->loadMultiple($ids);

    foreach ($entities as $challenge) {
      /** @var \Drupal\Core\Entity\ContentEntityInterface $challenge */
      $challengeId = (int) $challenge->id();

      if ($this->isAlreadyCompleted($userId, $challengeId)) {
        continue;
      }

      $metric = $challenge->get('metric')->value ?? '';
      $target = (int) $challenge->get('target')->value;
      if ($metric === '' || $target <= 0) {
        continue;
      }

      $progress = $this->progressService->getProgress($userId, $challengeId);
      if ($progress['current'] >= $progress['target']) {
        $credits = (int) $challenge->get('credits')->value;
        if ($credits === 0) {
          $credits = (int) $challenge->get('credits_per_unit')->value;
        }
        $this->creditService->addCredits(
          $userId,
          $challengeId,
          $credits,
          'Challenge completed: ' . $challenge->label(),
        );

        $this->recordCompletion($userId, $challengeId);
        $completed++;
      }
    }

    return $completed;
  }

  /**
   * {@inheritdoc}
   */
  public function complete(int $challengeId, bool $early = FALSE): array {
    $now = $this->time->getRequestTime();

    // SCHRITT 1: Atomarer Statuswechsel per db_query (NICHT Entity-API).
    // Nur bei affected_rows == 1 weiter — verhindert Doppel-Bonus atomar.
    $statement = $this->database->prepareStatement(
      "UPDATE team_challenge SET status = :status, completed_at = :completed_at WHERE id = :id AND status IN ('frozen', 'active')",
      [],
      TRUE
    );
    $statement->execute([
      ':status' => 'completed',
      ':completed_at' => $now,
      ':id' => $challengeId,
    ]);
    $affected = (int) $statement->rowCount();

    if ($affected !== 1) {
      $this->logger->info('Challenge @cid bereits abgeschlossen oder nicht abschliessbar — kein Doppel-Bonus.', [
        '@cid' => $challengeId,
      ]);
      return ['status' => 'already_completed', 'bonus' => 0, 'payouts' => []];
    }

    $storage = $this->entityTypeManager->getStorage('team_challenge');
    $storage->resetCache([$challengeId]);

    // SCHRITT 2: Bonus-Topf an alle Mitwirkenden, alles in einer Transaction.
    $contributors = $this->loadContributors($challengeId);
    if ($contributors === []) {
      $this->logger->info('Challenge @cid abgeschlossen: keine Mitwirkenden — kein Bonus.', [
        '@cid' => $challengeId,
      ]);
      $result = ['status' => 'completed_no_contributors', 'bonus' => 0, 'payouts' => []];
      $this->sendCompletionMails($challengeId, $result, $early);
      return $result;
    }

    $challenge = $storage->load($challengeId);
    $pot = $challenge instanceof TeamChallenge ? (int) $challenge->get('bonus_credits')->value : 0;
    $mode = $challenge instanceof TeamChallenge ? (string) $challenge->get('bonus_mode')->value : 'equal';
    $payouts = $this->calculatePayouts($contributors, $pot, $mode);

    $transaction = $this->database->startTransaction('aeo_challenges_bonus');
    try {
      foreach ($payouts as $uid => $amount) {
        if ($amount > 0) {
          $this->creditService->addCredits((int) $uid, $challengeId, (int) $amount, 'challenge_bonus');
        }
      }
    }
    catch (\Throwable $e) {
      $transaction->rollBack();
      $this->logger->error('Bonus-Auszahlung für Challenge @cid fehlgeschlagen (zurückgerollt): @message', [
        '@cid' => $challengeId,
        '@message' => $e->getMessage(),
      ]);
      throw $e;
    }

    // SCHRITT 3: Watchdog + Rückgabe. Mails NACH Commit.
    $result = ['status' => 'completed', 'bonus' => $pot, 'payouts' => $payouts];
    $this->logger->info('Challenge @cid abgeschlossen: Bonus-Topf @bonus an @count Mitwirkende verteilt (@details).', [
      '@cid' => $challengeId,
      '@bonus' => $pot,
      '@count' => count($payouts),
      '@details' => $this->formatPayouts($payouts),
    ]);
    $this->sendCompletionMails($challengeId, $result, $early);
    $this->sendParticipantMails($challengeId, $result);

    return $result;
  }

  /**
   * {@inheritdoc}
   */
  public function getBonusPreview(int $challengeId): array {
    $contributors = $this->loadContributors($challengeId);
    $challenge = $this->entityTypeManager->getStorage('team_challenge')->load($challengeId);
    $pot = $challenge instanceof TeamChallenge ? (int) $challenge->get('bonus_credits')->value : 0;
    $mode = $challenge instanceof TeamChallenge ? (string) $challenge->get('bonus_mode')->value : 'equal';

    return [
      'contributors' => $contributors,
      'count' => count($contributors),
      'bonus_credits' => $pot,
      'bonus_mode' => $mode,
      'payouts' => $contributors === [] ? [] : $this->calculatePayouts($contributors, $pot, $mode),
    ];
  }

  /**
   * Loads the contributors of a challenge with their contribution counts.
   *
   * @param int $challengeId
   *   The team_challenge entity ID.
   *
   * @return array
   *   Mapping of user ID => contribution count.
   */
  private function loadContributors(int $challengeId): array {
    $rows = $this->database->query(
      'SELECT user_id, COUNT(*) AS cnt FROM team_contribution WHERE challenge_id = :id GROUP BY user_id',
      [':id' => $challengeId]
    )->fetchAll();

    $contributors = [];
    foreach ($rows as $row) {
      $uid = (int) $row->user_id;
      if ($uid > 0) {
        $contributors[$uid] = (int) $row->cnt;
      }
    }

    return $contributors;
  }

  /**
   * Calculates the bonus payouts for all contributors.
   *
   * 'equal': pot is split evenly via floor(); the remainder is handed out as
   * +1 per contributor, sorted by contribution count (greatest remainder
   * method). 'proportional': share_i = floor(pot * contribs_i / total), the
   * remainder is handed out sorted by share size. The sum of the payouts is
   * always exactly the pot.
   *
   * @param array $contributors
   *   Mapping of user ID => contribution count.
   * @param int $pot
   *   The bonus pot.
   * @param string $mode
   *   'equal' or 'proportional'.
   *
   * @return array
   *   Mapping of user ID => credits.
   *
   * @throws \LogicException
   *   When the payout sum does not equal the pot.
   */
  private function calculatePayouts(array $contributors, int $pot, string $mode): array {
    $payouts = array_fill_keys(array_keys($contributors), 0);
    $count = count($payouts);
    if ($pot <= 0 || $count === 0) {
      return $payouts;
    }

    if ($mode === 'proportional') {
      $total = array_sum($contributors);
      $order = [];
      foreach ($contributors as $uid => $contribs) {
        $share = $total > 0 ? intdiv($pot * (int) $contribs, (int) $total) : 0;
        $payouts[$uid] = $share;
        $order[$uid] = $share;
      }
    }
    else {
      $base = intdiv($pot, $count);
      $order = [];
      foreach ($contributors as $uid => $contribs) {
        $payouts[$uid] = $base;
        $order[$uid] = (int) $contribs;
      }
    }

    // Rest nach groesste-Reste-Methode: +1 reihum in der sortierten Reihenfolge.
    $rest = $pot - array_sum($payouts);
    if ($rest > 0) {
      $sorted = array_keys($payouts);
      usort($sorted, static function (int $a, int $b) use ($order): int {
        if ($order[$a] === $order[$b]) {
          return $a <=> $b;
        }
        return $order[$b] <=> $order[$a];
      });
      foreach (array_slice($sorted, 0, $rest) as $uid) {
        $payouts[$uid]++;
      }
    }

    if (array_sum($payouts) !== $pot) {
      throw new \LogicException(sprintf('Bonus payouts sum %d does not equal the pot %d.', array_sum($payouts), $pot));
    }

    return $payouts;
  }

  /**
   * Sends the completion mails after the commit.
   *
   * Per contributor a user mail (fallback: Watchdog) plus the admin
   * distribution mails (status change and bonus payout) to Philipp.
   *
   * @param int $challengeId
   *   The team_challenge entity ID.
   * @param array $result
   *   The complete() result array.
   * @param bool $early
   *   TRUE when the challenge was ended early.
   */
  private function sendCompletionMails(int $challengeId, array $result, bool $early): void {
    $challenge = $this->entityTypeManager->getStorage('team_challenge')->load($challengeId);
    $title = $challenge ? (string) $challenge->label() : 'Challenge ' . $challengeId;

    foreach ($result['payouts'] as $uid => $amount) {
      if ($this->notificationService !== NULL) {
        try {
          $this->notificationService->notifyUser((int) $uid, 'challenge_bonus', [
            'challenge_id' => $challengeId,
            'title' => $title,
            'amount' => (int) $amount,
          ]);
          continue;
        }
        catch (\Throwable $e) {
          $this->logger->error('Bonus-Mail an User @uid (Challenge @cid) fehlgeschlagen: @message', [
            '@uid' => $uid,
            '@cid' => $challengeId,
            '@message' => $e->getMessage(),
          ]);
        }
      }
      // Fallback: Watchdog.
      $this->logger->info('Challenge-Bonus: User @uid erhaelt @amount Credits (Challenge @cid).', [
        '@uid' => $uid,
        '@amount' => (int) $amount,
        '@cid' => $challengeId,
      ]);
    }

    $mail_params = [
      'challenge_id' => $challengeId,
      'title' => $title,
      'bonus' => (int) $result['bonus'],
      'count' => count($result['payouts']),
      'details' => $this->formatPayouts($result['payouts']),
    ];

    if ($this->notificationService !== NULL) {
      // Mail an Philipp: Bonus-Verteilung.
      try {
        $this->notificationService->notifyAdmin('challenge_bonus_payout', $mail_params);
      }
      catch (\Throwable $e) {
        $this->logger->error('Bonus-Verteilungs-Mail für Challenge @cid fehlgeschlagen: @message', [
          '@cid' => $challengeId,
          '@message' => $e->getMessage(),
        ]);
      }
      // Mail an Philipp: Statuswechsel.
      try {
        $this->notificationService->notifyAdmin($early ? 'challenge_completed_early' : 'challenge_completed_admin', $mail_params);
      }
      catch (\Throwable $e) {
        $this->logger->error('Abschluss-Mail für Challenge @cid fehlgeschlagen: @message', [
          '@cid' => $challengeId,
          '@message' => $e->getMessage(),
        ]);
      }
    }
    else {
      $this->logger->info('Challenge @cid abgeschlossen (@status): Bonus @bonus, @details', [
        '@cid' => $challengeId,
        '@status' => $result['status'],
        '@bonus' => (int) $result['bonus'],
        '@details' => $mail_params['details'],
      ]);
    }
  }

  /**
   * Sends the completion mail to every involved teamer.
   *
   * One 'challenge_completed' mail per contributor (the payouts mapping
   * contains all contributors as keys). Mail failures are logged and never
   * break the completion run.
   *
   * @param int $challengeId
   *   The team_challenge entity ID.
   * @param array $result
   *   The complete() result array.
   */
  private function sendParticipantMails(int $challengeId, array $result): void {
    if ($this->notificationService === NULL) {
      return;
    }

    $challenge = $this->entityTypeManager->getStorage('team_challenge')->load($challengeId);
    $title = $challenge ? (string) $challenge->label() : 'Challenge ' . $challengeId;

    foreach (array_keys($result['payouts']) as $uid) {
      try {
        $this->notificationService->notifyUser((int) $uid, 'challenge_completed', [
          'challenge_id' => $challengeId,
          'title' => $title,
        ]);
      }
      catch (\Throwable $e) {
        $this->logger->error('Abschluss-Mail an User @uid (Challenge @cid) fehlgeschlagen: @message', [
          '@uid' => $uid,
          '@cid' => $challengeId,
          '@message' => $e->getMessage(),
        ]);
      }
    }
  }

  /**
   * Formats a payouts mapping as a readable string.
   *
   * @param array $payouts
   *   Mapping of user ID => credits.
   *
   * @return string
   *   The formatted string.
   */
  private function formatPayouts(array $payouts): string {
    $parts = [];
    foreach ($payouts as $uid => $amount) {
      $parts[] = 'UID ' . $uid . ': ' . $amount;
    }

    return $parts ? implode(', ', $parts) : '-';
  }

  /**
   * Checks if a user has already completed a specific challenge.
   */
  private function isAlreadyCompleted(int $userId, int $challengeId): bool {
    $result = $this->database->select('aeo_challenge_completions', 'c')
      ->condition('user_id', $userId)
      ->condition('challenge_id', $challengeId)
      ->countQuery()
      ->execute()
      ->fetchField();

    return (int) $result > 0;
  }

  /**
   * Records that a user has completed a challenge.
   */
  private function recordCompletion(int $userId, int $challengeId): void {
    $this->database->merge('aeo_challenge_completions')
      ->keys([
        'user_id' => $userId,
        'challenge_id' => $challengeId,
      ])
      ->fields([
        'completed_at' => $this->time->getRequestTime(),
      ])
      ->execute();
  }

}
