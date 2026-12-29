<?php

declare(strict_types=1);

namespace Drupal\aeo_analytics\Form;

use Drupal\aeo_analytics\Controller\ChatReportPdfController;
use Drupal\Core\DependencyInjection\ClassResolverInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Datumsbereich-Auswahl fuer den PDF-Business-Report.
 */
final class ChatReportPdfForm extends FormBase {

  /**
   * Konstruktor.
   */
  public function __construct(
    protected ClassResolverInterface $classResolver,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('class_resolver'));
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'aeo_chat_report_pdf_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['from'] = [
      '#type' => 'date',
      '#title' => $this->t('Von'),
      '#default_value' => date('Y-m-d', strtotime('-30 days')),
      '#required' => TRUE,
    ];
    $form['to'] = [
      '#type' => 'date',
      '#title' => $this->t('Bis'),
      '#default_value' => date('Y-m-d'),
      '#required' => TRUE,
    ];
    $form['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('PDF generieren'),
    ];
    $form['hint'] = [
      '#markup' => '<p style="font-size:0.8rem;color:#6b7280;">' . $this->t('Der Live-Bericht im Dashboard bleibt unverändert — hier wird ein eigenes PDF für den gewählten Zeitraum erzeugt (max. 90 Tage).') . '</p>',
    ];
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $from = (string) $form_state->getValue('from');
    $to = (string) $form_state->getValue('to');
    if ($from !== '' && $to !== '') {
      $start = strtotime($from . ' 00:00:00');
      $end = strtotime($to . ' 23:59:59');
      if ($start !== FALSE && $end !== FALSE && $end < $start) {
        $form_state->setErrorByName('to', $this->t('„Bis" muss nach „Von" liegen.'));
      }
      if ($start !== FALSE && $end !== FALSE && ($end - $start) > 90 * 86400) {
        $form_state->setErrorByName('to', $this->t('Zeitraum zu groß — maximal 90 Tage.'));
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    // PDF direkt als Antwort auf den POST, das Form-Token schuetzt vor CSRF.
    $controller = $this->classResolver->getInstanceFromDefinition(ChatReportPdfController::class);
    $form_state->setResponse($controller->generate(
      (string) $form_state->getValue('from'),
      (string) $form_state->getValue('to'),
    ));
  }

}
