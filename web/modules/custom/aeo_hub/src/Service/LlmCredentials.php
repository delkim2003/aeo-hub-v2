<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Service;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Site\Settings;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;

/**
 * Kennt den wirksamen KI-Schluessel und prueft ihn beim echten Anbieter.
 *
 * Einzige Quelle fuer Anbieter-Adresse und Schluessel-Reihenfolge, damit die
 * Pruefung im Formular dasselbe Ziel fragt wie die KI-Aufrufe (Audit F5).
 */
final class LlmCredentials {

  public const string DEFAULT_BASE_URL = 'https://openrouter.ai/api/v1';

  public const string STATUS_VALID = 'valid';
  public const string STATUS_INVALID = 'invalid';
  public const string STATUS_UNREACHABLE = 'unreachable';
  public const string STATUS_MISSING = 'missing';

  /**
   * So lange gilt ein Pruefergebnis, damit nicht jeder Seitenaufruf fragt.
   */
  private const int CACHE_SECONDS = 900;

  public function __construct(
    private readonly ClientInterface $httpClient,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly CacheBackendInterface $cache,
    private readonly TimeInterface $time,
  ) {}

  /**
   * Adresse des genutzten Anbieters ohne Schraegstrich am Ende.
   */
  public function getBaseUrl(): string {
    $url = (string) $this->configFactory->get('aeo_hub.settings')->get('chat_base_url');
    return rtrim($url !== '' ? $url : self::DEFAULT_BASE_URL, '/');
  }

  /**
   * Host des genutzten Anbieters fuer Meldungen.
   */
  public function getProviderHost(): string {
    return (string) parse_url($this->getBaseUrl(), PHP_URL_HOST);
  }

  /**
   * Liefert den wirksamen Schluessel.
   *
   * Reihenfolge: settings.php (ohne Config-Exposure), Umgebung, zuletzt Config.
   *
   * @return array{key: string, source: string}
   *   Schluessel und Fundort, beide leer wenn keiner hinterlegt ist.
   */
  public function resolve(): array {
    $candidates = [
      'settings.php: aeo_llm_api_key' => Settings::get('aeo_llm_api_key', ''),
      'Umgebung: OPENROUTER_API_KEY' => getenv('OPENROUTER_API_KEY'),
      'Umgebung: DEEPSEEK_API_KEY' => getenv('DEEPSEEK_API_KEY'),
      'Drupal-Einstellungen' => $this->configFactory->get('aeo_hub.settings')->get('deepseek_api_key'),
    ];
    foreach ($candidates as $source => $key) {
      if (is_string($key) && $key !== '') {
        return ['key' => $key, 'source' => $source];
      }
    }
    return ['key' => '', 'source' => ''];
  }

  /**
   * Prueft einen Schluessel beim genutzten Anbieter.
   *
   * @return string
   *   Eine der STATUS_-Konstanten.
   */
  public function check(string $key): string {
    if ($key === '') {
      return self::STATUS_MISSING;
    }
    $cid = 'aeo_hub:llm_key:' . hash('sha256', $this->getBaseUrl() . '|' . $key);
    $cached = $this->cache->get($cid);
    if ($cached !== FALSE) {
      return (string) $cached->data;
    }

    // OpenRouter liefert /models auch ohne gueltigen Schluessel aus, nur /key
    // verlangt ihn. Andere OpenAI-kompatible Anbieter schuetzen /models.
    $isOpenRouter = str_ends_with($this->getProviderHost(), 'openrouter.ai');
    try {
      $code = $this->httpClient->request('GET', $this->getBaseUrl() . ($isOpenRouter ? '/key' : '/models'), [
        'headers' => ['Authorization' => 'Bearer ' . $key],
        'http_errors' => FALSE,
        'connect_timeout' => 3,
        'timeout' => 6,
      ])->getStatusCode();
    }
    catch (GuzzleException) {
      return self::STATUS_UNREACHABLE;
    }

    $status = match ($code) {
      200 => self::STATUS_VALID,
      401, 403 => self::STATUS_INVALID,
      default => self::STATUS_UNREACHABLE,
    };
    if ($status !== self::STATUS_UNREACHABLE) {
      $this->cache->set($cid, $status, $this->time->getRequestTime() + self::CACHE_SECONDS);
    }
    return $status;
  }

}
