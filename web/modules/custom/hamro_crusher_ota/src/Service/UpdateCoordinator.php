<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_ota\Service;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\State\StateInterface;

/**
 * Coordinates update intent with the desktop-shell updater.
 *
 * Drupal records the request; Tauri applies: backup SQLite → swap custom →
 * drush updb/cr → /health → rollback on failure.
 */
final class UpdateCoordinator {

  public const STATE_PENDING = 'hamro_crusher_ota.pending_apply';

  public function __construct(
    private readonly ManifestChecker $checker,
    private readonly StateInterface $state,
    private readonly LoggerChannelFactoryInterface $loggerFactory,
    private readonly TimeInterface $time,
  ) {}

  /**
   * Flag an update for the desktop shell to apply (atomic swap outside PHP).
   *
   * @return array<string, mixed>
   */
  public function requestApply(): array {
    $check = $this->checker->check(FALSE);
    if (empty($check['update_available'])) {
      return ['ok' => FALSE, 'message' => 'No update available', 'check' => $check];
    }
    $pending = [
      'requested_at' => $this->time->getRequestTime(),
      'target_version' => $check['latest'],
      'bundle_url' => $check['bundle_url'] ?? NULL,
      'sha256' => $check['sha256'] ?? NULL,
      'status' => 'pending_desktop_apply',
    ];
    $this->state->set(self::STATE_PENDING, $pending);
    $this->loggerFactory->get('hamro_crusher_ota')->notice('OTA apply requested for @v', [
      '@v' => $check['latest'],
    ]);
    return ['ok' => TRUE, 'message' => 'Desktop updater will apply on next cycle', 'pending' => $pending];
  }

  /**
   * @return array<string, mixed>|null
   */
  public function pending(): ?array {
    return $this->state->get(self::STATE_PENDING);
  }

}
