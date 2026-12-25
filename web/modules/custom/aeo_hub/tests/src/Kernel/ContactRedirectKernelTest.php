<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_hub\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\redirect\Entity\Redirect;

/**
 * Update 8008: /page/kontakt leitet per 301 auf /contact weiter.
 *
 * @group aeo_hub
 */
final class ContactRedirectKernelTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system', 'user', 'node', 'field', 'text', 'file', 'image', 'link',
    'block_content', 'dblog', 'media', 'ai', 'options', 'datetime', 'filter',
    'taxonomy', 'entity_reference_revisions', 'paragraphs', 'path_alias',
    'views', 'contact', 'redirect', 'aeo_multihub', 'aeo_sov', 'aeo_hub',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    foreach (['user', 'path_alias', 'redirect'] as $type) {
      $this->installEntitySchema($type);
    }
    $this->installConfig(['redirect']);
    $this->container->get('module_handler')->loadInclude('aeo_hub', 'install');
  }

  /**
   * Eintraege entstehen, ein zweiter Lauf aendert nichts.
   */
  public function testCreatesRedirectsOnce(): void {
    $sandbox = [];
    $this->assertSame('Weiterleitung auf /contact gesetzt fuer: page/kontakt, node/34.', aeo_hub_update_8008($sandbox));
    $this->assertSame(1, $sandbox['#finished']);
    $match = \Drupal::service('redirect.repository')->findMatchingRedirect('page/kontakt', [], 'de');
    $this->assertInstanceOf(Redirect::class, $match);
    $this->assertSame(301, (int) $match->getStatusCode());
    $this->assertSame('internal:/contact', $match->getRedirect()['uri']);

    $sandbox = [];
    $this->assertSame('Weiterleitung auf /contact gesetzt fuer: nichts zu tun.', aeo_hub_update_8008($sandbox));
    $this->assertCount(2, Redirect::loadMultiple());
  }

  /**
   * Ein vorhandener Eintrag mit falschem Ziel wird korrigiert.
   */
  public function testRepairsExistingRedirect(): void {
    $redirect = Redirect::create(['status_code' => 302, 'language' => 'und']);
    $redirect->setSource('page/kontakt');
    $redirect->setRedirect('/alt');
    $redirect->save();

    $sandbox = [];
    aeo_hub_update_8008($sandbox);
    $reloaded = Redirect::load($redirect->id());
    $this->assertInstanceOf(Redirect::class, $reloaded);
    $this->assertSame('internal:/contact', $reloaded->getRedirect()['uri']);
    $this->assertSame(301, (int) $reloaded->getStatusCode());
    $this->assertCount(2, Redirect::loadMultiple());
  }

}
