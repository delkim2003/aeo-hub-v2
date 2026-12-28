<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_teamer_data\Kernel;

use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Session\UserSession;
use Drupal\KernelTests\KernelTestBase;
use Drupal\user\Entity\Role;

/**
 * P0 1B: Teamer-Daten duerfen nur Administratoren sehen und exportieren.
 *
 * Beweist die Zugriffsmatrix der Teamer-Routen. content_editor behaelt
 * 'access teamer dashboard' fuer Dashboard, Redeem und Leaderboard, darf
 * /admin/teamer-daten samt CSV-Export aber nicht oeffnen.
 *
 * @group aeo_teamer_data
 */
final class TeamerDataAccessTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system', 'user', 'node', 'field', 'text', 'file', 'image', 'link',
    'block_content', 'dblog', 'media', 'ai', 'options', 'datetime', 'filter',
    'entity_reference_revisions', 'paragraphs', 'aeo_multihub', 'aeo_sov',
    'aeo_hub', 'aeo_analytics', 'aeo_challenges', 'aeo_feedback',
    'aeo_teamer_terms', 'aeo_teamer_data',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->container->get('router.builder')->rebuild();
    $this->createRole('administrator', 'Administrator', [], TRUE);
    $this->createRole('content_editor', 'Redakteur', [
      'access teamer dashboard',
      'view own challenges',
      'redeem credits',
      'view teamer terms',
      'create teamer terms',
      'submit team feedback',
    ]);
    $this->createRole('influencer', 'Influencer', []);
  }

  /**
   * Zugriffsmatrix: teamer-daten nur Admin, Teamer-Area Editor und Admin.
   */
  public function testAccessMatrix(): void {
    $accounts = [
      'anonymous' => new UserSession(['uid' => 0]),
      'influencer' => new UserSession(['uid' => 2, 'roles' => ['influencer']]),
      'content_editor' => new UserSession(['uid' => 3, 'roles' => ['content_editor']]),
      'administrator' => new UserSession(['uid' => 4, 'roles' => ['administrator']]),
    ];

    foreach ($this->adminOnlyRoutes() as $route_name) {
      $this->assertFalse(
        $this->mayAccess($route_name, $accounts['anonymous']),
        "Anonym darf '$route_name' nicht oeffnen."
      );
      $this->assertFalse(
        $this->mayAccess($route_name, $accounts['influencer']),
        "Influencer darf '$route_name' nicht oeffnen."
      );
      $this->assertFalse(
        $this->mayAccess($route_name, $accounts['content_editor']),
        "content_editor darf '$route_name' nicht oeffnen."
      );
      $this->assertTrue(
        $this->mayAccess($route_name, $accounts['administrator']),
        "Administrator darf '$route_name' oeffnen."
      );
    }

    foreach ($this->teamerAreaRoutes() as $route_name) {
      $this->assertFalse(
        $this->mayAccess($route_name, $accounts['anonymous']),
        "Anonym darf '$route_name' nicht oeffnen."
      );
      $this->assertFalse(
        $this->mayAccess($route_name, $accounts['influencer']),
        "Influencer darf '$route_name' nicht oeffnen."
      );
      $this->assertTrue(
        $this->mayAccess($route_name, $accounts['content_editor']),
        "content_editor darf '$route_name' oeffnen."
      );
      $this->assertTrue(
        $this->mayAccess($route_name, $accounts['administrator']),
        "Administrator darf '$route_name' oeffnen."
      );
    }
  }

  /**
   * Regressionsschutz: content_editor kommt nicht an die Teamer-Daten.
   */
  public function testEditorCannotOpenTeamerData(): void {
    $editor = new UserSession(['uid' => 3, 'roles' => ['content_editor']]);
    foreach (['aeo_teamer_data.overview', 'aeo_teamer_data.export'] as $route_name) {
      $this->assertFalse(
        $this->mayAccess($route_name, $editor),
        "content_editor darf '$route_name' nicht oeffnen."
      );
    }
  }

  /**
   * Prueft den Routenzugriff fuer eine umgeschaltete Konto-Session.
   *
   * @param string $route_name
   *   Name der Route.
   * @param \Drupal\Core\Session\AccountInterface $account
   *   Zu pruefendes Konto.
   *
   * @return bool
   *   TRUE, wenn die Route fuer das Konto freigegeben ist.
   */
  private function mayAccess(string $route_name, AccountInterface $account): bool {
    $switcher = $this->container->get('account_switcher');
    $switcher->switchTo($account);
    try {
      return (bool) $this->container->get('access_manager')
        ->checkNamedRoute($route_name);
    }
    finally {
      $switcher->switchBack();
    }
  }

  /**
   * Routen, die ausschliesslich Administratoren offen stehen.
   *
   * @return string[]
   *   Die Routennamen.
   */
  private function adminOnlyRoutes(): array {
    return [
      'aeo_teamer_data.overview',
      'aeo_teamer_data.export',
    ];
  }

  /**
   * Teamer-Routen, die content_editor und Administrator nutzen duerfen.
   *
   * @return string[]
   *   Die Routennamen.
   */
  private function teamerAreaRoutes(): array {
    return [
      'aeo_analytics.teamer_dashboard',
      'aeo_challenges.teamer_challenges',
      'aeo_challenges.teamer_credits',
      'aeo_challenges.teamer_submissions',
      'aeo_challenges.social_submit',
      'aeo_challenges.teamer_rules',
      'aeo_teamer_terms.monatsansicht',
      'aeo_feedback.feedback_form',
      'aeo_challenges.teamer_redeem',
      'aeo_challenges.leaderboard',
    ];
  }

  /**
   * Legt eine Rolle mit den uebergebenen Rechten an.
   *
   * @param string $id
   *   Maschinenname der Rolle.
   * @param string $label
   *   Anzeigename der Rolle.
   * @param string[] $permissions
   *   Zu gewaehrende Rechte.
   * @param bool $is_admin
   *   TRUE, wenn die Rolle alle Rechte erhaelt.
   */
  private function createRole(string $id, string $label, array $permissions, bool $is_admin = FALSE): void {
    $role = Role::create([
      'id' => $id,
      'label' => $label,
      'is_admin' => $is_admin,
    ]);
    foreach ($permissions as $permission) {
      $role->grantPermission($permission);
    }
    $role->save();
  }

}
