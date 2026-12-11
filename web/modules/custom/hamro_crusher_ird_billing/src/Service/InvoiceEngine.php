<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_ird_billing\Service;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\hamro_crusher_core\Service\NepaliDateConverter;
use Drupal\hamro_crusher_ird_billing\Entity\IrdInvoice;
use Drupal\hamro_crusher_ird_billing\Entity\IrdInvoiceInterface;
use Drupal\hamro_crusher_ird_billing\EventSubscriber\ImmutableLedgerSubscriber;

/**
 * Annex-5/6 invoice engine — finalize, QR, print labels, VAT.
 */
final class InvoiceEngine {

  public const VAT_RATE = 0.13;

  public function __construct(
    private readonly InvoiceNumberer $numberer,
    private readonly AuditLogger $auditLogger,
    private readonly NepaliDateConverter $dates,
    private readonly AccountProxyInterface $currentUser,
    private readonly TimeInterface $time,
    private readonly ImmutableLedgerSubscriber $ledgerGuard,
  ) {}

  /**
   * Compute VAT/total from taxable amount.
   */
  public function computeTax(IrdInvoiceInterface $invoice): void {
    $taxable = (float) ($invoice->get('taxable_amount')->value ?? 0);
    $vat = round($taxable * self::VAT_RATE, 2);
    $invoice->set('vat_amount', (string) $vat);
    $invoice->set('total_amount', (string) round($taxable + $vat, 2));
  }

  /**
   * Fill dual dates from AD invoice date.
   */
  public function syncDualDates(IrdInvoiceInterface $invoice): void {
    $raw = $invoice->get('invoice_date_ad')->value;
    if (!$raw) {
      return;
    }
    $ad = new \DateTimeImmutable(substr($raw, 0, 10), new \DateTimeZone('Asia/Kathmandu'));
    $dual = $this->dates->dualFromAd($ad);
    $invoice->set('invoice_date_bs', $dual['bs']['formatted']);
    $invoice->set('fiscal_year', $dual['fiscal_year']);
  }

  /**
   * Finalize draft → immutable tax invoice with gapless number + QR.
   */
  public function finalize(IrdInvoiceInterface $invoice): void {
    if ($invoice->get('status')->value !== IrdInvoice::STATUS_DRAFT) {
      throw new \LogicException('Only draft invoices can be finalized.');
    }
    $this->syncDualDates($invoice);
    $this->computeTax($invoice);

    $raw = $invoice->get('invoice_date_ad')->value;
    $ad = new \DateTimeImmutable(substr((string) $raw, 0, 10), new \DateTimeZone('Asia/Kathmandu'));
    if ($invoice->get('invoice_number')->isEmpty()) {
      $alloc = $this->numberer->allocate($ad);
      $invoice->set('invoice_number', $alloc['number']);
      $invoice->set('fiscal_year', $alloc['fiscal_year']);
    }

    $invoice->set('qr_payload', $this->buildQrPayload($invoice));
    $invoice->set('status', IrdInvoice::STATUS_FINALIZED);
    $invoice->set('print_count', 0);
    $invoice->set('print_label', 'TAX INVOICE');
    $invoice->set('cbms_sync_status', 'queued');
    $this->ledgerGuard->allowEngineMutation();
    try {
      $invoice->save();
    }
    finally {
      $this->ledgerGuard->clearEngineMutation();
    }

    $this->auditLogger->log(
      'invoice_create',
      'ird_invoice',
      (string) $invoice->id(),
      sprintf('Finalized %s total=%s by uid=%s', $invoice->label(), $invoice->get('total_amount')->value, $this->currentUser->id()),
      ['invoice_number' => $invoice->label(), 'fy' => $invoice->get('fiscal_year')->value],
    );
  }

  /**
   * Record a print / reprint; first print stays TAX INVOICE.
   */
  public function recordPrint(IrdInvoiceInterface $invoice): string {
    if ($invoice->get('status')->value !== IrdInvoice::STATUS_FINALIZED) {
      throw new \LogicException('Only finalized invoices can be printed.');
    }
    $count = (int) $invoice->get('print_count')->value;
    $count++;
    $invoice->set('print_count', $count);
    if ($count === 1) {
      $label = 'TAX INVOICE';
    }
    else {
      $label = sprintf('COPY OF ORIGINAL (Reprint #%d)', $count - 1);
    }
    $invoice->set('print_label', $label);
    $this->ledgerGuard->allowEngineMutation();
    try {
      $invoice->save();
    }
    finally {
      $this->ledgerGuard->clearEngineMutation();
    }

    $this->auditLogger->log(
      $count === 1 ? 'invoice_print' : 'invoice_reprint',
      'ird_invoice',
      (string) $invoice->id(),
      sprintf('%s for %s (print_count=%d)', $label, $invoice->label(), $count),
      ['print_count' => $count, 'label' => $label],
    );
    return $label;
  }

  /**
   * Mark void only after a credit/debit note path (caller enforces).
   */
  public function markVoid(IrdInvoiceInterface $invoice, string $reason): void {
    $invoice->set('status', IrdInvoice::STATUS_VOID);
    $this->ledgerGuard->allowEngineMutation();
    try {
      $invoice->save();
    }
    finally {
      $this->ledgerGuard->clearEngineMutation();
    }
    $this->auditLogger->log(
      'invoice_void',
      'ird_invoice',
      (string) $invoice->id(),
      sprintf('Voided %s: %s', $invoice->label(), $reason),
      ['reason' => $reason],
    );
  }

  private function buildQrPayload(IrdInvoiceInterface $invoice): string {
    $payload = [
      'v' => 1,
      'type' => 'tax_invoice',
      'invoice' => $invoice->get('invoice_number')->value,
      'fy' => $invoice->get('fiscal_year')->value,
      'bs' => $invoice->get('invoice_date_bs')->value,
      'ad' => substr((string) $invoice->get('invoice_date_ad')->value, 0, 10),
      'total' => $invoice->get('total_amount')->value,
      'vat' => $invoice->get('vat_amount')->value,
      'seller_pan' => '',
      'buyer' => $invoice->get('party')->target_id,
      'uuid' => $invoice->uuid(),
      'ts' => $this->time->getRequestTime(),
    ];
    return json_encode($payload, JSON_THROW_ON_ERROR);
  }

}
