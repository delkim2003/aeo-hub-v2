<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Service;

use Drupal\aeo_multihub\Service\HubResolverInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\node\NodeInterface;

/**
 * Liefert die Blogs einer Themenseite, beschraenkt auf den aktiven Hub.
 *
 * Gemeinsame Quelle fuer JSON-LD, Robots-Regel und Beitragszaehler.
 */
final class TermBlogProvider {

  use HubNodeFilterTrait;

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly HubResolverInterface $hubResolver,
  ) {}

  /**
   * IDs der publizierten Blogs eines Themas, neueste zuerst.
   *
   * @param int $tid
   *   Die Term-ID.
   *
   * @return int[]
   *   Die Node-IDs.
   */
  public function getIds(int $tid): array {
    $query = $this->entityTypeManager->getStorage('node')->getQuery()
      ->condition('type', 'blog')
      ->condition('status', 1)
      ->condition('field_tags', $tid)
      ->sort('created', 'DESC')
      ->accessCheck(FALSE);
    $this->applyHubFilter($query, $this->hubResolver->getHubId());

    return array_map('intval', array_values($query->execute()));
  }

  /**
   * Blog-Angaben fuer JsonLdGenerator::generateTermJsonLd().
   *
   * @param int $tid
   *   Die Term-ID.
   *
   * @return array<int, array{title: string, url: string, datePublished: string}>
   *   Titel, absolute URL und Datum je Blog.
   */
  public function getItems(int $tid): array {
    $items = [];
    foreach ($this->entityTypeManager->getStorage('node')->loadMultiple($this->getIds($tid)) as $node) {
      if (!$node instanceof NodeInterface) {
        continue;
      }
      $items[] = [
        'title' => (string) $node->getTitle(),
        'url' => $node->toUrl('canonical', ['absolute' => TRUE])->toString(),
        'datePublished' => date('c', (int) $node->getCreatedTime()),
      ];
    }
    return $items;
  }

}
