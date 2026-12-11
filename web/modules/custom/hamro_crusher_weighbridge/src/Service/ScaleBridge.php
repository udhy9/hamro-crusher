<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_weighbridge\Service;

use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\State\StateInterface;

/**
 * Bridge to desktop-shell weighbridge scale (mock until Phase 3 hardware).
 *
 * Desktop shell can write state key hamro_crusher_weighbridge.last_scale_kg.
 */
final class ScaleBridge {

  public const STATE_KEY = 'hamro_crusher_weighbridge.last_scale_kg';

  public function __construct(
    private readonly StateInterface $state,
    private readonly LoggerChannelFactoryInterface $loggerFactory,
  ) {}

  /**
   * Read last stable scale reading in kg (mock/sandbox friendly).
   */
  public function captureKg(): ?float {
    $value = $this->state->get(self::STATE_KEY);
    if ($value === NULL || $value === '') {
      $this->loggerFactory->get('hamro_crusher_weighbridge')->notice('Scale capture with no live reading; returning null.');
      return NULL;
    }
    return round((float) $value, 3);
  }

  /**
   * Inject a mock reading (tests / sandbox / desktop-shell).
   */
  public function setMockReading(float $kg): void {
    $this->state->set(self::STATE_KEY, $kg);
  }

}
