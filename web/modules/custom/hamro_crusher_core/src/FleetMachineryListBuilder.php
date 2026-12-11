<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_core;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityListBuilder;
use Drupal\hamro_crusher_core\Entity\FleetMachinery;

/**
 * Lists fleet machinery entities.
 */
final class FleetMachineryListBuilder extends EntityListBuilder {

  /**
   * {@inheritdoc}
   */
  public function buildHeader(): array {
    $header['name'] = $this->t('Machine');
    $header['machine_type'] = $this->t('Type');
    $header['license_plate'] = $this->t('License plate');
    $header['tare_weight'] = $this->t('Tare (kg)');
    $header['benchmark_liters_hr'] = $this->t('L/hr');
    return $header + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   */
  public function buildRow(EntityInterface $entity): array {
    /** @var \Drupal\hamro_crusher_core\Entity\FleetMachineryInterface $entity */
    $type = $entity->get('machine_type')->value;
    $row['name'] = $entity->toLink();
    $row['machine_type'] = FleetMachinery::MACHINE_TYPES[$type] ?? $type;
    $row['license_plate'] = $entity->get('license_plate')->value;
    $row['tare_weight'] = [
      'data' => $entity->get('tare_weight')->value,
      'class' => ['ac-numeric'],
    ];
    $row['benchmark_liters_hr'] = [
      'data' => $entity->get('benchmark_liters_hr')->value,
      'class' => ['ac-numeric'],
    ];
    return $row + parent::buildRow($entity);
  }

}
