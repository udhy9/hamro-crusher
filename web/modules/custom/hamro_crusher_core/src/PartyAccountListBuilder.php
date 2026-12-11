<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_core;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityListBuilder;
use Drupal\hamro_crusher_core\Entity\PartyAccount;

/**
 * Lists party account entities.
 */
final class PartyAccountListBuilder extends EntityListBuilder {

  /**
   * {@inheritdoc}
   */
  public function buildHeader(): array {
    $header['name'] = $this->t('Party');
    $header['party_type'] = $this->t('Type');
    $header['pan_vat_no'] = $this->t('PAN/VAT');
    $header['credit_limit_npr'] = $this->t('Credit limit (NPR)');
    return $header + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   */
  public function buildRow(EntityInterface $entity): array {
    /** @var \Drupal\hamro_crusher_core\Entity\PartyAccountInterface $entity */
    $type = $entity->get('party_type')->value;
    $row['name'] = $entity->toLink();
    $row['party_type'] = PartyAccount::PARTY_TYPES[$type] ?? $type;
    $row['pan_vat_no'] = $entity->get('pan_vat_no')->value;
    $row['credit_limit_npr'] = [
      'data' => $entity->get('credit_limit_npr')->value,
      'class' => ['ac-numeric'],
    ];
    return $row + parent::buildRow($entity);
  }

}
