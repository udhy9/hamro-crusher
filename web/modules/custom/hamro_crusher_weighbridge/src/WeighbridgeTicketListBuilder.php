<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_weighbridge;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityListBuilder;
use Drupal\hamro_crusher_weighbridge\Entity\WeighbridgeTicket;

/**
 * Lists weighbridge tickets.
 */
final class WeighbridgeTicketListBuilder extends EntityListBuilder {

  /**
   * {@inheritdoc}
   */
  public function buildHeader(): array {
    return [
      'ticket_no' => $this->t('Ticket'),
      'direction' => $this->t('Direction'),
      'net_kg' => $this->t('Net kg'),
      'net_cft' => $this->t('Net CFT'),
      'royalty_slip_no' => $this->t('Royalty slip'),
      'status' => $this->t('Status'),
    ] + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   */
  public function buildRow(EntityInterface $entity): array {
    /** @var \Drupal\hamro_crusher_weighbridge\Entity\WeighbridgeTicketInterface $entity */
    $dir = $entity->get('direction')->value;
    return [
      'ticket_no' => $entity->toLink(),
      'direction' => WeighbridgeTicket::DIRECTIONS[$dir] ?? $dir,
      'net_kg' => ['data' => $entity->get('net_kg')->value, 'class' => ['ac-numeric']],
      'net_cft' => ['data' => $entity->get('net_cft')->value, 'class' => ['ac-numeric']],
      'royalty_slip_no' => $entity->get('royalty_slip_no')->value,
      'status' => $entity->get('status')->value,
    ] + parent::buildRow($entity);
  }

}
