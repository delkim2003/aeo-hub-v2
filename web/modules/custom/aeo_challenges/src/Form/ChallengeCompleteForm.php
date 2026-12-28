<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Form;

use Drupal\aeo_challenges\Entity\TeamChallenge;
use Drupal\aeo_challenges\Service\ChallengeCompletionServiceInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\ConfirmFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Confirmation form for completing a team challenge (with bonus payout).
 */
final class ChallengeCompleteForm extends ConfirmFormBase {

  /**
   * The challenge to complete.
   *
   * @var \Drupal\aeo_challenges\Entity\TeamChallenge|null
   */
  private ?TeamChallenge $challenge = NULL;

  /**
   * Whether the challenge is ended early.
   *
   * @var bool
   */
  private bool $early = FALSE;

  /**
   * The bonus preview.
   *
   * @var array
   */
  private array $preview = [];

  /**
   * The challenge completion service.
   *
   * @var \Drupal\aeo_challenges\Service\ChallengeCompletionServiceInterface
   */
  protected ChallengeCompletionServiceInterface $completionService;

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected EntityTypeManagerInterface $entityTypeManager;

  /**
   * The challenge logger channel.
   *
   * @var \Psr\Log\LoggerInterface
   */
  protected LoggerInterface $logger;

  /**
   * Constructs a ChallengeCompleteForm.
   *
   * @param \Drupal\aeo_challenges\Service\ChallengeCompletionServiceInterface $completionService
   *   The challenge completion service.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entityTypeManager
   *   The entity type manager.
   * @param \Psr\Log\LoggerInterface $logger
   *   The challenge logger channel.
   */
  public function __construct(
    ChallengeCompletionServiceInterface $completionService,
    EntityTypeManagerInterface $entityTypeManager,
    LoggerInterface $logger,
  ) {
    $this->completionService = $completionService;
    $this->entityTypeManager = $entityTypeManager;
    $this->logger = $logger;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('aeo_challenges.completion_service'),
      $container->get('entity_type.manager'),
      $container->get('logger.channel.aeo_challenges'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'challenge_complete_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?TeamChallenge $team_challenge = NULL): array {
    $this->challenge = $team_challenge instanceof TeamChallenge ? $team_challenge : NULL;
    $this->early = $this->getRequest()->query->getBoolean('early');

    if (!$this->challenge) {
      $this->messenger()->addError($this->t('Challenge nicht gefunden.'));
      return $this->buildUnavailableForm($form);
    }

    $status = (string) $this->challenge->get('status')->value;
    if (!in_array($status, ['frozen', 'active'], TRUE) || ($this->early && $status !== 'active')) {
      $this->messenger()->addError($this->t('Challenge @title kann nicht abgeschlossen werden (Status: @status).', [
        '@title' => $this->challenge->label(),
        '@status' => $status,
      ]));
      $this->challenge = NULL;
      return $this->buildUnavailableForm($form);
    }

    $this->preview = $this->completionService->getBonusPreview((int) $this->challenge->id());

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function getQuestion() {
    if ($this->challenge === NULL) {
      return $this->t('Challenge abschliessen');
    }
    if ($this->early) {
      return $this->t('Vorzeitig beenden: @title', ['@title' => $this->challenge->label()]);
    }
    return $this->t('Challenge abschliessen: @title', ['@title' => $this->challenge->label()]);
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription() {
    if ($this->challenge === NULL) {
      return $this->t('');
    }

    $mode = $this->preview['bonus_mode'] === 'proportional'
      ? $this->t('proportional nach Anteil')
      : $this->t('gleichmässig (Topf geteilt)');

    if (!empty($this->preview['payouts'])) {
      $parts = [];
      foreach ($this->preview['payouts'] as $uid => $amount) {
        $account = $this->entityTypeManager->getStorage('user')->load((int) $uid);
        $parts[] = ($account ? $account->getDisplayName() : 'UID ' . $uid) . ': ' . $amount;
      }
      return $this->t('Bonus-Topf @bonus an @count Mitwirkende (Modus: @mode). Verteilung: @list.', [
        '@bonus' => (int) $this->preview['bonus_credits'],
        '@count' => (int) $this->preview['count'],
        '@mode' => $mode,
        '@list' => implode(', ', $parts),
      ]);
    }

    return $this->t('Bonus-Topf @bonus an @count Mitwirkende (Modus: @mode). Es gibt keine Mitwirkenden — es wird kein Bonus ausgezahlt.', [
      '@bonus' => (int) $this->preview['bonus_credits'],
      '@count' => (int) $this->preview['count'],
      '@mode' => $mode,
    ]);
  }

  /**
   * {@inheritdoc}
   */
  public function getConfirmText() {
    return $this->early ? $this->t('Vorzeitig beenden') : $this->t('Challenge abschliessen');
  }

  /**
   * {@inheritdoc}
   */
  public function getCancelUrl() {
    return Url::fromRoute('aeo_challenges.admin_overview');
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    if ($this->challenge === NULL) {
      $form_state->setRedirect('aeo_challenges.admin_overview');
      return;
    }

    $challengeId = (int) $this->challenge->id();

    try {
      $result = $this->completionService->complete($challengeId, $this->early);
    }
    catch (\Throwable $e) {
      $this->logger->error('Challenge-Abschluss für Challenge @cid fehlgeschlagen: @message', [
        '@cid' => $challengeId,
        '@message' => $e->getMessage(),
      ]);
      $this->messenger()->addError($this->t('Der Vorgang ist fehlgeschlagen. Bitte erneut versuchen oder den Administrator kontaktieren.'));
      $form_state->setRedirect('aeo_challenges.admin_overview');
      return;
    }

    switch ($result['status']) {
      case 'already_completed':
        $this->messenger()->addWarning($this->t('Challenge @title wurde bereits abgeschlossen.', [
          '@title' => $this->challenge->label(),
        ]));
        break;

      case 'completed_no_contributors':
        $this->messenger()->addStatus($this->t('Challenge @title wurde abgeschlossen. Es gab keine Mitwirkenden — kein Bonus ausgezahlt.', [
          '@title' => $this->challenge->label(),
        ]));
        break;

      default:
        $this->messenger()->addStatus($this->t('Challenge @title wurde abgeschlossen. Bonus @bonus an @count Mitwirkende verteilt.', [
          '@title' => $this->challenge->label(),
          '@bonus' => (int) $result['bonus'],
          '@count' => count($result['payouts']),
        ]));
    }

    $form_state->setRedirect('aeo_challenges.admin_overview');
  }

  /**
   * Builds a minimal form without submit button when completion is not allowed.
   */
  private function buildUnavailableForm(array $form): array {
    $form['info'] = ['#markup' => '<p>' . $this->t('Diese Challenge kann nicht abgeschlossen werden.') . '</p>'];
    $form['actions'] = [
      '#type' => 'actions',
      'cancel' => [
        '#type' => 'link',
        '#title' => $this->t('Zurück zur Übersicht'),
        '#url' => Url::fromRoute('aeo_challenges.admin_overview'),
      ],
    ];
    return $form;
  }

}
