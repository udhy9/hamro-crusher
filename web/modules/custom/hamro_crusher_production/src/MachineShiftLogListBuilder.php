<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_production;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityListBuilder;

/**
 * Lists machine shift logs.
 */
final class MachineShiftLogListBuilder extends EntityListBuilder {

  /**
   * {@inheritdoc}
   */
  public function buildHeader(): array {
    return [
      'shift_label' => $this->t('Shift'),
      'operator_name' => $this->t('Operator'),
      'hours_run' => $this->t('Hours'),
      'actual_burn_l' => $this->t('Actual L'),
      'expected_burn_l' => $this->t('Expected L'),
      'burn_variance_alert' => $this->t('Alert'),
    ] + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   */
  public function buildRow(EntityInterface $entity): array {
    /** @var \Drupal\hamro_crusher_production\Entity\MachineShiftLogInterface $entity */
    $alert = (bool) $entity->get('burn_variance_alert')->value;
    return [
      'shift_label' => $entity->toLink(),
      'operator_name' => $entity->get('operator_name')->value,
      'hours_run' => ['data' => $entity->get('hours_run')->value, 'class' => ['ac-numeric']],
      'actual_burn_l' => ['data' => $entity->get('actual_burn_l')->value, 'class' => ['ac-numeric']],
      'expected_burn_l' => ['data' => $entity->get('expected_burn_l')->value, 'class' => ['ac-numeric']],
      'burn_variance_alert' => $alert ? $this->t('⚠ Variance') : $this->t('OK'),
    ] + parent::buildRow($entity);
  }

}
