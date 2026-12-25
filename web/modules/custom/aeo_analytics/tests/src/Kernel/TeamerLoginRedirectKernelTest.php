<?php

declare(strict_types=1);

namespace Drupal\Tests\aeo_analytics\Kernel;

use Drupal\KernelTests\KernelTestBase;
use Drupal\user\Entity\Role;
use Drupal\user\Entity\User;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Routing\Route;

/**
 * T1: Einmal-Links fuehren zum Passwort-Formular, nicht zum Dashboard.
 *
 * @group aeo_analytics
 */
final class TeamerLoginRedirectKernelTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = [
    'system', 'user', 'node', 'field', 'text', 'file', 'image', 'link',
    'block_content', 'dblog', 'media', 'ai', 'options', 'datetime', 'filter',
    'entity_reference_revisions',
    'paragraphs', 'aeo_multihub', 'aeo_sov', 'aeo_hub', 'aeo_analytics',
  ];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();
    $this->installEntitySchema('user');
    $this->installConfig(['system', 'user']);
    Role::create(['id' => 'content_editor', 'label' => 'Redakteur'])
      ->grantPermission('access teamer dashboard')
      ->save();
  }

  /**
   * Nur der normale Login merkt sich das Dashboard als Ziel.
   */
  public function testLoginHookIgnoresOneTimeLinks(): void {
    $teamer = User::create(['name' => 'teamer_a', 'status' => 1, 'roles' => ['content_editor']]);
    foreach (['user.login' => TRUE, 'user.reset.login' => FALSE] as $route => $expected) {
      $request = $this->pushRequest('/irgendwo', $route);
      $request->getSession()->remove($this->sessionKey());
      aeo_analytics_user_login($teamer);
      $this->assertSame($expected, $request->getSession()->has($this->sessionKey()), $route);
    }
  }

  /**
   * Das Passwort-Formular wird nie umgeleitet, andere Seiten schon.
   */
  public function testSubscriberLetsPasswordFormPass(): void {
    $subscriber = $this->container->get('aeo_analytics.teamer_login_redirect');
    foreach (['/user/12/edit?pass-reset-token=abc' => FALSE, '/user/12' => TRUE] as $path => $redirected) {
      $request = $this->pushRequest($path, 'entity.user.edit_form');
      $request->getSession()->set($this->sessionKey(), '/admin/teamer');
      $event = new RequestEvent($this->container->get('http_kernel'), $request, HttpKernelInterface::MAIN_REQUEST);
      $subscriber->onKernelRequest($event);
      $this->assertSame($redirected, $event->hasResponse(), $path);
    }
  }

  /**
   * Liefert den Session-Schluessel des aktiven Hubs.
   */
  private function sessionKey(): string {
    return 'aeo_teamer_redirect:' . $this->container->get('aeo_multihub.hub_resolver')->getHubId();
  }

  /**
   * Legt eine Anfrage fuer eine Route auf den Request-Stack.
   */
  private function pushRequest(string $path, string $route): Request {
    $request = Request::create($path);
    $request->setSession($this->container->get('request_stack')->getSession());
    $request->attributes->set('_route', $route);
    $request->attributes->set('_route_object', new Route($path));
    $this->container->get('request_stack')->push($request);
    return $request;
  }

}
