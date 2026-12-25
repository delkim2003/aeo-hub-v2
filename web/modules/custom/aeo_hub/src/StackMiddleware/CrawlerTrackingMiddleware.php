<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\StackMiddleware;

use Drupal\aeo_hub\Service\LlmTracker;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * Zaehlt KI-Crawler auf Inhaltsseiten, auch bei Treffern aus dem Page-Cache.
 *
 * Gaeste, also auch Crawler, bekommen Seiten meist aus dem Page-Cache. Dort
 * laufen weder Controller noch Event-Subscriber, deshalb eine Middleware davor.
 *
 * @see \Drupal\aeo_hub\EventSubscriber\ContentPageMarkerSubscriber
 */
final class CrawlerTrackingMiddleware implements HttpKernelInterface {

  /**
   * Interner Header im Format 'nid;bundle;hub'.
   */
  public const string HEADER = 'X-AEO-Content-Page';

  /**
   * Baut die Middleware.
   *
   * @param \Closure $httpKernel
   *   Liefert den inneren Kernel.
   * @param \Closure $tracker
   *   Liefert den LlmTracker, erst bei einem erkannten Crawler.
   * @param \Closure $logger
   *   Liefert den Logger.
   */
  public function __construct(
    private readonly \Closure $httpKernel,
    private readonly \Closure $tracker,
    private readonly \Closure $logger,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function handle(Request $request, int $type = self::MAIN_REQUEST, bool $catch = TRUE): Response {
    $response = ($this->httpKernel)()->handle($request, $type, $catch);
    $marker = $response->headers->get(self::HEADER);
    if ($marker === NULL) {
      return $response;
    }
    $response->headers->remove(self::HEADER);

    $userAgent = (string) $request->headers->get('User-Agent', '');
    $crawler = $type === self::MAIN_REQUEST ? LlmTracker::matchCrawler($userAgent) : NULL;
    if ($crawler !== NULL) {
      [$nid, $bundle, $hubId] = explode(';', $marker) + ['', '', ''];
      // Die Zaehlung darf die Auslieferung nie stoeren.
      try {
        ($this->tracker)()->trackRequest(
          '/node/' . $nid,
          ['name' => $crawler, 'detected' => TRUE, 'original_ua' => mb_substr($userAgent, 0, 200)],
          $bundle,
          $hubId,
          $request->getClientIp(),
        );
      }
      catch (\Throwable $e) {
        ($this->logger)()->error('Crawler-Zaehlung fehlgeschlagen: @msg', ['@msg' => $e->getMessage()]);
      }
    }
    return $response;
  }

}
