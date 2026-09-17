<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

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
      '#type' => 'textfield',
      '#title' => $this->t('API-Key (LLM-Override)'),
      '#default_value' => $key,
      '#config_target' => 'aeo_hub.settings:deepseek_api_key',
      '#description' => $keyStatus,
      '#attributes' => ['autocomplete' => 'off'],
    ];

    $form['system_prompt'] = [
      '#type' => 'textarea',
      '#title' => $this->t('System-Prompt (AnswerGenerator)'),
      '#default_value' => $config->get('system_prompt'),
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

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    parent::submitForm($form, $form_state);

    $key = $form_state->getValue('deepseek_api_key');
    if (!empty($key)) {
      try {
        $result = $this->validateDeepSeekKey($key);
        switch ($result['status']) {
          case 'ok':
            \Drupal::messenger()->addStatus($this->t('DeepSeek-API-Key gespeichert und Verbindung OK.'));
            break;

          case 'invalid':
            \Drupal::messenger()->addError($this->t('Key gespeichert, aber API lehnt ab (401).'));
            break;

          case 'unreachable':
            \Drupal::messenger()->addWarning($this->t('Key gespeichert, aber API nicht erreichbar.'));
            break;
        }
      }
      catch (\Throwable $e) {
        \Drupal::messenger()->addWarning($this->t('Key gespeichert, aber API-Validierung fehlgeschlagen.'));
      }
    }
    else {
      \Drupal::messenger()->addStatus($this->t('Einstellungen gespeichert (kein API-Key hinterlegt).'));
    }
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
    $hasOpenRouter = !empty(getenv('OPENROUTER_API_KEY'));
    $hasDeepSeekEnv = !empty(getenv('DEEPSEEK_API_KEY'));
    $hasConfigKey = !empty($key);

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
    curl_close($ch);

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
