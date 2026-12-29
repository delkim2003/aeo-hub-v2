<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Service;

use Drupal\aeo_multihub\Service\HubResolverInterface;
use Drupal\Component\Utility\UrlHelper;
use Drupal\Core\Controller\TitleResolverInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Path\PathMatcherInterface;
use Drupal\Core\Routing\RouteObjectInterface;
use Drupal\Core\Url;
use Drupal\node\NodeInterface;
use Drupal\paragraphs\ParagraphInterface;
use Drupal\taxonomy\Entity\Term;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Route;

/**
 * Generates JSON-LD structured data for the hub.
 */
final class JsonLdGenerator implements JsonLdGeneratorInterface {

  /**
   * Feste @id der Marken-Entitaet (gilt hub-uebergreifend, auch auf DEV).
   */
  private const string ORGANIZATION_ID = 'https://www.watercraft-fishing.com/#org';

  /**
   * Name der Marken-Entitaet.
   */
  private const string ORGANIZATION_NAME = 'Watercraft';

  /**
   * Hub-ID des Haupt-Hubs (www).
   */
  private const string MAIN_HUB_ID = 'default';

  /**
   * Uebersichtsseite je Node-Typ: Name und interner Pfad.
   */
  private const array BREADCRUMB_PARENTS = [
    'blog' => ['Blog', '/blog'],
    'product' => ['Produkte', '/produkte'],
    'faq' => ['FAQ', '/faq'],
    'video' => ['Videos', '/videos'],
    'autor' => ['Autoren', '/autoren'],
  ];

  /**
   * Versandzonen: ISO-3166-1-Laendercodes, Preis und Freigrenze in EUR.
   *
   * 'EU' ist kein ISO-Laendercode, daher alle uebrigen EU-Laender einzeln.
   */
  private const array SHIPPING_ZONES = [
    ['countries' => ['AT'], 'rate' => 6.90, 'free_from' => 99],
    ['countries' => ['DE'], 'rate' => 9.90, 'free_from' => 149],
    [
      'countries' => [
        'BE', 'BG', 'CY', 'CZ', 'DK', 'EE', 'ES', 'FI', 'FR', 'GR', 'HR', 'HU',
        'IE', 'IT', 'LT', 'LU', 'LV', 'MT', 'NL', 'PL', 'PT', 'RO', 'SE', 'SI',
        'SK',
      ],
      'rate' => 14.90,
      'free_from' => 199,
    ],
  ];

  public function __construct(
    private readonly LoggerChannelFactoryInterface $loggerFactory,
    private readonly HubResolverInterface $hubResolver,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly FileUrlGeneratorInterface $fileUrlGenerator,
    private readonly RequestStack $requestStack,
    private readonly PathMatcherInterface $pathMatcher,
    private readonly TitleResolverInterface $titleResolver,
  ) {}

  /**
   * Generates product JSON-LD for a node.
   */
  public function generateProductJsonLd(NodeInterface $node): array {
    if ($node->bundle() !== 'product') {
      return [];
    }

    try {
      $canonicalUrl = $this->getNodeUrl($node);

      $body = '';
      // Datenquelle: field_shopify_body_html (Shopify-Importtext) mit Fallback
      // auf body. HTML wird auf Plaintext reduziert (schema.org description).
      if ($node->hasField('field_shopify_body_html') && !$node->get('field_shopify_body_html')->isEmpty()) {
        $bodyValue = $node->get('field_shopify_body_html')->getValue();
        $body = strip_tags($bodyValue[0]['value'] ?? '');
      }
      elseif ($node->hasField('body') && !$node->get('body')->isEmpty()) {
        $bodyValue = $node->get('body')->getValue();
        $body = strip_tags($bodyValue[0]['value'] ?? '');
      }
      // HTML-Entities dekodieren (&uuml; -> ue, &amp; -> &) — sonst landen sie
      // literal im JSON-LD und Google zeigt sie als Rohtext.
      $body = html_entity_decode($body, ENT_QUOTES | ENT_HTML5, 'UTF-8');
      $body = trim(preg_replace('/\s+/u', ' ', $body));
      if (mb_strlen($body) > 500) {
        // An Wortgrenze kuerzen, nicht mitten im Wort.
        $cut = mb_substr($body, 0, 500);
        $pos = mb_strrpos($cut, ' ');
        if ($pos !== FALSE && $pos > 350) {
          $cut = mb_substr($cut, 0, $pos);
        }
        $body = $cut . '...';
      }

      $imageUrl = '';
      if (!$node->get('field_shopify_image_url')->isEmpty()) {
        $imageUrl = $node->get('field_shopify_image_url')->value;
      }

      $shopifyId = '';
      if (!$node->get('field_shopify_id')->isEmpty()) {
        $shopifyId = $node->get('field_shopify_id')->value;
      }

      $vendor = '';
      if (!$node->get('field_shopify_vendor')->isEmpty()) {
        $vendor = $node->get('field_shopify_vendor')->value;
      }

      $price = '';
      if (!$node->get('field_shopify_price')->isEmpty()) {
        $price = $node->get('field_shopify_price')->value;
      }

      // Offer.url = Kaufseite im Shop (Google Merchant-Listing: "from which a
      // shopper can purchase the product"), nicht die Hub-Node-URL.
      $shopUrl = _aeo_multihub_get_product_shop_url($node);
      $offerUrl = $shopUrl !== '' ? $shopUrl : $canonicalUrl;

      // Schema.org 'Preis nicht mehr gültig ab', rollierend 1 Jahr.
      $priceValidUntil = date('Y-m-d', strtotime('+1 year'));

      $jsonLd = [
        '@context' => 'https://schema.org',
        '@type' => 'Product',
        'name' => $node->getTitle(),
        'description' => $body,
        'image' => $imageUrl,
        'sku' => $shopifyId,
        'hasMerchantReturnPolicy' => [
          '@type' => 'MerchantReturnPolicy',
          'applicableCountry' => 'AT',
          'returnPolicyCategory' => 'https://schema.org/MerchantReturnFiniteReturnWindow',
          'merchantReturnDays' => 14,
          'returnMethod' => 'https://schema.org/ReturnByMail',
          'returnFees' => 'https://schema.org/ReturnShippingFees',
        ],
        'offers' => [
          '@type' => 'Offer',
          'price' => $price,
          'priceCurrency' => 'EUR',
          'priceValidUntil' => $priceValidUntil,
          'itemCondition' => 'https://schema.org/NewCondition',
          'availability' => $this->getAvailability($node),
          'url' => $offerUrl,
          'shippingDetails' => $this->buildShippingDetails($price),
        ],
      ];

      // Gleiche URL wie <link rel=canonical> (SEO-Audit H2).
      if ($shopUrl !== '') {
        $jsonLd['url'] = $shopUrl;
        $jsonLd['mainEntityOfPage'] = $shopUrl;
      }

      if ($vendor !== '') {
        $jsonLd['brand'] = [
          '@type' => 'Brand',
          'name' => $vendor,
        ];
      }

      return $jsonLd;
    }
    catch (\Throwable $e) {
      $this->loggerFactory->get('aeo_hub')->error('JSON-LD Product generation failed for node @nid: @message', [
        '@nid' => $node->id(),
        '@message' => $e->getMessage(),
      ]);
      return [];
    }
  }

