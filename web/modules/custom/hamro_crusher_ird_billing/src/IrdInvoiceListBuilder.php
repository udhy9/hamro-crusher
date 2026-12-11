<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_ird_billing;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityListBuilder;
use Drupal\Core\Url;

/**
 * Lists IRD tax invoices.
 */
final class IrdInvoiceListBuilder extends EntityListBuilder {

  /**
   * {@inheritdoc}
   */
  public function buildHeader(): array {
    return [
      'invoice_number' => $this->t('Invoice'),
      'fiscal_year' => $this->t('FY'),
      'total_amount' => $this->t('Total NPR'),
      'status' => $this->t('Status'),
      'print_label' => $this->t('Print'),
      'cbms_sync_status' => $this->t('CBMS'),
    ] + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   */
  public function buildRow(EntityInterface $entity): array {
    /** @var \Drupal\hamro_crusher_ird_billing\Entity\IrdInvoiceInterface $entity */
    return [
      'invoice_number' => $entity->toLink(),
      'fiscal_year' => $entity->get('fiscal_year')->value,
      'total_amount' => ['data' => $entity->get('total_amount')->value, 'class' => ['ac-numeric']],
      'status' => $entity->get('status')->value,
      'print_label' => $entity->get('print_label')->value,
      'cbms_sync_status' => $entity->get('cbms_sync_status')->value,
    ] + parent::buildRow($entity);
  }

  /**
   * {@inheritdoc}
   */
  public function getDefaultOperations(EntityInterface $entity): array {
    $ops = parent::getDefaultOperations($entity);
    unset($ops['delete']);
    if ($entity->get('status')->value === 'finalized') {
      unset($ops['edit']);
      $ops['reprint'] = [
        'title' => $this->t('Reprint'),
        'weight' => 10,
        'url' => Url::fromRoute('entity.ird_invoice.reprint', ['ird_invoice' => $entity->id()]),
      ];
    }
    return $ops;
  }

}
