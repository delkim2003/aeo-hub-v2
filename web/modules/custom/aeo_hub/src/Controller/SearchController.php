<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Controller;

use Drupal\Component\Utility\Html;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Database\Connection;
use Drupal\Core\Render\Markup;
use Drupal\Core\Url;
use Drupal\node\NodeInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Controller for the site search page.
 */
final class SearchController extends ControllerBase {

  /**
   * Node bundles included in the search.
   */
  private const BUNDLES = ['blog', 'product', 'page', 'faq'];

  /**
   * Maximum number of results.
   */
  private const LIMIT = 20;

  /**
   * Excerpt length in characters.
   */
  private const EXCERPT_LENGTH = 160;

  /**
   * Constructs a SearchController.
   */
  public function __construct(
    private readonly Connection $database,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('database'),
    );
  }

  /**
   * Builds the search page with form, result count and result list.
   *
   * @param \Symfony\Component\HttpFoundation\Request $request
   *   The current request with GET parameter q.
   *
   * @return array
   *   A render array.
   */
  public function page(Request $request): array {
    $raw_query = $request->query->get('q', '');
    $q = is_string($raw_query) ? trim($raw_query) : '';

    $build = [
      '#cache' => ['max-age' => 0],
      'search_form' => $this->buildSearchForm($q),
    ];

    if ($q === '') {
      return $build;
    }

    [$count, $nodes] = $this->searchNodes($q);

    $build['summary'] = [
      '#type' => 'html_tag',
      '#tag' => 'h2',
      '#value' => '„' . $count . ' Treffer für ‚' . $q . '\'"',
      '#attributes' => ['class' => ['search-results__summary']],
    ];

    if ($count === 0) {
      $build['empty'] = [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => '„Keine Ergebnisse für ‚' . $q . '\'"',
        '#attributes' => ['class' => ['search-results__empty']],
      ];
      return $build;
    }

    $items = [];
    foreach ($nodes as $node) {
      $items[] = $this->buildResultItem($node);
    }
    $build['results'] = [
      '#theme' => 'item_list',
      '#items' => $items,
      '#attributes' => ['class' => ['search-results__list']],
    ];

    return $build;
  }

  /**
   * Builds the GET search form with prefilled query value.
   *
   * @param string $q
   *   The current search term.
   *
   * @return array
   *   A render array containing the form markup.
   */
  private function buildSearchForm(string $q): array {
    $action = Url::fromRoute('aeo_hub.search')->toString();
    $html = '<form class="search-form" action="' . Html::escape($action) . '" method="get" accept-charset="UTF-8">';
    $html .= '<input type="search" name="q" value="' . Html::escape($q) . '" aria-label="Suche" />';
    $html .= '<button type="submit">Suchen</button>';
    $html .= '</form>';
    return ['#markup' => Markup::create($html)];
  }

  /**
   * Runs the search: separate queries for count and result items.
   *
   * @param string $q
   *   The search term.
   *
   * @return array
   *   Array with the total count and the loaded node entities.
   */
  private function searchNodes(string $q): array {
    $like = '%' . $this->database->escapeLike($q) . '%';
    $storage = $this->entityTypeManager()->getStorage('node');

    $count_query = $storage->getQuery()->accessCheck(TRUE);
    $count_query
      ->condition('status', 1)
      ->condition('type', self::BUNDLES, 'IN')
      ->condition($count_query->orConditionGroup()
        ->condition('title', $like, 'LIKE')
        ->condition('body.value', $like, 'LIKE'));
    $count = (int) $count_query->count()->execute();

    $id_query = $storage->getQuery()->accessCheck(TRUE);
    $id_query
      ->condition('status', 1)
      ->condition('type', self::BUNDLES, 'IN')
      ->condition($id_query->orConditionGroup()
        ->condition('title', $like, 'LIKE')
        ->condition('body.value', $like, 'LIKE'))
      ->sort('title', 'ASC')
      ->range(0, self::LIMIT);
    $ids = $id_query->execute();

    $loaded = $storage->loadMultiple($ids);
    $nodes = [];
    foreach ($ids as $id) {
      if (isset($loaded[$id])) {
        $nodes[$id] = $loaded[$id];
      }
    }

    return [$count, $nodes];
  }

  /**
   * Builds one search result item with link, excerpt and node type.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The result node.
   *
   * @return array
   *   A render array for one list item.
   */
  private function buildResultItem(NodeInterface $node): array {
    $item = [
      'link' => [
        '#type' => 'link',
        '#title' => $node->label(),
        '#url' => $node->toUrl(),
        '#attributes' => ['class' => ['search-results__link']],
      ],
    ];
    $excerpt = $this->buildExcerpt($node);
    if ($excerpt !== '') {
      $item['excerpt'] = [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $excerpt,
        '#attributes' => ['class' => ['search-results__excerpt']],
      ];
    }
    $item['type'] = [
      '#type' => 'html_tag',
      '#tag' => 'p',
      '#value' => $this->getBundleLabel($node),
      '#attributes' => ['class' => ['search-results__type']],
    ];
    return $item;
  }

  /**
   * Builds the plain-text excerpt from the node body.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The result node.
   *
   * @return string
   *   The excerpt, truncated to EXCERPT_LENGTH characters.
   */
  private function buildExcerpt(NodeInterface $node): string {
    if (!$node->hasField('body') || $node->get('body')->isEmpty()) {
      return '';
    }
    $text = Html::decodeEntities(strip_tags((string) $node->get('body')->value));
    $text = trim((string) preg_replace('/\s+/u', ' ', $text));
    if ($text === '') {
      return '';
    }
    if (mb_strlen($text) > self::EXCERPT_LENGTH) {
      return mb_substr($text, 0, self::EXCERPT_LENGTH) . '…';
    }
    return $text;
  }

  /**
   * Returns the human-readable label of the node's bundle.
   *
   * @param \Drupal\node\NodeInterface $node
   *   The result node.
   *
   * @return string
   *   The node type label.
   */
  private function getBundleLabel(NodeInterface $node): string {
    $type = $this->entityTypeManager()->getStorage('node_type')->load($node->bundle());
    return $type ? $type->label() : $node->bundle();
  }

}
