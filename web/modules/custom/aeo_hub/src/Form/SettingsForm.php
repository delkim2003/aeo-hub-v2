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

    $form['deepseek_api_key'] = [
      '#type' => 'textfield',
      '#title' => $this->t('DeepSeek API Key'),
      '#default_value' => $config->get('deepseek_api_key'),
    ];

    $form['system_prompt'] = [
      '#type' => 'textarea',
      '#title' => $this->t('System-Prompt (AnswerGenerator)'),
      '#default_value' => $config->get('system_prompt'),
    ];

    $form['livescore_prompt'] = [
      '#type' => 'textarea',
      '#title' => $this->t('System-Prompt (LiveScore)'),
      '#default_value' => $config->get('livescore_prompt'),
    ];

    $form['score_threshold_green'] = [
      '#type' => 'number',
      '#title' => $this->t('Score-Schwelle Grün'),
      '#default_value' => $config->get('score_threshold_green'),
      '#min' => 0,
      '#max' => 100,
    ];

    $form['score_threshold_yellow'] = [
      '#type' => 'number',
      '#title' => $this->t('Score-Schwelle Gelb'),
      '#default_value' => $config->get('score_threshold_yellow'),
      '#min' => 0,
      '#max' => 100,
    ];

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $this->config('aeo_hub.settings')
      ->set('deepseek_api_key', $form_state->getValue('deepseek_api_key'))
      ->set('system_prompt', $form_state->getValue('system_prompt'))
      ->set('livescore_prompt', $form_state->getValue('livescore_prompt'))
      ->set('score_threshold_green', $form_state->getValue('score_threshold_green'))
      ->set('score_threshold_yellow', $form_state->getValue('score_threshold_yellow'));

    parent::submitForm($form, $form_state);
  }

}