<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_ird_billing;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityListBuilder;

/**
 * Lists append-only audit entries.
 */
final class IrdAuditLogListBuilder extends EntityListBuilder {

  /**
   * {@inheritdoc}
   */
  public function buildHeader(): array {
    return [
      'id' => $this->t('ID'),
      'action' => $this->t('Action'),
      'message' => $this->t('Message'),
      'bs_datetime' => $this->t('BS'),
      'created' => $this->t('AD'),
    ] + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   */
  public function buildRow(EntityInterface $entity): array {
    /** @var \Drupal\hamro_crusher_ird_billing\Entity\IrdAuditLogInterface $entity */
    return [
      'id' => $entity->id(),
      'action' => $entity->get('action')->value,
      'message' => $entity->get('message')->value,
      'bs_datetime' => $entity->get('bs_datetime')->value,
      'created' => $entity->get('created')->value,
    ] + parent::buildRow($entity);
  }

  /**
   * {@inheritdoc}
   */
  public function getDefaultOperations(EntityInterface $entity): array {
    return [];
  }

}
