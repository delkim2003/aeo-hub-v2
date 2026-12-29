<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_gdpr_center\Kernel;

use Drupal\aeo_gdpr_center\Controller\GdprCenterController;
use Drupal\aeo_gdpr_center\Form\GdprRequestConfirmForm;
use Drupal\Core\Form\FormState;
use Drupal\Core\Routing\RouteMatch;
use Drupal\KernelTests\KernelTestBase;
use Drupal\user\Entity\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Routing\Route;

/**
 * N21: Formular und Cockpit zaehlen dieselben Status als offen.
 *
 * @group aeo_gdpr_center
 */
final class GdprOpenStatusKernelTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system', 'user', 'field', 'text', 'file', 'filter', 'options', 'views',
    'entity', 'checklistapi', 'gdpr', 'anonymizer', 'gdpr_fields',
    'gdpr_tasks', 'dblog', 'aeo_gdpr_center',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('gdpr_task');
    $this->installSchema('dblog', ['watchdog']);
  }

  /**
   * Offen blockiert und steht im Cockpit, erledigt weder noch.
   */
  #[DataProvider('statuses')]
  public function testOpenStatus(string $status, bool $open): void {
    $user = User::create(['name' => 'betroffen', 'status' => 1]);
    $user->save();
    $storage = $this->container->get('entity_type.manager')->getStorage('gdpr_task');
    $storage->create([
      'type' => 'gdpr_sar',
      'user_id' => $user->id(),
      'status' => $status,
    ])->save();

    $overview = GdprCenterController::create($this->container)->overview();
    $this->assertCount($open ? 1 : 0, $overview['tasks']['#rows']);

    $this->container->set('current_route_match', new RouteMatch(
      'aeo_gdpr_center.request',
      new Route('/{user}/{gdpr_task_type}'),
      ['user' => $user, 'gdpr_task_type' => 'gdpr_sar'],
    ));
    $form = [];
    GdprRequestConfirmForm::create($this->container)->submitForm($form, new FormState());
    $count = (int) $storage->getQuery()->accessCheck(FALSE)->count()->execute();
    $this->assertSame($open ? 1 : 2, $count);
  }

  /**
   * Alle Status aus gdpr_tasks.
   *
   * @return array<string, array{string, bool}>
   *   Status und ob die Anfrage noch offen ist.
   */
  public static function statuses(): array {
    return [
      'requested' => ['requested', TRUE],
      'building' => ['building', TRUE],
      'reviewing' => ['reviewing', TRUE],
      'processed' => ['processed', FALSE],
      'closed' => ['closed', FALSE],
    ];
  }

}
