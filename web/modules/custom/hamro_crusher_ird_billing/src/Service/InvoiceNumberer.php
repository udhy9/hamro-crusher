<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_ird_billing\Service;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Lock\LockBackendInterface;
use Drupal\Core\State\StateInterface;
use Drupal\hamro_crusher_core\Service\NepaliDateConverter;

/**
 * Gapless fiscal-year invoice numbering: INV-2083/84-00001.
 */
final class InvoiceNumberer {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly StateInterface $state,
    private readonly NepaliDateConverter $dates,
    private readonly LockBackendInterface $lock,
  ) {}

  /**
   * Allocate next invoice number for an AD date (Kathmandu FY).
   *
   * @return array{number: string, fiscal_year: string, sequence: int}
   */
  public function allocate(\DateTimeInterface $adDate, string $prefix = 'INV'): array {
    $fy = $this->dates->fiscalYearLabelFromAd($adDate);
    $lockName = 'crusher_ird_seq_' . $prefix . '_' . str_replace('/', '_', $fy);
    if (!$this->lock->acquire($lockName, 10.0)) {
      throw new \RuntimeException('Could not acquire invoice sequence lock.');
    }
    try {
      $stateKey = 'hamro_crusher_ird_billing.seq.' . $prefix . '.' . $fy;
      $seq = (int) $this->state->get($stateKey, 0);

      // Reconcile against DB max to survive state loss (gapless preference).
      $dbMax = $this->maxSequenceFromDb($fy, $prefix);
      $seq = max($seq, $dbMax);
      $seq++;
      $this->state->set($stateKey, $seq);

      return [
        'number' => sprintf('%s-%s-%05d', $prefix, $fy, $seq),
        'fiscal_year' => $fy,
        'sequence' => $seq,
      ];
    }
    finally {
      $this->lock->release($lockName);
    }
  }

  /**
   * Allocate note numbers CN-/DN- with same FY gapless counters.
   *
   * @return array{number: string, fiscal_year: string, sequence: int}
   */
  public function allocateNote(\DateTimeInterface $adDate, string $type): array {
    $prefix = $type === 'debit' ? 'DN' : 'CN';
    return $this->allocate($adDate, $prefix);
  }

  private function maxSequenceFromDb(string $fy, string $prefix): int {
    if (in_array($prefix, ['CN', 'DN'], TRUE)) {
      $storage = $this->entityTypeManager->getStorage('ird_note');
      $field = 'note_number';
    }
    else {
      $storage = $this->entityTypeManager->getStorage('ird_invoice');
      $field = 'invoice_number';
    }
    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('fiscal_year', $fy)
      ->condition($field, $prefix . '-' . $fy . '-', 'STARTS_WITH')
      ->sort($field, 'DESC')
      ->range(0, 1)
      ->execute();
    if (!$ids) {
      return 0;
    }
    $entity = $storage->load(reset($ids));
    if (!$entity) {
      return 0;
    }
    $num = (string) $entity->get($field)->value;
    if (preg_match('/-(\d+)$/', $num, $m)) {
      return (int) $m[1];
    }
    return 0;
  }

}
