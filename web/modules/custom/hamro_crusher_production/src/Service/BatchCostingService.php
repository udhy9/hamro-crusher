<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_production\Service;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\hamro_crusher_production\Entity\ProductionBatchInterface;

/**
 * Computes yield % and dynamic unit cost for production batches.
 */
final class BatchCostingService {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Recalculate derived fields on a batch.
   */
  public function recalculate(ProductionBatchInterface $batch): void {
    $outputs = [
      (float) ($batch->get('out_10mm_mt')->value ?? 0),
      (float) ($batch->get('out_20mm_mt')->value ?? 0),
      (float) ($batch->get('out_40mm_mt')->value ?? 0),
      (float) ($batch->get('out_dust_mt')->value ?? 0),
      (float) ($batch->get('out_wmm_mt')->value ?? 0),
    ];
    $totalOut = round(array_sum($outputs), 3);
    $input = (float) ($batch->get('input_boulder_mt')->value ?? 0);
    $cost = (float) ($batch->get('input_cost_npr')->value ?? 0);

    $batch->set('total_output_mt', (string) $totalOut);
    $yield = $input > 0 ? round(($totalOut / $input) * 100, 2) : 0.0;
    $batch->set('yield_percent', (string) $yield);
    $unit = $totalOut > 0 ? round($cost / $totalOut, 2) : 0.0;
    $batch->set('unit_cost_npr_per_mt', (string) $unit);
  }

}
