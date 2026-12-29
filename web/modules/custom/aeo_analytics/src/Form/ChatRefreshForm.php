<?php

declare(strict_types=1);

namespace Drupal\aeo_analytics\Form;

use Drupal\aeo_analytics\Service\ChatAnalyticsServiceInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\State\StateInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Formular 'Bericht aktualisieren' (Chat-Business-Bericht, 6h-Throttle).
 */
final class ChatRefreshForm extends FormBase {

  /**
   * Konstruktor.
   *
   * Hinweis: bewusst KEIN readonly (Form-Cache-Serialize-Falle).
   */
  public function __construct(
    protected ChatAnalyticsServiceInterface $chatAnalytics,
    protected StateInterface $state,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('aeo_analytics.chat_analytics'),
      $container->get('state'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'aeo_chat_refresh_form';
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   Das Formular-Render-Array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   Der aktuelle Formularstatus.
   *
   * @return array<string, mixed>
   *   Das Formular-Render-Array.
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['refresh'] = [
      '#type' => 'submit',
      '#value' => $this->t('Bericht aktualisieren'),
      '#attributes' => ['class' => ['button', 'aeo-chat-refresh-btn']],
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   *
   * @param array<string, mixed> $form
   *   Das Formular-Render-Array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   Der aktuelle Formularstatus.
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $lastRefresh = (int) $this->state->get('aeos_chat_refresh_last', 0);
    $now = \time();

    if ($lastRefresh > 0 && ($now - $lastRefresh) < 6 * 3600) {
      $this->messenger()->addStatus($this->t('Bericht wurde vor weniger als 6 Stunden aktualisiert.'));
    }
    elseif (!$this->chatAnalytics->enqueueReport(TRUE)) {
      // Keine 6h-Sperre, wenn nichts eingereiht wurde.
      $this->messenger()->addStatus($this->t('Heute ist keine Aktualisierung möglich: Der Tagesbericht liegt bereits vor oder die Versuche sind aufgebraucht.'));
    }
    else {
      $this->state->set('aeos_chat_refresh_last', $now);
      $this->messenger()->addStatus($this->t('Bericht wird aktualisiert. Er erscheint nach dem nächsten Hintergrundlauf.'));
    }

    $form_state->setRedirect('aeo_analytics.dashboard');
  }

}
