<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_ird_billing\Service;

use Drupal\Core\Queue\QueueFactory;

/**
 * Offline retry queue wrapper for CBMS invoice pushes.
 */
final class CbmsSyncQueue {

  public const QUEUE_NAME = 'crusher_cbms_sync';

  public function __construct(
    private readonly QueueFactory $queueFactory,
    private readonly CbmsSandboxClient $client,
    private readonly AuditLogger $auditLogger,
  ) {}

  /**
   * Enqueue an invoice id for CBMS sync.
   */
  public function enqueue(int|string $invoiceId): void {
    $this->queueFactory->get(self::QUEUE_NAME)->createItem([
      'invoice_id' => (int) $invoiceId,
      'attempts' => 0,
    ]);
  }

  /**
   * Process one queue item (also used by QueueWorker plugin).
   *
   * @param array{invoice_id: int, attempts?: int} $item
   * @param callable(int, array): void $applyResult
   *   Callback receiving invoice id and client result.
   */
  public function processItem(array $item, callable $applyResult): void {
    $result = $this->client->pushInvoice([
      'invoice_id' => $item['invoice_id'],
      'invoice_number' => $item['invoice_number'] ?? '',
    ]);
    $applyResult((int) $item['invoice_id'], $result);

    $this->auditLogger->log(
      $result['ok'] ? 'cbms_sync_ok' : 'cbms_sync_fail',
      'ird_invoice',
      (string) $item['invoice_id'],
      $result['message'],
      $result,
    );

    if (!$result['ok']) {
      $attempts = ((int) ($item['attempts'] ?? 0)) + 1;
      if ($attempts < 8) {
        $this->queueFactory->get(self::QUEUE_NAME)->createItem([
          'invoice_id' => $item['invoice_id'],
          'invoice_number' => $item['invoice_number'] ?? '',
          'attempts' => $attempts,
        ]);
      }
    }
  }

}
