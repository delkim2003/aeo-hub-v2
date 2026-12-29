<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_hub\Kernel;

use Drupal\Core\Serialization\Yaml;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\filter\Entity\FilterFormat;
use Drupal\KernelTests\KernelTestBase;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\user\Entity\Role;
use Drupal\user\Entity\User;
use Drupal\user\UserInterface;

/**
 * T9 und T36: Teamer-Rechte und sichere Ausgabe von Teamer-Texten.
 *
 * @group aeo_hub
 */
final class TeamerRightsKernelTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system', 'user', 'node', 'field', 'text', 'file', 'image', 'link',
    'block_content', 'dblog', 'media', 'ai', 'options', 'datetime', 'filter',
    'entity_reference_revisions',
    'paragraphs', 'aeo_multihub', 'aeo_sov', 'aeo_hub',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installEntitySchema('node');
    $this->installSchema('node', ['node_access']);
    $this->installConfig(['system', 'user', 'filter']);
    NodeType::create(['type' => 'autor', 'name' => 'Autor'])->save();
    NodeType::create(['type' => 'blog', 'name' => 'Blog'])->save();
    NodeType::create(['type' => 'video', 'name' => 'Video'])->save();
    FilterFormat::create(['format' => 'full_html', 'name' => 'Full HTML'])->save();
    FilterFormat::create([
      'format' => 'basic_html',
      'name' => 'Basic HTML',
      'filters' => [
        'filter_html' => [
          'status' => TRUE,
          'settings' => ['allowed_html' => '<p> <strong> <a href> <img src alt>'],
        ],
      ],
    ])->save();
    // Konto 1 umgeht alle Rechte und taugt deshalb nicht als Testkonto.
    User::create(['name' => 'root', 'status' => 1])->save();
  }

  /**
   * T9: Mit den Rechten aus config/sync ist nur das eigene Profil aenderbar.
   */
  public function testTeamerChangesOnlyOwnProfile(): void {
    $this->createTeamerRole();
    $a = $this->createTeamer('teamer_a');
    $b = $this->createTeamer('teamer_b');
    $own = $this->loadProfile('teamer_a');
    $foreign = $this->loadProfile('teamer_b');
    $this->assertSame((int) $a->id(), (int) $own->getOwnerId(), 'Das Profil gehoert dem neuen Konto.');
    $this->assertSame((int) $b->id(), (int) $foreign->getOwnerId());
    $video = Node::create(['type' => 'video', 'title' => 'Fremdes Video', 'uid' => $b->id(), 'status' => 1]);
    $video->save();

    foreach (['update', 'delete'] as $operation) {
      $this->assertTrue($own->access($operation, $a), "Eigenes Profil: $operation");
      $this->assertFalse($foreign->access($operation, $a), "Fremdes Profil: $operation");
      $this->assertFalse($video->access($operation, $a), "Fremdes Video: $operation");
    }
  }

  /**
   * R20: Das automatische Profil ist ein Entwurf, nur der Teamer sieht es.
   */
  public function testNewProfileIsDraft(): void {
    $this->createTeamerRole();
    $teamer = $this->createTeamer('teamer_a');
    $profile = $this->loadProfile('teamer_a');

    $this->assertFalse($profile->isPublished());
    $this->assertTrue($profile->access('view', $teamer));
    $this->assertTrue($profile->access('update', $teamer));
    $this->assertFalse($profile->access('view', User::getAnonymousUser()));
  }

  /**
   * T9: Die Update-Hooks entziehen Alt-Rechte und ordnen Alt-Profile zu.
   */
  public function testUpdateHooksFixExistingSite(): void {
    $this->container->get('module_handler')->loadInclude('aeo_hub', 'install');
    $this->createTeamerRole();
    $role = Role::load('content_editor');
    $role->grantPermission('edit any autor content')->grantPermission('use text format full_html')->save();
    Role::create(['id' => 'administrator', 'label' => 'Admin'])->save();
    $admin = User::create(['name' => 'chef', 'status' => 1, 'roles' => ['administrator']]);
    $admin->save();
    $users = [];
    foreach (['niemand' => 0, 'admin' => $admin->id(), 'fremd' => NULL] as $name => $owner) {
      $users[$name] = $this->createTeamer($name);
      // 'fremd': Das gleichnamige Profil gehoert bewusst einem anderen Teamer.
      $this->loadProfile($name)->setOwnerId($owner ?? $users['niemand']->id())->save();
    }
    $this->loadProfile('fremd')->setOwnerId($this->createTeamer('dritter')->id())->save();

    $sandbox = [];
    aeo_hub_update_8010($sandbox);
    aeo_hub_update_8011($sandbox);

    $permissions = Role::load('content_editor')->getPermissions();
    $this->assertNotContains('edit any autor content', $permissions);
    $this->assertNotContains('use text format full_html', $permissions);
    $this->assertContains('edit own autor content', $permissions);
    $this->assertSame((int) $users['niemand']->id(), (int) $this->loadProfile('niemand')->getOwnerId());
    $this->assertSame((int) $users['admin']->id(), (int) $this->loadProfile('admin')->getOwnerId());
    $this->assertNotSame((int) $users['fremd']->id(), (int) $this->loadProfile('fremd')->getOwnerId());
    $this->assertSame('0 Autorenprofile zugeordnet.', aeo_hub_update_8011($sandbox), 'Ein zweiter Lauf aendert nichts.');
  }

  /**
   * T36: Teamer duerfen das ungefilterte Textformat nicht verwenden.
   */
  public function testTeamerCannotUseFullHtml(): void {
    $this->createTeamerRole();
    $teamer = $this->createTeamer('teamer_a');
    $this->assertFalse(FilterFormat::load('full_html')->access('use', $teamer));
  }

  /**
   * T36: Der Blogtext laeuft durch sein Textformat, nie roh in die Seite.
   */
  public function testBlogBodyIsFiltered(): void {
    FieldStorageConfig::create(['field_name' => 'body', 'entity_type' => 'node', 'type' => 'text_long'])->save();
    FieldConfig::create([
      'field_name' => 'body',
      'entity_type' => 'node',
      'bundle' => 'blog',
      'label' => 'Body',
    ])->save();
    $node = Node::create([
      'type' => 'blog',
      'title' => 'Blog',
      'status' => 1,
      'body' => [
        'value' => '<p>Text</p><script>alert(1)</script><img src="/x.png" alt="x" onerror="alert(2)">',
        'format' => 'basic_html',
      ],
    ]);
    $node->save();
    require_once $this->root . '/themes/custom/aeo_theme/aeo_theme.theme';
    $variables = ['node' => $node];
    aeo_theme_preprocess_node__blog($variables);
    $body = (string) $variables['body'];
    $this->assertStringContainsString('<p>Text</p>', $body);
    $this->assertStringContainsString('<img src="/x.png"', $body);
    $this->assertStringNotContainsString('<script', $body);
    $this->assertStringNotContainsString('onerror', $body);
  }

  /**
   * Legt die Redakteur-Rolle mit den Rechten aus config/sync an.
   */
  private function createTeamerRole(): void {
    $config = Yaml::decode((string) file_get_contents(dirname($this->root) . '/config/sync/user.role.content_editor.yml'));
    // Rechte aus Modulen, die dieser Test nicht laedt, gibt es hier nicht.
    $known = array_keys($this->container->get('user.permissions')->getPermissions());
    $role = Role::create(['id' => 'content_editor', 'label' => 'Redakteur']);
    foreach (array_intersect($config['permissions'], $known) as $permission) {
      $role->grantPermission($permission);
    }
    $role->grantPermission('access content');
    $role->save();
    $this->assertTrue($role->hasPermission('edit own autor content'));
  }

  /**
   * Legt ein Teamer-Konto an.
   */
  private function createTeamer(string $name): UserInterface {
    $user = User::create(['name' => $name, 'status' => 1, 'roles' => ['content_editor']]);
    $user->save();
    return $user;
  }

  /**
   * Laedt das automatisch angelegte Autorenprofil eines Kontos.
   */
  private function loadProfile(string $name): Node {
    $storage = $this->container->get('entity_type.manager')->getStorage('node');
    $nodes = $storage->loadByProperties(['type' => 'autor', 'title' => $name]);
    $this->assertCount(1, $nodes);
    return reset($nodes);
  }

}