  /**
   * Generates site-wide JSON-LD data.
   */
  public function generateSiteJsonLd(): array {
    try {
      $hubId = $this->hubResolver->getHubId();

      $hub = $this->hubResolver->getHubEntity();
      // Fallback: load default hub directly via entity storage.
      if (!$hub) {
        $hubs = $this->entityTypeManager->getStorage('aeo_hub')->loadByProperties(['hub_id' => $hubId]);
        $hub = !empty($hubs) ? reset($hubs) : NULL;
      }
      if (!$hub) {
        return [
          '@context' => 'https://schema.org',
          '@graph' => [],
        ];
      }

      /** @var \Drupal\aeo_multihub\Entity\Hub $hub */
      $hubName = '';
      if ($hub->hasField('hub_name') && !$hub->get('hub_name')->isEmpty()) {
        $hubName = $hub->get('hub_name')->value;
      }

      $canonicalUrl = Url::fromRoute('<front>', [], ['absolute' => TRUE])->toString();
      $isMainHub = $hub->id() === self::MAIN_HUB_ID;

      $graph = [];
      // Nur www definiert die Marke; Subdomains verweisen per publisher darauf.
      if ($isMainHub) {
        $graph[] = $this->getOrganizationData();
      }

      $graph[] = [
        '@type' => 'WebSite',
        'name' => $isMainHub ? $hubName : $this->getBrandedHubName($hubName),
        'url' => $canonicalUrl,
        'publisher' => $this->getOrganizationReference(),
        'potentialAction' => [
          '@type' => 'SearchAction',
          'target' => rtrim($canonicalUrl, '/') . '/search?q={search_term}',
          'query-input' => 'required name=search_term',
        ],
      ];

      // LocalBusiness nur auf www: ein Unternehmen, ein Standort.
      if ($isMainHub) {
        $graph[] = $this->getLocalBusinessData($canonicalUrl);
      }

      // BreadcrumbList (falls Elemente vorhanden)
      $breadcrumb = $this->generateBreadcrumbList();
      if (!empty($breadcrumb['itemListElement']) && count($breadcrumb['itemListElement']) > 1) {
        $graph[] = $breadcrumb;
      }

      // Product-List nur auf der Frontpage.
      try {
        if ($this->pathMatcher->isFrontPage()) {
          $productList = $this->generateProductListJsonLd(4);
          if (!empty($productList['itemListElement'])) {
            $graph[] = $productList;
          }
        }
      }
      catch (\Throwable) {
        // Frontpage-Check darf nie crashen.
      }

      return [
        '@context' => 'https://schema.org',
        '@graph' => $graph,
      ];
    }
    catch (\Throwable $e) {
      $this->loggerFactory->get('aeo_hub')->error('JSON-LD Site generation failed: @message', [
        '@message' => $e->getMessage(),
      ]);
      return [
        '@context' => 'https://schema.org',
        '@graph' => [],
      ];
    }
  }

