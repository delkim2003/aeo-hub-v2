<?php

declare(strict_types=1);

namespace Drupal\aeo_sov\Form;

use Drupal\aeo_hub\Service\AiRateLimit;
use Drupal\aeo_sov\Service\SovRunner;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Form to trigger a manual SOV measurement run.
 */
final class SovRunForm extends FormBase {

  /**
   * Der Mess-Lauf-Runner.
   *
   * @var \Drupal\aeo_sov\Service\SovRunner
   */
  protected SovRunner $runner;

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
   * @param \Drupal\aeo_hub\Service\AiRateLimit $rate_limit
   *   Das Limit fuer KI-Aufrufe.
   */
  public function __construct(SovRunner $runner, AiRateLimit $rate_limit) {
    $this->rateLimit = $rate_limit;
    $this->runner = $runner;
  }

  /**
   * Creates the form instance with injected services.
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('aeo_sov.sov_runner'),
      $container->get('aeo_hub.ai_rate_limit'),
    );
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

    // Die offenen Zeilen entstehen erst durch die Messung; batchScore holt
    // sie deshalb selbst, nachdem alle Messschritte gelaufen sind.
    $operations[] = [
      static::class . '::batchScore',
      [$runId],
    ];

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
   *
   * Die Callbacks laufen im Web in neuen Requests ohne create(). Dienste
   * kommen deshalb hier immer aus \Drupal::service().
   *
   * @param int $runId
   *   Die Lauf-ID.
   * @param array<string, string> $step
   *   Schritt mit engine_id, prompt_id, prompt_text.
   * @param array<mixed> $context
   *   Der Batch-Kontext.
   */
  public static function batchStep(int $runId, array $step, array &$context): void {
    $ok = \Drupal::service('aeo_sov.sov_runner')->executeStep($runId, $step);
    $context['message'] = $step['engine_id'] . '/' . $step['prompt_id'] . ($ok ? ' ok' : ' FEHLER');
    $context['results']['failed'] = ($context['results']['failed'] ?? 0) + ($ok ? 0 : 1);
  }

  /**
   * Batch callback: score the measured rows, one row per pass.
   *
   * @param int $runId
   *   Die Lauf-ID.
   * @param array<mixed> $context
   *   Der Batch-Kontext.
   */
  public static function batchScore(int $runId, array &$context): void {
    $scorer = \Drupal::service('aeo_sov.sov_scorer');

    if (!isset($context['sandbox']['ids'])) {
      $context['sandbox']['ids'] = array_column($scorer->pending($runId), 'id');
      $context['sandbox']['total'] = count($context['sandbox']['ids']);
    }

    $id = array_shift($context['sandbox']['ids']);
    if ($id !== NULL) {
      $row = \Drupal::database()->select('aeo_sov_answer', 'a')
        ->fields('a')
        ->condition('a.id', $id)
        ->execute()
        ->fetchObject();
      if ($row) {
        $ok = $scorer->scoreRow($row);
        $context['message'] = 'Score ' . $row->prompt_id . ($ok ? ' ok' : ' FEHLER');
      }
    }

    $left = count($context['sandbox']['ids']);
    $context['finished'] = $left === 0 ? 1 : 1 - $left / $context['sandbox']['total'];
  }

  /**
   * Batch callback: finalize the run.
   *
   * @param int $runId
   *   Die Lauf-ID.
   * @param array<mixed> $context
   *   Der Batch-Kontext.
   */
  public static function batchFinish(int $runId, array &$context): void {
    $failed = (int) ($context['results']['failed'] ?? 0);
    // Vor completeRun() lesen: dort wird die Notiz "planned" ersetzt.
    $s = \Drupal::service('aeo_sov.sov_run_state')->status($runId);
    $status = \Drupal::service('aeo_sov.sov_runner')->completeRun($runId, $failed);
    $unscored = $s['saved'] - $s['scored'];

    if ($s['saved'] > 0 && $unscored === 0) {
      \Drupal::service('aeo_sov.sov_scorer')->markRunScored([$runId]);
    }

    $messenger = \Drupal::messenger();
    $args = [
      '@saved' => $s['saved'],
      '@planned' => $s['planned'],
      '@scored' => $s['scored'],
      '@failed' => $failed,
    ];
    if ($status === 'completed') {
      $messenger->addStatus(t('Messlauf fertig: @saved/@planned gespeichert, @scored bewertet — Bericht: /admin/reports/share-of-voice', $args));
    }
    elseif ($status === 'partial') {
      $messenger->addWarning(t('Messlauf unvollständig: @saved/@planned gespeichert, @failed Fehler. Details stehen im Protokoll.', $args));
    }
    else {
      $messenger->addError(t('Messlauf fehlgeschlagen: keine Antwort gespeichert, @failed Fehler. Details stehen im Protokoll.', $args));
    }

    if ($unscored > 0) {
      $messenger->addWarning(t('@count Antworten wurden nicht bewertet. Nachholen mit: drush aeo:sov-score --run=@run', [
        '@count' => $unscored,
        '@run' => $runId,
      ]));
    }
  }

  /**
   * Batch finished callback.
   *
   * @param bool $success
   *   TRUE, wenn alle Operationen gelaufen sind.
   * @param array<mixed> $results
   *   Die Batch-Ergebnisse.
   * @param array<mixed> $operations
   *   Die nicht verarbeiteten Operationen.
   */
  public static function batchFinished(bool $success, array $results, array $operations): void {
    if (!$success) {
      \Drupal::messenger()->addError(t('Messlauf abgebrochen — Teilergebnisse bleiben erhalten.'));
    }
  }

}
