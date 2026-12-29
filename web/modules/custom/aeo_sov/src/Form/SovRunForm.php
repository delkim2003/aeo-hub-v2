<?php

declare(strict_types=1);

namespace Drupal\aeo_sov\Form;

use Drupal\aeo_hub\Service\AiRateLimit;
use Drupal\aeo_sov\Service\SovRunner;
use Drupal\aeo_sov\Service\SovScorer;
use Drupal\aeo_sov\Service\SovRunState;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Messenger\MessengerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Form to trigger a manual SOV measurement run.
 */
final class SovRunForm extends FormBase {

  /**
   * Static batch runner for measurement steps.
   *
   * @var \Drupal\aeo_sov\Service\SovRunner
   */
  private static SovRunner $batchRunner;

  /**
   * Static batch scorer for scoring rows.
   *
   * @var \Drupal\aeo_sov\Service\SovScorer
   */
  private static SovScorer $batchScorer;

  /**
   * Static batch run state tracker.
   *
   * @var \Drupal\aeo_sov\Service\SovRunState
   */
  private static SovRunState $batchRunState;

  /**
   * Static messenger for batch feedback.
   *
   * @var \Drupal\Core\Messenger\MessengerInterface
   */
  private static MessengerInterface $batchMessenger;

  /**
   * Der Mess-Lauf-Runner.
   *
   * @var \Drupal\aeo_sov\Service\SovRunner
   */
  protected SovRunner $runner;

  /**
   * Der Scoring-Service.
   *
   * @var \Drupal\aeo_sov\Service\SovScorer
   */
  protected SovScorer $scorer;

  /**
   * Das Limit fuer KI-Aufrufe.
   *
   * @var \Drupal\aeo_hub\Service\AiRateLimit
   */
  protected AiRateLimit $rateLimit;

  /**
   * Constructs a SovRunForm.
   *
   * @param \Drupal\aeo_sov\Service\SovRunner $runner
   *   Der Mess-Lauf-Runner.
   * @param \Drupal\aeo_sov\Service\SovScorer $scorer
   *   Der Scoring-Service.
   * @param \Drupal\aeo_hub\Service\AiRateLimit $rate_limit
   *   Das Limit fuer KI-Aufrufe.
   */
  public function __construct(SovRunner $runner, SovScorer $scorer, AiRateLimit $rate_limit) {
    $this->rateLimit = $rate_limit;
    $this->runner = $runner;
    $this->scorer = $scorer;
  }

  /**
   * Creates the form instance with injected services.
   */
  public static function create(ContainerInterface $container): static {
    $runner = $container->get('aeo_sov.sov_runner');
    $scorer = $container->get('aeo_sov.sov_scorer');
    $state = $container->get('aeo_sov.sov_run_state');
    static::$batchRunner = $runner;
    static::$batchScorer = $scorer;
    static::$batchRunState = $state;
    static::$batchMessenger = $container->get('messenger');
    return new static($runner, $scorer, $container->get('aeo_hub.ai_rate_limit'));
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'aeo_sov_run_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['description'] = [
      '#markup' => '<p>' . $this->t('Manueller Mess-Lauf (P14) — nur per Klick, nie automatisch. Kosten: 0 € pro Messlauf (Gemini API Free Tier; nur Scoring ca. 0,20 €).') . '</p>',
    ];

    $form['n'] = [
      '#type' => 'radios',
      '#title' => $this->t('Messumfang'),
      '#options' => [
        '1' => $this->t('Validierung n=1 (30×4) — 0 € (Gemini Free)'),
        '5' => $this->t('Volle Messung n=5 (600 Antw.) — 0 € (Gemini Free)'),
      ],
      '#default_value' => '1',
      '#required' => TRUE,
    ];

    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Messlauf starten'),
    ];

    return $form;
  }

  /**
   * Lehnt den Start ab, wenn das KI-Kontingent verbraucht ist.
   *
   * @param array<mixed> $form
   *   Das Formular.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   Der Formularzustand.
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    if (!$this->rateLimit->acquire(AiRateLimit::EVENT_SOV_RUN)) {
      $form_state->setErrorByName('n', AiRateLimit::message());
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $n = (int) $form_state->getValue('n');

    $runner = $this->runner;
    $runId = $runner->startRun($n);

    $steps = $runner->steps($n);
    $operations = [];

    foreach ($steps as $step) {
      $operations[] = [
        static::class . '::batchStep',
        [$runId, $step],
      ];
    }

    $scorer = $this->scorer;
    $pending = $scorer->pending($runId);
    foreach ($pending as $row) {
      $operations[] = [
        static::class . '::batchScore',
        [$runId, (array) $row],
      ];
    }

    $operations[] = [
      static::class . '::batchFinish',
      [$runId],
    ];

    $batch = [
      'title' => $this->t('Messlauf'),
      'operations' => $operations,
      'finished' => static::class . '::batchFinished',
    ];
    batch_set($batch);
  }

  /**
   * Batch callback: execute a single measurement step.
   */
  public static function batchStep(int $runId, array $step, array &$context): void {
    $runner = static::$batchRunner;
    $ok = $runner->executeStep($runId, $step);
    $context['message'] = $step['engine_id'] . '/' . $step['prompt_id'] . ($ok ? ' ok' : ' FEHLER');
    $context['results'][] = $ok ? 1 : 0;
  }

  /**
   * Batch callback: score a single pending row.
   */
  public static function batchScore(int $runId, array $row, array &$context): void {
    $scorer = static::$batchScorer;
    $ok = $scorer->scoreRow((object) $row);
    $context['message'] = 'Score ' . $row['prompt_id'];
    $context['results'][] = $ok ? 1 : 0;
  }

  /**
   * Batch callback: finalize the run.
   */
  public static function batchFinish(int $runId, array &$context): void {
    $runner = static::$batchRunner;
    $runner->completeRun($runId);

    $scorer = static::$batchScorer;
    $scorer->markRunScored([$runId]);

    $state = static::$batchRunState;
    $s = $state->status($runId);

    $messenger = static::$batchMessenger;
    $messenger->addStatus(
      'Messlauf fertig: ' . $s['saved'] . '/' . $s['planned'] . ' gespeichert, '
      . $s['scored'] . ' gescored — Report: /admin/reports/share-of-voice'
    );
  }

  /**
   * Batch finished callback.
   */
  public static function batchFinished(bool $success, array $results, array $operations): void {
    if (!$success) {
      $messenger = static::$batchMessenger;
      $messenger->addError('Abgebrochen — Teilresultate bleiben, neuer Lauf ergänzt Scoring.');
    }
  }

}
