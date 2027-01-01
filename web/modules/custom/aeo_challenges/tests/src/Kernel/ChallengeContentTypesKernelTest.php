<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_challenges\Kernel;

use Drupal\aeo_challenges\Entity\TeamChallenge;
use Drupal\Core\Form\FormState;
use Drupal\KernelTests\KernelTestBase;

/**
 * Das Challenge-Formular laesst 'profile' nur allein zu.
 *
 * @group aeo_challenges
 */
final class ChallengeContentTypesKernelTest extends KernelTestBase {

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
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('team_challenge');
    $this->installConfig(['system']);
  }

  /**
   * Der Typ 'profile' wird zusammen mit anderen abgelehnt.
   *
   * @dataProvider mixedTypes
   */
  public function testMixedProfileIsRejected(string $types): void {
    $errors = $this->submit($types);
    $this->assertSame(['content_types'], array_keys($errors));
    $this->assertStringContainsString('darf nur allein stehen', (string) $errors['content_types']);
    $this->assertSame([], TeamChallenge::loadMultiple());
  }

  /**
   * Gemischte Listen.
   */
  public static function mixedTypes(): array {
    return [
      'angehaengt' => ['blog,profile'],
      'mit Leerzeichen' => ['profile, blog'],
      'Grossschreibung' => ['Profile,BLOG'],
    ];
  }

  /**
   * Allein stehendes 'profile' und Listen ohne diesen Typ werden gespeichert.
   *
   * @dataProvider validTypes
   */
  public function testValidTypesAreSaved(string $types): void {
    $this->assertSame([], $this->submit($types));
    $this->assertCount(1, TeamChallenge::loadMultiple());
  }

  /**
   * Gueltige Listen.
   */
  public static function validTypes(): array {
    return [
      'allein' => ['profile'],
      'mit Rand' => [' Profile '],
      'Komma am Ende' => ['profile,'],
      'leer' => [''],
      'ohne profile' => ['blog,social'],
    ];
  }

  /**
   * Schickt das Anlegen-Formular ab und liefert die Fehler.
   */
  private function submit(string $types): array {
    $entity_type_manager = $this->container->get('entity_type.manager');
    $form = $entity_type_manager->getFormObject('team_challenge', 'add');
    $form->setEntity($entity_type_manager->getStorage('team_challenge')->create());
    $form_state = (new FormState())->setValues([
      'title' => [['value' => 'C']],
      'target' => [['value' => 1]],
      'credits_per_unit' => [['value' => 100]],
      'content_types' => [['value' => $types]],
      // Ohne den Button-Wert laeuft ::save nicht.
      'op' => 'Save',
    ]);
    $this->container->get('form_builder')->submitForm($form, $form_state);
    return $form_state->getErrors();
  }

}
