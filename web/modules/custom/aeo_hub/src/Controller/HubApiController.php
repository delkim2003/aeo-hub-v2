<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\aeo_hub\Service\JsonLdGeneratorInterface;
use Drupal\aeo_hub\Service\LlmsTxtGeneratorInterface;
use Drupal\aeo_hub\Service\SitemapGeneratorInterface;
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
  ) {}

  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('aeo_hub.jsonld_generator'),
      $container->get('aeo_hub.llms_txt_generator'),
      $container->get('aeo_hub.sitemap_generator'),
    );
  }

  public function jsonld(): JsonResponse {
    return new JsonResponse($this->jsonLdGenerator->generateSiteJsonLd());
  }

  public function node(NodeInterface $node): JsonResponse {
    if (!$node->isPublished()) {
      throw new NotFoundHttpException();
    }
    return new JsonResponse($this->jsonLdGenerator->generateProductJsonLd($node));
  }

  public function llmsTxt(): Response {
    return new Response($this->llmsTxtGenerator->generate(), 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
  }

  public function sitemapXml(): Response {
    $xml = $this->sitemapGenerator->generate();
    return new Response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
  }

  public function api(string $endpoint): never {
    throw new HttpException(501, 'Not implemented');
  }

}