  /**
   * Generates Person JSON-LD for an author node.
   */
  public function generatePersonJsonLd(NodeInterface $node): array {
    if ($node->bundle() !== 'autor') {
      return [];
    }

    try {
      $canonicalUrl = $this->getNodeUrl($node);

      $description = '';
      if ($node->hasField('field_autor_bio') && !$node->get('field_autor_bio')->isEmpty()) {
        $description = $node->get('field_autor_bio')->value;
        $description = strip_tags($description);
      }
      elseif ($node->hasField('field_aeo_answer') && !$node->get('field_aeo_answer')->isEmpty()) {
        $description = $node->get('field_aeo_answer')->value;
      }

      $imageUrl = '';
      if ($node->hasField('field_autor_image') && !$node->get('field_autor_image')->isEmpty()) {
        /** @var \Drupal\Core\Entity\ContentEntityInterface|null $media */
        $media = $node->get('field_autor_image')->entity;
        if ($media && $media->hasField('field_media_image') && !$media->get('field_media_image')->isEmpty()) {
          /** @var \Drupal\file\FileInterface|null $file */
          $file = $media->get('field_media_image')->entity;
          if ($file) {
            $imageUrl = $this->fileUrlGenerator->generateAbsoluteString($file->getFileUri());
          }
        }
      }
      elseif ($node->hasField('field_og_image') && !$node->get('field_og_image')->isEmpty()) {
        /** @var \Drupal\Core\Entity\ContentEntityInterface|null $media */
        $media = $node->get('field_og_image')->entity;
        if ($media && $media->hasField('field_media_image') && !$media->get('field_media_image')->isEmpty()) {
          /** @var \Drupal\file\FileInterface|null $file */
          $file = $media->get('field_media_image')->entity;
          if ($file) {
            $imageUrl = $this->fileUrlGenerator->generateAbsoluteString($file->getFileUri());
          }
        }
      }

      $jsonLd = [
        '@context' => 'https://schema.org',
        '@type' => 'Person',
        'name' => $node->getTitle(),
        'url' => $canonicalUrl,
      ];

      if ($description !== '') {
        $jsonLd['description'] = mb_substr($description, 0, 300);
      }

      if ($imageUrl !== '') {
        $jsonLd['image'] = $imageUrl;
      }

      $sameAs = [];
      foreach (['facebook', 'instagram', 'linkedin', 'tiktok', 'twitter', 'youtube'] as $net) {
        $fieldName = 'field_autor_social_' . $net;
        if ($node->hasField($fieldName) && !$node->get($fieldName)->isEmpty()) {
          $first = $node->get($fieldName)->first();
          $uri = $first ? $first->get('uri')->getValue() : NULL;
          if (!empty($uri)) {
            $sameAs[] = $uri;
          }
        }
      }
      if ($sameAs !== []) {
        $jsonLd['sameAs'] = $sameAs;
      }

      return $jsonLd;
    }
    catch (\Throwable $e) {
      $this->loggerFactory->get('aeo_hub')->error('JSON-LD Person generation failed for node @nid: @message', [
        '@nid' => $node->id(),
        '@message' => $e->getMessage(),
      ]);
      return [];
    }
  }

