<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_weighbridge\EventSubscriber;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\hamro_crusher_ird_billing\Service\AuditLogger;
use Drupal\hamro_crusher_weighbridge\Entity\WeighbridgeTicketInterface;

/**
 * Logs manual weight overrides to immutable ird_audit_log.
 */
final class WeightOverrideSubscriber {

  public function __construct(
    private readonly AuditLogger $auditLogger,
    private readonly AccountProxyInterface $currentUser,
    private readonly TimeInterface $time,
  ) {}

  /**
   * Record audit when a ticket is saved with manual override.
   */
  public function onTicketWrite(WeighbridgeTicketInterface $ticket, string $op): void {
    if (!(bool) $ticket->get('manual_override')->value && $ticket->get('weight_source')->value !== 'manual') {
      return;
    }
    $this->auditLogger->log(
      action: 'weighbridge_manual_override',
      entityType: 'weighbridge_ticket',
      entityId: (string) $ticket->id(),
      message: sprintf(
        'Manual weight override (%s): gross=%s tare=%s net=%s by uid=%s',
        $op,
        $ticket->get('gross_kg')->value,
        $ticket->get('tare_kg')->value,
        $ticket->get('net_kg')->value,
        $this->currentUser->id(),
      ),
      meta: [
        'ticket_no' => $ticket->get('ticket_no')->value,
        'weight_source' => $ticket->get('weight_source')->value,
        'ts' => $this->time->getRequestTime(),
      ],
    );
  }

}
