<?php

declare(strict_types=1);

namespace Drupal\aeo_teamer_terms;

use Drupal\aeo_teamer_terms\Entity\TeamerTermin;
use Drupal\Component\Utility\Html;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityListBuilder;

/**
 * List builder for TeamerTermin entities (admin collection view).
 *
 * Hinweis: Diese Klasse ist absichtlich NICHT als `list_builder`-Handler in
 * der Entity-Annotation verdrahtet, da sonst DefaultHtmlRouteProvider eine
 * `entity.teamer_termin.collection`-Route auf demselben Pfad `/teamer/termine`
 * generieren wuerde — diese wuerde mit `aeo_teamer_terms.monatsansicht`
 * kollidieren. Die Monatsansicht (Controller) nimmt diesen Pfad ein. Soll
 * eine echte Admin-Listen-Tabelle ergaenzt werden, bitte auf einen anderen
 * Pfad (z.B. /admin/teamer-termine) legen.
 */
final class TeamerTermineListBuilder extends EntityListBuilder {

  /**
   * {@inheritdoc}
   */
  public function buildHeader(): array {
    return [
      'title' => $this->t('Titel'),
      'datum' => $this->t('Datum'),
      'ende' => $this->t('Ende'),
      'ort' => $this->t('Ort'),
      'typ' => $this->t('Typ'),
      'uid' => $this->t('Autor'),
      'teilnehmer' => $this->t('Teilnehmer'),
      'operations' => $this->t('Aktionen'),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function buildRow(EntityInterface $entity): array {
    if (!$entity instanceof TeamerTermin) {
      return parent::buildRow($entity);
    }

    $datum = $entity->get('datum')->value;
    $ende = $entity->get('ende')->value;
    $ort = $entity->get('ort')->value;
    $typ_value = $entity->get('typ')->value;
    $typ_label = $typ_value ? Html::escape((string) $typ_value) : '';

    $owner = $entity->getOwner();
    $owner_label = $owner ? $owner->label() : '-';

    return [
      'title' => Html::escape((string) $entity->label()),
      'datum' => $datum ? date('d.m.Y H:i', strtotime((string) $datum)) : '-',
      'ende' => $ende ? date('d.m.Y H:i', strtotime((string) $ende)) : '-',
      'ort' => $ort ? Html::escape((string) $ort) : '-',
      'typ' => ['data' => ['#markup' => '<span class="teamer-termin-typ-chip typ-' . $typ_label . '">' . $typ_label . '</span>']],
      'uid' => Html::escape((string) $owner_label),
      'teilnehmer' => (int) $entity->teilnehmerCount(),
      'operations' => ['data' => $this->buildOperations($entity)],
    ];
  }

}
