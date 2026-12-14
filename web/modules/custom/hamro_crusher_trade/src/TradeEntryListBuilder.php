<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_trade;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityListBuilder;

final class TradeEntryListBuilder extends EntityListBuilder {

  public function buildHeader(): array {
    $header['title'] = $this->t('Entry');
    $header['kind'] = $this->t('Kind');
    $header['total'] = $this->t('Total');
    $header['status'] = $this->t('Status');
    return $header + parent::buildHeader();
  }

  public function buildRow(EntityInterface $entity): array {
    $row['title'] = $entity->label();
    $row['kind'] = $entity->get('entry_kind')->value;
    $row['total'] = $entity->get('total_npr')->value;
    $row['status'] = $entity->get('payment_status')->value;
    return $row + parent::buildRow($entity);
  }

}
