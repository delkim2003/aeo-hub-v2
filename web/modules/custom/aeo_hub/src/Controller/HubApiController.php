<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\aeo_hub\Service\JsonLdGeneratorInterface;
use Drupal\aeo_hub\Service\LlmTrackerInterface;
use Drupal\aeo_hub\Service\LlmsTxtGeneratorInterface;
use Drupal\aeo_hub\Service\SitemapGeneratorInterface;
use Drupal\aeo_multihub\Service\HubResolverInterface;
use Drupal\node\NodeInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Provides API endpoints for the hub.
 */
final class HubApiController extends ControllerBase {

  public function __construct(
    private readonly JsonLdGeneratorInterface $jsonLdGenerator,
    private readonly LlmsTxtGeneratorInterface $llmsTxtGenerator,
    private readonly SitemapGeneratorInterface $sitemapGenerator,
    private readonly HubResolverInterface $hubResolver,
    private readonly LlmTrackerInterface $llmTracker,
    private readonly RequestStack $requestStack,
  ) {}

  /**
   * Creates a new controller instance.
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('aeo_hub.jsonld_generator'),
      $container->get('aeo_hub.llms_txt_generator'),
      $container->get('aeo_hub.sitemap_generator'),
      $container->get('aeo_multihub.hub_resolver'),
      $container->get('aeo_hub.llm_tracker'),
      $container->get('request_stack'),
    );
  }

  /**
   * Returns the site JSON-LD data.
   */
  public function jsonld(): JsonResponse {
    $this->llmTracker->trackRequest('/jsonld');
    return new JsonResponse($this->jsonLdGenerator->generateSiteJsonLd());
  }

  /**
   * Returns JSON-LD for a specific node.
   */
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

  /**
   * Returns the LLMs.txt file.
   */
  public function llmsTxt(): Response {
    $this->llmTracker->trackRequest('/llms.txt');
    return new Response($this->llmsTxtGenerator->generate(), 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
  }

  /**
   * Returns the sitemap XML.
   */
  public function sitemapXml(): Response {
    $this->llmTracker->trackRequest('/sitemap.xml');
    return new Response($this->sitemapGenerator->generate(), 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
  }

  /**
   * Returns the robots.txt file.
   */
  public function robotsTxt(): Response {
    $host = $this->requestStack->getCurrentRequest()->getSchemeAndHttpHost();
    $sitemapUrl = $host . '/sitemap.xml';

    $hubId = $this->hubResolver->getHubId();
    $hub = $this->hubResolver->getHubEntity();
    if (!$hub) {
      $hubs = $this->entityTypeManager()->getStorage('aeo_hub')->loadByProperties(['hub_id' => $hubId]);
      $hub = !empty($hubs) ? reset($hubs) : NULL;
    }

    /** @var \Drupal\Core\Entity\ContentEntityInterface $hub */
    if ($hub && $hub->hasField('robots_txt') && !$hub->get('robots_txt')->isEmpty()) {
      $hubRobots = trim((string) $hub->get('robots_txt')->value);
      $content = $hubRobots . "\n\nSitemap: " . $sitemapUrl;
      return new Response($content, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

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

}
