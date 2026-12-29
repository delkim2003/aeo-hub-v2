<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_challenges\Kernel;

use Drupal\aeo_challenges\Controller\ChallengeAdminController;
use Drupal\aeo_challenges\Controller\ChallengeTeamerController;
use Drupal\aeo_challenges\Entity\TeamChallenge;
use Drupal\aeo_challenges\Entity\TeamRedemption;
use Drupal\aeo_challenges\Entity\TeamReward;
use Drupal\aeo_challenges\Entity\TeamSocialSubmission;
use Drupal\aeo_challenges\Form\RewardRedeemForm;
use Drupal\file\Entity\File;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\user\Entity\User;
use Drupal\user\UserInterface;

/**
 * Kleine Audit-Funde: R17, R19, R21, D6 und D7.
 *
 * @group aeo_challenges
 */
final class FixPackage19KernelTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system', 'user', 'node', 'field', 'text', 'file', 'image', 'link',
    'block_content', 'dblog', 'media', 'ai', 'options', 'datetime', 'filter',
    'entity_reference_revisions',
    'paragraphs', 'aeo_multihub', 'aeo_sov', 'aeo_hub', 'aeo_analytics',
    'aeo_challenges',
  ];

  /**
   * Ein normales Teamer-Konto.
   */
  private UserInterface $teamer;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    foreach ([
      'user', 'node', 'file', 'team_challenge', 'team_reward', 'team_credit',
      'team_contribution', 'team_redemption', 'team_social_submission',
    ] as $entity_type) {
      $this->installEntitySchema($entity_type);
    }
    $this->installSchema('dblog', ['watchdog']);
    $this->installSchema('user', ['users_data']);
    $this->installSchema('file', ['file_usage']);
    $this->installSchema('node', ['node_access']);
    $this->installSchema('aeo_challenges', ['team_submission_file_hash']);
    $this->installConfig(['system', 'user', 'filter', 'aeo_challenges']);
    $this->config('system.mail')->set('interface.default', 'test_mail_collector')->save();
    NodeType::create(['type' => 'autor', 'name' => 'Autor'])->save();
    NodeType::create(['type' => 'blog', 'name' => 'Blog'])->save();
    NodeType::create(['type' => 'video', 'name' => 'Video'])->save();

    User::create(['name' => 'root', 'status' => 1])->save();
    $this->teamer = User::create(['name' => 'teamer_a', 'mail' => 'a@example.com', 'status' => 1]);
    $this->teamer->save();
    $this->container->get('current_user')->setAccount($this->teamer);
  }

  /**
   * R17: Eine Einreichung mit Video heisst in der Liste "Video".
   */
  public function testSubmissionListNamesVideo(): void {
    $file = File::create(['uri' => 'public://clip.mp4', 'filename' => 'clip.mp4']);
    $file->save();
    TeamSocialSubmission::create([
      'user_id' => $this->teamer->id(),
      'challenge_id' => 0,
      'video' => ['target_id' => $file->id()],
      'status' => 'approved',
    ])->save();

    $build = ChallengeTeamerController::create($this->container)->mySubmissions();
    $row = json_encode(array_values($build['table']['#rows'])[0]);
    $this->assertStringContainsString('"Video"', $row);
  }

  /**
   * R19: Inaktive und abgelaufene Praemien fehlen im Formular.
   */
  public function testRedeemFormHidesUnavailableRewards(): void {
    $rewards = [
      'aktiv' => [],
      'inaktiv' => ['is_active' => 0],
      'abgelaufen' => ['valid_until' => '2000-01-01'],
      'spaeter' => ['valid_from' => '2999-01-01'],
    ];
    foreach ($rewards as $name => $values) {
      $reward = TeamReward::create(['name' => $name, 'credits_cost' => 10] + $values);
      $reward->save();
      $rewards[$name] = 'redeem_' . $reward->id();
    }

    $form = $this->container->get('form_builder')->getForm(RewardRedeemForm::class);
    $this->assertCount(1, $form['rewards']['#rows']);
    $this->assertArrayHasKey($rewards['aktiv'], $form['actions']);
    foreach (['inaktiv', 'abgelaufen', 'spaeter'] as $name) {
      $this->assertArrayNotHasKey($rewards[$name], $form['actions'], $name);
    }
  }

  /**
   * R21: Geloeschte Beitraege werden gegengebucht, die Buchung bleibt.
   */
  public function testDeletedContentIsReversed(): void {
    $challenge = TeamChallenge::create([
      'title' => 'Aktion',
      'status' => 'active',
      'target' => 100,
      'credits_per_unit' => 70,
    ]);
    $challenge->save();
    $blog = $this->publish('blog');
    $video = $this->publish('video', (int) $challenge->id());
    $standard = $this->balance() - 70;
    $this->assertGreaterThan(0, $standard);

    // Ohne Ausgaben greift die Grenze bei 0 nicht: voller Storno.
    $video->delete();
    $this->assertSame($standard, $this->balance());
    $blog->delete();
    $this->assertSame(0, $this->balance());

    $storage = $this->container->get('entity_type.manager')->getStorage('team_credit');
    $this->assertCount(4, $storage->loadMultiple(), 'Gutschriften und Gegenbuchungen bleiben stehen.');
    $this->assertCount(0, $this->container->get('entity_type.manager')->getStorage('team_contribution')->loadMultiple());
  }

  /**
   * R21: Ein schon verfallener Beitrag wird nicht noch einmal abgezogen.
   */
  public function testExpiredCreditIsNotReversedTwice(): void {
    $blog = $this->publish('blog');
    $credits = $this->container->get('aeo_challenges.credit_service');
    $this->assertSame(1, $credits->expireCredits(time() + 800 * 86400));
    $credits->addCredits((int) $this->teamer->id(), 0, 40, 'neu');

    $blog->delete();
    $this->assertSame(40, $this->balance());
  }

  /**
   * R21: Bereits ausgegebene Credits druecken den Saldo nie unter 0.
   */
  public function testReversalNeverDropsBelowZero(): void {
    $first = $this->publish('blog');
    $earned = $this->balance();
    $second = $this->publish('blog');
    $spent = $earned + 10;
    $this->book(-$spent, ['source' => 'redeem_debit', 'redemption_id' => 1]);
    $rest = $this->balance();
    $this->assertGreaterThan(0, $rest);
    $this->assertLessThan($earned, $rest);

    // Nur der Rest wird storniert.
    $first->delete();
    $this->assertSame(0, $this->balance());

    // Ohne Guthaben entsteht keine Gegenbuchung.
    $second->delete();
    $this->assertSame(0, $this->balance());

    $entity_type_manager = $this->container->get('entity_type.manager');
    $amounts = [];
    foreach ($entity_type_manager->getStorage('team_credit')->loadMultiple() as $row) {
      $amounts[] = (int) $row->get('amount')->value;
    }
    $this->assertSame([$earned, $earned, -$spent, -$rest], $amounts);
    $this->assertCount(0, $entity_type_manager->getStorage('team_contribution')->loadMultiple());
  }

  /**
   * SLA-Warnung nur bei offenen Einloesungen, die aelter als 2 Tage sind.
   */
  public function testRedemptionOverviewShowsSlaWarning(): void {
    $redemption = TeamRedemption::create([
      'user_id' => $this->teamer->id(),
      'reward_id' => 1,
      'credits_cost' => 10,
      'status' => 'pending',
      'created' => time() - 3600,
    ]);
    $redemption->save();
    $this->assertStringNotContainsString('SLA-Überzug', $this->renderRedemptions());

    $redemption->set('created', time() - 3 * 86400)->save();
    $this->assertStringContainsString('SLA-Überzug', $this->renderRedemptions());

    // Erledigte Einloesungen werden nicht angemahnt.
    $redemption->set('status', 'approved')->save();
    $this->assertStringNotContainsString('SLA-Überzug', $this->renderRedemptions());
  }

  /**
   * D6: Die Ablauf-Warnung nennt den Rest nach Einloesungen.
   */
  public function testExpiryWarningNamesRemainder(): void {
    $uid = (int) $this->teamer->id();
    $soon = time() + 7 * 86400;
    $this->book(100, ['expires_at' => $soon]);
    $this->book(-60, ['source' => 'redeem_debit', 'redemption_id' => 1]);

    aeo_challenges_send_credit_expiry_warnings();
    $mails = $this->container->get('state')->get('system.test_mail_collector', []);
    $this->assertCount(1, $mails);
    $this->assertStringContainsString('Deine 40 Credits', $mails[0]['body']);

    // Voll eingeloest: keine zweite Mail.
    $this->container->get('state')->set('system.test_mail_collector', []);
    $this->book(30, ['user_id' => $uid, 'expires_at' => $soon]);
    $this->book(-70, ['source' => 'redeem_debit', 'redemption_id' => 2]);
    aeo_challenges_send_credit_expiry_warnings();
    $this->assertSame([], $this->container->get('state')->get('system.test_mail_collector', []));
  }

  /**
   * D7: Alle Ranglisten zaehlen Verdienst, nicht Einloesung oder Verfall.
   */
  public function testLeaderboardsCountEarningsOnly(): void {
    $this->book(100);
    $this->book(-10, ['source' => 'Storno Beitrag #1 (gelöscht)']);
    $this->book(-60, ['source' => 'redeem_debit', 'redemption_id' => 1]);
    $this->book(60, ['source' => 'redeem_refund', 'redemption_id' => 1]);
    $this->book(-20, ['source' => 'redeem_debit', 'redemption_id' => 2]);
    $this->book(-30, ['source' => 'expiry_debit']);

    $board = $this->container->get('aeo_challenges.leaderboard_service');
    $this->assertSame(90, $board->getLeaderboard()[0]['credits']);
    $this->assertSame(90, $board->getWeeklyLeaderboard()[0]['credits']);
    $this->assertSame(90, $board->getUserWeeklyProgress((int) $this->teamer->id())['this_week']);
  }

  /**
   * D7: 24 Monate sind zwei Jahre, nicht 720 Tage.
   */
  public function testExpiryPeriodIsTwoYears(): void {
    $credits = $this->container->get('aeo_challenges.credit_service');
    $this->assertSame(730 * 86400, $credits->getCreditExpirySeconds());
    $this->config('aeo_challenges.settings')->set('credit_expiry_months', 12)->save();
    $this->assertSame(365 * 86400, $credits->getCreditExpirySeconds());
  }

  /**
   * Rendert die Einloesungs-Uebersicht.
   */
  private function renderRedemptions(): string {
    $build = ChallengeAdminController::create($this->container)->redemptions();
    return (string) $this->container->get('renderer')->renderRoot($build);
  }

  /**
   * Legt einen Beitrag an und veroeffentlicht ihn.
   */
  private function publish(string $bundle, ?int $challenge_id = NULL): Node {
    $node = Node::create([
      'type' => $bundle,
      'title' => $bundle,
      'uid' => $this->teamer->id(),
      'status' => 1,
      'team_challenge_id' => $challenge_id,
    ]);
    $node->save();
    return $node;
  }

  /**
   * Schreibt eine Ledger-Zeile fuer den Teamer.
   */
  private function book(int $amount, array $values = []): void {
    $this->container->get('entity_type.manager')->getStorage('team_credit')->create($values + [
      'user_id' => $this->teamer->id(),
      'amount' => $amount,
      'source' => 'test',
      'expires_at' => 0,
    ])->save();
  }

  /**
   * Liefert den Kontostand des Teamers.
   */
  private function balance(): int {
    return $this->container->get('aeo_challenges.credit_service')->getBalance((int) $this->teamer->id());
  }

}
