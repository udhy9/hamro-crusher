<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_core;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityListBuilder;
use Drupal\hamro_crusher_core\Entity\MaterialItem;

/**
 * Lists material item entities.
 */
final class MaterialItemListBuilder extends EntityListBuilder {

  /**
   * {@inheritdoc}
   */
  public function buildHeader(): array {
    $header['name'] = $this->t('Material');
    $header['material_type'] = $this->t('Type');
    $header['kg_per_cft'] = $this->t('kg/CFT');
    $header['live_stock_kg'] = $this->t('Stock (kg)');
    $header['live_stock_cft'] = $this->t('Stock (CFT)');
    return $header + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   */
  public function buildRow(EntityInterface $entity): array {
    /** @var \Drupal\hamro_crusher_core\Entity\MaterialItemInterface $entity */
    $type = $entity->get('material_type')->value;
    $row['name'] = $entity->toLink();
    $row['material_type'] = MaterialItem::CATALOG[$type] ?? $type;
    $row['kg_per_cft'] = [
      'data' => $entity->get('kg_per_cft')->value,
      'class' => ['ac-numeric'],
    ];
    $row['live_stock_kg'] = [
      'data' => $entity->get('live_stock_kg')->value,
      'class' => ['ac-numeric'],
    ];
    $row['live_stock_cft'] = [
      'data' => $entity->get('live_stock_cft')->value,
      'class' => ['ac-numeric'],
    ];
    return $row + parent::buildRow($entity);
  }

}
