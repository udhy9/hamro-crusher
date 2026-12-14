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
      'BALUWA-PLASTER' => ['baluwa', 'Plaster Sand', 'वालुवा', 'Plaster', 'Fine', 'cft', '36.0000', '2200.00', '1800'],
      'BALUWA-WASH' => ['baluwa', 'Wash Sand', 'वालुवा', 'Wash Sand', 'Fine', 'cft', '37.0000', '2400.00', '2400'],
      'BALUWA-DWASH' => ['baluwa', 'Double Wash Sand', 'वालुवा', 'Double Wash', 'Fine', 'cft', '37.5000', '2800.00', '900'],
      'BALUWA-CRUSH' => ['baluwa', 'Crusher Sand', 'वालुवा', 'Crusher', 'Coarse', 'cft', '38.0000', '1800.00', '3200'],
      'RODA-DHA-20' => ['roda', 'Dhading Roda 20mm', 'रोडा', 'Dhading (Black)', '20mm', 'trip', '42.5000', '1750.00', '4100'],
      'RODA-MEL-30' => ['roda', 'Melamchi Roda 30mm', 'रोडा', 'Melamchi (Brown)', '30mm', 'trip', '42.0000', '1650.00', '2600'],
      'RODA-NUW-25' => ['roda', 'Nuwakot Roda 25mm', 'रोडा', 'Nuwakot', '25mm', 'cft', '42.2000', '1700.00', '1900'],
      'CHIPS-DHA' => ['chips', 'Dhading Chips', 'चिप्स', 'Dhading', 'Standard', 'trip', '40.0000', '2100.00', '1500'],
      'CHIPS-MEL' => ['chips', 'Melamchi Chips', 'चिप्स', 'Melamchi', 'Standard', 'cft', '40.5000', '2200.00', '980'],
      'ITTA-LOCAL' => ['itta', 'Local Brick', 'इट्टा', 'Local', 'Standard unit', 'piece', '0.0000', '22.00', '12000'],
      'ITTA-CHINESE' => ['itta', 'Local Chinese Brick', 'इट्टा', 'Local Chinese', 'Standard unit', 'piece', '0.0000', '28.00', '8000'],
      'BASE' => ['base', 'Road Base', 'बेस', 'Standard Base', 'Graded', 'cft', '44.0000', '1400.00', '2200'],
      'SUBBASE' => ['sub_base', 'Sub-Base', 'सब-बेस', 'Standard Sub-Base', 'Graded', 'cft', '43.0000', '1200.00', '1800'],
      'DHUNGA' => ['dhunga', 'Quarry Boulder', 'ढुङ्गा', 'Quarry / riverbed', 'Raw', 'trip', '40.0000', '850.00', '5000'],
      'NATURAL' => ['natural', 'Natural Riverbed Mix', 'नेचुरल', 'Riverbed', 'Uncrushed mix', 'trip', '41.0000', '900.00', '1600'],
    ];
    $out = [];
    foreach ($catalog as $sku => [$type, $name, $ne, $origin, $size, $mode, $density, $rate, $stockCft]) {
      $existing = $storage->loadByProperties(['sku' => 'MAT-' . $sku]);
      if ($existing) {
        $out[$sku] = reset($existing);
        continue;
      }
      $densityFloat = (float) $density;
      $stock = (float) $stockCft;
      $entity = $storage->create([
        'name' => $name,
        'name_ne' => $ne,
        'origin' => $origin,
        'size_grade' => $size,
        'billing_mode' => $mode,
        'sku' => 'MAT-' . $sku,
        'material_type' => $type,
        'plant' => $plantId,
        'kg_per_cft' => $densityFloat > 0 ? $density : '1.0000',
        'live_stock_cft' => (string) $stock,
        'live_stock_kg' => $densityFloat > 0 ? (string) round($stock * $densityFloat, 3) : '0.000',
        'sale_rate_npr' => $rate,
        'is_active' => TRUE,
      ]);
      $entity->save();
      $out[$sku] = $entity;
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
      ['Tipper Ba 1 Ja 4501', 'tipper', 'Ba 1 Ja 4501', '8500.000', '8.50', '450.00'],
      ['Nissan Ba 3 Cha 1180', 'nissan', 'Ba 3 Cha 1180', '3200.000', '6.00', '180.00'],
      ['Tipper Ba 2 Ja 2208', 'tipper', 'Ba 2 Ja 2208', '8200.000', '8.00', '420.00'],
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

    $this->seedDepotActivity();
  }

  /**
   * Sample purchases, sales, fuel, and salary so the dashboard has a year of shape.
   */
  private function seedDepotActivity(): void {
    if ($this->entityTypeManager->hasDefinition('trade_entry')) {
      $storage = $this->entityTypeManager->getStorage('trade_entry');
      $rows = [
        ['HC-SALE-1', 'sale', 'Himalayan Builders', 'Dhading Roda 20mm', 'tipper', 'Ba 1 Ja 4501', 'trip', 6, 450, 0, 0, 9200, 0, 'paid', '-2 days'],
        ['HC-SALE-2', 'sale', 'Melamchi Road Project', 'Wash Sand', 'nissan', 'Ba 3 Cha 1180', 'cft', 3, 180, 0, 0, 42, 0, 'partial', '-12 days'],
        ['HC-SALE-3', 'sale', 'Nuwakot Housing', 'Local Brick', 'tipper', 'Ba 2 Ja 2208', 'piece', 0, 0, 0, 4000, 22, 0, 'credit', '-40 days'],
        ['HC-SALE-4', 'sale', 'Tokha Municipality', 'Road Base', 'tipper', 'Ba 1 Ja 4501', 'cft', 5, 450, 0, 0, 38, 5000, 'paid', '-70 days'],
        ['HC-PUR-1', 'purchase', 'Dhading Quarry', 'Quarry Boulder', 'tipper', 'Na 5 Kha 221', 'trip', 8, 450, 0, 0, 6500, 0, 'paid', '-3 days'],
        ['HC-PUR-2', 'purchase', 'Melamchi Riverbed', 'Natural Riverbed Mix', 'nissan', 'Ba 3 Cha 1180', 'cft', 4, 180, 0, 0, 18, 0, 'credit', '-25 days'],
        ['HC-PUR-3', 'purchase', 'Bhaktapur Kiln', 'Local Chinese Brick', 'tractor', 'Na 2 Ta 90', 'piece', 0, 0, 0, 8000, 18, 0, 'paid', '-55 days'],
      ];
      foreach ($rows as [$title, $kind, $party, $material, $vehicle, $plate, $mode, $trips, $cft, $manual, $pieces, $rate, $discount, $status, $when]) {
        if ($storage->loadByProperties(['title' => $title])) {
          continue;
        }
        $quote = \Drupal::service('hamro_crusher_core.pricing')->quote($mode, (float) $trips, (float) $rate, (float) $cft, (float) $manual, (float) $pieces, (float) $discount, $kind === 'sale');
        $storage->create([
          'title' => $title,
          'entry_kind' => $kind,
          'party_name' => $party,
          'material_label' => $material,
          'vehicle_type' => $vehicle,
          'vehicle_no' => $plate,
          'pricing_mode' => $mode,
          'trips' => $trips,
          'vehicle_cft' => $cft,
          'manual_cft' => $manual,
          'pieces' => $pieces,
          'rate' => $rate,
          'discount' => $discount,
          'quantity' => $quote['quantity'],
          'total_npr' => $quote['total'],
          'vat_applied' => $kind === 'sale',
          'payment_status' => $status,
          'royalty_slip' => 'BNP-' . substr($title, -1),
          'uid' => 1,
          'created' => strtotime($when),
        ])->save();
      }
    }

    if ($this->entityTypeManager->hasDefinition('plant_expense')) {
      $storage = $this->entityTypeManager->getStorage('plant_expense');
      $rows = [
        ['HC-FUEL-1', 'fuel', 'Tipper Ba 1 Ja 4501', 'Nepal Oil Corporation', 'Diesel', 180, 168, 12000, 12480, 2.67, 30240, '-1 day'],
        ['HC-FUEL-2', 'fuel', 'Excavator', 'Local pump', 'Diesel', 90, 168, 410, 455, 0, 15120, '-18 days'],
        ['HC-SVC-1', 'service', 'Jaw crusher', 'Budhanilkantha Workshop', 'Engine oil and bearings', 0, 0, 0, 0, 0, 28500, '-8 days'],
        ['HC-PAY-1', 'payroll', 'Tipper Ba 1 Ja 4501', 'Mangsir', 'Net after peski', 0, 0, 0, 0, 0, 42000, '-6 days'],
      ];
      foreach ($rows as [$title, $kind, $vehicle, $who, $detail, $liters, $rate, $open, $close, $mileage, $amount, $when]) {
        if ($storage->loadByProperties(['title' => $title])) {
          continue;
        }
        $storage->create([
          'title' => $title,
          'expense_kind' => $kind,
          'vehicle_label' => $vehicle,
          'counterparty' => $who,
          'detail' => $detail,
          'liters' => $liters,
          'rate' => $rate,
          'opening_reading' => $open,
          'closing_reading' => $close,
          'mileage' => $mileage,
          'amount_npr' => $amount,
          'driver_name' => $kind === 'payroll' ? 'Ram Bahadur' : '',
          'base_salary' => $kind === 'payroll' ? 35000 : 0,
          'bhatta' => $kind === 'payroll' ? 12000 : 0,
          'peski' => $kind === 'payroll' ? 5000 : 0,
          'uid' => 1,
          'created' => strtotime($when),
        ])->save();
      }
    }
  }

}
