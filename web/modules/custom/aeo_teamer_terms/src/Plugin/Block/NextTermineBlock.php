<?php

declare(strict_types=1);

namespace Drupal\aeo_teamer_terms\Plugin\Block;

use Drupal\aeo_teamer_terms\Entity\TeamerTermin;
use Drupal\Component\Utility\Html;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Access\CsrfTokenGenerator;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Render\Markup;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Block-Plugin „Naechste Teamer-Termine".
 *
 * Zeigt die 5 naechsten Termine ab heute (Titel, Datum, Uhrzeit, Ort, Typ)
 * inkl. Anmelde-Button. Nur angelegt, nicht verdrahtet.
 *
 * @Block(
 *   id = "next_termine_block",
 *   admin_label = @Translation("Naechste Teamer-Termine"),
 *   category = @Translation("Watercraft"),
 * )
 */
final class NextTermineBlock extends BlockBase implements ContainerFactoryPluginInterface {

  /**
   * Constructs a NextTermineBlock.
   */
  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    private readonly CsrfTokenGenerator $csrfToken,
    private readonly DateFormatterInterface $dateFormatter,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('csrf_token'),
      $container->get('date.formatter'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function blockAccess(AccountInterface $account): AccessResultInterface {
    return AccessResult::allowedIfHasPermission($account, 'view teamer terms');
  }

  /**
   * {@inheritdoc}
   */
  public function build(): array {
    $now = date('Y-m-d\TH:i:s', \Drupal::time()->getRequestTime());
    $storage = \Drupal::entityTypeManager()->getStorage('teamer_termin');
    $ids = $storage->getQuery()
      ->accessCheck(TRUE)
      ->condition('datum', $now, '>=')
      ->sort('datum', 'ASC')
      ->range(0, 5)
      ->execute();

    if (empty($ids)) {
      return [
        '#markup' => '<p>' . $this->t('Keine anstehenden Termine.') . '</p>',
        '#cache' => ['tags' => ['teamer_termin:list']],
      ];
    }

    $uid = (int) \Drupal::currentUser()->id();
    $typ_labels = ['meeting' => 'Meeting', 'event' => 'Event', 'deadline' => 'Deadline'];

    $items = [];
    foreach ($storage->loadMultiple($ids) as $termin) {
      if (!$termin instanceof TeamerTermin) {
        continue;
      }
      $datum = (string) ($termin->get('datum')->value ?? '');
      $ort = (string) ($termin->get('ort')->value ?? '');
      $typ = $termin->getTyp() ?? 'meeting';
      $typ_label = $typ_labels[$typ] ?? ucfirst($typ);

      $datum_display = $datum !== '' ? $this->dateFormatter->format(strtotime($datum), 'custom', 'd.m.Y') : '-';
      $uhrzeit = $datum !== '' ? $this->dateFormatter->format(strtotime($datum), 'custom', 'H:i') : '-';

      $anmelde_html = $this->buildAnmeldeButton($termin, $uid);
      $count = $termin->teilnehmerCount();

      $items[] = [
        '#markup' => Markup::create('<div class="next-termin-item">'
          . '<span class="next-termin-typ typ-' . Html::escape($typ) . '">' . Html::escape($typ_label) . '</span>'
          . '<span class="next-termin-title">' . Html::escape($termin->label()) . '</span>'
          . '<span class="next-termin-datum">' . Html::escape($datum_display) . '</span>'
          . '<span class="next-termin-uhrzeit">' . Html::escape($uhrzeit) . ' Uhr</span>'
          . '<span class="next-termin-ort">' . ($ort !== '' ? Html::escape($ort) : '-') . '</span>'
          . $anmelde_html
          . '<span class="next-termin-teilnehmer-count">' . $count . ' Teamer kommen</span>'
          . '</div>'),
      ];
    }

    return [
      '#theme' => 'item_list',
      '#items' => $items,
      '#attributes' => ['class' => ['next-termine-block']],
      '#cache' => [
        'contexts' => ['user'],
        'tags' => ['teamer_termin:list'],
        'max-age' => 3600,
      ],
    ];
  }

  /**
   * Baut den Anmelde-Button fuer einen Termin im Block.
   */
  private function buildAnmeldeButton(TeamerTermin $termin, int $uid): string {
    if ($uid <= 0) {
      return '';
    }

    $is_registered = $termin->hasTeilnehmer($uid);
    $token_value = 'aeo_teamer_terms.anmelden:' . $termin->id();
    $token = $this->csrfToken->get($token_value);
    $url = Url::fromRoute('aeo_teamer_terms.anmelden', [
      'teamer_termin' => $termin->id(),
      'token' => $token,
    ]);
    $action = $url->toString();

    $button_label = $is_registered ? 'Abmelden' : 'Ich komme';
    $active_class = $is_registered ? ' active' : '';

    $html = '<form method="post" action="' . $action . '" class="teamer-termin-anmelden-form">';
    $html .= '<button type="submit" class="teamer-termin-anmelden-button' . $active_class . '">' . $button_label . '</button>';
    $html .= '</form>';
    return $html;
  }

}
