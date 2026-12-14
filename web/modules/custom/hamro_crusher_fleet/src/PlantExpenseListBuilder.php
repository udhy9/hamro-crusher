<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_fleet;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityListBuilder;

final class PlantExpenseListBuilder extends EntityListBuilder {

  public function buildHeader(): array {
    return [
      'title' => $this->t('Entry'),
      'kind' => $this->t('Kind'),
      'amount' => $this->t('Amount'),
    ] + parent::buildHeader();
  }

  public function buildRow(EntityInterface $entity): array {
    return [
      'title' => $entity->label(),
      'kind' => $entity->get('expense_kind')->value,
      'amount' => $entity->get('amount_npr')->value,
    ] + parent::buildRow($entity);
  }

}
