<?php

declare(strict_types=1);

namespace Drupal\aeo_multihub\Service;

use Drupal\aeo_multihub\Entity\Hub;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Site\Settings;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Merged hub resolution service (v2).
 *
 * Replaces v1's HubContext + HubThemeManager.
 *
 * Core responsibilities:
 *   - Resolve active hub from request hostname (subdomain-based).
 *   - Load Hub entity and convert to a theme array.
 *   - Provide hub cache tags for response invalidation.
 *
 * Hub entity IS the single source of truth — no theme_get_setting(),
 * no base theme, no DESIGN_FIELDS constant.
 */
final class HubResolver implements HubResolverInterface {

  /**
   * The resolved hub ID, or NULL if not yet resolved.
   */
  private ?string $hubId = NULL;

  /**
   * Whether resolve() has run.
   */
  private bool $resolved = FALSE;

  /**
   * Static cache of Hub entities, indexed by hub_id.
   *
   * @var array<string, \Drupal\aeo_multihub\Entity\Hub>
   */
  private array $hubEntities = [];

  /**
   * Static cache of hub theme arrays, indexed by hub_id.
   *
   * @var array<string, array>
   */
  private array $hubArrays = [];

  /**
   * Whether getAllHubs() has populated the full cache.
   */
  private bool $allHubsLoaded = FALSE;

