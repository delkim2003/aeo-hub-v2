<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Form;

use Drupal\aeo_challenges\Service\CreditServiceInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Rejection form for redemptions.
 */
final class RedemptionRejectForm extends FormBase {

  public function __construct(
    private CreditServiceInterface $creditService,
    private LoggerInterface $logger,
  ) {
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('aeo_challenges.credit_service'),
      $container->get('logger.channel.aeo_challenges'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'redemption_reject_form';
  }

  /**
   * Re-initializes DI properties from the container after unserialization.
   */
  public function __wakeup(): void {
    $c = \Drupal::getContainer();
    $this->creditService = $c->get('aeo_challenges.credit_service');
    $this->logger = $c->get('logger.channel.aeo_challenges');
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?int $redemption_id = NULL): array {
    $form['redemption_id'] = [
      '#type' => 'value',
      '#value' => $redemption_id,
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
      '#url' => Url::fromRoute('aeo_challenges.admin_redemptions'),
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $redemptionId = (int) $form_state->getValue('redemption_id');
    if ($redemptionId <= 0) {
      $this->messenger()->addError($this->t('Redemption-ID fehlt.'));
      $form_state->setRedirect('aeo_challenges.admin_redemptions');
      return;
    }

    $reason = (string) $form_state->getValue('reason', '');

    try {
      $this->creditService->rejectRedemption($redemptionId, $reason);
      $this->messenger()->addStatus($this->t('Redemption #%id wurde abgelehnt und Credits zurückgebucht.', ['%id' => $redemptionId]));
    }
    catch (\Throwable $e) {
      $this->logger->error('Redemption reject fehlgeschlagen: @msg', ['@msg' => $e->getMessage()]);
      $this->messenger()->addError($this->t('Der Vorgang ist fehlgeschlagen. Bitte erneut versuchen oder den Administrator kontaktieren.'));
    }

    $form_state->setRedirect('aeo_challenges.admin_redemptions');
  }

}
