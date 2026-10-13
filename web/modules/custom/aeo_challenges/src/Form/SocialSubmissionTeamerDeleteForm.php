<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Form;

use Drupal\aeo_challenges\Entity\TeamSocialSubmission;
use Drupal\Core\Database\Connection;
use Drupal\Core\Form\ConfirmFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\file\FileUsage\FileUsageInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Confirmation form for teamers to delete their own pending social submission.
 */
final class SocialSubmissionTeamerDeleteForm extends ConfirmFormBase {

  /**
   * The logger channel for this module.
   *
   * @var \Psr\Log\LoggerInterface
   */
  private LoggerInterface $logger;

  /**
   * The social submission to delete.
   *
   * @var \Drupal\aeo_challenges\Entity\TeamSocialSubmission|null
   */
  private ?TeamSocialSubmission $submission = NULL;

  /**
   * Constructs a SocialSubmissionTeamerDeleteForm.
   */
  public function __construct(
    private Connection $database,
    private FileUsageInterface $fileUsage,
    LoggerInterface $logger,
  ) {
    $this->logger = $logger;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('database'),
      $container->get('file.usage'),
      $container->get('logger.channel.aeo_challenges'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'social_submission_teamer_delete_form';
  }

  /**
   * Form-Cache serialisiert Instanzen; typisierte DI-Properties bleiben sonst
   * uninitialized (Fatal) — nach jeder Unserialisierung neu aus dem Container setzen.
   */
  public function __wakeup(): void {
    $c = \Drupal::getContainer();
    $this->database = $c->get('database');
    $this->fileUsage = $c->get('file.usage');
    $this->logger = $c->get('logger.channel.aeo_challenges');
  }

  /**
   * {@inheritdoc}
   *
   * Der Route-Parameter kommt als Raw-ID (no_conversion, kein Entity-Upcasting:
   * ein Upcasting-404 wuerde die ID-Existenz verraten). Die Entity wird hier
   * geladen, und nicht existierende IDs erhalten exakt dieselbe Antwort wie
   * fremde Einreichungen — kein Existenz-Orakel (Audit-Fund R2-3).
   */
  public function buildForm(array $form, FormStateInterface $form_state, $team_social_submission = NULL): array {
    $this->submission = NULL;
    if ($team_social_submission !== NULL && $team_social_submission !== '') {
      $storage = \Drupal::entityTypeManager()->getStorage('team_social_submission');
      $loaded = $storage->load((int) $team_social_submission);
      $this->submission = $loaded instanceof TeamSocialSubmission ? $loaded : NULL;
    }

    if (!$this->submission) {
      $this->messenger()->addError($this->t('Einreichung nicht gefunden.'));
      return $this->buildUnavailableForm($form);
    }

    $userId = (int) $this->currentUser()->id();
    if ((int) $this->submission->get('user_id')->value !== $userId) {
      // Identische Meldung wie bei nicht existierender ID: kein
      // Existenz-Orakel ueber ID-Proben (Audit-Fund R2-3).
      $this->messenger()->addError($this->t('Einreichung nicht gefunden.'));
      $this->submission = NULL;
      return $this->buildUnavailableForm($form);
    }

    if ((string) $this->submission->get('status')->value !== 'pending') {
      $this->messenger()->addError($this->t('Diese Einreichung kann nicht mehr gelöscht werden (Status: @status).', [
        '@status' => $this->submission->get('status')->value,
      ]));
      $this->submission = NULL;
      return $this->buildUnavailableForm($form);
    }

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function getQuestion() {
    if ($this->submission === NULL) {
      return $this->t('Einreichung löschen');
    }
    return $this->t('Einreichung #@id löschen?', ['@id' => $this->submission->id()]);
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription() {
    return $this->t('Die Einreichung und alle hochgeladenen Dateien werden endgültig gelöscht. Dieser Vorgang kann nicht rückgängig gemacht werden.');
  }

  /**
   * {@inheritdoc}
   */
  public function getConfirmText() {
    return $this->t('Löschen');
  }

  /**
   * {@inheritdoc}
   */
  public function getCancelUrl() {
    return Url::fromRoute('aeo_challenges.teamer_challenges');
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $redirect = Url::fromRoute('aeo_challenges.teamer_challenges');

    if ($this->submission === NULL) {
      $form_state->setRedirectUrl($redirect);
      return;
    }

    $submission_id = (int) $this->submission->id();
    try {
      $this->database->delete('team_submission_file_hash')
        ->condition('submission_id', $submission_id)
        ->execute();

      foreach (['images', 'video'] as $field_name) {
        foreach ($this->submission->get($field_name)->referencedEntities() as $file) {
          $this->fileUsage->delete($file, 'aeo_challenges', 'team_social_submission', $submission_id);
          $file->delete();
        }
      }

      $this->submission->delete();
      $this->messenger()->addStatus($this->t('Einreichung #@id wurde gelöscht.', ['@id' => $submission_id]));
    }
    catch (\Throwable $e) {
      $this->logger->error('Teamer-Delete für Einreichung @sid fehlgeschlagen: @message', [
        '@sid' => $submission_id,
        '@message' => $e->getMessage(),
      ]);
      $this->messenger()->addError($this->t('Der Vorgang ist fehlgeschlagen. Bitte erneut versuchen oder den Administrator kontaktieren.'));
    }

    $form_state->setRedirectUrl($redirect);
  }

  /**
   * Builds a minimal form without submit button when deletion is not allowed.
   */
  private function buildUnavailableForm(array $form): array {
    $form['info'] = ['#markup' => '<p>' . $this->t('Diese Einreichung kann nicht gelöscht werden.') . '</p>'];
    $form['actions'] = [
      '#type' => 'actions',
      'cancel' => [
        '#type' => 'link',
        '#title' => $this->t('Zurück zu meinen Challenges'),
        '#url' => Url::fromRoute('aeo_challenges.teamer_challenges'),
      ],
    ];
    return $form;
  }

}
