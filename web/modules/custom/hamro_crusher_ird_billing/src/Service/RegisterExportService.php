<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_ird_billing\Service;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\hamro_crusher_core\Service\NepaliDateConverter;

/**
 * IRD Sales/Purchase Register + Audit Trail export stubs (CSV/PDF shapes).
 */
final class RegisterExportService {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly NepaliDateConverter $dates,
  ) {}

  /**
   * Sales register CSV rows (Annex-style column stub).
   *
   * @return array{headers: list<string>, rows: list<list<string>>, format: string}
   */
  public function salesRegisterCsv(?string $fiscalYear = NULL): array {
    $headers = [
      'Invoice No', 'FY', 'AD Date', 'BS Date', 'Buyer', 'Taxable', 'VAT', 'Total', 'CBMS Status',
    ];
    $query = $this->entityTypeManager->getStorage('ird_invoice')->getQuery()
      ->accessCheck(TRUE)
      ->condition('status', 'finalized')
      ->sort('invoice_number', 'ASC');
    if ($fiscalYear) {
      $query->condition('fiscal_year', $fiscalYear);
    }
    $ids = $query->execute();
    $rows = [];
    foreach ($this->entityTypeManager->getStorage('ird_invoice')->loadMultiple($ids) as $inv) {
      $rows[] = [
        (string) $inv->get('invoice_number')->value,
        (string) $inv->get('fiscal_year')->value,
        substr((string) $inv->get('invoice_date_ad')->value, 0, 10),
        (string) $inv->get('invoice_date_bs')->value,
        (string) $inv->get('party')->target_id,
        (string) $inv->get('taxable_amount')->value,
        (string) $inv->get('vat_amount')->value,
        (string) $inv->get('total_amount')->value,
        (string) $inv->get('cbms_sync_status')->value,
      ];
    }
    return ['headers' => $headers, 'rows' => $rows, 'format' => 'csv'];
  }

  /**
   * Purchase register stub (Phase 2 shape only — filled when purchase invoices land).
   *
   * @return array{headers: list<string>, rows: list<list<string>>, format: string}
   */
  public function purchaseRegisterCsv(?string $fiscalYear = NULL): array {
    return [
      'headers' => [
        'Bill No', 'FY', 'AD Date', 'BS Date', 'Supplier', 'Taxable', 'VAT', 'Total',
      ],
      'rows' => [],
      'format' => 'csv',
      'note' => 'Purchase register stub — wire supplier bills in a later increment.',
      'fiscal_year' => $fiscalYear ?? $this->dates->now()['fiscal_year'],
    ];
  }

  /**
   * Audit trail export stub.
   *
   * @return array{headers: list<string>, rows: list<list<string>>, format: string}
   */
  public function auditTrailCsv(): array {
    $headers = ['ID', 'Action', 'Message', 'Entity', 'Entity ID', 'BS Datetime', 'AD Created'];
    $ids = $this->entityTypeManager->getStorage('ird_audit_log')->getQuery()
      ->accessCheck(TRUE)
      ->sort('created', 'DESC')
      ->range(0, 5000)
      ->execute();
    $rows = [];
    foreach ($this->entityTypeManager->getStorage('ird_audit_log')->loadMultiple($ids) as $log) {
      $rows[] = [
        (string) $log->id(),
        (string) $log->get('action')->value,
        (string) $log->get('message')->value,
        (string) $log->get('entity_type_ref')->value,
        (string) $log->get('entity_id_ref')->value,
        (string) $log->get('bs_datetime')->value,
        (string) $log->get('created')->value,
      ];
    }
    return ['headers' => $headers, 'rows' => $rows, 'format' => 'csv'];
  }

  /**
   * PDF shape stub — metadata for a future Dompdf/TCPDF renderer.
   *
   * @return array<string, mixed>
   */
  public function pdfShape(string $register): array {
    return [
      'format' => 'pdf',
      'register' => $register,
      'title' => strtoupper($register) . ' REGISTER',
      'paper' => 'A4',
      'orientation' => 'landscape',
      'status' => 'stub',
      'renderer' => 'pending-phase-3',
    ];
  }

  /**
   * Render CSV string from headers/rows.
   *
   * @param array{headers: list<string>, rows: list<list<string>>} $data
   */
  public function toCsvString(array $data): string {
    $fh = fopen('php://temp', 'r+');
    fputcsv($fh, $data['headers']);
    foreach ($data['rows'] as $row) {
      fputcsv($fh, $row);
    }
    rewind($fh);
    $csv = stream_get_contents($fh) ?: '';
    fclose($fh);
    return "\xEF\xBB\xBF" . $csv;
  }

}
