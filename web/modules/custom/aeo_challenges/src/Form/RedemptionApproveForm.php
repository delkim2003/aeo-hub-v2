<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Form;

use Drupal\aeo_challenges\Service\CreditServiceInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Approval form for redemptions.
 */
final class RedemptionApproveForm extends FormBase {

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
    return 'redemption_approve_form';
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

    $form['actions'] = [
      '#type' => 'actions',
    ];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Bestätigen (SLA 2 Werktage)'),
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

    try {
      $this->creditService->approveRedemption($redemptionId);
      $this->messenger()->addStatus($this->t('Redemption #%id wurde bestätigt (SLA 2 Werktage).', ['%id' => $redemptionId]));
    }
    catch (\Throwable $e) {
      $this->logger->error('Redemption approve fehlgeschlagen: @msg', ['@msg' => $e->getMessage()]);
      $this->messenger()->addError($this->t('Der Vorgang ist fehlgeschlagen. Bitte erneut versuchen oder den Administrator kontaktieren.'));
    }

    $form_state->setRedirect('aeo_challenges.admin_redemptions');
  }

}
