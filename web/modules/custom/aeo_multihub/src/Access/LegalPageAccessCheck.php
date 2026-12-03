<?php

declare(strict_types=1);

namespace Drupal\aeo_multihub\Access;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\path_alias\AliasManagerInterface;
use Drupal\node\NodeInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Erlaubt den Zugriff auf die DSGVO-Pflichtseiten trotz Beta-Gate.
 */
final class LegalPageAccessCheck implements ContainerInjectionInterface {

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self($container->get('path_alias.manager'));
  }

  public function __construct(
    private readonly AliasManagerInterface $aliasManager,
  ) {}

  /**
   * Prueft den Node-Zugriff: Rechtsseiten fuer alle, Rest wie bisher.
   *
   * @param \Drupal\node\NodeInterface $node
   *   Der angefragte Node.
   * @param \Drupal\Core\Session\AccountInterface $account
   *   Der anfragende User.
   *
   * @return \Drupal\Core\Access\AccessResultInterface
   *   Access-Ergebnis.
   */
  public function access(NodeInterface $node, AccountInterface $account): AccessResultInterface {
    $legal = ['/impressum', '/datenschutz', '/agb'];
    $alias = $this->aliasManager->getAliasByPath('/node/' . $node->id());
    if ($node->isPublished() && in_array($alias, $legal, TRUE)) {
      return AccessResult::allowed()->addCacheableDependency($node);
    }
    $fallback = $node->access('view', $account, TRUE);
    if ($fallback instanceof AccessResultInterface) {
      return $fallback;
    }
    return $fallback ? AccessResult::allowed() : AccessResult::forbidden();
  }

}
