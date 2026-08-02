<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Drupal\aeo_hub\Service\JsonLdGeneratorInterface;
use Drupal\aeo_hub\Service\LlmTrackerInterface;
use Drupal\aeo_hub\Service\LlmsTxtGeneratorInterface;
use Drupal\aeo_hub\Service\SitemapGeneratorInterface;
use Drupal\aeo_multihub\Service\HubResolverInterface;
use Drupal\node\NodeInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class HubApiController extends ControllerBase {

  public function __construct(
    private readonly JsonLdGeneratorInterface $jsonLdGenerator,
    private readonly LlmsTxtGeneratorInterface $llmsTxtGenerator,
    private readonly SitemapGeneratorInterface $sitemapGenerator,
    private readonly HubResolverInterface $hubResolver,
    private readonly LlmTrackerInterface $llmTracker,
  ) {}

  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('aeo_hub.jsonld_generator'),
      $container->get('aeo_hub.llms_txt_generator'),
      $container->get('aeo_hub.sitemap_generator'),
      $container->get('aeo_multihub.hub_resolver'),
      $container->get('aeo_hub.llm_tracker'),
    );
  }

  public function jsonld(): JsonResponse {
    $this->llmTracker->trackRequest('/jsonld');
    return new JsonResponse($this->jsonLdGenerator->generateSiteJsonLd());
  }

  public function node(NodeInterface $node): Response {
    $this->llmTracker->trackRequest('/node/jsonld');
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
    $this->llmTracker->trackRequest('/llms.txt');
    return new Response($this->llmsTxtGenerator->generate(), 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
  }

  public function sitemapXml(): Response {
    $this->llmTracker->trackRequest('/sitemap.xml');
    $urls = $this->buildSitemapUrls();
    $xml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n"
      . "<urlset xmlns=\"http://www.sitemaps.org/schemas/sitemap/0.9\">\n"
      . implode("\n", $urls) . "\n"
      . "</urlset>\n";
    return new Response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
  }

  public function robotsTxt(): Response {
    $host = \Drupal::request()->getSchemeAndHttpHost();
    $sitemapUrl = $host . '/sitemap.xml';

    $lines = [
      '#',
      '# robots.txt',
      '#',
      'User-agent: *',
      'Allow: /',
      '# CSS, JS, Images',
      'Allow: /core/*.css$',
      'Allow: /core/*.css?',
      'Allow: /core/*.js$',
      'Allow: /core/*.js?',
      'Allow: /core/*.avif',
      'Allow: /core/*.gif',
      'Allow: /core/*.jpg',
      'Allow: /core/*.jpeg',
      'Allow: /core/*.png',
      'Allow: /core/*.svg',
      'Allow: /core/*.webp',
      'Allow: /profiles/*.css$',
      'Allow: /profiles/*.css?',
      'Allow: /profiles/*.js$',
      'Allow: /profiles/*.js?',
      'Allow: /profiles/*.avif',
      'Allow: /profiles/*.gif',
      'Allow: /profiles/*.jpg',
      'Allow: /profiles/*.jpeg',
      'Allow: /profiles/*.png',
      'Allow: /profiles/*.svg',
      'Allow: /profiles/*.webp',
      '# Directories',
      'Disallow: /core/',
      'Disallow: /profiles/',
      '# Files',
      'Disallow: /README.md',
      'Disallow: /composer/Metapackage/README.txt',
      'Disallow: /composer/Plugin/ProjectMessage/README.md',
      'Disallow: /composer/Plugin/Scaffold/README.md',
      'Disallow: /composer/Plugin/VendorHardening/README.txt',
      'Disallow: /composer/Template/README.txt',
      'Disallow: /modules/README.txt',
      'Disallow: /sites/README.txt',
      'Disallow: /themes/README.txt',
      '# Paths (clean URLs)',
      'Disallow: /admin/',
      'Disallow: /comment/reply/',
      'Disallow: /filter/tips',
      'Disallow: /node/add/',
      'Disallow: /search/',
      'Disallow: /search?',
      'Disallow: /user/register',
      'Disallow: /user/password',
      'Disallow: /user/login',
      'Disallow: /user/logout',
      'Disallow: /media/oembed',
      'Disallow: /*/media/oembed',
      '# Paths (no clean URLs)',
      'Disallow: /index.php/admin/',
      'Disallow: /index.php/comment/reply/',
      'Disallow: /index.php/filter/tips',
      'Disallow: /index.php/node/add/',
      'Disallow: /index.php/search/',
      'Disallow: /index.php/search?',
      'Disallow: /index.php/user/password',
      'Disallow: /index.php/user/register',
      'Disallow: /index.php/user/login',
      'Disallow: /index.php/user/logout',
      'Disallow: /index.php/media/oembed',
      'Disallow: /index.php/*/media/oembed',
      '',
      'Sitemap: ' . $sitemapUrl,
    ];

    return new Response(implode("\n", $lines), 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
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