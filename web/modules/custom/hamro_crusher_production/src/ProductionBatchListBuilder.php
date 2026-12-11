<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_production;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityListBuilder;

/**
 * Lists production batches.
 */
final class ProductionBatchListBuilder extends EntityListBuilder {

  /**
   * {@inheritdoc}
   */
  public function buildHeader(): array {
    return [
      'batch_no' => $this->t('Batch'),
      'input_boulder_mt' => $this->t('Input MT'),
      'total_output_mt' => $this->t('Output MT'),
      'yield_percent' => $this->t('Yield %'),
      'unit_cost_npr_per_mt' => $this->t('NPR/MT'),
      'status' => $this->t('Status'),
    ] + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   */
  public function buildRow(EntityInterface $entity): array {
    /** @var \Drupal\hamro_crusher_production\Entity\ProductionBatchInterface $entity */
    return [
      'batch_no' => $entity->toLink(),
      'input_boulder_mt' => ['data' => $entity->get('input_boulder_mt')->value, 'class' => ['ac-numeric']],
      'total_output_mt' => ['data' => $entity->get('total_output_mt')->value, 'class' => ['ac-numeric']],
      'yield_percent' => ['data' => $entity->get('yield_percent')->value, 'class' => ['ac-numeric']],
      'unit_cost_npr_per_mt' => ['data' => $entity->get('unit_cost_npr_per_mt')->value, 'class' => ['ac-numeric']],
      'status' => $entity->get('status')->value,
    ] + parent::buildRow($entity);
  }

}
