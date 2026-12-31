<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Form;

use Drupal\aeo_hub\Service\AnswerGenerator;
use Drupal\aeo_hub\Service\LlmCredentials;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Config\TypedConfigManagerInterface;
use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Configure AEO Hub settings.
 */
final class SettingsForm extends ConfigFormBase {

  /**
   * The LLM credentials resolver.
   *
   * @var \Drupal\aeo_hub\Service\LlmCredentials
   */
  protected LlmCredentials $credentials;

  public function __construct(
    ConfigFactoryInterface $config_factory,
    TypedConfigManagerInterface $typedConfigManager,
    LlmCredentials $credentials,
  ) {
    parent::__construct($config_factory, $typedConfigManager);
    $this->credentials = $credentials;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('config.factory'),
      $container->get('config.typed'),
      $container->get('aeo_hub.llm_credentials'),
    );
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames() {
    return ['aeo_hub.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'aeo_hub_settings';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    $config = $this->config('aeo_hub.settings');
    $keyStatus = $this->buildKeyStatus();

    $form['deepseek_api_key'] = [
      // B1: Key nie als Klartext-Prefill rendern (sonst im HTML sichtbar).
      '#type' => 'password',
      '#title' => $this->t('API-Key (LLM-Override)'),
      '#default_value' => '',
      '#description' => [
        'status' => $keyStatus,
        'hint' => ['#markup' => '<br>' . $this->t('Neuen Key eingeben zum Ersetzen; leer lassen, um den aktuellen zu behalten. Bevorzugter Ablageort: settings.php (aeo_llm_api_key).')],
      ],
      '#attributes' => ['autocomplete' => 'new-password'],
    ];

    $form['system_prompt'] = [
      '#type' => 'textarea',
      '#title' => $this->t('System-Prompt (AnswerGenerator)'),
      '#default_value' => ($config->get('system_prompt') ?? '') !== '' ? $config->get('system_prompt') : AnswerGenerator::DEFAULT_SYSTEM_PROMPT,
      '#config_target' => 'aeo_hub.settings:system_prompt',
    ];

    $form['livescore_prompt'] = [
      '#type' => 'textarea',
      '#title' => $this->t('System-Prompt (LiveScore)'),
      '#default_value' => $config->get('livescore_prompt'),
      '#config_target' => 'aeo_hub.settings:livescore_prompt',
    ];

    $form['score_threshold_green'] = [
      '#type' => 'number',
      '#title' => $this->t('Score-Schwelle Grün'),
      '#default_value' => $config->get('score_threshold_green'),
      '#min' => 0,
      '#max' => 100,
      '#config_target' => 'aeo_hub.settings:score_threshold_green',
    ];

    $form['score_threshold_yellow'] = [
      '#type' => 'number',
      '#title' => $this->t('Score-Schwelle Gelb'),
      '#default_value' => $config->get('score_threshold_yellow'),
      '#min' => 0,
      '#max' => 100,
      '#config_target' => 'aeo_hub.settings:score_threshold_yellow',
    ];

    // Wartung — Cron manuell auslösen.
    $form['maintenance'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Wartung'),
      '#description' => $this->t('Löst den Drupal-Cron manuell aus (verarbeitet u.a. die Shopify-Import-Queue).'),
    ];
    $form['maintenance']['run_cron'] = [
      '#type' => 'submit',
      '#value' => $this->t('Cron-Trigger (jetzt ausführen)'),
      '#submit' => ['::submitFormRunCron'],
      // Aktions-Button: fremde Pflichtfelder des Settings-Formulars nicht
      // erzwingen (sonst blockt die Validierung den Handler).
      '#limit_validation_errors' => [],
    ];

    $form = parent::buildForm($form, $form_state);

    // Explicitly keep the save button's submit handler so the cron button's
    // #submit doesn't replace it (FAPI: any button with #submit replaces all).
    if (isset($form['actions']['submit'])) {
      $form['actions']['submit']['#submit'] = ['::submitForm'];
    }

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    parent::submitForm($form, $form_state);

    $key = $form_state->getValue('deepseek_api_key');
    if (!empty($key)) {
      // B1: Key nur bei neuer Eingabe speichern (leer lassen = unveraendert).
      $this->config('aeo_hub.settings')->set('deepseek_api_key', $key)->save();
      $host = ['@host' => $this->credentials->getProviderHost()];
      switch ($this->credentials->check($key)) {
        case LlmCredentials::STATUS_VALID:
          $this->messenger()->addStatus($this->t('API-Key gespeichert, @host akzeptiert ihn.', $host));
          break;

        case LlmCredentials::STATUS_INVALID:
          $this->messenger()->addError($this->t('API-Key gespeichert, aber @host lehnt ihn ab.', $host));
          break;

        default:
          $this->messenger()->addWarning($this->t('API-Key gespeichert, aber nicht geprüft: @host ist nicht erreichbar.', $host));
      }
      $active = $this->credentials->resolve();
      if ($active['key'] !== $key) {
        $this->messenger()->addWarning($this->t('Der neue Key wird nicht benutzt: Vorrang hat der Key aus @source.', ['@source' => $active['source']]));
      }
    }
    else {
      $this->messenger()->addStatus($this->t('Einstellungen gespeichert (API-Key unverändert).'));
    }
  }

  /**
   * Submit handler for the cron trigger button.
   */
  public function submitFormRunCron(array &$form, FormStateInterface $form_state): void {
    $queue_before = (int) \Drupal::database()->query('SELECT COUNT(*) FROM {queue}')->fetchField();
    \Drupal::service('cron')->run();
    $queue_after = (int) \Drupal::database()->query('SELECT COUNT(*) FROM {queue}')->fetchField();
    $this->messenger()->addStatus($this->t('Cron ausgeführt. Queue-Items: vorher @before, nachher @after.', [
      '@before' => $queue_before,
      '@after' => $queue_after,
    ]));
  }

  /**
   * Baut die Statusanzeige zum wirksamen API-Key.
   *
   * ✅ = vorhanden, ⚠ = vorhanden, aber ungueltig, ❌ = fehlt.
   *
   * @return array<string, mixed>
   *   A render array for the field description.
   */
  private function buildKeyStatus(): array {
    $active = $this->credentials->resolve();
    $args = [
      '@source' => $active['source'],
      '@host' => $this->credentials->getProviderHost(),
    ];
    [$color, $text] = match ($this->credentials->check($active['key'])) {
      LlmCredentials::STATUS_VALID => [
        '#2e7d32',
        $this->t('✅ API-Key vorhanden, @host akzeptiert ihn (@source)', $args),
      ],
      LlmCredentials::STATUS_INVALID => [
        '#b45309',
        $this->t('⚠ API-Key vorhanden, aber ungültig: @host lehnt ihn ab (@source)', $args),
      ],
      LlmCredentials::STATUS_MISSING => [
        '#c62828',
        $this->t('❌ API-Key fehlt. Antwort-Generierung und KI-Chat sind nicht nutzbar.'),
      ],
      default => [
        '#2e7d32',
        $this->t('✅ API-Key vorhanden (@source). Gültigkeit gerade nicht prüfbar, @host ist nicht erreichbar.', $args),
      ],
    };
    return [
      '#type' => 'html_tag',
      '#tag' => 'strong',
      '#attributes' => ['style' => 'color:' . $color],
      '#value' => $text,
      // Das Ergebnis haengt an settings.php, Umgebung und Anbieter.
      '#cache' => ['max-age' => 0],
    ];
  }

}
