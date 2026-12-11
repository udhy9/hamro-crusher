<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_ird_billing\EventSubscriber;

use Drupal\Core\Entity\EntityInterface;
use Drupal\hamro_crusher_ird_billing\Entity\IrdAuditLogInterface;
use Drupal\hamro_crusher_ird_billing\Entity\IrdInvoiceInterface;
use Drupal\hamro_crusher_ird_billing\Service\AuditLogger;

/**
 * Hard stop for DELETE/UPDATE on immutable ledger rows.
 *
 * Invoked from entity hooks in hamro_crusher_ird_billing.module.
 */
final class ImmutableLedgerSubscriber {

  /**
   * Request-local flag allowing InvoiceEngine print/void field updates.
   */
  private bool $engineBypass = FALSE;

  public function __construct(
    private readonly AuditLogger $auditLogger,
  ) {}

  public function allowEngineMutation(): void {
    $this->engineBypass = TRUE;
  }

  public function clearEngineMutation(): void {
    $this->engineBypass = FALSE;
  }

  public function assertWritable(EntityInterface $entity, string $op): void {
    if ($entity instanceof IrdAuditLogInterface && in_array($op, ['update', 'delete'], TRUE)) {
      throw new \Drupal\Core\Entity\EntityStorageException('IRD audit log is append-only.');
    }

    if ($entity instanceof IrdInvoiceInterface) {
      if ($op === 'delete') {
        $this->auditLogger->log(
          'invoice_delete_blocked',
          'ird_invoice',
          (string) $entity->id(),
          'Blocked DELETE on invoice ' . $entity->label(),
        );
        throw new \Drupal\Core\Entity\EntityStorageException('IRD invoices cannot be deleted. Issue a Credit/Debit note.');
      }
      if ($op === 'update' && $entity->isImmutable() && !$this->engineBypass) {
        // Detect original status if available.
        $original = $entity->original ?? NULL;
        if ($original instanceof IrdInvoiceInterface && $original->isImmutable()) {
          throw new \Drupal\Core\Entity\EntityStorageException('Finalized IRD invoices are immutable. Use Credit/Debit notes.');
        }
      }
    }
  }

}
