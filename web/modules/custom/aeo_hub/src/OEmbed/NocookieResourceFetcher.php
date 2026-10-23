<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\OEmbed;

use Drupal\media\OEmbed\Resource;
use Drupal\media\OEmbed\ResourceFetcherInterface;

/**
 * Decorates the OEmbed resource fetcher to rewrite YouTube URLs.
 */
final class NocookieResourceFetcher implements ResourceFetcherInterface {

  public function __construct(
    protected readonly ResourceFetcherInterface $inner,
  ) {}

  /**
   * Fetches the OEmbed resource and rewrites YouTube embed URLs.
   */
  public function fetchResource($url) {
    $resource = $this->inner->fetchResource($url);
    $html = $resource->getHtml();

    if ($html && str_contains($html, 'youtube.com/embed/')) {
      $html = str_replace('youtube.com/embed/', 'youtube-nocookie.com/embed/', $html);
      $type = $resource->getType();

      $data = [
        'title' => $resource->getTitle(),
        'author_name' => $resource->getAuthorName(),
        'author_url' => $resource->getAuthorUrl()?->toString(),
        'cache_age' => $resource->getCacheMaxAge(),
        'thumbnail_url' => $resource->getThumbnailUrl()?->toString(),
        'thumbnail_width' => $resource->getThumbnailWidth(),
        'thumbnail_height' => $resource->getThumbnailHeight(),
        'width' => $resource->getWidth(),
        'height' => $resource->getHeight(),
      ];

      switch ($type) {
        case Resource::TYPE_VIDEO:
          return Resource::video(
            $html, $data['width'], $data['height'],
            $resource->getProvider(), $data['title'],
            $data['author_name'], $data['author_url'],
            $data['cache_age'], $data['thumbnail_url'],
            $data['thumbnail_width'], $data['thumbnail_height']
          );

        case Resource::TYPE_RICH:
          return Resource::rich(
            $html, $data['width'], $data['height'],
            $resource->getProvider(), $data['title'],
            $data['author_name'], $data['author_url'],
            $data['cache_age'], $data['thumbnail_url'],
            $data['thumbnail_width'], $data['thumbnail_height']
          );

        default:
          return $resource;
      }
    }

    return $resource;
  }

}
