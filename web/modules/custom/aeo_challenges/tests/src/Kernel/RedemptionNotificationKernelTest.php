<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_challenges\Kernel;

use Drupal\aeo_challenges\Controller\ChallengeTeamerController;
use Drupal\aeo_challenges\Entity\TeamRedemption;
use Drupal\aeo_challenges\Entity\TeamReward;
use Drupal\aeo_challenges\Exception\CreditRedeemException;
use Drupal\aeo_challenges\Service\CreditService;
use Drupal\Component\Utility\Html;
use Drupal\KernelTests\KernelTestBase;
use Drupal\user\Entity\Role;
use Drupal\user\Entity\User;
use Drupal\user\UserInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

/**
 * Admin-Mail bei Einloesungen und sichtbare Buchungsfehler (R7).
 *
 * @group aeo_challenges
 */
final class RedemptionNotificationKernelTest extends KernelTestBase {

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
   * The teamer account.
   */
  private UserInterface $teamer;

  /**
   * The session of the teamer.
   */
  private ?Session $session = NULL;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installEntitySchema('team_reward');
    $this->installEntitySchema('team_credit');
    $this->installEntitySchema('team_redemption');
    $this->installSchema('dblog', ['watchdog']);
    $this->installSchema('user', ['users_data']);
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['system', 'user']);

    User::create(['uid' => 1, 'name' => 'chef', 'mail' => 'admin@example.com'])->save();
    $this->teamer = User::create(['name' => 'teamer', 'mail' => 'teamer@example.com']);
    $this->teamer->save();
  }

  /**
   * Die Einloesung mailt genau einmal an den Admin, nie an den Teamer.
   */
  public function testRedemptionMailsAdminOnly(): void {
    $this->grant(20);
    $redemption = $this->redeem();

    $mails = $this->mails();
    $this->assertCount(1, $mails);
    $this->assertSame('aeo_challenges_redemption_created', $mails[0]['id']);
    $this->assertSame('admin@example.com', $mails[0]['to']);
    $this->assertNotContains('teamer@example.com', array_column($mails, 'to'));
    $this->assertSame((int) $redemption->id(), (int) $mails[0]['params']['redemption_id']);
    $this->assertSame([], $this->errors());
  }

  /**
   * Scheitert die Abbuchung: Rollback, Log, Hinweis und keine Mail.
   */
  public function testRedeemBookingFailureIsVisible(): void {
    $this->grant(20);
    $this->breakBookings();

    try {
      $this->redeem();
      $this->fail('Die Einloesung muss scheitern.');
    }
    catch (\Exception $e) {
      $this->assertNotInstanceOf(CreditRedeemException::class, $e);
    }

    $this->assertBookingFailureReported();
    $this->assertSame(0, $this->redemptionCount());
    $this->assertSame([], $this->mails());
  }

  /**
   * Eine fachliche Ablehnung ist kein Buchungsfehler.
   */
  public function testInsufficientBalanceIsNoBookingFailure(): void {
    try {
      $this->redeem();
      $this->fail('Ohne Guthaben darf nicht eingeloest werden.');
    }
    catch (CreditRedeemException) {
      $this->assertSame(0, $this->logCount('Buchung fehlgeschlagen%'));
      $this->assertSame([], $this->errors());
    }
  }

  /**
   * Scheitert die Rueckbuchung, bleibt die Einloesung offen und sichtbar.
   */
  public function testRejectBookingFailureIsVisible(): void {
    $this->grant(20);
    $id = (int) $this->redeem()->id();
    $this->breakBookings();

    try {
      $this->container->get('aeo_challenges.credit_service')->rejectRedemption($id);
      $this->fail('Die Rueckbuchung muss scheitern.');
    }
    catch (\Exception) {
      $this->assertBookingFailureReported();
    }

    $this->assertSame('pending', TeamRedemption::load($id)->get('status')->value);
  }

  /**
   * Auch eine gescheiterte Gutschrift wird gemeldet.
   */
  public function testGrantBookingFailureIsVisible(): void {
    $this->breakBookings();

    try {
      $this->grant(5);
      $this->fail('Die Gutschrift muss scheitern.');
    }
    catch (\Exception) {
      $this->assertBookingFailureReported();
    }
  }

  /**
   * Ohne Request (kein sichtbarer Kontext) bleibt der Logeintrag.
   */
  public function testBookingFailureWithoutRequestOnlyLogs(): void {
    $this->breakBookings();
    $service = new CreditService(
      $this->container->get('entity_type.manager'),
      $this->container->get('database'),
      $this->container->get('datetime.time'),
      $this->container->get('logger.factory'),
      $this->container->get('aeo_challenges.notification_service'),
      $this->container->get('messenger'),
      new RequestStack(),
      $this->container->get('lock'),
    );

    try {
      $service->addCredits((int) $this->teamer->id(), 0, 5);
      $this->fail('Die Gutschrift muss scheitern.');
    }
    catch (\Exception) {
      $this->assertSame(1, $this->logCount('Buchung fehlgeschlagen%'));
      $this->assertSame([], $this->errors());
    }
  }

  /**
   * Der Rueckbuchungs-Wunsch mailt an den Admin und bestaetigt das.
   */
  public function testReversalRequestConfirmsSentMail(): void {
    $this->grant(20);
    $redemption = $this->redeem();
    $this->container->get('state')->set('system.test_mail_collector', []);

    $this->requestReversal($redemption);

    $this->assertSame(['admin@example.com'], array_column($this->mails(), 'to'));
    $this->assertSame([], $this->errors());
    $this->assertCount(1, $this->container->get('messenger')->messagesByType('status'));
  }

  /**
   * Geht die Mail nicht raus, darf keine Erfolgsmeldung erscheinen.
   */
  public function testReversalRequestShowsMailFailure(): void {
    $this->grant(20);
    $redemption = $this->redeem();
    User::load(1)->delete();

    $this->requestReversal($redemption);

    $this->assertCount(1, $this->errors());
    $this->assertSame([], $this->container->get('messenger')->messagesByType('status'));
    $this->assertSame(1, $this->logCount('Reversal request for redemption%'));
  }

  /**
   * Der Button steht im gerenderten HTML, und ein Klick fragt an.
   */
  public function testReversalButtonRendersAndTriggersRequest(): void {
    $this->grant(20);
    $redemption = $this->redeem();
    $redemption->set('created', $redemption->get('created')->value - 3 * 86400)->save();
    $this->loginAsRedeemer();
    $this->container->get('state')->set('system.test_mail_collector', []);

    $links = $this->renderReversalLinks();
    $this->assertCount(1, $links);
    $this->assertSame('Rückbuchung verlangen', trim($links[0]->textContent));
    $this->assertStringContainsString('button', $links[0]->getAttribute('class'));
    $href = $links[0]->getAttribute('href');
    $this->assertStringContainsString('token=', $href);

    $response = $this->click($href);

    $this->assertSame(302, $response->getStatusCode());
    $mails = $this->mails();
    $this->assertSame(['aeo_challenges_redemption_reversal_requested'], array_column($mails, 'id'));
    $this->assertSame((int) $redemption->id(), (int) $mails[0]['params']['redemption_id']);
  }

  /**
   * Ohne gueltiges Token passiert nichts.
   */
  public function testReversalWithoutTokenIsDenied(): void {
    $this->grant(20);
    $id = $this->redeem()->id();
    $this->loginAsRedeemer();
    $this->container->get('state')->set('system.test_mail_collector', []);

    $path = '/teamer/redemption/' . $id . '/reversal-request';
    $this->assertSame(403, $this->click($path)->getStatusCode());
    $this->assertSame(403, $this->click($path . '?token=falsch')->getStatusCode());
    $this->assertSame([], $this->mails());
  }

  /**
   * Juengere Einloesungen haben noch keinen Button.
   */
  public function testNoReversalButtonForFreshRedemption(): void {
    $this->grant(20);
    $this->redeem();
    $this->loginAsRedeemer();
    $this->assertCount(0, $this->renderReversalLinks());
  }

  /**
   * Logs in the teamer with the permission to redeem.
   */
  private function loginAsRedeemer(): void {
    Role::create(['id' => 'redeemer', 'label' => 'Redeemer'])
      ->grantPermission('redeem credits')
      ->save();
    $this->teamer->addRole('redeemer');
    $this->teamer->save();
    $this->container->get('current_user')->setAccount($this->teamer);
  }

  /**
   * Renders the redeem page and returns the reversal links.
   *
   * @return \DOMElement[]
   *   The anchor elements.
   */
  private function renderReversalLinks(): array {
    $request = Request::create('/admin/team-challenges/redeem');
    $request->setSession($this->session());
    $this->container->get('request_stack')->push($request);
    $build = ChallengeTeamerController::create($this->container)->redeem();
    $html = (string) $this->container->get('renderer')->renderRoot($build);
    $this->container->get('request_stack')->pop();

    $xpath = new \DOMXPath(Html::load($html));
    return iterator_to_array($xpath->query('//a[contains(@href, "/reversal-request")]'));
  }

  /**
   * Sends a GET request through routing and access checks.
   */
  private function click(string $href): Response {
    $request = Request::create($href);
    $request->setSession($this->session());
    return $this->container->get('http_kernel')->handle($request);
  }

  /**
   * Returns the session shared by rendering and clicking.
   */
  private function session(): Session {
    return $this->session ??= new Session(new MockArraySessionStorage());
  }

  /**
   * Books credits for the teamer.
   */
  private function grant(int $amount): void {
    $this->container->get('aeo_challenges.credit_service')
      ->addCredits((int) $this->teamer->id(), 0, $amount);
  }

  /**
   * Redeems a new reward costing 8 credits.
   */
  private function redeem(): TeamRedemption {
    $reward = TeamReward::create(['name' => 'Reward', 'credits_cost' => 8]);
    $reward->save();
    $redemption = $this->container->get('aeo_challenges.credit_service')
      ->redeemCredits((int) $this->teamer->id(), (int) $reward->id(), 8);
    assert($redemption instanceof TeamRedemption);
    return $redemption;
  }

  /**
   * Submits the reversal request as the teamer.
   */
  private function requestReversal(TeamRedemption $redemption): void {
    $this->container->get('current_user')->setAccount($this->teamer);
    ChallengeTeamerController::create($this->container)->reversalRequest($redemption);
  }

  /**
   * Makes every further team_credit insert fail.
   */
  private function breakBookings(): void {
    $this->container->get('database')->schema()->dropField('team_credit', 'source');
  }

  /**
   * Asserts the log entry and the visible message.
   */
  private function assertBookingFailureReported(): void {
    $this->assertSame(1, $this->logCount('Buchung fehlgeschlagen%'));
    $errors = $this->errors();
    $this->assertCount(1, $errors);
    $this->assertStringContainsString('Buchung fehlgeschlagen', $errors[0]);
  }

  /**
   * Returns the collected mails.
   */
  private function mails(): array {
    return $this->container->get('state')->get('system.test_mail_collector', []);
  }

  /**
   * Returns the visible error messages.
   */
  private function errors(): array {
    return array_map('strval', $this->container->get('messenger')->messagesByType('error'));
  }

  /**
   * Counts watchdog entries by message pattern.
   */
  private function logCount(string $pattern): int {
    return (int) $this->container->get('database')
      ->query('SELECT COUNT(*) FROM {watchdog} WHERE message LIKE :p', [':p' => $pattern])
      ->fetchField();
  }

  /**
   * Counts all redemptions.
   */
  private function redemptionCount(): int {
    return (int) $this->container->get('database')
      ->query('SELECT COUNT(*) FROM {team_redemption}')
      ->fetchField();
  }

}
