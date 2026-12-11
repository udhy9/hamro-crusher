<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_weighbridge\Service;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\hamro_crusher_weighbridge\Entity\WeighbridgeTicketInterface;

/**
 * Computes net kg / CFT and builds Gate Pass QR payload.
 */
final class TicketCalculator {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * Recalculate net_kg and net_cft on a ticket.
   */
  public function recalculate(WeighbridgeTicketInterface $ticket): void {
    $gross = (float) ($ticket->get('gross_kg')->value ?? 0);
    $tare = (float) ($ticket->get('tare_kg')->value ?? 0);
    $net = max(0, round($gross - $tare, 3));
    $ticket->set('net_kg', (string) $net);

    $kgPerCft = $this->resolveKgPerCft($ticket);
    $cft = $kgPerCft > 0 ? round($net / $kgPerCft, 3) : 0.0;
    $ticket->set('net_cft', (string) $cft);
  }

  /**
   * Build a stable QR payload string for gate pass printing.
   */
  public function buildGatePassQr(WeighbridgeTicketInterface $ticket): string {
    $payload = [
      'v' => 1,
      'type' => 'gate_pass',
      'ticket' => $ticket->get('ticket_no')->value,
      'uuid' => $ticket->uuid(),
      'direction' => $ticket->get('direction')->value,
      'net_kg' => $ticket->get('net_kg')->value,
      'net_cft' => $ticket->get('net_cft')->value,
      'plate' => $ticket->get('license_plate')->value,
      'royalty' => $ticket->get('royalty_slip_no')->value,
    ];
    return json_encode($payload, JSON_THROW_ON_ERROR);
  }

  private function resolveKgPerCft(WeighbridgeTicketInterface $ticket): float {
    $mid = $ticket->get('material')->target_id;
    if ($mid) {
      $material = $this->entityTypeManager->getStorage('material_item')->load($mid);
      if ($material && !$material->get('kg_per_cft')->isEmpty()) {
        return (float) $material->get('kg_per_cft')->value;
      }
    }
    $pid = $ticket->get('plant')->target_id;
    if ($pid) {
      $plant = $this->entityTypeManager->getStorage('crusher_plant')->load($pid);
      if ($plant && !$plant->get('default_cft_density')->isEmpty()) {
        return (float) $plant->get('default_cft_density')->value;
      }
    }
    return 40.0;
  }

}
