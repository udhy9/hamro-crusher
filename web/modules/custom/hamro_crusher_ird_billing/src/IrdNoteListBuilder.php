<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_ird_billing;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityListBuilder;
use Drupal\hamro_crusher_ird_billing\Entity\IrdNote;

/**
 * Lists credit/debit notes.
 */
final class IrdNoteListBuilder extends EntityListBuilder {

  /**
   * {@inheritdoc}
   */
  public function buildHeader(): array {
    return [
      'note_number' => $this->t('Note'),
      'note_type' => $this->t('Type'),
      'amount' => $this->t('Amount'),
      'status' => $this->t('Status'),
    ] + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   */
  public function buildRow(EntityInterface $entity): array {
    /** @var \Drupal\hamro_crusher_ird_billing\Entity\IrdNoteInterface $entity */
    $type = $entity->get('note_type')->value;
    return [
      'note_number' => $entity->toLink(),
      'note_type' => IrdNote::TYPES[$type] ?? $type,
      'amount' => ['data' => $entity->get('amount')->value, 'class' => ['ac-numeric']],
      'status' => $entity->get('status')->value,
    ] + parent::buildRow($entity);
  }

}
