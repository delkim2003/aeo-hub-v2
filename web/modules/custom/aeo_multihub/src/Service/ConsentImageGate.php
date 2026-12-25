<?php

declare(strict_types=1);

namespace Drupal\aeo_multihub\Service;

use Drupal\Component\Utility\Html;
use Drupal\Component\Render\MarkupInterface;
use Drupal\Core\Render\Markup;

/**
 * Laedt Shopify-Bilder erst nach der Klaro-Einwilligung (DSGVO, Audit F1).
 *
 * Statt der CDN-Adresse steht im src ein lokales Platzhalterbild, die echte
 * Adresse liegt in data-src. js/klaro-init.js tauscht beides nach Freigabe des
 * Dienstes 'shopify-cdn'. Alle anderen Bilder bleiben unveraendert.
 *
 * Klaros eigenes Attribut data-name wird bewusst nicht genutzt: es blendet
 * Bilder ohne Einwilligung aus, statt einen Platzhalter zu zeigen.
 */
final class ConsentImageGate {

  /**
   * Name des Dienstes in window.klaroConfig.
   */
  public const string SERVICE = 'shopify-cdn';

  /**
   * Lokales Ersatzbild ohne externen Abruf.
   */
  public const string PLACEHOLDER = '/themes/custom/aeo_theme/images/consent-placeholder.svg';

  /**
   * Hosts, die Shopify betreibt (auch die eigene Shop-Domain).
   */
  private const array HOSTS = ['cdn.shopify.com', 'shop.watercraft-fishing.com'];

  /**
   * Host-Endungen, die Shopify betreibt.
   */
  private const array HOST_SUFFIXES = ['.myshopify.com', '.shopifycdn.com', '.shopifycdn.net'];

  /**
   * Prueft, ob eine Bild-Adresse erst nach Einwilligung laden darf.
   */
  public static function isGated(string $url): bool {
    $host = parse_url(trim($url), PHP_URL_HOST);
    if (!is_string($host)) {
      return FALSE;
    }
    $host = strtolower($host);
    if (in_array($host, self::HOSTS, TRUE)) {
      return TRUE;
    }
    foreach (self::HOST_SUFFIXES as $suffix) {
      if (str_ends_with($host, $suffix)) {
        return TRUE;
      }
    }
    return FALSE;
  }

  /**
   * Baut die src-Attribute eines img-Tags.
   */
  public static function attributes(?string $url): MarkupInterface {
    $url = trim((string) $url);
    if (!self::isGated($url)) {
      return Markup::create('src="' . Html::escape($url) . '"');
    }
    return Markup::create(sprintf(
      'src="%s" data-klaro-service="%s" data-src="%s"',
      self::PLACEHOLDER,
      self::SERVICE,
      Html::escape($url),
    ));
  }

  /**
   * Stellt Shopify-Bilder in fertigem HTML um (z. B. Produktbeschreibung).
   */
  public static function filterHtml(string $html): string {
    return preg_replace_callback('/<(?:img|source)\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/i', self::filterTag(...), $html) ?? '';
  }

  /**
   * Stellt ein einzelnes img- oder source-Tag um.
   *
   * @param array<int|string, string> $match
   *   Der Treffer aus filterHtml().
   */
  private static function filterTag(array $match): string {
    $gated = FALSE;
    $tag = preg_replace_callback(
      '/(?<=[\s"\'])(src|srcset)\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>"\']+)/i',
      static function (array $attribute) use (&$gated): string {
        $value = Html::decodeEntities(trim($attribute[2], '"\''));
        // Ein srcset enthaelt mehrere Adressen: eine externe genuegt.
        $urls = preg_split('/\s+/', $value, -1, PREG_SPLIT_NO_EMPTY);
        if (array_filter($urls === FALSE ? [] : $urls, self::isGated(...)) === []) {
          return $attribute[0];
        }
        $gated = TRUE;
        $name = strtolower($attribute[1]);
        $placeholder = $name === 'src' ? 'src="' . self::PLACEHOLDER . '" ' : '';
        return $placeholder . 'data-' . $name . '="' . Html::escape($value) . '"';
      },
      $match[0],
    );
    if ($tag === NULL) {
      // Im Zweifel kein Bild statt eines Abrufs ohne Einwilligung.
      return '';
    }
    if (!$gated) {
      return $match[0];
    }
    return preg_replace('/^<(img|source)\b/i', '<$1 data-klaro-service="' . self::SERVICE . '"', $tag) ?? '';
  }

}
