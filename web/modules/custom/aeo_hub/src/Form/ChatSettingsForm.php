<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\aeo_hub\Service\ChatBudgetServiceInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Configure AEO Hub KI-Chat settings.
 */
final class ChatSettingsForm extends ConfigFormBase {

  public function __construct(
    private readonly ChatBudgetServiceInterface $chatBudget,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('aeo_hub.chat_budget')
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
    return 'aeo_hub_chat_settings';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    $config = $this->config('aeo_hub.settings');

    $form['chat_system_prompt'] = [
      '#type' => 'textarea',
      '#title' => $this->t('System Prompt'),
      '#default_value' => $config->get('chat_system_prompt'),
      '#config_target' => 'aeo_hub.settings:chat_system_prompt',
    ];

    $form['chat_model'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Modell'),
      '#default_value' => $config->get('chat_model'),
      '#config_target' => 'aeo_hub.settings:chat_model',
    ];

    $form['chat_base_url'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Base URL'),
      '#default_value' => $config->get('chat_base_url'),
      '#config_target' => 'aeo_hub.settings:chat_base_url',
    ];

    $form['chat_temperature'] = [
      '#type' => 'number',
      '#title' => $this->t('Temperatur'),
      '#default_value' => $config->get('chat_temperature'),
      '#min' => 0.0,
      '#max' => 1.0,
      '#step' => 0.1,
      '#config_target' => 'aeo_hub.settings:chat_temperature',
    ];

    $form['chat_max_tokens'] = [
      '#type' => 'number',
      '#title' => $this->t('Max Tokens'),
      '#default_value' => $config->get('chat_max_tokens'),
      '#min' => 100,
      '#max' => 4096,
      '#config_target' => 'aeo_hub.settings:chat_max_tokens',
    ];

    $form['chat_min_score'] = [
      '#type' => 'number',
      '#title' => $this->t('Min Score (Relevanz-Schwelle)'),
      '#default_value' => $config->get('chat_min_score'),
      '#min' => 1,
      '#max' => 50,
      '#config_target' => 'aeo_hub.settings:chat_min_score',
    ];

    $form['chat_content_types'] = [
      '#type' => 'checkboxes',
      '#title' => $this->t('Content Types'),
      '#default_value' => $config->get('chat_content_types') ?: [
        'blog' => 'blog',
        'product' => 'product',
        'faq' => 'faq',
        'article' => 'article',
      ],
      '#options' => [
        'blog' => $this->t('Blog'),
        'product' => $this->t('Product'),
        'faq' => $this->t('FAQ'),
        'article' => $this->t('Article'),
      ],
      '#config_target' => 'aeo_hub.settings:chat_content_types',
    ];

    $form['budget'] = [
      '#type' => 'details',
      '#title' => $this->t('Budget-Limits'),
      '#open' => TRUE,
    ];

    $form['budget']['chat_budget_ip_daily'] = [
      '#type' => 'number',
      '#title' => $this->t('Budget IP täglich'),
      '#default_value' => $config->get('chat_budget_ip_daily'),
      '#config_target' => 'aeo_hub.settings:chat_budget_ip_daily',
    ];

    $form['budget']['chat_budget_global_daily'] = [
      '#type' => 'number',
      '#title' => $this->t('Budget global täglich'),
      '#default_value' => $config->get('chat_budget_global_daily'),
      '#config_target' => 'aeo_hub.settings:chat_budget_global_daily',
    ];

    $form['budget']['chat_budget_global_monthly'] = [
      '#type' => 'number',
      '#title' => $this->t('Budget global monatlich'),
      '#default_value' => $config->get('chat_budget_global_monthly'),
      '#config_target' => 'aeo_hub.settings:chat_budget_global_monthly',
    ];

    $usage = $this->chatBudget->getUsage();
    $form['budget']['usage_display'] = [
      '#type' => 'item',
      '#title' => $this->t('Aktuelle Nutzung'),
      '#markup' => $this->t(
        'Heute: @today / @today_limit Tokens<br>Monat: @month / @month_limit Tokens',
        [
          '@today' => number_format($usage['today']),
          '@today_limit' => number_format($usage['today_limit']),
          '@month' => number_format($usage['month']),
          '@month_limit' => number_format($usage['month_limit']),
        ]
      ),
    ];

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state) {
    $temperature = $form_state->getValue('chat_temperature');
    if (!is_numeric($temperature) || $temperature < 0.0 || $temperature > 1.0) {
      $form_state->setErrorByName('chat_temperature', $this->t('Temperatur muss zwischen 0.0 und 1.0 liegen.'));
    }

    $maxTokens = $form_state->getValue('chat_max_tokens');
    if (!is_numeric($maxTokens) || (int) $maxTokens < 100 || (int) $maxTokens > 4096) {
      $form_state->setErrorByName('chat_max_tokens', $this->t('Max Tokens muss zwischen 100 und 4096 liegen.'));
    }

    $contentTypes = $form_state->getValue('chat_content_types');
    if (is_array($contentTypes)) {
      $selected = array_filter($contentTypes, fn($v) => $v !== 0 && $v !== '0');
    } else {
      $selected = [];
    }
    if (empty($selected)) {
      $form_state->setErrorByName('chat_content_types', $this->t('Mindestens ein Content-Type muss ausgewählt sein.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    parent::submitForm($form, $form_state);
    \Drupal::messenger()->addStatus($this->t('KI-Chat Einstellungen gespeichert.'));
  }

}