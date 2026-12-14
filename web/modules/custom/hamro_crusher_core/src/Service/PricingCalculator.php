<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_core\Service;

/**
 * Trip, CFT, and piece pricing used by Nepali aggregate depots.
 */
final class PricingCalculator {

  public function __construct(
    private readonly NepaliDateConverter $money,
  ) {}

  /**
   * @return array{quantity: float, unit: string, subtotal: float, vat: float, total: float, label: string}
   */
  public function quote(
    string $mode,
    float $trips,
    float $rate,
    float $vehicleCft,
    float $manualCft,
    float $pieces,
    float $discount,
    bool $vat,
  ): array {
    $quantity = 0.0;
    $unit = 'trip';
    if ($mode === 'piece') {
      $quantity = max(0, $pieces);
      $unit = 'piece';
    }
    elseif ($mode === 'cft') {
      $quantity = $manualCft > 0 ? $manualCft : max(0, $trips) * max(0, $vehicleCft);
      $unit = 'CFT';
    }
    else {
      $quantity = max(0, $trips);
      $unit = 'trip';
    }
    $subtotal = max(0, ($quantity * max(0, $rate)) - max(0, $discount));
    $vatAmount = $vat ? round($subtotal * 0.13, 2) : 0.0;
    $total = round($subtotal + $vatAmount, 2);
    return [
      'quantity' => round($quantity, 3),
      'unit' => $unit,
      'subtotal' => round($subtotal, 2),
      'vat' => $vatAmount,
      'total' => $total,
      'label' => $this->money->formatNpr($total),
    ];
  }

}
