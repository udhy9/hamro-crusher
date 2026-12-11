<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_ird_billing\Service;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\State\StateInterface;

/**
 * Mock CBMS sandbox client with offline / fail injection for retry testing.
 */
final class CbmsSandboxClient {

  public const STATE_MODE = 'hamro_crusher_ird_billing.cbms_mode';

  public function __construct(
    private readonly StateInterface $state,
    private readonly LoggerChannelFactoryInterface $loggerFactory,
    private readonly TimeInterface $time,
  ) {}

  /**
   * Modes: sandbox_ok | sandbox_fail | offline.
   */
  public function getMode(): string {
    return (string) $this->state->get(self::STATE_MODE, 'sandbox_ok');
  }

  public function setMode(string $mode): void {
    $this->state->set(self::STATE_MODE, $mode);
  }

  /**
   * Push invoice payload to mock CBMS.
   *
   * @param array<string, mixed> $payload
   *
   * @return array{ok: bool, status: string, ref: ?string, message: string}
   */
  public function pushInvoice(array $payload): array {
    $mode = $this->getMode();
    $logger = $this->loggerFactory->get('hamro_crusher_ird_billing');

    if ($mode === 'offline') {
      $logger->warning('CBMS offline — queue for retry: @inv', [
        '@inv' => $payload['invoice_number'] ?? '',
      ]);
      return [
        'ok' => FALSE,
        'status' => 'offline',
        'ref' => NULL,
        'message' => 'CBMS unreachable (offline mode)',
      ];
    }

    if ($mode === 'sandbox_fail') {
      return [
        'ok' => FALSE,
        'status' => 'failed',
        'ref' => NULL,
        'message' => 'Sandbox forced failure',
      ];
    }

    $ref = 'CBMS-MOCK-' . $this->time->getRequestTime() . '-' . substr(md5(json_encode($payload) ?: ''), 0, 8);
    $logger->info('CBMS sandbox accepted @inv → @ref', [
      '@inv' => $payload['invoice_number'] ?? '',
      '@ref' => $ref,
    ]);
    return [
      'ok' => TRUE,
      'status' => 'synced',
      'ref' => $ref,
      'message' => 'Sandbox sync OK',
    ];
  }

}
