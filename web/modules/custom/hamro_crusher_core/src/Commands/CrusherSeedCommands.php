<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_core\Commands;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\hamro_crusher_core\Service\NepaliDateConverter;
use Drush\Commands\DrushCommands;

/**
 * Drush commands for Hamro Crusher demo data.
 */
final class CrusherSeedCommands extends DrushCommands {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly NepaliDateConverter $dates,
  ) {
    parent::__construct();
  }

  /**
   * Seed realistic Nepali crusher demo data.
   *
   * @command hamro-crusher:seed-demo
   * @aliases hamro-crusher-seed,crusher:seed-demo,crusher-seed
   * @usage drush hamro-crusher:seed-demo
   *   Creates plants, materials, fleet, parties, and sample ops data when modules exist.
   */
  public function seedDemo(): void {
    $plant = $this->seedPlant();
    $materials = $this->seedMaterials($plant->id());
    $fleet = $this->seedFleet($plant->id());
    $parties = $this->seedParties();
    $this->seedOptionalOps($plant->id(), $materials, $fleet, $parties);

    $now = $this->dates->now();
    $this->logger()->success(dt('Demo seed complete for FY @fy (BS @bs). Plant: @p', [
      '@fy' => $now['fiscal_year'],
      '@bs' => $now['bs']['formatted'],
      '@p' => $plant->label(),
    ]));
  }

  private function seedPlant(): object {
    $storage = $this->entityTypeManager->getStorage('crusher_plant');
    $existing = $storage->loadByProperties(['code' => 'KTM-01']);
    if ($existing) {
      return reset($existing);
    }
    $plant = $storage->create([
      'name' => 'Budhanilkantha Stone Crusher',
      'code' => 'KTM-01',
      'palika' => 'Budhanilkantha Nagarpalika',
      'district' => 'Kathmandu',
      'province' => 'Bagmati',
      'pan_vat_no' => '301234567',
      'default_cft_density' => '42.5000',
      'address' => 'Chapali, Budhanilkantha-2, Kathmandu',
      'is_active' => TRUE,
    ]);
    $plant->save();
    $this->logger()->notice(dt('Created plant @n', ['@n' => $plant->label()]));
    return $plant;
  }

  /**
   * @return array<string, object>
   */
  private function seedMaterials(string|int $plantId): array {
    $storage = $this->entityTypeManager->getStorage('material_item');
    $catalog = [
      'raw_boulder' => ['Raw Boulder', '40.0000', '850.00'],
      'riverbed_mix' => ['Riverbed Mix', '41.0000', '900.00'],
      'agg_10mm' => ['10mm Aggregate', '43.0000', '1850.00'],
      'agg_20mm' => ['20mm Aggregate', '42.5000', '1750.00'],
      'agg_40mm' => ['40mm Aggregate', '42.0000', '1600.00'],
      'crusher_dust' => ['Crusher Dust', '38.0000', '950.00'],
      'wmm' => ['WMM', '44.0000', '1400.00'],
    ];
    $out = [];
    foreach ($catalog as $type => [$name, $density, $rate]) {
      $existing = $storage->loadByProperties(['sku' => 'MAT-' . strtoupper($type)]);
      if ($existing) {
        $out[$type] = reset($existing);
        continue;
      }
      $entity = $storage->create([
        'name' => $name,
        'sku' => 'MAT-' . strtoupper($type),
        'material_type' => $type,
        'plant' => $plantId,
        'kg_per_cft' => $density,
        'live_stock_kg' => '125000.000',
        'live_stock_cft' => (string) round(125000 / (float) $density, 3),
        'sale_rate_npr' => $rate,
        'is_active' => TRUE,
      ]);
      $entity->save();
      $out[$type] = $entity;
    }
    $this->logger()->notice(dt('Materials: @n', ['@n' => count($out)]));
    return $out;
  }

  /**
   * @return array<string, object>
   */
  private function seedFleet(string|int $plantId): array {
    $storage = $this->entityTypeManager->getStorage('fleet_machinery');
    $rows = [
      ['Tipper Ba 1 Ja 4501', 'tipper', 'Ba 1 Ja 4501', '8500.000', '8.50', '350.00'],
      ['Tipper Ba 2 Ja 2208', 'tipper', 'Ba 2 Ja 2208', '8200.000', '8.00', '320.00'],
      ['Excavator EX-200', 'excavator', 'EX-200', '0.000', '18.00', '0.00'],
      ['Wheel Loader WL-01', 'loader', 'WL-01', '0.000', '12.00', '0.00'],
      ['Jaw Crusher JC-36', 'crusher', 'JC-36', '0.000', '22.00', '0.00'],
    ];
    $out = [];
    foreach ($rows as [$name, $type, $plate, $tare, $lph, $cft]) {
      $existing = $storage->loadByProperties(['license_plate' => $plate]);
      if ($existing) {
        $out[$plate] = reset($existing);
        continue;
      }
      $entity = $storage->create([
        'name' => $name,
        'machine_type' => $type,
        'license_plate' => $plate,
        'plant' => $plantId,
        'tare_weight' => $tare,
        'benchmark_liters_hr' => $lph,
        'capacity_cft' => $cft,
        'is_active' => TRUE,
      ]);
      $entity->save();
      $out[$plate] = $entity;
    }
    $this->logger()->notice(dt('Fleet: @n', ['@n' => count($out)]));
    return $out;
  }

  /**
   * @return array<string, object>
   */
  private function seedParties(): array {
    $storage = $this->entityTypeManager->getStorage('party_account');
    $rows = [
      ['customer', 'Himalayan Builders Pvt. Ltd.', '302998877', '9841112233', '500000.00'],
      ['customer', 'Nagarpalika Road Project', '301112233', '01-5551234', '1000000.00'],
      ['quarry_contractor', 'Shivapuri Quarry Contract', '304455667', '9851010101', '250000.00'],
      ['fuel_supplier', 'Nepal Oil Dealer - Tokha', '305566778', '9801234567', '150000.00'],
      ['transporter', 'Bagmati Tipper Sewa', '306677889', '9841223344', '200000.00'],
    ];
    $out = [];
    foreach ($rows as [$type, $name, $pan, $phone, $limit]) {
      $existing = $storage->loadByProperties(['pan_vat_no' => $pan]);
      if ($existing) {
        $out[$pan] = reset($existing);
        continue;
      }
      $entity = $storage->create([
        'name' => $name,
        'party_type' => $type,
        'pan_vat_no' => $pan,
        'phone' => $phone,
        'district' => 'Kathmandu',
        'address' => 'Kathmandu Valley',
        'credit_limit_npr' => $limit,
        'credit_balance_npr' => '0.00',
        'is_active' => TRUE,
      ]);
      $entity->save();
      $out[$pan] = $entity;
    }
    $this->logger()->notice(dt('Parties: @n', ['@n' => count($out)]));
    return $out;
  }

  /**
   * @param array<string, object> $materials
   * @param array<string, object> $fleet
   * @param array<string, object> $parties
   */
  private function seedOptionalOps(string|int $plantId, array $materials, array $fleet, array $parties): void {
    if ($this->entityTypeManager->hasDefinition('weighbridge_ticket')) {
      $storage = $this->entityTypeManager->getStorage('weighbridge_ticket');
      $tipper = reset($fleet);
      $mat = $materials['agg_20mm'] ?? reset($materials);
      $party = reset($parties);
      $existing = $storage->loadByProperties(['ticket_no' => 'WB-DEMO-0001']);
      if (!$existing) {
        $ticket = $storage->create([
          'ticket_no' => 'WB-DEMO-0001',
          'direction' => 'outward',
          'plant' => $plantId,
          'party' => $party->id(),
          'material' => $mat->id(),
          'vehicle' => $tipper->id(),
          'license_plate' => $tipper->get('license_plate')->value,
          'gross_kg' => '24500.000',
          'tare_kg' => '8500.000',
          'net_kg' => '16000.000',
          'net_cft' => (string) round(16000 / 42.5, 3),
          'weight_source' => 'scale',
          'royalty_slip_no' => 'BNP-ROY-2081-7788',
          'gate_pass_qr' => '{"v":1,"type":"gate_pass","ticket":"WB-DEMO-0001"}',
          'status' => 'printed',
        ]);
        $ticket->save();
        $this->logger()->notice(dt('Sample weighbridge ticket WB-DEMO-0001'));
      }
    }

    if ($this->entityTypeManager->hasDefinition('production_batch')) {
      $storage = $this->entityTypeManager->getStorage('production_batch');
      $existing = $storage->loadByProperties(['batch_no' => 'PB-DEMO-0001']);
      if (!$existing) {
        $batch = $storage->create([
          'batch_no' => 'PB-DEMO-0001',
          'plant' => $plantId,
          'input_boulder_mt' => '120.000',
          'input_cost_npr' => '480000.00',
          'out_10mm_mt' => '22.000',
          'out_20mm_mt' => '38.000',
          'out_40mm_mt' => '28.000',
          'out_dust_mt' => '18.000',
          'out_wmm_mt' => '8.000',
          'total_output_mt' => '114.000',
          'yield_percent' => '95.00',
          'unit_cost_npr_per_mt' => '4210.53',
          'status' => 'posted',
        ]);
        $batch->save();
        $this->logger()->notice(dt('Sample production batch PB-DEMO-0001'));
      }
    }

    if ($this->entityTypeManager->hasDefinition('ird_invoice')) {
      $storage = $this->entityTypeManager->getStorage('ird_invoice');
      $existing = $storage->loadByProperties(['invoice_number' => 'INV-DEMO-DRAFT']);
      if (!$existing) {
        $party = reset($parties);
        $dual = $this->dates->now();
        $invoice = $storage->create([
          'invoice_number' => 'INV-DEMO-DRAFT',
          'fiscal_year' => $dual['fiscal_year'],
          'plant' => $plantId,
          'party' => $party->id(),
          'ticket_ref' => 'WB-DEMO-0001',
          'invoice_date_ad' => $dual['ad'],
          'invoice_date_bs' => $dual['bs']['formatted'],
          'taxable_amount' => '100000.00',
          'vat_amount' => '13000.00',
          'total_amount' => '113000.00',
          'status' => 'draft',
          'print_label' => '',
          'cbms_sync_status' => 'pending',
        ]);
        $invoice->save();
        $this->logger()->notice(dt('Sample draft IRD invoice INV-DEMO-DRAFT'));
      }
    }
  }

}
