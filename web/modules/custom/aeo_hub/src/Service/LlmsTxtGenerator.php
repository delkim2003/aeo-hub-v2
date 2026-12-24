<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Service;

use Drupal\aeo_multihub\Service\HubResolverInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Url;

/**
 * Generates LLMs.txt files for AI crawler discovery.
 */
final class LlmsTxtGenerator implements LlmsTxtGeneratorInterface {

  use HubNodeFilterTrait;

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly HubResolverInterface $hubResolver,
  ) {}

  /**
   * Generates the LLMs.txt content.
   */
  public function generate(): string {
    $hubId = $this->hubResolver->getHubId();
    // Subdomains tragen ihren Hub-Namen; footer_company_name ist auf allen
    // Hubs 'Watercraft' und gilt nur auf www.
    $hubName = $this->hubResolver->getBrandName();
    if ($hubId === 'default') {
      /** @var \Drupal\aeo_multihub\Entity\Hub|null $hub */
      $hub = $this->entityTypeManager->getStorage('aeo_hub')->load($hubId);
      $companyName = $hub?->hasField('footer_company_name') ? (string) $hub->get('footer_company_name')->value : '';
      $hubName = $companyName !== '' ? $companyName : $hubName;
    }

    $lines = [];
    $lines[] = '# ' . $hubName . ' — llms.txt';
    $lines[] = '> AI-ready index for ' . $hubName;
    $lines[] = '';

    $lines[] = '## Structured Data';
    $lines[] = '- All pages include Schema.org JSON-LD (application/ld+json) in the HTML head.';
    $lines[] = '- Per-node JSON-LD: /jsonld/node/{nid} — site-wide graph: /jsonld.';
    $lines[] = '- Types exposed: Organization, WebSite, Product, BlogPosting, FAQPage, Offer, WebPage.';
    $lines[] = '';

    $lines[] = '## Core Pages';
    foreach ($this->getCorePages() as $page) {
      $lines[] = '- [' . $page['title'] . '](' . $page['url'] . ')';
    }
    $lines[] = '';

    // Kurzantworten (Answer-First) zwischen Core Pages und Blog Posts.
    $lines[] = '## Kurzantworten (FAQ für KI-Assistenten)';
    $faqs = $this->getFaqShortAnswers();
    if (empty($faqs)) {
      $lines[] = '_(Noch keine FAQ-Antworten)_';
    }
    else {
      foreach ($faqs as $faq) {
        $lines[] = '### ' . $faq['question'];
        $lines[] = $faq['answer'];
        $lines[] = '- [Quelle](' . $faq['url'] . ')';
        $lines[] = '';
      }
    }
    $lines[] = '';

    $lines[] = '## Recent Blog Posts';
    $blogs = $this->getLatestNodes('blog');
    if (empty($blogs)) {
      $lines[] = '_(No blog posts yet)_';
    }
    else {
      foreach ($blogs as $blog) {
        $lines[] = '- [' . $blog['title'] . '](' . $blog['url'] . ') — ' . $blog['description'];
      }
    }
    $lines[] = '';

    $lines[] = '## Products';
    $products = $this->getLatestNodes('product');
    if (empty($products)) {
      $lines[] = '_(No products yet)_';
    }
    else {
      foreach ($products as $product) {
        $line = '- [' . $product['title'] . '](' . $product['url'] . ')';
        if ($product['price'] !== '' && $product['price'] !== '0.00') {
          $line .= ' — price: ' . $product['price'] . ' €';
        }
        $lines[] = $line;
      }
    }

    return implode("\n", $lines) . "\n";
  }

  /**
   * Returns the core pages for the hub.
   *
   * @return array<int, array{title: string, url: string}>
   *   The core pages.
   */
  private function getCorePages(): array {
    $pages = [];

    $corePaths = [
      ['title' => 'Home', 'path' => '/'],
      ['title' => 'Blog', 'path' => '/blog'],
      ['title' => 'Produkte', 'path' => '/produkte'],
      ['title' => 'FAQ', 'path' => '/faq'],
      ['title' => 'Kontakt', 'path' => '/contact'],
    ];

    foreach ($corePaths as $page) {
      $pages[] = [
        'title' => $page['title'],
        'url' => Url::fromUserInput($page['path'], ['absolute' => TRUE])->toString(),
      ];
    }

    return $pages;
  }

  /**
   * Returns the latest nodes of a given type.
   *
   * @return array<int, array{title: string, url: string, description: string, price: string}>
   *   The latest nodes.
   */
  private function getLatestNodes(string $type): array {
    $items = [];

    try {
      $query = $this->entityTypeManager->getStorage('node')->getQuery();
      $query->condition('type', $type)
        ->condition('status', 1)
        ->sort('created', 'DESC')
        ->range(0, 10)
        // Public llms.txt endpoint: list published nodes regardless of the
        // current user's permissions (AI crawlers must see all content).
        ->accessCheck(FALSE);

      // Vor range(): sonst verdraengen Inhalte anderer Hubs die eigenen.
      $this->applyHubFilter($query, $this->hubResolver->getHubId());

      $nids = $query->execute();

      if (empty($nids)) {
        return $items;
      }

      $nodes = $this->entityTypeManager->getStorage('node')->loadMultiple($nids);

      /** @var \Drupal\node\NodeInterface $node */
      foreach ($nodes as $node) {
        // Sichtbarkeit = Single Source of Truth (aeo_multihub_entity_access).
        if (!$node->access('view')) {
          continue;
        }

        $url = $node->toUrl('canonical', ['absolute' => TRUE])->toString();

        $description = '';
        if ($node->hasField('body') && !$node->get('body')->isEmpty()) {
          $bodyValue = $node->get('body')->getValue();
          $raw = strip_tags($bodyValue[0]['value'] ?? '');
          $description = mb_strlen($raw) > 150
            ? mb_substr($raw, 0, 147) . '...'
            : $raw;
        }

        $price = '';
        if ($type === 'product' && $node->hasField('field_shopify_price') && !$node->get('field_shopify_price')->isEmpty()) {
          $price = $node->get('field_shopify_price')->value;
        }

        $items[] = [
          'title' => $node->getTitle(),
          'url' => $url,
          'description' => $description,
          'price' => $price,
        ];
      }
    }
    catch (\Throwable $e) {
      \Drupal::logger('aeo_hub')->warning('llms.txt generation failed while listing nodes: @msg', ['@msg' => $e->getMessage()]);
    }

    return $items;
  }

  /**
   * Liefert Kurzantworten aus FAQ-Nodes für die llms.txt.
   *
   * @return array<int, array{question: string, answer: string, url: string}>
   *   The FAQ short answers.
   */
  private function getFaqShortAnswers(): array {
    $items = [];

    try {
      $query = $this->entityTypeManager->getStorage('node')->getQuery();
      $query->condition('type', 'faq')
        ->condition('status', 1)
        ->sort('created', 'DESC')
        ->range(0, 10)
        ->accessCheck(FALSE);

      // Vor range(): sonst verdraengen Inhalte anderer Hubs die eigenen.
      $this->applyHubFilter($query, $this->hubResolver->getHubId());

      $nids = $query->execute();

      if (empty($nids)) {
        return $items;
      }

      $nodes = $this->entityTypeManager->getStorage('node')->loadMultiple($nids);

      /** @var \Drupal\node\NodeInterface $node */
      foreach ($nodes as $node) {
        // Sichtbarkeit = Single Source of Truth (aeo_multihub_entity_access).
        if (!$node->access('view')) {
          continue;
        }

        $question = $node->getTitle();
        $answer = '';

        // Primär: field_aeo_answer (strip_tags, Whitespace normalisieren, 300 Zeichen).
        if ($node->hasField('field_aeo_answer') && !$node->get('field_aeo_answer')->isEmpty()) {
          $raw = preg_replace('/\s+/u', ' ', trim(strip_tags((string) $node->get('field_aeo_answer')->value)));
          if (mb_strlen($raw) > 300) {
            $raw = mb_substr($raw, 0, 300);
            // Am Wortende schneiden.
            if (preg_match('/^(.*)\s/su', $raw, $m)) {
              $raw = rtrim($m[1]);
            }
            $raw .= '…';
          }
          $answer = $raw;
        }

        // Fallback: erster Satz / 200 Zeichen aus body.
        if ($answer === '' && $node->hasField('body') && !$node->get('body')->isEmpty()) {
          $bodyValue = $node->get('body')->getValue();
          $raw = preg_replace('/\s+/u', ' ', trim(strip_tags($bodyValue[0]['value'] ?? '')));
          if (preg_match('/^[^.!?]+[.!?]/u', $raw, $m)) {
            $answer = trim($m[0]);
          }
          elseif ($raw !== '') {
            $raw = mb_strlen($raw) > 200 ? mb_substr($raw, 0, 200) : $raw;
            if (mb_strlen($raw) >= 200 && preg_match('/^(.*)\s/su', $raw, $m)) {
              $raw = rtrim($m[1]);
            }
            $answer = $raw . '…';
          }
        }

        $items[] = [
          'question' => $question,
          'answer' => $answer,
          'url' => $node->toUrl('canonical', ['absolute' => TRUE])->toString(),
        ];
      }
    }
    catch (\Throwable $e) {
      \Drupal::logger('aeo_hub')->warning('llms.txt generation failed while listing FAQ nodes: @msg', ['@msg' => $e->getMessage()]);
    }

    return $items;
  }

}
