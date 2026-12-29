<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Form;

use Drupal\aeo_challenges\Exception\CreditRedeemException;
use Drupal\aeo_challenges\Service\CreditServiceInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Component\Utility\Xss;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Reward redeem form.
 */
final class RewardRedeemForm extends FormBase {

  public function __construct(
    private EntityTypeManagerInterface $entityTypeManager,
    private CreditServiceInterface $creditService,
  ) {
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('entity_type.manager'),
      $container->get('aeo_challenges.credit_service'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'aeo_reward_redeem';
  }

  /**
   * Re-initializes DI properties from the container after unserialization.
   */
  public function __wakeup(): void {
    $c = \Drupal::getContainer();
    $this->entityTypeManager = $c->get('entity_type.manager');
    $this->creditService = $c->get('aeo_challenges.credit_service');
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $account = $this->currentUser();
    $userId = (int) $account->id();
    $balance = $this->creditService->getBalance($userId);

    $rewardStorage = $this->entityTypeManager->getStorage('team_reward');
    // Nur einloesbare Praemien zeigen, gleiche Regel wie beim Buchen.
    $rewards = array_filter(
      $rewardStorage->loadMultiple(),
      $this->creditService->isRewardAvailable(...),
    );

    $rows = [];
    foreach ($rewards as $reward) {
      /** @var \Drupal\aeo_challenges\Entity\TeamReward $reward */
      $cost = (int) ($reward->get('credits_cost')->value ?? 0);
      $rows[] = [
        ['data' => $reward->label(), 'data-label' => (string) $this->t('Belohnung')],
        ['data' => [
          '#markup' => Xss::filter(
            (string) ($reward->get('description')->value ?? '')
          ),
        ], 'data-label' => (string) $this->t('Beschreibung')],
        ['data' => $cost, 'data-label' => (string) $this->t('Kosten')],
      ];
    }

    $form['rewards'] = [
      '#theme' => 'table',
      '#attributes' => ['class' => ['redeem-table']],
      '#header' => [
        $this->t('Belohnung'),
        $this->t('Beschreibung'),
        $this->t('Kosten'),
      ],
      '#rows' => $rows,
      '#empty' => $this->t('Keine Belohnungen verfügbar.'),
    ];

    $form['actions']['#type'] = 'actions';

    foreach ($rewards as $reward) {
      /** @var \Drupal\aeo_challenges\Entity\TeamReward $reward */
      $cost = (int) ($reward->get('credits_cost')->value ?? 0);
      $missing = $cost - $balance;

      $button = [
        '#type' => 'submit',
        // Eindeutiger Name je Praemie, sonst trifft ein Klick die falsche.
        '#name' => 'redeem_' . $reward->id(),
        // Sichtbares Label = Reward-Name (WAITING 260: vorher Reward-ID "2"/"3").
        '#value' => $this->t('@name einlösen', ['@name' => $reward->label()]),
        // ID decoupled als Custom-Property (wird via Triggering-Element gelesen).
        '#reward_id' => $reward->id(),
        '#prefix' => '<div class="reward-row">' . $cost . ' Credits ',
        '#suffix' => '</div>',
      ];

      if ($missing > 0) {
        $button['#disabled'] = TRUE;
        $button['#description'] = $this->t('Dir fehlen @n Credits.', ['@n' => $missing]);
        $button['#description_display'] = 'after';
        $button['#theme_wrappers'] = ['input__submit', 'form_element'];
      }

      $form['actions']['redeem_' . $reward->id()] = $button;
    }

    $form['#attributes']['class'][] = 'reward-redeem-form';

    return $form;
  }

  /**
   * {@inheritdoc}
   *
   * @param array<mixed> $form
   *   Das Formular-Render-Array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   Der Formularzustand.
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    // Passt kein Button-Name, nimmt Drupal den ersten Button. Ein Klick aus
    // einem veralteten Tab darf deshalb nichts ausloesen.
    $trigger = $form_state->getTriggeringElement();
    $input = $form_state->getUserInput();
    $name = (string) ($trigger['#name'] ?? '');
    if ($name === '' || !isset($input[$name]) || $input[$name] !== (string) $trigger['#value']) {
      $form_state->setErrorByName('', $this->t('Seite veraltet, bitte neu laden.'));
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $account = $this->currentUser();
    $userId = (int) $account->id();
    // Reward-ID aus dem geklickten Button (Custom-Property), nicht aus #value.
    $trigger = $form_state->getTriggeringElement() ?? [];
    $rewardId = (int) ($trigger['#reward_id'] ?? 0);

    if ($rewardId <= 0) {
      return;
    }

    $rewardStorage = $this->entityTypeManager->getStorage('team_reward');
    /** @var \Drupal\aeo_challenges\Entity\TeamReward|null $reward */
    $reward = $rewardStorage->load($rewardId);
    $cost = $reward ? (int) ($reward->get('credits_cost')->value ?? 0) : 0;

    try {
      $redemption = $this->creditService->redeemCredits($userId, $rewardId, $cost);
      $this->messenger()->addStatus($this->t('Anfrage gesendet! Deine Einlösung #%id wird vom Admin geprüft.', [
        '%id' => $redemption->id(),
      ]));
    }
    catch (CreditRedeemException $e) {
      $this->messenger()->addError($e->getMessage());
    }
    catch (\Throwable $e) {
      \Drupal::service('logger.channel.aeo_challenges')->error('Credit redeem fehlgeschlagen: @msg', ['@msg' => $e->getMessage()]);
      $this->messenger()->addError($this->t('Die Einloesung ist fehlgeschlagen. Bitte spaeter erneut versuchen.'));
    }

    $form_state->setRedirect('aeo_challenges.teamer_redeem');
  }

}