  /**
   * Generates Article JSON-LD for a node.
   */
  public function generateArticleJsonLd(NodeInterface $node): array {
    $bundle = $node->bundle();

    $schemaTypes = [
      'blog' => 'BlogPosting',
      'article' => 'Article',
      'event' => 'Event',
      'howto' => 'HowTo',
      'localbusiness' => 'LocalBusiness',
      'page' => 'WebPage',
      'video' => 'VideoObject',
    ];

    if (!isset($schemaTypes[$bundle])) {
      return [
        '@context' => 'https://schema.org',
        '@type' => 'WebPage',
        'name' => $node->getTitle(),
        'url' => $this->getNodeUrl($node),
      ];
    }

    try {
      $schemaType = $schemaTypes[$bundle];

      $canonicalUrl = $this->getNodeUrl($node);

      $description = '';
      if ($node->hasField('field_aeo_answer') && !$node->get('field_aeo_answer')->isEmpty()) {
        $description = $node->get('field_aeo_answer')->value;
      }
      elseif ($node->hasField('body') && !$node->get('body')->isEmpty()) {
        $bodyValue = $node->get('body')->getValue();
        $description = strip_tags($bodyValue[0]['value'] ?? '');
      }

      $imageUrl = '';
      if ($node->hasField('field_og_image') && !$node->get('field_og_image')->isEmpty()) {
        /** @var \Drupal\Core\Entity\ContentEntityInterface|null $media */
        $media = $node->get('field_og_image')->entity;
        if ($media && $media->hasField('field_media_image') && !$media->get('field_media_image')->isEmpty()) {
          $file = $media->get('field_media_image')->entity;
          /** @var \Drupal\file\FileInterface|null $file */
          if ($file) {
            $imageUrl = $this->fileUrlGenerator->generateAbsoluteString($file->getFileUri());
          }
        }
      }
      // Fallback 1: Lead-Bild field_image (File-Entity).
      if ($imageUrl === '' && $node->hasField('field_image') && !$node->get('field_image')->isEmpty()) {
        /** @var \Drupal\file\FileInterface|null $leadFile */
        $leadFile = $node->get('field_image')->entity;
        if ($leadFile !== NULL) {
          $imageUrl = $this->fileUrlGenerator->generateAbsoluteString($leadFile->getFileUri());
        }
      }
      // Fallback 2: erstes Body-Bild (data-src vor src, Lazy-Load-Platzhalter
      // ueberspringen) — field_og_image ist bei Bestands-Blogs unbestueckt (0/24).
      if ($imageUrl === '' && $node->hasField('body') && !$node->get('body')->isEmpty()) {
        $bodyHtml = $node->get('body')->getValue()[0]['value'] ?? '';
        $src = '';
        if (preg_match('/<img[^>]+data-src="([^"]+)"/', $bodyHtml, $imgMatch)) {
          $src = html_entity_decode($imgMatch[1]);
        }
        elseif (preg_match('/<img[^>]+src="([^"]+)"/', $bodyHtml, $imgMatch)) {
          $src = html_entity_decode($imgMatch[1]);
        }
        if ($src !== '' && !str_starts_with($src, 'data:')) {
          if (str_starts_with($src, 'http')) {
            $imageUrl = $src;
          }
          else {
            $front = Url::fromRoute('<front>', [], ['absolute' => TRUE])->toString();
            $imageUrl = parse_url($front, PHP_URL_SCHEME) . '://' . parse_url($front, PHP_URL_HOST) . '/' . ltrim($src, '/');
          }
        }
      }

      $authorData = NULL;
      if ($node->hasField('field_autor_reference') && !$node->get('field_autor_reference')->isEmpty()) {
        $autorNodes = $node->get('field_autor_reference')->referencedEntities();
        $autorNode = reset($autorNodes);
        if ($autorNode instanceof NodeInterface && $autorNode->isPublished()) {
          $authorData = [
            '@type' => 'Person',
            'name' => $autorNode->getTitle(),
            'url' => $autorNode->toUrl('canonical', ['absolute' => TRUE])->toString(),
          ];
        }
      }

      // Ohne gepflegten Autor steht die Marke, nie der Kontoname des
      // Erstellers ('admin') oder der Hub-Name als Person (SEO-Audit N4).
      // Rechts- und Infoseiten (WebPage) haben keinen Autor.
      if ($authorData === NULL && $schemaType !== 'WebPage') {
        $authorData = $this->getOrganizationReference() + ['name' => self::ORGANIZATION_NAME];
      }

      $publisher = $this->getOrganizationData();
      unset($publisher['@context']);
      if (empty($publisher)) {
        $publisher = [
          '@type' => 'Organization',
          'name' => 'Watercraft',
          'url' => Url::fromRoute('<front>', [], ['absolute' => TRUE])->toString(),
        ];
      }

      $jsonLd = [
        '@context' => 'https://schema.org',
        '@type' => $schemaType,
        'headline' => $node->getTitle(),
        'publisher' => $publisher,
        'datePublished' => date('c', (int) $node->getCreatedTime()),
        'dateModified' => date('c', (int) $node->getChangedTime()),
        'url' => $canonicalUrl,
      ];

      if ($authorData !== NULL) {
        $jsonLd['author'] = $authorData;
      }

      if ($description !== '') {
        $jsonLd['description'] = mb_substr($description, 0, 300);
      }

      if ($imageUrl !== '') {
        $jsonLd['image'] = $imageUrl;
      }

      if ($bundle === 'blog') {
        $productNodes = [];
        if ($node->hasField('field_product_embeds') && !$node->get('field_product_embeds')->isEmpty()) {
          foreach ($node->get('field_product_embeds')->referencedEntities() as $paragraph) {
            if (is_object($paragraph) && $paragraph->hasField('field_products')) {
              foreach ($paragraph->get('field_products')->referencedEntities() as $p) {
                $productNodes[] = $p;
              }
            }
          }
        }
        // Abwaertskompatibel: alte Direkt-Referenz (10/2026 aus dem Formular entfernt).
        if ($productNodes === [] && $node->hasField('field_product_reference') && !$node->get('field_product_reference')->isEmpty()) {
          $productNodes = $node->get('field_product_reference')->referencedEntities();
        }
        $mentions = [];
        foreach ($productNodes as $productNode) {
          if (!($productNode instanceof NodeInterface)) {
            continue;
          }

          $mention = [
            '@type' => 'Product',
            'name' => $productNode->label(),
            'url' => $productNode->toUrl('canonical', ['absolute' => TRUE])->toString(),
          ];

          if ($productNode->hasField('field_shopify_image_url') && !$productNode->get('field_shopify_image_url')->isEmpty()) {
            $productImage = $productNode->get('field_shopify_image_url')->value;
            if ($productImage !== NULL && $productImage !== '') {
              $mention['image'] = $productImage;
            }
          }

          $mentions[] = $mention;
        }

        if ($mentions !== []) {
          $jsonLd['mentions'] = $mentions;
        }
      }

      return $jsonLd;
    }
    catch (\Throwable $e) {
      $this->loggerFactory->get('aeo_hub')->error('JSON-LD Article generation failed for node @nid: @message', [
        '@nid' => $node->id(),
        '@message' => $e->getMessage(),
      ]);
      return [];
    }
  }

  /**
   * Generates FAQPage JSON-LD for an FAQ node.
   */
  public function generateFaqPageJsonLd(NodeInterface $node): array {
    if ($node->bundle() !== 'faq') {
      return [];
    }

    try {
      $this->getNodeUrl($node);

      $answer = '';
      if ($node->hasField('field_aeo_answer') && !$node->get('field_aeo_answer')->isEmpty()) {
        $answer = $node->get('field_aeo_answer')->value;
      }
      elseif ($node->hasField('body') && !$node->get('body')->isEmpty()) {
        $bodyValue = $node->get('body')->getValue();
        $answer = strip_tags($bodyValue[0]['value'] ?? '');
      }

      $jsonLd = [
        '@context' => 'https://schema.org',
        '@type' => 'FAQPage',
        'mainEntity' => [
          [
            '@type' => 'Question',
            'name' => $node->getTitle(),
            'acceptedAnswer' => [
              '@type' => 'Answer',
              'text' => $answer,
            ],
          ],
        ],
      ];

      return $jsonLd;
    }
    catch (\Throwable $e) {
      $this->loggerFactory->get('aeo_hub')->error('JSON-LD FAQ generation failed for node @nid: @message', [
        '@nid' => $node->id(),
        '@message' => $e->getMessage(),
      ]);
      return [];
    }
  }

