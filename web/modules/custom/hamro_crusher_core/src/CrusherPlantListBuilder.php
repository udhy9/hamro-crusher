<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_core;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityListBuilder;

/**
 * Lists crusher plant entities.
 */
final class CrusherPlantListBuilder extends EntityListBuilder {

  /**
   * {@inheritdoc}
   */
  public function buildHeader(): array {
    $header['name'] = $this->t('Plant');
    $header['district'] = $this->t('District');
    $header['palika'] = $this->t('Palika');
    $header['pan_vat_no'] = $this->t('PAN/VAT');
    $header['default_cft_density'] = $this->t('CFT density');
    return $header + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   */
  public function buildRow(EntityInterface $entity): array {
    /** @var \Drupal\hamro_crusher_core\Entity\CrusherPlantInterface $entity */
    $row['name'] = $entity->toLink();
    $row['district'] = $entity->get('district')->value;
    $row['palika'] = $entity->get('palika')->value;
    $row['pan_vat_no'] = $entity->get('pan_vat_no')->value;
    $row['default_cft_density'] = [
      'data' => $entity->get('default_cft_density')->value,
      'class' => ['ac-numeric'],
    ];
    return $row + parent::buildRow($entity);
  }

}
