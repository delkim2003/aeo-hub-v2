<?php

declare(strict_types=1);

namespace Drupal\aeo_gdpr_center\Form;

use Drupal\aeo_gdpr_center\Controller\GdprCenterController;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\ConfirmFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Queue\QueueFactory;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\user\UserInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Bestätigung + Start einer DSGVO-Anfrage (Auskunft/Löschung) als POST.
 *
 * Die mit gdpr_tasks ausgelieferten Action-Links zielen auf eine CSRF-geschützte
 * GET-Route (gdpr_tasks.request) und rendern daher nie. Dieses Formular stellt
 * denselben Flow als sicheren POST-Submit (Form-API-CSRF) bereit, damit
 * Betroffenenrechte (Art. 15/17 DSGVO) über die UI startbar sind.
 */
final class GdprRequestConfirmForm extends ConfirmFormBase {

  /**
   * Datenspeicher für gdpr_task.
   *
   * @var \Drupal\Core\Entity\EntityStorageInterface
   */
  private EntityStorageInterface $taskStorage;

  /**
   * Queue-Fabrik für den SAR-Worker.
   *
   * @var \Drupal\Core\Queue\QueueFactory
   */
  private QueueFactory $queueFactory;

  /**
   * Konstruktor.
   */
  public function __construct(EntityTypeManagerInterface $entityTypeManager, QueueFactory $queueFactory) {
    $this->taskStorage = $entityTypeManager->getStorage('gdpr_task');
    $this->queueFactory = $queueFactory;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('entity_type.manager'),
      $container->get('queue'),
    );
  }

  /**
   * Zugriff: eigene Anfrage ODER Berechtigung 'create gdpr tasks'.
   */
  public static function access(): AccessResultInterface {
    $user = \Drupal::routeMatch()->getParameter('user');
    $account = \Drupal::currentUser();
    if (!$user instanceof UserInterface) {
      return AccessResult::forbidden();
    }
    $allowed = ((string) $account->id() === (string) $user->id()) || $account->hasPermission('create gdpr tasks');
    return AccessResult::allowedIf($allowed)
      ->cachePerUser()
      ->addCacheableDependency($user);
  }

  /**
   * Liefert den Ziel-User aus der Route.
   *
   * @return \Drupal\user\UserInterface
   *   Der User, für den die Anfrage gestellt wird.
   *
   * @throws \InvalidArgumentException
   *   Wenn der Routen-Parameter fehlt.
   */
  private function getTargetUser(): UserInterface {
    $user = $this->getRouteMatch()->getParameter('user');
    if ($user instanceof UserInterface) {
      return $user;
    }
    throw new \InvalidArgumentException('Route parameter "user" fehlt.');
  }

  /**
   * Liefert den Task-Typ (Bundle) aus der Route.
   *
   * @return string
   *   Die gdpr_task_type-Maschine (z. B. 'gdpr_sar').
   */
  private function getTaskType(): string {
    $type = $this->getRouteMatch()->getParameter('gdpr_task_type');
    return is_string($type) ? $type : '';
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'aeo_gdpr_center_request_confirm';
  }

  /**
   * {@inheritdoc}
   */
  public function getQuestion(): TranslatableMarkup {
    if ($this->getTaskType() === 'gdpr_sar') {
      return $this->t('Auskunft nach Art. 15 DSGVO anfordern?');
    }
    return $this->t('Löschung nach Art. 17 DSGVO anfordern?');
  }

  /**
   * {@inheritdoc}
   */
  public function getDescription(): TranslatableMarkup {
    return $this->t('Die Anfrage für @name wird protokolliert und innerhalb von 30 Tagen bearbeitet (Art. 12 Abs. 3 DSGVO).', [
      '@name' => $this->getTargetUser()->getDisplayName(),
    ]);
  }

  /**
   * {@inheritdoc}
   */
  public function getConfirmText(): TranslatableMarkup {
    return $this->t('Anfrage stellen');
  }

  /**
   * {@inheritdoc}
   */
  public function getCancelUrl(): Url {
    return Url::fromRoute('view.gdpr_tasks_my_data_requests.page_1', ['user' => $this->getTargetUser()->id()]);
  }

  /**
   * {@inheritdoc}
   *
   * @param array<array-key, mixed> $form
   *   Das Formular-Array.
   * @param \Drupal\Core\Form\FormStateInterface $form_state
   *   Der aktuelle Formular-Zustand.
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $user = $this->getTargetUser();
    $type = $this->getTaskType();

    // Offene Anfrage derselben Art verhindern, gleiche Liste wie im Cockpit.
    $pending_ids = $this->taskStorage->getQuery()
      ->accessCheck(FALSE)
      ->condition('user_id', $user->id())
      ->condition('type', $type)
      ->condition('status', GdprCenterController::OPEN_STATUSES, 'IN')
      ->execute();
    if (is_array($pending_ids) && count($pending_ids) > 0) {
      $this->messenger()->addWarning($this->t('Für diesen Vorgang existiert bereits eine offene Anfrage.'));
      return;
    }

    $task = $this->taskStorage->create([
      'type' => $type,
      'user_id' => $user->id(),
    ]);
    $task->save();

    if ($type === 'gdpr_sar') {
      $queue = $this->queueFactory->get('gdpr_tasks_process_gdpr_sar');
      $queue->createQueue();
      $queue->createItem($task->id());
    }

    $this->messenger()->addStatus($this->t('Ihre Anfrage wurde erfasst.'));
    $form_state->setRedirectUrl(Url::fromRoute('view.gdpr_tasks_my_data_requests.page_1', ['user' => $user->id()]));
  }

}