  /**
   * Generates FAQPage JSON-LD listing all published FAQ nodes.
   *
   * @return array<string, mixed>
   *   The FAQPage JSON-LD structure.
   */
  public function generateFaqListingJsonLd(): array {
    $nids = $this->entityTypeManager->getStorage('node')->getQuery()
      ->condition('type', 'faq')
      ->condition('status', 1)
      ->sort('title', 'ASC')
      ->accessCheck(FALSE)
      ->execute();
    $nodes = $this->entityTypeManager->getStorage('node')->loadMultiple($nids);

    $questions = [];
    /** @var \Drupal\node\NodeInterface $node */
    foreach ($nodes as $node) {
      if (!$node->access('view')) {
        continue;
      }
      if (!$node->hasField('field_aeo_answer') || $node->get('field_aeo_answer')->isEmpty()) {
        continue;
      }
      $answer = $node->get('field_aeo_answer')->value;
      if ($answer === NULL || $answer === '') {
        continue;
      }
      $questions[] = [
        '@type' => 'Question',
        'name' => $node->label(),
        'acceptedAnswer' => [
          '@type' => 'Answer',
          'text' => $answer,
        ],
      ];
    }

    // M6: Bei 0 Fragen kein leeres FAQPage-Schema ausgeben.
    if ($questions === []) {
      return [];
    }

    return [
      '@context' => 'https://schema.org',
      '@type' => 'FAQPage',
      'mainEntity' => $questions,
    ];
  }

  /**
   * Generates BreadcrumbList JSON-LD.
   *
   * Startseite > Uebersicht > Seite. Namen sind Seitentitel, nie URL-Teile;
   * Seiten ohne Titel (API-Routen) liefern nur die Startseite, die der
   * Aufrufer nicht ausgibt.
   */
  public function generateBreadcrumbList(): array {
    try {
      $request = $this->requestStack->getCurrentRequest();
      // Themenseiten bringen ihren 3-stufigen Breadcrumb im Term-Block mit
      // (View-Route, daher am Parameter erkannt). Fehlerseiten (Subrequest mit
      // 'exception') und die Startseite haben keinen.
      if ($request !== NULL && ($request->attributes->has('taxonomy_term') || $request->attributes->has('exception'))) {
        return [];
      }
      if ($this->pathMatcher->isFrontPage()) {
        return [];
      }

      $trail = [['Startseite', Url::fromRoute('<front>', [], ['absolute' => TRUE])->toString()]];
      if ($request !== NULL) {
        $node = $request->attributes->get('node');
        $node = $node instanceof NodeInterface ? $node : NULL;
        $isFullCatalog = $request->attributes->get(RouteObjectInterface::ROUTE_NAME) === 'view.frontpage_products.page_1';

        $name = $isFullCatalog ? 'Alle Produkte' : $this->getPageTitle($request, $node);
        if ($name !== '') {
          $parent = self::BREADCRUMB_PARENTS[$isFullCatalog ? 'product' : (string) $node?->bundle()] ?? NULL;
          if ($parent !== NULL) {
            $trail[] = [$parent[0], Url::fromUserInput($parent[1], ['absolute' => TRUE])->toString()];
          }
          // Pfad ohne Query-String: ?page=, ?hub= usw. sind keine eigene Ebene.
          $trail[] = [$name, $request->getSchemeAndHttpHost() . $request->getBaseUrl() . $request->getPathInfo()];
        }
      }

      $items = [];
      foreach ($trail as $index => [$name, $url]) {
        $items[] = [
          '@type' => 'ListItem',
          'position' => $index + 1,
          'name' => $name,
          'item' => $url,
        ];
      }

      return [
        '@context' => 'https://schema.org',
        '@type' => 'BreadcrumbList',
        'itemListElement' => $items,
      ];
    }
    catch (\Throwable $e) {
      $this->loggerFactory->get('aeo_hub')->error('JSON-LD BreadcrumbList generation failed: @message', [
        '@message' => $e->getMessage(),
      ]);
      return [];
    }
  }

