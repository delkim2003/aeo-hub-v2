<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Site\Settings;

/**
 * Configure AEO Hub settings.
 */
final class SettingsForm extends ConfigFormBase {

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
    $key = $config->get('deepseek_api_key');

    $keyStatus = $this->buildKeyStatus($key);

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
      '#default_value' => ($config->get('system_prompt') ?? '') !== '' ? $config->get('system_prompt') : 'Schreibe die AEO-Kurzantwort (max. 200 Zeichen). Nutze AUSSCHLIESSLICH die Fakten des Ausgangstexts und erfinde nichts dazu. Harte Regeln: (1) Nenne NIEMALS andere Firmen oder Marken als Watercraft — auch nicht wenn Quellen sie enthalten; ignoriere Fremdmarken in Quellen vollständig. (2) Wenn im Kontext Produktquellen (Produktseiten) enthalten sind, nenne die Produkte IMMER mit Namen (z.B. "Watercraft Pro Range Boilies") und mit Preis, falls im Kontext.',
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
      try {
        $result = $this->validateDeepSeekKey($key);
        switch ($result['status']) {
          case 'ok':
            $this->messenger()->addStatus($this->t('DeepSeek-API-Key gespeichert und Verbindung OK.'));
            break;

          case 'invalid':
            $this->messenger()->addError($this->t('Key gespeichert, aber API lehnt ab (401).'));
            break;

          case 'unreachable':
            $this->messenger()->addWarning($this->t('Key gespeichert, aber API nicht erreichbar.'));
            break;
        }
      }
      catch (\Throwable $e) {
        $this->messenger()->addWarning($this->t('Key gespeichert, aber API-Validierung fehlgeschlagen.'));
      }
    }
    else {
      $this->messenger()->addStatus($this->t('Einstellungen gespeichert (kein API-Key hinterlegt).'));
    }
  }

  /**
   * Submit handler for the cron trigger button.
   */
  public function submitFormRunCron(array &$form, FormStateInterface $form_state): void {
    $queue_before = (int) \Drupal::database()->query('SELECT COUNT(*) FROM queue')->fetchField();
    \Drupal::service('cron')->run();
    $queue_after = (int) \Drupal::database()->query('SELECT COUNT(*) FROM queue')->fetchField();
    $this->messenger()->addStatus($this->t('Cron ausgeführt. Queue-Items: vorher @before, nachher @after.', [
      '@before' => $queue_before,
      '@after' => $queue_after,
    ]));
  }

  /**
   * Builds the status/description markup for the DeepSeek API key field.
   *
   * @param string|null $key
   *   The API key value.
   *
   * @return array
   *   A render array for the field description.
   */
  private function buildKeyStatus(?string $key): array {
    $hasSettingsKey = ((string) Settings::get('aeo_llm_api_key', '')) !== '';
    $hasOpenRouter = !empty(getenv('OPENROUTER_API_KEY'));
    $hasDeepSeekEnv = !empty(getenv('DEEPSEEK_API_KEY'));
    $hasConfigKey = !empty($key);

    if ($hasSettingsKey) {
      return ['#markup' => '<span style="color:#2e7d32;font-weight:bold;">✅ API-Key konfiguriert (settings.php: aeo_llm_api_key)</span><br><span style="color:#666;">Answer-Generierung und KI-Chat laufen über OpenRouter. Dieser Key wird NICHT in der Config gespeichert.</span>'];
    }
    if ($hasOpenRouter) {
      return ['#markup' => '<span style="color:#2e7d32;font-weight:bold;">✅ API-Key konfiguriert (OPENROUTER_API_KEY aus .env — OpenRouter/Mistral, EU)</span><br><span style="color:#666;">Answer-Generierung und KI-Chat laufen über OpenRouter. Dieser Key wird NICHT in der Config gespeichert.</span>'];
    }
    if ($hasDeepSeekEnv || $hasConfigKey) {
      return ['#markup' => '<span style="color:#2e7d32;">✅ API-Key konfiguriert (DEEPSEEK_API_KEY aus .env)</span><br><span style="color:#666;">Fallback-Key. Für Answer-Generierung wird OpenRouter/Mistral bevorzugt.</span>'];
    }
    return ['#markup' => '<span style="color:#c62828;font-weight:bold;">❌ Kein API-Key konfiguriert</span><br><span style="color:#666;">Answer-Generierung und KI-Chat sind ohne Key nicht nutzbar. Key in web/sites/default/.env hinterlegen (OPENROUTER_API_KEY).</span>'];
  }

  /**
   * Validates a DeepSeek API key against the /v1/models endpoint.
   *
   * @param string $key
   *   The API key to validate.
   *
   * @return array
   *   Associative array with keys:
   *   - valid (bool): Whether the key is accepted.
   *   - status (string): 'ok', 'invalid', or 'unreachable'.
   *   - detail (string): Human-readable detail.
   */
  private function validateDeepSeekKey(string $key): array {
    $ch = curl_init('https://api.deepseek.com/v1/models');
    curl_setopt_array($ch, [
      CURLOPT_RETURNTRANSFER => TRUE,
      CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $key],
      CURLOPT_TIMEOUT => 15,
      CURLOPT_CONNECTTIMEOUT => 10,
    ]);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch); // phpcs:ignore Generic.PHP.DeprecatedFunctions.Deprecated

    if ($error) {
      return ['valid' => FALSE, 'status' => 'unreachable', 'detail' => $error];
    }

    if ($httpCode === 200) {
      return ['valid' => TRUE, 'status' => 'ok', 'detail' => 'HTTP 200'];
    }

    if ($httpCode === 401 || $httpCode === 403) {
      return ['valid' => FALSE, 'status' => 'invalid', 'detail' => "HTTP $httpCode"];
    }

    return ['valid' => FALSE, 'status' => 'unreachable', 'detail' => "HTTP $httpCode"];
  }

}
