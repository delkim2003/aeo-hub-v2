<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_multihub\Kernel;

use Drupal\Core\Form\FormState;
use Drupal\Core\Session\AnonymousUserSession;
use Drupal\KernelTests\KernelTestBase;
use Drupal\user\Controller\UserController;
use Drupal\user\Entity\User;
use Drupal\user\Form\UserPasswordForm;
use Drupal\user\UserInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * S15/R11: Passwort und E-Mail nur mit Passwort oder Einmal-Link aendern.
 *
 * @group aeo_multihub
 */
final class ProfilePasswordKernelTest extends KernelTestBase {

  private const OLD_MAIL = 'alt@example.com';

  private const OLD_PASS = 'altes-Passwort-1';

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system', 'user', 'node', 'field', 'text', 'file', 'image', 'link',
    'block_content', 'dblog', 'media', 'ai', 'options', 'datetime', 'filter',
    'views', 'entity_reference_revisions', 'paragraphs', 'aeo_multihub',
    'aeo_sov', 'aeo_hub',
  ];

  /**
   * Das bearbeitete Konto.
   */
  private UserInterface $account;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    foreach (['user', 'node', 'aeo_hub', 'paragraph'] as $type) {
      $this->installEntitySchema($type);
    }
    $this->installSchema('user', ['users_data']);
    $this->installSchema('dblog', ['watchdog']);
    $this->installConfig(['system', 'user']);
    $this->config('system.site')->set('mail', 'site@example.com')->save();
    // Konto 1 ist der Superuser und bleibt ungenutzt.
    User::create(['name' => 'root', 'status' => 1])->save();
    $this->account = User::create([
      'name' => 'teamer_a',
      'mail' => self::OLD_MAIL,
      'pass' => self::OLD_PASS,
      'status' => 1,
    ]);
    $this->account->save();
    $this->container->get('current_user')->setAccount($this->account);
  }

  /**
   * Ohne oder mit falschem Passwort bleibt alles beim Alten.
   */
  public function testChangeWithoutCurrentPasswordIsRejected(): void {
    $changes = [
      'mail' => ['mail' => 'neu@example.com'],
      'pass' => ['pass' => $this->newPass()],
    ];
    foreach ($changes as $field => $change) {
      foreach (['', 'falsch'] as $current) {
        $form_state = $this->submitProfile($change + ['current_pass' => $current]);
        $this->assertArrayHasKey('current_pass', $form_state->getErrors(), "$field/$current");
        $this->assertUnchanged();
      }
    }
  }

  /**
   * Das Feld ist sichtbar, und das Flag wird nicht pauschal gesetzt.
   */
  public function testProfileFormAsksForCurrentPassword(): void {
    $form_state = new FormState();
    $form = $this->container->get('form_builder')->buildForm($this->profileForm(), $form_state);
    $this->assertTrue($form['account']['current_pass']['#access']);
    $this->assertEmpty($form_state->get('user_pass_reset'));
  }

  /**
   * Andere Felder lassen sich weiter ohne Passwort speichern.
   */
  public function testOtherChangesNeedNoPassword(): void {
    $form_state = $this->submitProfile(['name' => 'teamer_b']);
    $this->assertSame([], $form_state->getErrors());
    $this->assertSame('teamer_b', $this->reload()->getAccountName());
  }

  /**
   * Mit korrektem Passwort gehen beide Aenderungen durch.
   */
  public function testChangeWithCurrentPassword(): void {
    $form_state = $this->submitProfile([
      'mail' => 'neu@example.com',
      'pass' => $this->newPass(),
      'current_pass' => self::OLD_PASS,
    ]);
    $this->assertSame([], $form_state->getErrors());
    $this->assertSame('neu@example.com', $this->reload()->getEmail());
    $this->assertPassword('neues-Passwort-2');
  }

  /**
   * Der Einmal-Link geht an die bisherige Adresse.
   */
  public function testOneTimeLinkIsSentToOldAddress(): void {
    $form_state = new FormState();
    $this->container->get('form_builder')->submitForm(UserPasswordForm::class, $form_state);
    $this->assertSame([], $form_state->getErrors());
    $mails = $this->container->get('state')->get('system.test_mail_collector', []);
    $this->assertCount(1, $mails);
    $this->assertSame(self::OLD_MAIL, $mails[0]['to']);
  }

  /**
   * Gueltiger Einmal-Link: Aenderung ohne aktuelles Passwort.
   */
  public function testValidOneTimeLink(): void {
    $token = $this->useOneTimeLink(time());
    $this->assertNotNull($token);
    $form_state = $this->submitProfile([
      'mail' => 'neu@example.com',
      'pass' => $this->newPass(),
    ], $token);
    $this->assertSame([], $form_state->getErrors());
    $this->assertSame('neu@example.com', $this->reload()->getEmail());
    $this->assertPassword('neues-Passwort-2');
  }

  /**
   * Abgelaufener Link und fremdes Token schalten nichts frei.
   */
  public function testExpiredOrForgedOneTimeLink(): void {
    $this->account->setLastLoginTime(time() - 200000)->save();
    $this->assertNull($this->useOneTimeLink(time() - 86401));

    foreach (['erfunden', NULL] as $token) {
      $form_state = $this->submitProfile(['pass' => $this->newPass()], $token);
      $this->assertArrayHasKey('current_pass', $form_state->getErrors());
      $this->assertUnchanged();
    }

    // Echtes Token in der Session, falsches in der URL.
    $this->assertNotNull($this->useOneTimeLink(time()));
    $form_state = $this->submitProfile(['pass' => $this->newPass()], 'erfunden');
    $this->assertArrayHasKey('current_pass', $form_state->getErrors());
    $this->assertUnchanged();
  }

  /**
   * Ohne Sitzung und als fremder User gibt es keinen Zugriff.
   */
  public function testStrangersHaveNoAccess(): void {
    $other = User::create(['name' => 'fremd', 'status' => 1]);
    $other->save();
    $access = $this->container->get('access_manager');
    foreach ([new AnonymousUserSession(), $other] as $visitor) {
      $this->assertFalse($this->account->access('update', $visitor));
      $this->assertFalse($access->checkNamedRoute('entity.user.edit_form', ['user' => $this->account->id()], $visitor));
    }
    $this->assertTrue($access->checkNamedRoute('entity.user.edit_form', ['user' => $this->account->id()], $this->account));
  }

  /**
   * Liefert das Profil-Formularobjekt fuer das Testkonto.
   */
  private function profileForm(): object {
    return $this->container->get('entity_type.manager')
      ->getFormObject('user', 'default')
      ->setEntity($this->reload());
  }

  /**
   * Sendet das Profilformular ab, optional mit Einmal-Link-Token in der URL.
   *
   * @param array<string, mixed> $values
   *   Geaenderte Werte.
   * @param string|null $token
   *   Wert von pass-reset-token.
   */
  private function submitProfile(array $values, ?string $token = NULL): FormState {
    $this->pushRequest($token === NULL ? [] : ['pass-reset-token' => $token]);
    $account = $this->reload();
    $form_state = new FormState();
    $form_state->setValues($values + [
      'name' => $account->getAccountName(),
      'mail' => $account->getEmail(),
      'pass' => ['pass1' => '', 'pass2' => ''],
      'current_pass' => '',
      'op' => 'Save',
    ]);
    $this->container->get('form_builder')->submitForm($this->profileForm(), $form_state);
    return $form_state;
  }

  /**
   * Loest einen Einmal-Link ueber den Core-Controller ein.
   *
   * @return string|null
   *   Das Token aus der Weiterleitung, NULL wenn der Link abgewiesen wurde.
   */
  private function useOneTimeLink(int $timestamp): ?string {
    $account = $this->reload();
    $hash = user_pass_rehash($account, $timestamp);
    $controller = UserController::create($this->container);
    $response = $controller->resetPassLogin($account->id(), $timestamp, $hash, $this->pushRequest([]));
    parse_str((string) parse_url($response->getTargetUrl(), PHP_URL_QUERY), $query);
    return isset($query['pass-reset-token']) ? (string) $query['pass-reset-token'] : NULL;
  }

  /**
   * Legt eine Anfrage mit der gemeinsamen Test-Session auf den Stack.
   *
   * @param array<string, string> $query
   *   Query-Parameter.
   */
  private function pushRequest(array $query): Request {
    $stack = $this->container->get('request_stack');
    $request = Request::create('/user/' . $this->account->id() . '/edit', 'GET', $query);
    $request->setSession($stack->getSession());
    $stack->push($request);
    return $request;
  }

  /**
   * Werte des password_confirm-Feldes.
   *
   * @return array<string, string>
   *   Beide Eingaben.
   */
  private function newPass(): array {
    return ['pass1' => 'neues-Passwort-2', 'pass2' => 'neues-Passwort-2'];
  }

  /**
   * Laedt das Konto frisch aus der Datenbank.
   */
  private function reload(): UserInterface {
    $account = $this->container->get('entity_type.manager')
      ->getStorage('user')
      ->loadUnchanged($this->account->id());
    $this->assertInstanceOf(UserInterface::class, $account);
    return $account;
  }

  /**
   * Prueft das gespeicherte Passwort.
   */
  private function assertPassword(string $password): void {
    $this->assertTrue($this->container->get('password')->check($password, (string) $this->reload()->getPassword()));
  }

  /**
   * Alter Zustand: Adresse und Passwort unveraendert.
   */
  private function assertUnchanged(): void {
    $this->assertSame(self::OLD_MAIL, $this->reload()->getEmail());
    $this->assertPassword(self::OLD_PASS);
  }

}
