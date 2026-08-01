<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Drupal\aeo_hub\Service\JsonLdGeneratorInterface;
use Drupal\aeo_hub\Service\LlmsTxtGeneratorInterface;
use Drupal\aeo_hub\Service\SitemapGeneratorInterface;
use Drupal\aeo_multihub\Service\HubResolverInterface;
use Drupal\node\NodeInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class HubApiController extends ControllerBase {

  public function __construct(
    private readonly JsonLdGeneratorInterface $jsonLdGenerator,
    private readonly LlmsTxtGeneratorInterface $llmsTxtGenerator,
    private readonly SitemapGeneratorInterface $sitemapGenerator,
    private readonly HubResolverInterface $hubResolver,
  ) {}

  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('aeo_hub.jsonld_generator'),
      $container->get('aeo_hub.llms_txt_generator'),
      $container->get('aeo_hub.sitemap_generator'),
      $container->get('aeo_multihub.hub_resolver'),
    );
  }

  public function jsonld(): JsonResponse {
    return new JsonResponse($this->jsonLdGenerator->generateSiteJsonLd());
  }

  public function node(NodeInterface $node): Response {
    if (!$node->isPublished()) {
      throw new NotFoundHttpException();
    }
    $json = $this->jsonLdGenerator->generateForNode($node);
    if ($json === '') {
      $json = '[]';
    }
    return new Response($json, 200, ['Content-Type' => 'application/json']);
  }

  public function llmsTxt(): Response {
    return new Response($this->llmsTxtGenerator->generate(), 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
  }

  public function sitemapXml(): Response {
    $urls = $this->buildSitemapUrls();
    $xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n"
      . "<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n"
      . implode("\n", $urls) . "\n"
      . "</urlset>\n";
    return new Response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
  }

  public function robotsTxt(): Response {
    $hubId = $this->hubResolver->getHubId();

    // Load hub-specific robots.txt content from the Hub entity.
    $content = '';
    $hub = $this->hubResolver->getHubEntity();
    if ($hub !== NULL && $hub->hasField('robots_txt')) {
      $content = $hub->get('robots_txt')->value ?? '';
    }

    // Append Sitemap URL dynamically.
    $domain = $hubId === 'default' ? 'aeo-hub.de' : $hubId . '.aeo-hub.de';
    $sitemapUrl = 'https://' . $domain . '/sitemap.xml';

    $content = trim($content);
    if ($content !== '') {
      $content .= "\n\n";
    }
    $content .= 'Sitemap: ' . $sitemapUrl;

    return new Response($content, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
  }

  public function api(string $endpoint): never {
    throw new HttpException(501, 'Not implemented');
  }

  /**
   * Builds all <url> entries for the sitemap.
   *
   * @return string[]
   *   Array of <url> XML elements.
   */
  private function buildSitemapUrls(): array {
    $urls = [];

    // Overview pages — using user-facing paths (path aliases).
    $urls[] = $this->buildOverviewUrl(Url::fromRoute('<front>', [], ['absolute' => TRUE])->toString(), '1.0', 'daily');
    $urls[] = $this->buildOverviewUrl(Url::fromUserInput('/de/blog', ['absolute' => TRUE])->toString(), '0.8', 'weekly');
    $urls[] = $this->buildOverviewUrl(Url::fromUserInput('/de/produkte', ['absolute' => TRUE])->toString(), '0.8', 'weekly');

    // Node pages.
    $hubId = $this->hubResolver->getHubId();
    $query = $this->entityTypeManager()->getStorage('node')->getQuery();
    $query->condition('status', 1)
      ->sort('changed', 'DESC')
      ->accessCheck(FALSE);

    if ($hubId !== 'default') {
      $query->condition('field_hub_reference', $hubId);
    }

    $nids = $query->execute();

    if (!empty($nids)) {
      $nodes = $this->entityTypeManager()->getStorage('node')->loadMultiple($nids);
      foreach ($nodes as $node) {
        if (!$node->isPublished()) {
          continue;
        }

        $type = $node->bundle();
        $urls[] = '  <url>'
          . '<loc>' . $node->toUrl('canonical', ['absolute' => TRUE])->toString() . '</loc>'
          . '<lastmod>' . date('Y-m-d', (int) $node->getChangedTime()) . '</lastmod>'
          . '<changefreq>' . $this->getChangefreq($type) . '</changefreq>'
          . '<priority>' . $this->getPriority($type) . '</priority>'
          . '</url>';
      }
    }

    return $urls;
  }

  /**
   * Builds a single <url> entry for a static overview page.
   */
  private function buildOverviewUrl(string $loc, string $priority, string $changefreq): string {
    return '  <url>'
      . '<loc>' . $loc . '</loc>'
      . '<lastmod>' . date('Y-m-d') . '</lastmod>'
      . '<changefreq>' . $changefreq . '</changefreq>'
      . '<priority>' . $priority . '</priority>'
      . '</url>';
  }

  /**
   * Returns the sitemap priority for a given node bundle.
   */
  private function getPriority(string $type): string {
    return match ($type) {
      'product' => '1.0',
      'blog', 'article' => '0.8',
      'page' => '0.7',
      'faq' => '0.6',
      default => '0.5',
    };
  }

  /**
   * Returns the sitemap changefreq for a given node bundle.
   */
  private function getChangefreq(string $type): string {
    return match ($type) {
      'blog', 'article' => 'weekly',
      'product' => 'monthly',
      'page' => 'yearly',
      default => 'weekly',
    };
  }

}