<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_feedback\Kernel;

use Drupal\aeo_feedback\Form\FeedbackForm;
use Drupal\Core\Form\FormState;
use Drupal\KernelTests\KernelTestBase;
use Drupal\user\Entity\User;

/**
 * N22: Empfaenger aus der Config, keine leere Zusage.
 *
 * @group aeo_feedback
 */
final class FeedbackMailKernelTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['system', 'user', 'options', 'filter', 'text', 'aeo_feedback'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('team_feedback');
    $this->config('system.mail')->set('interface.default', 'test_mail_collector')->save();
    $user = User::create(['name' => 'teamer', 'status' => 1]);
    $user->save();
    $this->container->get('current_user')->setAccount($user);
  }

  /**
   * Die Mail geht an die Website-Adresse aus system.site.
   */
  public function testMailGoesToSiteAddress(): void {
    $this->config('system.site')->set('mail', 'team@example.com')->save();
    $this->send();

    $mails = $this->container->get('state')->get('system.test_mail_collector', []);
    $this->assertSame(['team@example.com'], array_column($mails, 'to'));
  }

  /**
   * Ohne Versand bleibt der Eintrag, ohne Versprechen eines Nachversands.
   */
  public function testFailedMailPromisesNothing(): void {
    $this->config('system.site')->set('mail', '')->save();
    $this->send();

    $this->assertSame([], $this->container->get('state')->get('system.test_mail_collector', []));
    $status = (string) $this->container->get('messenger')->messagesByType('status')[0];
    $this->assertStringContainsString('konnte nicht versendet werden', $status);
    $this->assertStringNotContainsString('nachgeholt', $status);
    $storage = $this->container->get('entity_type.manager')->getStorage('team_feedback');
    $this->assertCount(1, $storage->loadMultiple());
  }

  /**
   * Sendet das Formular ab.
   */
  private function send(): void {
    $form_state = (new FormState())->setValues([
      'category' => 'bug',
      'subject' => 'Betreff',
      'message' => 'Text',
    ]);
    $form = [];
    FeedbackForm::create($this->container)->submitForm($form, $form_state);
  }

}
