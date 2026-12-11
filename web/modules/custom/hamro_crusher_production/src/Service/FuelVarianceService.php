<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_production\Service;

use Drupal\hamro_crusher_core\Entity\FleetMachineryInterface;
use Drupal\hamro_crusher_production\Entity\MachineShiftLogInterface;

/**
 * Hour-meter and diesel variance for machine shifts.
 */
final class FuelVarianceService {

  /**
   * Default alert when actual burn exceeds expected by this fraction.
   */
  public const VARIANCE_THRESHOLD = 0.15;

  /**
   * Recalculate hours, expected/actual burn, and alert flag.
   */
  public function recalculate(MachineShiftLogInterface $log, ?FleetMachineryInterface $machine = NULL): void {
    $open = (float) ($log->get('opening_hour_meter')->value ?? 0);
    $close = (float) ($log->get('closing_hour_meter')->value ?? 0);
    $hours = max(0, round($close - $open, 2));
    $log->set('hours_run', (string) $hours);

    $issued = (float) ($log->get('diesel_issued_l')->value ?? 0);
    $remaining = (float) ($log->get('remaining_fuel_l')->value ?? 0);
    $actual = max(0, round($issued - $remaining, 2));
    $log->set('actual_burn_l', (string) $actual);

    $benchmark = 0.0;
    if ($machine && !$machine->get('benchmark_liters_hr')->isEmpty()) {
      $benchmark = (float) $machine->get('benchmark_liters_hr')->value;
    }
    $expected = round($hours * $benchmark, 2);
    $log->set('expected_burn_l', (string) $expected);

    $variance = round($actual - $expected, 2);
    $log->set('burn_variance_l', (string) $variance);

    $alert = FALSE;
    if ($expected > 0) {
      $alert = abs($variance) / $expected >= self::VARIANCE_THRESHOLD;
    }
    elseif ($actual > 0 && $benchmark > 0) {
      $alert = TRUE;
    }
    $log->set('burn_variance_alert', $alert);
  }

}
