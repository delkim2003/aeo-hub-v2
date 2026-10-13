<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Form;

use Drupal\aeo_challenges\Entity\TeamSocialSubmission;
use Drupal\aeo_challenges\Service\NotificationServiceInterface;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Reject form for social submissions with a reason.
 */
final class SocialSubmissionRejectForm extends FormBase {

  /**
   * The logger channel for this module.
   *
   * @var \Psr\Log\LoggerInterface
   */
  private LoggerInterface $logger;

  /**
   * Constructs a SocialSubmissionRejectForm.
   */
  public function __construct(
    private EntityTypeManagerInterface $entityTypeManager,
    private TimeInterface $time,
    private NotificationServiceInterface $notificationService,
    LoggerInterface $logger,
  ) {
    $this->logger = $logger;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('entity_type.manager'),
      $container->get('datetime.time'),
      $container->get('aeo_challenges.notification_service'),
      $container->get('logger.channel.aeo_challenges'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'social_submission_reject_form';
  }

  /**
   * Form-Cache serialisiert Instanzen; typisierte DI-Properties bleiben sonst
   * uninitialized (Fatal) — nach jeder Unserialisierung neu aus dem Container setzen.
   */
  public function __wakeup(): void {
    $c = \Drupal::getContainer();
    $this->entityTypeManager = $c->get('entity_type.manager');
    $this->time = $c->get('datetime.time');
    $this->notificationService = $c->get('aeo_challenges.notification_service');
    $this->logger = $c->get('logger.channel.aeo_challenges');
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?TeamSocialSubmission $team_social_submission = NULL): array {
    if (!$team_social_submission instanceof TeamSocialSubmission) {
      $form['error'] = ['#markup' => $this->t('Einreichung nicht gefunden.')];
      return $form;
    }

    $form['#title'] = $this->t('Einreichung #@id ablehnen', ['@id' => $team_social_submission->id()]);
    $form['submission_id'] = [
      '#type' => 'value',
      '#value' => (int) $team_social_submission->id(),
    ];

    $form['reason'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Grund'),
      '#rows' => 3,
    ];

    $form['actions'] = [
      '#type' => 'actions',
    ];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Ablehnen'),
    ];
    $form['actions']['cancel'] = [
      '#type' => 'link',
      '#title' => $this->t('Abbrechen'),
      '#url' => Url::fromRoute('aeo_challenges.admin_social_reviews'),
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    /** @var \Drupal\aeo_challenges\Entity\TeamSocialSubmission|null $submission */
    $submission = $this->entityTypeManager->getStorage('team_social_submission')
      ->load($form_state->getValue('submission_id'));
    if (!$submission instanceof TeamSocialSubmission) {
      $this->messenger()->addError($this->t('Einreichung nicht gefunden.'));
      $form_state->setRedirect('aeo_challenges.admin_social_reviews');
      return;
    }

    $reason = (string) $form_state->getValue('reason');
    $now = $this->time->getRequestTime();

    $submission->set('status', 'rejected');
    $submission->set('admin_note', $reason);
    $submission->set('reviewed_at', $now);
    $submission->set('reviewed_by', (int) $this->currentUser()->id());
    $submission->save();

    try {
      $this->notificationService->notifyUser((int) $submission->get('user_id')->value, 'social_submission_rejected', [
        'submission_id' => (int) $submission->id(),
        'reason' => $reason,
      ]);
    }
    catch (\Throwable $e) {
      $this->logger->error('Social-Review: Mail an User fehlgeschlagen (Einreichung @sid): @message', [
        '@sid' => $submission->id(),
        '@message' => $e->getMessage(),
      ]);
    }

    $this->messenger()->addStatus($this->t('Einreichung #@id wurde abgelehnt.', ['@id' => $submission->id()]));
    $form_state->setRedirect('aeo_challenges.admin_social_reviews');
  }

}
