<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_ird_billing\Service;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\hamro_crusher_core\Service\NepaliDateConverter;

/**
 * Append-only writer for ird_audit_log.
 */
final class AuditLogger {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly AccountProxyInterface $currentUser,
    private readonly TimeInterface $time,
    private readonly NepaliDateConverter $dates,
  ) {}

  /**
   * Persist an immutable audit row.
   *
   * @param array<string, mixed> $meta
   */
  public function log(
    string $action,
    string $entityType,
    string $entityId,
    string $message,
    array $meta = [],
  ): void {
    $now = (new \DateTimeImmutable('@' . $this->time->getRequestTime()))
      ->setTimezone(new \DateTimeZone('Asia/Kathmandu'));
    $bs = $this->dates->adToBs($now);

    $storage = $this->entityTypeManager->getStorage('ird_audit_log');
    $entry = $storage->create([
      'action' => $action,
      'message' => $message,
      'entity_type_ref' => $entityType,
      'entity_id_ref' => $entityId,
      'uid' => $this->currentUser->id(),
      'meta_json' => json_encode($meta, JSON_THROW_ON_ERROR),
      'bs_datetime' => sprintf(
        '%04d-%02d-%02d %s',
        $bs['year'],
        $bs['month'],
        $bs['day'],
        $now->format('H:i:s'),
      ),
    ]);
    $entry->save();
  }

}