  public function __construct(
    private EntityTypeManagerInterface $entityTypeManager,
    private RequestStack $requestStack,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function resolve(): void {
    if ($this->resolved) {
      return;
    }
    $this->resolved = TRUE;

    $request = $this->requestStack->getCurrentRequest();
    if (!$request) {
      $this->hubId = 'default';
      return;
    }

    $host = $request->getHost();
    $this->hubId = $this->resolveHubFromHost($host);

    // DEV-Override: ?hub=watercraft auf IP-basierten Dev-Servern.
    // Echte Subdomains haben IMMER Vorrang — Query-Param greift nur
    // wenn resolveHubFromHost 'default' zurückgibt.
    if ($this->hubId === 'default' && $request->query->has('hub') && $this->isQueryOverrideAllowed($host)) {
      $devHubId = $request->query->get('hub');
      if ($devHubId && $devHubId !== 'default') {
        $storage = $this->entityTypeManager->getStorage('aeo_hub');
        $hubs = $storage->loadByProperties(['subdomain' => $devHubId]);
        if (!empty($hubs)) {
          $hub = \reset($hubs);
          // Entity-ID setzen, NICHT die Subdomain — die beiden koennen
          // divergieren (hub 'tackle' hat subdomain 'schnuere').
          if ($hub instanceof Hub) {
            $this->hubId = $hub->id();
          }
        }
      }
    }

    $request->attributes->set('_aeo_hub_id', $this->hubId);
  }

  /**
   * {@inheritdoc}
   */
  public function getHubId(): string {
    if (!$this->resolved) {
      $this->resolve();
    }
    return $this->hubId ?? 'default';
  }

  /**
   * {@inheritdoc}
   */
  public function getHubEntity(): ?Hub {
    $hubId = $this->getHubId();
    if ($hubId === 'default') {
      return NULL;
    }

    if (isset($this->hubEntities[$hubId])) {
      return $this->hubEntities[$hubId];
    }

    try {
      $storage = $this->entityTypeManager->getStorage('aeo_hub');
      $entity = $storage->load($hubId);
      if ($entity instanceof Hub) {
        $this->hubEntities[$hubId] = $entity;
        return $entity;
      }
    }
    catch (\Throwable) {
      // DB unavailable — return NULL.
    }

    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheTag(): string {
    return 'aeo_hub:' . $this->getHubId();
  }

  /**
   * {@inheritdoc}
   */
  public function getTheme(): array {
    $hubId = $this->getHubId();
    if ($hubId === 'default') {
      return [];
    }

    if (isset($this->hubArrays[$hubId])) {
      return $this->hubArrays[$hubId];
    }

    $entity = $this->getHubEntity();
    if ($entity === NULL) {
      return [];
    }

    $this->hubArrays[$hubId] = $this->entityToArray($entity);
    return $this->hubArrays[$hubId];
  }

  /**
   * {@inheritdoc}
   */
  public function getHubName(): string {
    // Für den Default-Hub direkt aus der DB laden (getTheme() liefert [] für default)
    $hubId = $this->getHubId();
    if ($hubId === 'default') {
      try {
        $storage = $this->entityTypeManager->getStorage('aeo_hub');
        $entities = $storage->loadByProperties(['hub_id' => 'default']);
        $hub = !empty($entities) ? reset($entities) : NULL;
        if ($hub instanceof Hub && $hub->hasField('hub_name') && !$hub->get('hub_name')->isEmpty()) {
          return $hub->get('hub_name')->value;
        }
      }
      catch (\Throwable) {
        // Fallback.
      }
      return 'Watercraft';
    }
    $theme = $this->getTheme();
    return $theme['hub_name'] ?? 'Watercraft';
  }

  /**
   * {@inheritdoc}
   */
  public function getBrandName(): string {
    // Nur label(), nicht getHubName(): getTheme() berechnet alle Felder, auch
    // das Metatag-Feld, das hook_metatags_alter() und damit wieder diese
    // Methode aufruft (Endlosrekursion).
    $hubName = (string) $this->getHubEntity()?->label();
    return mb_stripos($hubName, 'Watercraft') === 0 ? $hubName : trim('Watercraft ' . $hubName);
  }

  /**
   * {@inheritdoc}
   */
  public function getAllHubs(): array {
    if ($this->allHubsLoaded) {
      return $this->hubArrays;
    }

    try {
      $storage = $this->entityTypeManager->getStorage('aeo_hub');
      $entities = $storage->loadMultiple();

      foreach ($entities as $entity) {
        if ($entity instanceof Hub) {
          $hubId = $entity->id();
          if ($hubId !== NULL && $hubId !== '') {
            $this->hubArrays[$hubId] = $this->entityToArray($entity);
            $this->hubEntities[$hubId] = $entity;
          }
        }
      }
    }
    catch (\Throwable) {
      // DB unavailable — return empty.
    }

    $this->allHubsLoaded = TRUE;
    return $this->hubArrays;
  }

  /**
   * {@inheritdoc}
   */
  public function getCssCustomProperties(): string {
    $theme = $this->getTheme();
    if ($theme === []) {
      return '';
    }

    $designFields = ['accent_color', 'headline_font', 'body_font', 'mono_font'];

    $lines = [];
    foreach ($designFields as $field) {
      if (!isset($theme[$field])) {
        continue;
      }
      $varName = '--hub-' . \str_replace('_', '-', $field);
      $value = $theme[$field];

      // Strip any tags from field values (prevents CSS injection).
      if (\is_string($value)) {
        $value = \strip_tags($value);
      }

      // Font fields need quotes; colors/hex values do not.
      $fontFields = ['headline_font', 'body_font', 'mono_font'];
      if (\in_array($field, $fontFields, TRUE)) {
        $lines[] = "  {$varName}: '{$value}';";
      }
      else {
        $lines[] = "  {$varName}: {$value};";
      }
    }

    if ($lines === []) {
      return '';
    }

    return ":root {\n" . \implode("\n", $lines) . "\n}";
  }

  /**
   * Returns the active hub override array for the current request.
   *
   * @return array|null
   *   The hub array, or NULL when the default hub is active.
   */
  public function getActiveHub(): ?array {
    $hubId = $this->getHubId();
    if ($hubId === 'default') {
      return NULL;
    }

    $theme = $this->getTheme();
    return !empty($theme) ? $theme : NULL;
  }

  /**
   * Whether ?hub= may switch the hub (test helper, SEO audit N1).
   *
   * Off on the production domain, on everywhere else. Can be forced per
   * environment in settings.php:
   * @code
   * $settings['aeo_multihub_hub_query_override'] = TRUE;
   * @endcode
   */
  private function isQueryOverrideAllowed(string $host): bool {
    return (bool) Settings::get('aeo_multihub_hub_query_override', !\str_ends_with($host, 'watercraft-fishing.com'));
  }

  /**
   * Resolves a hub ID from the given hostname via subdomain extraction.
   *
   * Extracts the subdomain from the hostname and looks up a matching
   * Hub entity by the 'subdomain' field. Falls back to 'default' if no
   * match is found.
   */
  private function resolveHubFromHost(string $host): string {
    $parts = \explode('.', $host);

    // 'hub1.example.com' → subdomain = 'hub1'
    // 'example.com' (no subdomain) → default
    $subdomain = (\count($parts) >= 3) ? $parts[0] : '';

    if ($subdomain === '') {
      return 'default';
    }

    try {
      $storage = $this->entityTypeManager->getStorage('aeo_hub');
      $hubs = $storage->loadByProperties(['subdomain' => $subdomain]);

      if (!empty($hubs)) {
        $hub = \reset($hubs);
        if ($hub instanceof Hub) {
          $hubId = $hub->id();
          return $hubId ?? 'default';
        }
      }
    }
    catch (\Throwable) {
      // DB unavailable — fall back to default.
    }

    return 'default';
  }

  /**
   * Converts a Hub entity to an associative array of non-empty field values.
   *
   * Iterates all field definitions dynamically — no hardcoded field list.
   * Only non-empty values are included.
   */
  private function entityToArray(Hub $entity): array {
    $array = [];

    foreach ($entity->getFieldDefinitions() as $fieldName => $definition) {
      // Skip the entity ID key.
      if ($fieldName === 'hub_id') {
        continue;
      }

      if (!$entity->hasField($fieldName)) {
        continue;
      }

      $fieldItemList = $entity->get($fieldName);
      if ($fieldItemList->isEmpty()) {
        continue;
      }

      $fieldType = $definition->getType();

      if (\in_array($fieldType, ['string', 'string_long'], TRUE)) {
        $value = $fieldItemList->value;
        if ($value !== NULL && $value !== '') {
          $array[$fieldName] = $value;
        }
      }
      elseif ($fieldType === 'entity_reference') {
        /** @var \Drupal\Core\Field\Plugin\Field\FieldType\EntityReferenceItem $item */
        $item = $fieldItemList->first();
        $targetId = $item ? $item->get('target_id')->getValue() : NULL;
        if ($targetId !== NULL) {
          $array[$fieldName] = $targetId;
        }
      }
    }

    return $array;
  }

}