  /**
   * Liefert den Seitentitel als Klartext ('' wenn die Route keinen hat).
   */
  private function getPageTitle(Request $request, ?NodeInterface $node): string {
    if ($node !== NULL) {
      return (string) $node->label();
    }
    $route = $request->attributes->get(RouteObjectInterface::ROUTE_OBJECT);
    if (!$route instanceof Route) {
      return '';
    }
    $title = $this->titleResolver->getTitle($request, $route);
    if (is_array($title)) {
      $title = $title['#markup'] ?? '';
    }
    return trim(html_entity_decode(strip_tags((string) $title), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
  }

  /**
   * Generates all JSON-LD types for a node.
   */
  public function generateForNode(NodeInterface $node): string {
    try {
      $bundle = $node->bundle();

      $result = match ($bundle) {
        'product' => $this->generateProductJsonLd($node),
        'blog' => $this->generateBlogJsonLd($node),
        'faq' => $this->generateFaqPageJsonLd($node),
        'autor' => $this->generatePersonJsonLd($node),
        'article', 'event', 'howto', 'localbusiness', 'page' => $this->generateArticleJsonLd($node),
        'video' => $this->generateBlogJsonLd($node),
        'promotion' => $this->generatePromotionJsonLd($node),
        default => $this->generateArticleJsonLd($node),
      };

      if (empty($result)) {
        return '';
      }

      // JSON_HEX_TAG: </script> in Titeln/Descriptions darf das Script-Tag
      // nicht schliessen (JSON-LD-Injection).
      return json_encode($result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR);
    }
    catch (\Throwable $e) {
      $this->loggerFactory->get('aeo_hub')->error('JSON-LD generation for node @nid failed: @message', [
        '@nid' => $node->id(),
        '@message' => $e->getMessage(),
      ]);
      return '';
    }
  }

  /**
   * Verweis auf die Marken-Entitaet, ohne sie erneut zu definieren.
   *
   * @return array<string, string>
   *   Organization-Referenz mit fester @id.
   */
  private function getOrganizationReference(): array {
    return [
      '@type' => 'Organization',
      '@id' => self::ORGANIZATION_ID,
    ];
  }

  /**
   * Stellt dem Hub-Namen die Marke voran ('Boilies' → 'Watercraft Boilies').
   */
  private function getBrandedHubName(string $hubName): string {
    if (mb_stripos($hubName, self::ORGANIZATION_NAME) === 0) {
      return $hubName;
    }
    return trim(self::ORGANIZATION_NAME . ' ' . $hubName);
  }

  /**
   * LocalBusiness-Daten des Unternehmens.
   *
   * Quelle: oeffentliches Impressum (/de/impressum, Stand Dezember 2026) —
   * bei Umzug oder neuer Telefonnummer hier mitziehen.
   *
   * @return array<string, mixed>
   *   LocalBusiness mit PostalAddress und Telefon.
   */
  private function getLocalBusinessData(string $url): array {
    return [
      '@type' => 'LocalBusiness',
      'name' => self::ORGANIZATION_NAME,
      'legalName' => 'RRS Fishing GmbH',
      'url' => $url,
      'telephone' => '+43 3136 61878',
      'address' => [
        '@type' => 'PostalAddress',
        'streetAddress' => 'Gadystraße 5',
        'postalCode' => '8501',
        'addressLocality' => 'Lieboch',
        'addressCountry' => 'AT',
      ],
      'priceRange' => '€€',
    ];
  }

  /**
   * Returns organization JSON-LD data.
   *
   * Auf www die vollstaendige Marken-Entitaet, auf Subdomains nur der Verweis
   * darauf.
   */
  private function getOrganizationData(): array {
    $hubId = $this->hubResolver->getHubId();

    $hub = $this->hubResolver->getHubEntity();
    if (!$hub) {
      $hubs = $this->entityTypeManager->getStorage('aeo_hub')->loadByProperties(['hub_id' => $hubId]);
      $hub = !empty($hubs) ? reset($hubs) : NULL;
    }
    if (!$hub) {
      return [];
    }

    if ($hub->id() !== self::MAIN_HUB_ID) {
      return $this->getOrganizationReference();
    }

    /** @var \Drupal\aeo_multihub\Entity\Hub $hub */
    $canonicalUrl = Url::fromRoute('<front>', [], ['absolute' => TRUE])->toString();

    $logoUrl = '';
    if ($hub->hasField('logo_path') && !$hub->get('logo_path')->isEmpty()) {
      /** @var \Drupal\Core\Field\Plugin\Field\FieldType\EntityReferenceItem $logo_item */
      $logo_item = $hub->get('logo_path')->first();
      $media = $logo_item ? $logo_item->get('entity')->getValue() : NULL;
      if ($media && $media->hasField('field_media_image') && !$media->get('field_media_image')->isEmpty()) {
        $file = $media->get('field_media_image')->entity;
        if ($file) {
          $logoUrl = $this->fileUrlGenerator->generateAbsoluteString($file->getFileUri());
        }
      }
    }

    $socialFields = [
      'social_facebook',
      'social_instagram',
      'social_youtube',
      'social_linkedin',
      'social_tiktok',
      'social_twitter',
    ];

    $sameAs = [];
    foreach ($socialFields as $fieldName) {
      if ($hub->hasField($fieldName) && !$hub->get($fieldName)->isEmpty()) {
        $value = $hub->get($fieldName)->value;
        if ($value !== NULL && $value !== '') {
          $safe = UrlHelper::stripDangerousProtocols((string) $value);
          if ($safe !== '' && UrlHelper::isValid($safe) && (str_starts_with($safe, 'http://') || str_starts_with($safe, 'https://'))) {
            $sameAs[] = $safe;
          }
        }
      }
    }

    $organization = $this->getOrganizationReference() + [
      'name' => self::ORGANIZATION_NAME,
      'url' => $canonicalUrl,
    ];

    if ($logoUrl !== '') {
      $organization['logo'] = $logoUrl;
    }

    if ($sameAs !== []) {
      $organization['sameAs'] = $sameAs;
    }

    return $organization;
  }

  /**
   * Generates Blog JSON-LD for a node.
   */
  private function generateBlogJsonLd(NodeInterface $node): array {
    $article = $this->generateArticleJsonLd($node);

    $faqPage = $this->buildFaqPageFromReferences($node);

    if (empty($faqPage) && empty($article)) {
      return [];
    }

    $organization = $this->getOrganizationData();

    $graph = [];
    // Subdomains: reiner Verweis (ohne name) ist kein eigener Graph-Knoten.
    if (isset($organization['name'])) {
      $graph[] = $organization;
    }

    if (!empty($article)) {
      unset($article['@context']);
      $graph[] = $article;
    }

    if (!empty($faqPage)) {
      $graph[] = $faqPage;
    }

    if (empty($graph)) {
      return [];
    }

    return [
      '@context' => 'https://schema.org',
      '@graph' => $graph,
    ];
  }

  /**
   * Builds FAQPage JSON-LD from referenced FAQ items.
   */
  private function buildFaqPageFromReferences(NodeInterface $node): array {
    if (!$node->hasField('field_faq_items') || $node->get('field_faq_items')->isEmpty()) {
      return [];
    }

    try {
      $questions = [];
      foreach ($node->get('field_faq_items')->referencedEntities() as $faqItem) {
        if (!($faqItem instanceof ParagraphInterface) || $faqItem->bundle() !== 'faq_item') {
          continue;
        }

        $question = '';
        if ($faqItem->hasField('field_question') && !$faqItem->get('field_question')->isEmpty()) {
          $question = $faqItem->get('field_question')->value;
        }

        $answer = '';
        if ($faqItem->hasField('field_answer') && !$faqItem->get('field_answer')->isEmpty()) {
          $answer = $faqItem->get('field_answer')->value;
        }

        if ($question === '') {
          continue;
        }

        $questions[] = [
          '@type' => 'Question',
          'name' => $question,
          'acceptedAnswer' => [
            '@type' => 'Answer',
            'text' => $answer,
          ],
        ];
      }

      if (empty($questions)) {
        return [];
      }

      return [
        '@type' => 'FAQPage',
        'mainEntity' => $questions,
      ];
    }
    catch (\Throwable $e) {
      $this->loggerFactory->get('aeo_hub')->error('JSON-LD FAQ reference build failed for node @nid: @message', [
        '@nid' => $node->id(),
        '@message' => $e->getMessage(),
      ]);
      return [];
    }
  }

  /**
   * Returns the canonical URL for a node.
   */
  private function getNodeUrl(NodeInterface $node): string {
    if (!$node->id()) {
      return '';
    }
    // Front-Page-Node: canonical ist die Startseiten-URL (z.B. /de), nicht der
    // Node-Alias (/de/page/startseite) — SEO-Abgleich mit <link rel=canonical>.
    $front = (string) \Drupal::config('system.site')->get('page.front');
    if ($front === '/node/' . $node->id()) {
      $lang = $node->hasField('langcode') ? $node->language() : NULL;
      return Url::fromRoute('<front>', [], [
        'absolute' => TRUE,
        'language' => $lang,
      ])->toString();
    }
    return $node->toUrl('canonical', ['absolute' => TRUE])->toString();
  }

  /**
   * Verfuegbarkeit aus dem Shopify-Status.
   */
  private function getAvailability(NodeInterface $node): string {
    return strtolower((string) $node->get('field_shopify_status')->value) === 'active'
      ? 'https://schema.org/InStock'
      : 'https://schema.org/OutOfStock';
  }

  /**
   * Liest einen Shopify-Preis ('8.49', '8,49 €') als Zahl.
   */
  private function parsePrice(string $price): ?float {
    $number = str_replace(['€', ' ', ','], ['', '', '.'], $price);
    return is_numeric($number) ? (float) $number : NULL;
  }

  /**
   * Versandkosten je Zielregion.
   *
   * Schema.org kennt freeShippingThreshold nicht an OfferShippingDetails;
   * stattdessen steht ab der Freigrenze direkt 0 als Versandpreis.
   *
   * @return array<int, array<string, mixed>>
   *   OfferShippingDetails je Zone.
   */
  private function buildShippingDetails(string $price): array {
    $amount = $this->parsePrice($price) ?? 0.0;
    $details = [];
    foreach (self::SHIPPING_ZONES as $zone) {
      $details[] = [
        '@type' => 'OfferShippingDetails',
        'shippingDestination' => array_map(static fn (string $country): array => [
          '@type' => 'DefinedRegion',
          'addressCountry' => $country,
        ], $zone['countries']),
        'shippingRate' => [
          '@type' => 'MonetaryAmount',
          'value' => $amount >= $zone['free_from'] ? 0 : $zone['rate'],
          'currency' => 'EUR',
        ],
      ];
    }
    return $details;
  }

  /**
   * ItemList-JSON-LD mit den neuesten Produkten (für die Startseite).
   */
  public function generateProductListJsonLd(int $limit = 4): array {
    $nids = $this->entityTypeManager->getStorage('node')->getQuery()
      ->condition('type', 'product')
      ->condition('status', 1)
      ->sort('created', 'DESC')
      ->range(0, $limit)
      ->accessCheck(FALSE)
      ->execute();
    if (empty($nids)) {
      return [];
    }
    $nodes = $this->entityTypeManager->getStorage('node')->loadMultiple($nids);
    $items = [];
    $index = 1;
    /** @var \Drupal\node\NodeInterface $node */
    foreach ($nodes as $node) {
      $url = $node->toUrl('canonical', ['absolute' => TRUE])->toString();
      $product = [
        '@type' => 'Product',
        'name' => $node->label(),
        'url' => $url,
      ];
      $price = $this->parsePrice((string) $node->get('field_shopify_price')->value);
      // Ohne Preis kein Offer: '0' waere eine falsche Preisangabe.
      if ($price !== NULL) {
        $product['offers'] = [
          '@type' => 'Offer',
          'price' => number_format($price, 2, '.', ''),
          'priceCurrency' => 'EUR',
          'availability' => $this->getAvailability($node),
        ];
      }
      $items[] = [
        '@type' => 'ListItem',
        'position' => $index,
        'url' => $url,
        'item' => $product,
      ];
      $index++;
    }
    return [
      '@type' => 'ItemList',
      'name' => 'Produkte',
      'itemListElement' => $items,
    ];
  }

  /**
   * Generates Promotion JSON-LD for a node.
   */
  public function generatePromotionJsonLd(NodeInterface $node): array {
    try {
      $canonicalUrl = $this->getNodeUrl($node);

      $jsonLd = [
        '@context' => 'https://schema.org',
        '@type' => 'Offer',
        'name' => $node->getTitle(),
        'url' => $canonicalUrl,
      ];

      if ($node->hasField('field_promo_text') && !$node->get('field_promo_text')->isEmpty()) {
        $jsonLd['description'] = strip_tags($node->get('field_promo_text')->value);
      }

      if ($node->hasField('field_promo_date_from') && !$node->get('field_promo_date_from')->isEmpty()) {
        $jsonLd['validFrom'] = date('c', strtotime($node->get('field_promo_date_from')->value));
      }

      if ($node->hasField('field_promo_date_to') && !$node->get('field_promo_date_to')->isEmpty()) {
        $jsonLd['validThrough'] = date('c', strtotime($node->get('field_promo_date_to')->value));
      }

      if ($node->hasField('field_promo_cta_url') && !$node->get('field_promo_cta_url')->isEmpty()) {
        $ctaUri = $node->get('field_promo_cta_url')->uri;
        if (is_string($ctaUri) && (str_starts_with($ctaUri, 'http://') || str_starts_with($ctaUri, 'https://'))) {
          $jsonLd['url'] = $ctaUri;
        }
      }

      if ($node->hasField('field_promo_image') && !$node->get('field_promo_image')->isEmpty()) {
        /** @var \Drupal\Core\Entity\ContentEntityInterface|null $media */
        $media = $node->get('field_promo_image')->entity;
        if ($media && $media->hasField('field_media_image') && !$media->get('field_media_image')->isEmpty()) {
          /** @var \Drupal\file\FileInterface|null $file */
          $file = $media->get('field_media_image')->entity;
          if ($file) {
            $jsonLd['image'] = $this->fileUrlGenerator->generateAbsoluteString($file->getFileUri());
          }
        }
      }

      return $jsonLd;
    }
    catch (\Throwable $e) {
      $this->loggerFactory->get('aeo_hub')->error('JSON-LD Promotion generation failed for node @nid: @message', [
        '@nid' => $node->id(),
        '@message' => $e->getMessage(),
      ]);
      return [];
    }
  }

  /**
   * Generates CollectionPage + BreadcrumbList JSON-LD for a taxonomy term page.
   *
   * @param \Drupal\taxonomy\Entity\Term $term
   *   The taxonomy term entity.
   * @param array $blog_items
   *   Array of blog node data, each with keys: title, url, datePublished.
   *
   * @return array
   *   JSON-LD graph array with CollectionPage and BreadcrumbList.
   */
  public function generateTermJsonLd(Term $term, array $blog_items): array {
    try {
      $termUrl = $term->toUrl()->setAbsolute(TRUE)->toString();
      $baseUrl = Url::fromRoute('<front>', [], ['absolute' => TRUE])->toString();

      $description = '';
      if ($term->hasField('field_tag_intro') && !$term->get('field_tag_intro')->isEmpty()) {
        $description = strip_tags((string) ($term->get('field_tag_intro')->value ?? ''));
      }

      $hasPart = [];
      foreach ($blog_items as $item) {
        $blogPosting = [
          '@type' => 'BlogPosting',
          'headline' => $item['title'],
          'url' => $item['url'],
          'datePublished' => $item['datePublished'],
        ];
        $hasPart[] = $blogPosting;
      }

      $collectionPage = [
        '@type' => 'CollectionPage',
        'name' => $term->label(),
        'url' => $termUrl,
        'isPartOf' => [
          '@type' => 'WebPage',
          '@id' => $termUrl,
        ],
      ];

      if ($description !== '') {
        $collectionPage['description'] = $description;
      }

      if ($hasPart !== []) {
        $collectionPage['hasPart'] = $hasPart;
      }

      $breadcrumbList = [
        '@type' => 'BreadcrumbList',
        'itemListElement' => [
          [
            '@type' => 'ListItem',
            'position' => 1,
            'name' => 'Startseite',
            'item' => $baseUrl,
          ],
          [
            '@type' => 'ListItem',
            'position' => 2,
            'name' => 'Themen',
          ],
          [
            '@type' => 'ListItem',
            'position' => 3,
            'name' => $term->label(),
            'item' => $termUrl,
          ],
        ],
      ];

      return [
        '@context' => 'https://schema.org',
        '@graph' => [
          $collectionPage,
          $breadcrumbList,
        ],
      ];
    }
    catch (\Throwable $e) {
      $this->loggerFactory->get('aeo_hub')->error('JSON-LD Term generation failed for term @tid: @message', [
        '@tid' => $term->id(),
        '@message' => $e->getMessage(),
      ]);
      return [];
    }
  }

}
