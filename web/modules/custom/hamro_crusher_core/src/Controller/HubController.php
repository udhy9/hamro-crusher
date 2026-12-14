<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_core\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;

/**
 * Card grid for plant records instead of a Drupal admin link list.
 */
final class HubController extends ControllerBase {

  public function page(string $section = 'erp'): array {
    $cards = match ($section) {
      'production' => $this->productionCards(),
      'ird' => $this->irdCards(),
      default => $this->erpCards(),
    };
    return [
      '#theme' => 'hamro_hub',
      '#cards' => $cards,
      '#cache' => ['max-age' => 0],
    ];
  }

  /**
   * @return list<array<string, mixed>>
   */
  private function erpCards(): array {
    return [
      $this->card('Plants', 'प्लान्ट', 'The yard this computer belongs to.', 'crusher_plant', 'entity.crusher_plant.collection', 'entity.crusher_plant.add_form', 'Active', 'plant'),
      $this->card('Materials', 'सामग्री', 'Sand, aggregate, chips, brick, base, and stone.', 'material_item', 'entity.material_item.collection', 'entity.material_item.add_form', 'Active', 'material'),
      $this->card('Fleet', 'गाडी तथा मेसिन', 'Tippers, Nissans, excavators, loaders, and the crusher.', 'fleet_machinery', 'entity.fleet_machinery.collection', 'entity.fleet_machinery.add_form', 'Vehicles', 'fleet'),
      $this->card('Parties', 'पार्टी खाता', 'Customers, suppliers, and quarry accounts.', 'party_account', 'entity.party_account.collection', 'entity.party_account.add_form', 'Active', 'party'),
      $this->card('Weighbridge console', 'धर्मकाँटा', 'Live gross, tare, and net capture at the gate.', 'weighbridge_ticket', 'hamro_crusher_weighbridge.console', '', 'Tickets', 'scale'),
      $this->card('Weighbridge tickets', 'तौल टिकट', 'Saved gate passes and royalty slips.', 'weighbridge_ticket', 'entity.weighbridge_ticket.collection', 'entity.weighbridge_ticket.add_form', 'Tickets', 'ticket'),
      $this->card('Production', 'उत्पादन', 'Crushing batches and what the yard produced.', 'production_batch', 'hamro_crusher_production.overview', 'entity.production_batch.add_form', 'Batches', 'production'),
      $this->card('IRD billing', 'कर बिल', 'Tax invoices, notes, and the sales register.', 'ird_invoice', 'hamro_crusher_ird_billing.overview', 'entity.ird_invoice.add_form', 'Invoices', 'ird'),
      $this->card('OTA updates', 'अपडेट', 'Check whether a newer plant build is available.', '', 'hamro_crusher_ota.status', '', '', 'ota'),
    ];
  }

  /**
   * @return list<array<string, mixed>>
   */
  private function productionCards(): array {
    return [
      $this->card('Batches', 'ब्याच', 'Boulder in, aggregate out.', 'production_batch', 'entity.production_batch.collection', 'entity.production_batch.add_form', 'Batches', 'production'),
      $this->card('Shift logs', 'सिफ्ट', 'Machine hours and fuel for a shift.', 'machine_shift_log', 'entity.machine_shift_log.collection', 'entity.machine_shift_log.add_form', 'Logs', 'fleet'),
    ];
  }

  /**
   * @return list<array<string, mixed>>
   */
  private function irdCards(): array {
    return [
      $this->card('Tax invoices', 'कर इनभ्वाइस', 'Gapless fiscal-year invoices.', 'ird_invoice', 'entity.ird_invoice.collection', 'entity.ird_invoice.add_form', 'Invoices', 'ird'),
      $this->card('Credit and debit notes', 'नोट', 'Corrections against a finalized invoice.', 'ird_note', 'entity.ird_note.collection', 'entity.ird_note.add_form', 'Notes', 'ticket'),
      $this->card('Audit log', 'अडिट', 'Append-only record of billing actions.', 'ird_audit_log', 'entity.ird_audit_log.collection', '', 'Entries', 'scale'),
      $this->card('CBMS sync', 'सिंक', 'Offline queue waiting for the IRD gateway.', '', 'hamro_crusher_ird_billing.cbms_status', '', '', 'ota'),
    ];
  }

  /**
   * @return array<string, mixed>
   */
  private function card(string $title, string $ne, string $description, string $entity, string $open, string $add, string $countLabel, string $icon): array {
    $count = NULL;
    if ($entity !== '' && $this->entityTypeManager()->hasDefinition($entity)) {
      $query = $this->entityTypeManager()->getStorage($entity)->getQuery()->accessCheck(FALSE);
      $fields = \Drupal::service('entity_field.manager')->getFieldStorageDefinitions($entity);
      if (isset($fields['is_active'])) {
        $query->condition('is_active', 1);
      }
      $count = (int) $query->count()->execute();
    }
    return [
      'title' => $title,
      'ne' => $ne,
      'description' => $description,
      'count' => $count,
      'count_label' => $countLabel,
      'url' => $this->url($open),
      'add' => $add === '' ? '' : $this->url($add),
      'icon' => $icon,
    ];
  }

  private function url(string $route): string {
    try {
      return Url::fromRoute($route)->toString();
    }
    catch (\Exception) {
      return '';
    }
  }

}
