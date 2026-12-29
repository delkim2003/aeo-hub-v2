<?php

declare(strict_types=1);

namespace Drupal\aeo_feedback\Form;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Flood\FloodInterface;
use Drupal\Core\Url;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Teamer-Feedback-Formular: Anregungen, Bugs, Produktprobleme, Fragen.
 */
final class FeedbackForm extends FormBase {

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  private EntityTypeManagerInterface $entityTypeManager;

  /**
   * The logger channel for this module.
   *
   * @var \Psr\Log\LoggerInterface
   */
  private LoggerInterface $logger;

  /**
   * The flood service for rate limiting.
   *
   * @var \Drupal\Core\Flood\FloodInterface
   */
  private FloodInterface $flood;

  /**
   * Constructs a FeedbackForm.
   */
  public function __construct(
    EntityTypeManagerInterface $entity_type_manager,
    LoggerInterface $logger,
    FloodInterface $flood,
  ) {
    $this->entityTypeManager = $entity_type_manager;
    $this->logger = $logger;
    $this->flood = $flood;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): self {
    return new self(
      $container->get('entity_type.manager'),
      $container->get('logger.channel.aeo_feedback'),
      $container->get('flood'),
    );
  }

  /**
   * Reinitializes typed DI properties after form cache unserialization.
   *
   * Form-Cache serialisiert Instanzen; typisierte DI-Properties bleiben sonst
   * uninitialized (Fatal). Nach jeder Unserialisierung neu aus dem Container setzen.
   */
  public function __wakeup(): void {
    $c = \Drupal::getContainer();
    $this->entityTypeManager = $c->get('entity_type.manager');
    $this->logger = $c->get('logger.channel.aeo_feedback');
    $this->flood = $c->get('flood');
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'aeo_feedback_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['category'] = [
      '#type' => 'select',
      '#title' => $this->t('Kategorie'),
      '#options' => [
        '' => $this->t('- Auswählen -'),
        'anregung' => $this->t('Anregung/Idee'),
        'bug' => $this->t('Bug gefunden'),
        'produkt' => $this->t('Produktproblem'),
        'frage' => $this->t('Frage'),
      ],
      '#required' => TRUE,
    ];

    $form['subject'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Betreff'),
      '#maxlength' => 255,
      '#required' => TRUE,
    ];

    $form['message'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Nachricht'),
      '#rows' => 6,
      '#maxlength' => 2000,
      '#required' => TRUE,
    ];

    $form['actions'] = [
      '#type' => 'actions',
    ];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Feedback senden'),
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   *
   * @param array<mixed> $form
   *   The form structure.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   The form state.
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    if (!$this->flood->isAllowed('aeo_feedback_form', 5, 3600)) {
      $form_state->setErrorByName('message', $this->t('Zu viele Anfragen. Bitte spaeter noch einmal versuchen.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $account = $this->currentUser();
    $uid = (int) $account->id();
    $now = \Drupal::time()->getRequestTime();

    $category = $form_state->getValue('category');
    $subject = (string) $form_state->getValue('subject');
    $message_text = (string) $form_state->getValue('message');

    $category_labels = [
      'anregung' => 'Anregung/Idee',
      'bug' => 'Bug gefunden',
      'produkt' => 'Produktproblem',
      'frage' => 'Frage',
    ];
    $category_label = $category_labels[$category] ?? $category;

    // Try to resolve hub ID.
    $hub_id = 'default';
    try {
      if (\Drupal::hasService('aeo_multihub.hub_resolver')) {
        $hub_id = \Drupal::service('aeo_multihub.hub_resolver')->getHubId();
      }
    }
    catch (\Throwable $e) {
      $this->logger->warning('Hub-Resolver beim Feedback-Formular fehlgeschlagen: @message', [
        '@message' => $e->getMessage(),
      ]);
    }

    // Generate admin link.
    try {
      $admin_link = Url::fromRoute('aeo_feedback.admin_overview', [], ['absolute' => TRUE])->toString();
    }
    catch (\Throwable $e) {
      $admin_link = '(nicht verfügbar)';
    }

    // Save the entity.
    $storage = $this->entityTypeManager->getStorage('team_feedback');
    /** @var \Drupal\aeo_feedback\Entity\TeamFeedback $feedback */
    $feedback = $storage->create([
      'uid' => $uid,
      'category' => $category,
      'subject' => $subject,
      'message' => $message_text,
      'status' => 'open',
      'created' => $now,
    ]);
    $feedback->save();

    // Rate-Limit: 5 Eintraege pro Stunde und Client.
    $this->flood->register('aeo_feedback_form', 3600);

    // Send mail notification.
    $mail_params = [
      'category_label' => $category_label,
      'subject' => $subject,
      'message' => $message_text,
      'username' => $account->getDisplayName(),
      'uid' => $uid,
      'hub_id' => $hub_id,
      'date' => date('d.m.Y H:i', $now),
      'admin_link' => $admin_link,
    ];

    // Empfaenger ist die Website-Adresse (system.site), wie bei notifySite().
    $to = (string) $this->config('system.site')->get('mail');
    $mail_sent = FALSE;
    try {
      if ($to !== '') {
        $result = \Drupal::service('plugin.manager.mail')->mail(
          'aeo_feedback',
          'team_feedback',
          $to,
          'de',
          $mail_params
        );
        $mail_sent = !empty($result['result']);
      }
    }
    catch (\Throwable $e) {
      $this->logger->error('Feedback-Mail (Feedback #@fid): @message', [
        '@fid' => $feedback->id(),
        '@message' => $e->getMessage(),
      ]);
    }
    if (!$mail_sent) {
      // Es gibt keinen Nachversand, deshalb steht der Fehler im Log.
      $this->logger->error('Feedback-Mail nicht versendet (Feedback #@fid).', ['@fid' => $feedback->id()]);
    }

    if ($mail_sent) {
      $this->messenger()->addStatus($this->t('Danke! Dein Feedback wurde gespeichert und das Team informiert.'));
    }
    else {
      $this->messenger()->addStatus($this->t('Dein Feedback wurde gespeichert, aber die E-Mail an das Team konnte nicht versendet werden.'));
    }

    $form_state->setRedirect('aeo_feedback.feedback_form');
  }

}
