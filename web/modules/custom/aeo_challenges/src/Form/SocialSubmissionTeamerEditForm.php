<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Form;

use Drupal\aeo_challenges\Entity\TeamSocialSubmission;
use Drupal\Core\Database\Connection;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\file\FileInterface;
use Drupal\file\FileUsage\FileUsageInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Form for teamers to revise their own rejected social submission.
 */
final class SocialSubmissionTeamerEditForm extends FormBase {

  /**
   * The logger channel for this module.
   *
   * @var \Psr\Log\LoggerInterface
   */
  private LoggerInterface $logger;

  /**
   * The social submission to revise.
   *
   * @var \Drupal\aeo_challenges\Entity\TeamSocialSubmission|null
   */
  private ?TeamSocialSubmission $submission = NULL;

  /**
   * Constructs a SocialSubmissionTeamerEditForm.
   */
  public function __construct(
    private EntityTypeManagerInterface $entityTypeManager,
    private Connection $database,
    private FileUsageInterface $fileUsage,
    private TimeInterface $time,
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
      $container->get('file.usage'),
      $container->get('datetime.time'),
      $container->get('logger.channel.aeo_challenges'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'social_submission_teamer_edit_form';
  }

  /**
   * Form-Cache serialisiert Instanzen; typisierte DI-Properties bleiben sonst
   * uninitialized (Fatal) — nach jeder Unserialisierung neu aus dem Container setzen.
   */
  public function __wakeup(): void {
    $c = \Drupal::getContainer();
    $this->entityTypeManager = $c->get('entity_type.manager');
    $this->database = $c->get('database');
    $this->fileUsage = $c->get('file.usage');
    $this->time = $c->get('datetime.time');
    $this->logger = $c->get('logger.channel.aeo_challenges');
  }

  /**
   * {@inheritdoc}
   *
   * Der Route-Parameter kommt als Raw-ID (no_conversion, kein Entity-Upcasting:
   * ein Upcasting-404 wuerde die ID-Existenz verraten). Die Entity wird hier
   * geladen, und nicht existierende IDs erhalten exakt dieselbe Antwort wie
   * fremde Einreichungen — kein Existenz-Orakel.
   */
  public function buildForm(array $form, FormStateInterface $form_state, $team_social_submission = NULL): array {
    $this->submission = NULL;
    // Formular zeigt Nutzerdaten: Render-Cache pro User trennen (Cache-Leak-Schutz).
    $form['#cache'] = ['contexts' => ['user']];
    if ($team_social_submission !== NULL && $team_social_submission !== '') {
      $storage = $this->entityTypeManager->getStorage('team_social_submission');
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
      // Existenz-Orakel ueber ID-Proben.
      $this->messenger()->addError($this->t('Einreichung nicht gefunden.'));
      $this->submission = NULL;
      return $this->buildUnavailableForm($form);
    }

    if ((string) $this->submission->get('status')->value !== 'rejected') {
      $this->messenger()->addError($this->t('Diese Einreichung kann nicht nachgebessert werden (Status: @status).', [
        '@status' => $this->submission->get('status')->value,
      ]));
      $this->submission = NULL;
      return $this->buildUnavailableForm($form);
    }

    $form['text'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Text'),
      '#maxlength' => 500,
      '#rows' => 4,
      '#default_value' => (string) $this->submission->get('text')->value,
    ];

    $form['images'] = [
      '#type' => 'managed_file',
      '#title' => $this->t('Bilder'),
      '#multiple' => TRUE,
      '#upload_location' => 'private://social-submissions/',
      '#description' => $this->t('JPG, PNG oder WebP, max. 10 MB pro Datei.'),
      '#upload_validators' => [
        'FileExtension' => ['extensions' => 'jpg jpeg png webp'],
        'FileSizeLimit' => ['fileLimit' => 10 * 1024 * 1024],
        'FileIsImage' => [],
      ],
      '#default_value' => array_values(array_map(static fn ($item): int => (int) $item->get('target_id')->getValue(), iterator_to_array($this->submission->get('images')))),
    ];

    $form['video'] = [
      '#type' => 'managed_file',
      '#title' => $this->t('Video (optional)'),
      '#upload_location' => 'private://social-submissions/',
      '#description' => $this->t('MP4 oder MOV, max. 100 MB.'),
      '#upload_validators' => [
        'FileExtension' => ['extensions' => 'mp4 mov'],
        'FileSizeLimit' => ['fileLimit' => 100 * 1024 * 1024],
      ],
      '#default_value' => array_values(array_map(static fn ($item): int => (int) $item->get('target_id')->getValue(), iterator_to_array($this->submission->get('video')))),
    ];

    // PATCH-2026-10-15-026: "Auswahl entfernen" ohne Core-Ajax senden
    // (Muster aus SocialSubmissionForm).
    $form['images']['#after_build'][] = [SocialSubmissionForm::class, 'stripRemoveButtonAjax'];
    $form['video']['#after_build'][] = [SocialSubmissionForm::class, 'stripRemoveButtonAjax'];

    $form['actions'] = [
      '#type' => 'actions',
    ];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Nachbessern'),
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    // Mindestens ein Inhalt (Bild, Text oder Video) erforderlich.
    $text = trim((string) $form_state->getValue('text'));
    $image_fids = array_filter((array) $form_state->getValue('images'));
    $video_fids = array_filter((array) $form_state->getValue('video'));
    if ($text === '' && empty($image_fids) && empty($video_fids)) {
      $form_state->setErrorByName('text', $this->t('Mindestens ein Inhalt (Bild, Text oder Video) ist erforderlich.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    if ($this->submission === NULL) {
      $form_state->setRedirect('aeo_challenges.teamer_submissions');
      return;
    }

    $id = (int) $this->submission->id();
    $now = \Drupal::time()->getRequestTime();

    // Atomarer Gate-Update: Nur wenn die Einreichung aktuell noch 'rejected'
    // ist, wird sie zurueck auf 'pending' gesetzt. 0 Zeilen = inzwischen
    // bereits bearbeitet (doppeltes Submit / Admin-Aktion).
    $updated = $this->database->update('team_social_submission')
      ->fields([
        'status' => 'pending',
        'reviewed_at' => NULL,
        'reviewed_by' => NULL,
        'changed' => $now,
      ])
      ->condition('id', $id)
      ->condition('status', 'rejected')
      ->execute();

    if ($updated === 0) {
      $this->messenger()->addError($this->t('Diese Einreichung wurde bereits bearbeitet.'));
      return;
    }

    // Static Cache verwerfen, sonst schreibt der alte Stand die Gate-Aenderung
    // beim naechsten Save zurueck. Alle Felder explizit setzen.
    $storage = $this->entityTypeManager->getStorage('team_social_submission');
    $storage->resetCache([$id]);
    $sub = $storage->load($id);
    if (!$sub instanceof TeamSocialSubmission) {
      $this->logger->error('Nachbessern: Einreichung @sid nach Gate-Update nicht ladbar.', ['@sid' => $id]);
      $this->messenger()->addError($this->t('Der Vorgang ist fehlgeschlagen. Bitte erneut versuchen oder den Administrator kontaktieren.'));
      return;
    }

    $original_fids = [];
    foreach (['images', 'video'] as $field_name) {
      foreach ($sub->get($field_name) as $item) {
        $tid = $item->get('target_id')->getValue();
        if ($tid !== NULL) {
          $original_fids[] = (int) $tid;
        }
      }
    }

    $image_fids = array_values(array_filter((array) $form_state->getValue('images')));
    $video_fids = array_values(array_filter((array) $form_state->getValue('video')));

    $sub->set('text', (string) $form_state->getValue('text'));
    $sub->set('images', $image_fids);
    $sub->set('video', $video_fids);
    $sub->set('status', 'pending');
    $sub->set('reviewed_at', NULL);
    $sub->set('reviewed_by', NULL);
    // Spec: changed=now explizit setzen (Lektion 412 — Felder vor save() setzen).
    $sub->set('changed', $this->time->getRequestTime());
    $sub->save();

    // File-Usage nur fuer neue Fids (wie SocialSubmissionForm::submitForm).
    $new_fids = array_diff(array_merge($image_fids, $video_fids), $original_fids);
    if ($new_fids) {
      $files = $this->entityTypeManager->getStorage('file')->loadMultiple($new_fids);
      foreach ($new_fids as $fid) {
        $file = $files[$fid] ?? NULL;
        if ($file instanceof FileInterface) {
          $file->setPermanent();
          $file->save();
          $this->fileUsage->add($file, 'aeo_challenges', 'team_social_submission', $id, 1);
        }
      }
    }

    $this->messenger()->addStatus($this->t('Einre' . 'ichung wurde nachgebessert.'));
    $form_state->setRedirect('aeo_challenges.teamer_submissions');
  }

  /**
   * Builds a minimal form without submit button when revision is not allowed.
   */
  private function buildUnavailableForm(array $form): array {
    $form['info'] = ['#markup' => '<p>' . $this->t('Diese Einreichung kann nicht nachgebessert werden.') . '</p>'];
    $form['actions'] = [
      '#type' => 'actions',
      'cancel' => [
        '#type' => 'link',
        '#title' => $this->t('Zurück zu meinen Einreichungen'),
        '#url' => Url::fromRoute('aeo_challenges.teamer_submissions'),
      ],
    ];
    return $form;
  }

}
