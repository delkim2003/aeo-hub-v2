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
      '#title' => $this->t('DeepSeek API Key'),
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
      catch (\Exception $e) {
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
    $last4 = '';
    if ($key !== null && $key !== '') {
      $last4 = (strlen($key) > 4) ? mb_substr($key, -4) : $key;
    }

    if (empty($key)) {
      return ['#markup' => '<span style="color:#888;">' . $this->t('Kein Key hinterlegt.') . '</span>'];
    }

    try {
      $result = $this->validateDeepSeekKey($key);
    }
    catch (\Exception $e) {
      return ['#markup' => '<span style="color:#e67300;">⚠ ' . $this->t('Key gespeichert, aber API nicht erreichbar') . ' — ...' . $last4 . '</span>'];
    }

    switch ($result['status']) {
      case 'ok':
        return ['#markup' => '<span style="color:#008000;">✓ ' . $this->t('DeepSeek-API-Verbindung OK') . ' — ...' . $last4 . '</span>'];

      case 'invalid':
        return ['#markup' => '<span style="color:#cc0000;">✗ ' . $this->t('Key ungültig — API lehnt ab (401)') . ' — ...' . $last4 . '</span>'];

      case 'unreachable':
      default:
        return ['#markup' => '<span style="color:#e67300;">⚠ ' . $this->t('Key gespeichert, aber API nicht erreichbar') . ' — ...' . $last4 . '</span>'];
    }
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
      CURLOPT_RETURNTRANSFER => true,
      CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $key],
      CURLOPT_TIMEOUT => 15,
      CURLOPT_CONNECTTIMEOUT => 10,
    ]);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    if ($error) {
      return ['valid' => false, 'status' => 'unreachable', 'detail' => $error];
    }

    if ($httpCode === 200) {
      return ['valid' => true, 'status' => 'ok', 'detail' => 'HTTP 200'];
    }

    if ($httpCode === 401 || $httpCode === 403) {
      return ['valid' => false, 'status' => 'invalid', 'detail' => "HTTP $httpCode"];
    }

    return ['valid' => false, 'status' => 'unreachable', 'detail' => "HTTP $httpCode"];
  }

}