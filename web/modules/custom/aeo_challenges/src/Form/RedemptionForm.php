<?php

declare(strict_types=1);

namespace Drupal\aeo_challenges\Form;

use Drupal\aeo_challenges\Exception\CreditRedeemException;
use Drupal\aeo_challenges\Service\CreditServiceInterface;
use Drupal\Core\Entity\ContentEntityForm;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Form\FormStateInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Form handler for TeamRedemption entities.
 */
final class RedemptionForm extends ContentEntityForm {

  /**
   * Felder, aus denen Buchungen entstehen: nur ueber CreditService aenderbar.
   */
  private const LOCKED_ON_EDIT = [
    'user_id',
    'reward_id',
    'credits_cost',
    'status',
    'resolved_at',
  ];

  /**
   * Felder, die beim Anlegen der CreditService bestimmt.
   */
  private const SET_BY_SERVICE = ['credits_cost', 'status', 'resolved_at'];

  /**
   * The credit service.
   */
  protected CreditServiceInterface $creditService;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    $form = parent::create($container);
    $form->creditService = $container->get('aeo_challenges.credit_service');
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function form(array $form, FormStateInterface $form_state): array {
    $form = parent::form($form, $form_state);

    if ($this->getEntity()->isNew()) {
      // Entfernen statt ausblenden: ein verstecktes Pflichtfeld wuerde das
      // Absenden blockieren. Die Werte bestimmt der CreditService.
      foreach (self::SET_BY_SERVICE as $field_name) {
        unset($form[$field_name]);
      }
    }
    else {
      // Nur Anzeige: die Werte sichert copyFormValuesToEntity() serverseitig.
      foreach (self::LOCKED_ON_EDIT as $field_name) {
        if (isset($form[$field_name])) {
          $form[$field_name]['#disabled'] = TRUE;
        }
      }
    }

    $form['tabs'] = [
      '#type' => 'vertical_tabs',
      '#weight' => -100,
    ];

    $form['group_details'] = [
      '#type' => 'details',
      '#title' => $this->t('Redemption Details'),
      '#group' => 'tabs',
      '#weight' => -50,
      '#open' => TRUE,
    ];
    $this->moveFieldInto($form, 'user_id', 'group_details');
    $this->moveFieldInto($form, 'reward_id', 'group_details');
    $this->moveFieldInto($form, 'credits_cost', 'group_details');

    $form['group_settings'] = [
      '#type' => 'details',
      '#title' => $this->t('Settings'),
      '#group' => 'tabs',
      '#weight' => -10,
    ];
    $this->moveFieldInto($form, 'status', 'group_settings');
    $this->moveFieldInto($form, 'admin_note', 'group_settings');
    $this->moveFieldInto($form, 'resolved_at', 'group_settings');

    return $form;
  }

  /**
   * Moves a field widget into a vertical tab group.
   */
  private function moveFieldInto(array &$form, string $field_name, string $group): void {
    if (isset($form[$field_name])) {
      $form[$group][$field_name] = $form[$field_name];
      unset($form[$field_name]);
    }
  }

  /**
   * {@inheritdoc}
   *
   * @param \Drupal\Core\Entity\EntityInterface $entity
   *   Die Einloesung, die die Formularwerte erhaelt.
   * @param array<mixed> $form
   *   Das Formular-Render-Array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   Der Formularzustand.
   */
  protected function copyFormValuesToEntity(EntityInterface $entity, array $form, FormStateInterface $form_state): void {
    parent::copyFormValuesToEntity($entity, $form, $form_state);
    /** @var \Drupal\aeo_challenges\Entity\TeamRedemption $entity */

    if ($entity->isNew()) {
      $reward = $this->entityTypeManager->getStorage('team_reward')
        ->load((int) $entity->get('reward_id')->target_id);
      /** @var \Drupal\aeo_challenges\Entity\TeamReward|null $reward */
      $entity->set('credits_cost', $reward !== NULL ? (int) $reward->get('credits_cost')->value : 0);
      $entity->set('status', 'pending');
      $entity->set('resolved_at', NULL);
      return;
    }

    // Gespeicherten Stand frisch laden: das Formular kann veraltet sein.
    /** @var \Drupal\aeo_challenges\Entity\TeamRedemption $stored */
    $stored = $this->entityTypeManager->getStorage('team_redemption')
      ->loadUnchanged($entity->id());
    foreach (self::LOCKED_ON_EDIT as $field_name) {
      $entity->set($field_name, $stored->get($field_name)->getValue());
    }
  }

  /**
   * {@inheritdoc}
   */
  public function save(array $form, FormStateInterface $form_state): int {
    /** @var \Drupal\aeo_challenges\Entity\TeamRedemption $entity */
    $entity = $this->getEntity();

    if ($entity->isNew()) {
      $note = $entity->get('admin_note')->getValue();
      try {
        // Gleicher Pfad wie beim Teamer: Pruefungen, Einloesung, Abbuchung.
        /** @var \Drupal\aeo_challenges\Entity\TeamRedemption $entity */
        $entity = $this->creditService->redeemCredits(
          (int) $entity->get('user_id')->target_id,
          (int) $entity->get('reward_id')->target_id,
          (int) $entity->get('credits_cost')->value,
        );
      }
      catch (CreditRedeemException $e) {
        $this->messenger()->addError($e->getMessage());
        $form_state->setRebuild();
        return 0;
      }
      catch (\Throwable $e) {
        // Ursache protokolliert bereits der CreditService.
        $this->messenger()->addError($this->t('Die Einlösung ist fehlgeschlagen. Bitte später erneut versuchen.'));
        $form_state->setRebuild();
        return 0;
      }
      // Ab jetzt gilt das Formular der gebuchten Einloesung.
      $this->setEntity($entity);
      if ($note !== []) {
        $entity->set('admin_note', $note)->save();
      }
      $status = SAVED_NEW;
    }
    else {
      $status = parent::save($form, $form_state);
    }

    $this->messenger()->addStatus($this->t('Einlösung #@id wurde gespeichert.', [
      '@id' => $entity->id(),
    ]));

    $form_state->setRedirectUrl($entity->toUrl('collection'));
    return $status;
  }

}
