<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Form;

use Drupal\aeo_challenges\Entity\TeamSocialSubmission;
use Drupal\aeo_challenges\Service\NotificationServiceInterface;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Database\Connection;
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
   * The social submission to reject.
   *
   * @var \Drupal\aeo_challenges\Entity\TeamSocialSubmission|null
   */
  private ?TeamSocialSubmission $submission = NULL;

  /**
   * Constructs a SocialSubmissionRejectForm.
   */
  public function __construct(
    private EntityTypeManagerInterface $entityTypeManager,
    private Connection $database,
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
      $container->get('database'),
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
    $this->database = $c->get('database');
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

    $this->submission = $team_social_submission;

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
    // PATCH-F9: Route-Parameter statt Hidden-Field verwenden — verhindert
    // Identity-Mismatch durch manipuliertes submission_id im POST-Body.
    if ($this->submission === NULL) {
      $this->messenger()->addError($this->t('Einreichung nicht gefunden.'));
      $form_state->setRedirect('aeo_challenges.admin_social_reviews');
      return;
    }
    $submission_id = (int) $this->submission->id();
    $reason = (string) $form_state->getValue('reason');
    $now = $this->time->getRequestTime();

    // Atomic status check: only the first parallel call succeeds.
    $updated = $this->database->update('team_social_submission')
      ->fields([
        'status' => 'rejected',
        'reviewed_at' => $now,
        'reviewed_by' => (int) $this->currentUser()->id(),
      ])
      ->condition('id', $submission_id)
      ->condition('status', 'pending')
      ->execute();
    if ($updated === 0) {
      $this->messenger()->addWarning($this->t('Diese Einreichung wurde bereits bearbeitet.'));
      $form_state->setRedirect('aeo_challenges.admin_social_reviews');
      return;
    }

    // Reload entity to get fresh DB state, then set admin_note.
    /** @var \Drupal\aeo_challenges\Entity\TeamSocialSubmission|null $submission */
    $submission = $this->entityTypeManager->getStorage('team_social_submission')
      ->load($submission_id);
    if (!$submission instanceof TeamSocialSubmission) {
      $this->messenger()->addError($this->t('Einreichung nicht gefunden.'));
      $form_state->setRedirect('aeo_challenges.admin_social_reviews');
      return;
    }

    if ($reason) {
      // Explicitly set the atomic UPDATE fields again: the entity may come back
      // from the static cache with the OLD status and would write 'pending' back.
      $submission->set('status', 'rejected');
      $submission->set('reviewed_at', $now);
      $submission->set('reviewed_by', (int) $this->currentUser()->id());
      $submission->set('admin_note', $reason);
      $submission->save();
    }

    try {
      $this->notificationService->notifyUser((int) $submission->get('user_id')->value, 'social_submission_rejected', [
        'submission_id' => $submission_id,
        'reason' => $reason,
      ]);
    }
    catch (\Throwable $e) {
      $this->logger->error('Social-Review: Mail an User fehlgeschlagen (Einreichung @sid): @message', [
        '@sid' => $submission_id,
        '@message' => $e->getMessage(),
      ]);
    }

    $this->messenger()->addStatus($this->t('Einreichung #@id wurde abgelehnt.', ['@id' => $submission_id]));
    $form_state->setRedirect('aeo_challenges.admin_social_reviews');
  }

}