<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_core\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\KeyValueStore\KeyValueFactoryInterface;
use Drupal\Core\State\StateInterface;

/**
 * Yard, fiscal year, stock movement, VAT, and bill aging.
 */
final class Books {

  public function __construct(
    private readonly EntityTypeManagerInterface $entities,
    private readonly StateInterface $state,
    private readonly KeyValueFactoryInterface $keyValue,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly NepaliDateConverter $dates,
    private readonly DepotFilters $filters,
  ) {}

  public function fiscalYear(): string {
    $saved = (string) ($this->configFactory->get('hamro_crusher.settings')->get('ird.fiscal_year') ?: '');
    return $saved !== '' ? $saved : $this->dates->now()['fiscal_year'];
  }

  public function setFiscalYear(string $label): void {
    $this->configFactory->getEditable('hamro_crusher.settings')->set('ird.fiscal_year', $label)->save();
  }

  /**
   * @return array<string, string>
   */
  public function fiscalOptions(): array {
    $now = $this->dates->now();
    $current = $now['fiscal_year'];
    $start = (int) substr($current, 0, 4);
    $options = [];
    foreach ([$start - 1, $start, $start + 1] as $year) {
      $label = sprintf('%d/%02d', $year, ($year + 1) % 100);
      $options[$label] = 'FY ' . $label;
    }
    $active = $this->fiscalYear();
    if (!isset($options[$active])) {
      $options[$active] = 'FY ' . $active;
    }
    return $options;
  }

  /**
   * @return array<int, string>
   */
  public function plants(): array {
    if (!$this->entities->hasDefinition('crusher_plant')) {
      return [];
    }
    $rows = [];
    $storage = $this->entities->getStorage('crusher_plant');
    $ids = $storage->getQuery()->accessCheck(FALSE)->sort('name')->execute();
    foreach ($storage->loadMultiple($ids) as $plant) {
      $rows[(int) $plant->id()] = (string) $plant->label();
    }
    return $rows;
  }

  public function activePlantId(): int {
    $saved = (int) $this->state->get('hamro_crusher.active_plant', 0);
    $plants = $this->plants();
    if ($saved && isset($plants[$saved])) {
      return $saved;
    }
    return (int) array_key_first($plants);
  }

  public function setActivePlant(int $id): void {
    if (isset($this->plants()[$id])) {
      $this->state->set('hamro_crusher.active_plant', $id);
    }
  }

  public function addPlant(string $name): void {
    $name = trim($name);
    if ($name === '' || !$this->entities->hasDefinition('crusher_plant')) {
      return;
    }
    $plant = $this->entities->getStorage('crusher_plant')->create([
      'name' => $name,
      'code' => 'YARD-' . strtoupper(substr(hash('crc32b', $name . microtime(TRUE)), 0, 4)),
      'is_active' => TRUE,
    ]);
    $plant->save();
    $this->setActivePlant((int) $plant->id());
  }

  /**
   * Snapshot party udharo and stock, then move the working year forward.
   */
  public function closeYear(): string {
    $closing = $this->fiscalYear();
    $parties = [];
    foreach ($this->openSales() as $entry) {
      $split = $this->filters->settlement($entry);
      if ($split['remaining'] <= 0.009) {
        continue;
      }
      $party = trim((string) $entry->get('party_name')->value) ?: 'Credit';
      $parties[$party] = ($parties[$party] ?? 0) + $split['remaining'];
    }
    $stock = [];
    foreach ($this->materials() as $id => $label) {
      $item = $this->entities->getStorage('material_item')->load($id);
      if ($item) {
        $stock[$label] = (float) $item->get('live_stock_cft')->value;
      }
    }
    $store = $this->keyValue->get('hamro_crusher_closing');
    $log = $store->get('years', []);
    $log = is_array($log) ? $log : [];
    $log[$closing] = [
      'closed_at' => \Drupal::time()->getRequestTime(),
      'parties' => $parties,
      'stock' => $stock,
    ];
    $store->set('years', $log);
    $start = (int) substr($closing, 0, 4);
    $next = sprintf('%d/%02d', $start + 1, ($start + 2) % 100);
    $this->setFiscalYear($next);
    return $next;
  }

  /**
   * @return array<string, array<string, mixed>>
   */
  public function closings(): array {
    $log = $this->keyValue->get('hamro_crusher_closing')->get('years', []);
    return is_array($log) ? $log : [];
  }

  /**
   * @return array<int, string>
   */
  public function materials(): array {
    if (!$this->entities->hasDefinition('material_item')) {
      return [];
    }
    $rows = [];
    $storage = $this->entities->getStorage('material_item');
    foreach ($storage->loadMultiple() as $item) {
      $ne = $item->hasField('name_ne') ? trim((string) $item->get('name_ne')->value) : '';
      $rows[(int) $item->id()] = trim($ne . ' ' . $item->label());
    }
    asort($rows);
    return $rows;
  }

  public function adjustStock(int $materialId, float $delta, ?int $plantId = NULL, string $action = 'adjustment', string $reason = ''): void {
    if (!$this->entities->hasDefinition('material_item') || $materialId <= 0 || abs($delta) < 0.0001) {
      return;
    }
    $result = \Drupal::service('hamro_crusher_core.stock_ledger')->apply($materialId, $delta, $action, $reason);
    if (empty($result['ok'])) {
      return;
    }
    $plant = $plantId ?: $this->activePlantId();
    $map = $this->buckets();
    $map[$plant][$materialId] = max(0, (float) ($map[$plant][$materialId] ?? 0) + $delta);
    $this->saveBuckets($map);
  }

  public function transfer(int $from, int $to, int $materialId, float $qty): void {
    if ($from === $to || $qty <= 0 || $materialId <= 0) {
      return;
    }
    $this->ensureBuckets();
    $map = $this->buckets();
    $available = (float) ($map[$from][$materialId] ?? 0);
    $move = min($qty, $available);
    if ($move <= 0) {
      throw new \RuntimeException('That yard does not have enough of this material.');
    }
    $map[$from][$materialId] = round($available - $move, 2);
    $map[$to][$materialId] = round((float) ($map[$to][$materialId] ?? 0) + $move, 2);
    $this->saveBuckets($map);
    $log = $this->keyValue->get('hamro_crusher_transfers')->get('log', []);
    $log = is_array($log) ? $log : [];
    array_unshift($log, [
      'at' => \Drupal::time()->getRequestTime(),
      'from' => $from,
      'to' => $to,
      'material' => $materialId,
      'qty' => $move,
    ]);
    $this->keyValue->get('hamro_crusher_transfers')->set('log', array_slice($log, 0, 20));
    \Drupal::service('hamro_crusher_core.stock_ledger')->note($materialId, 'adjustment', '0 CFT', 'Yard transfer of ' . $move . ' CFT');
  }

  /**
   * @return list<array<string, mixed>>
   */
  public function recentTransfers(): array {
    $log = $this->keyValue->get('hamro_crusher_transfers')->get('log', []);
    return is_array($log) ? $log : [];
  }

  /**
   * @param list<array{material: int, qty: float}> $outputs
   * @return array{yield: float, unit: float}
   */
  public function crush(int $inputMaterial, float $inputQty, array $outputs, float $inputCost): array {
    $produced = 0.0;
    foreach ($outputs as $row) {
      $produced += max(0, (float) $row['qty']);
    }
    if ($inputQty <= 0 || $produced <= 0) {
      throw new \RuntimeException('Enter the boulder used and at least one output.');
    }
    $this->adjustStock($inputMaterial, -$inputQty, NULL, 'crushing', 'Crushing input');
    foreach ($outputs as $row) {
      if ($row['qty'] > 0 && $row['material'] > 0) {
        $this->adjustStock((int) $row['material'], (float) $row['qty'], NULL, 'crushing', 'Crushing output');
      }
    }
    $yield = round($produced / $inputQty * 100, 1);
    $unit = $produced > 0 ? round($inputCost / $produced, 2) : 0.0;
    $log = $this->keyValue->get('hamro_crusher_crush')->get('log', []);
    $log = is_array($log) ? $log : [];
    array_unshift($log, [
      'at' => \Drupal::time()->getRequestTime(),
      'in' => $inputMaterial,
      'qty' => $inputQty,
      'out' => $produced,
      'yield' => $yield,
      'unit' => $unit,
    ]);
    $this->keyValue->get('hamro_crusher_crush')->set('log', array_slice($log, 0, 20));
    return ['yield' => $yield, 'unit' => $unit];
  }

  /**
   * @return list<array<string, mixed>>
   */
  public function recentCrush(): array {
    $log = $this->keyValue->get('hamro_crusher_crush')->get('log', []);
    return is_array($log) ? $log : [];
  }

  /**
   * @return array{taxable_sales: float, output_vat: float, taxable_purchase: float, input_vat: float, net: float}
   */
  public function vatSummary(string $fy): array {
    $sales = 0.0;
    $output = 0.0;
    $purchase = 0.0;
    $input = 0.0;
    foreach ($this->trades() as $entry) {
      $created = (int) $entry->get('created')->value;
      $stamp = $this->dates->adToBs((new \DateTimeImmutable('@' . $created))->setTimezone(new \DateTimeZone('Asia/Kathmandu')));
      if ($this->dates->fiscalYearLabelFromBs($stamp['year'], $stamp['month']) !== $fy) {
        continue;
      }
      if (!(bool) $entry->get('vat_applied')->value) {
        continue;
      }
      $total = (float) $entry->get('total_npr')->value;
      $taxable = round($total / 1.13, 2);
      $vat = round($total - $taxable, 2);
      $kind = (string) $entry->get('entry_kind')->value;
      $sign = in_array($kind, ['sale_return', 'purchase_return'], TRUE) ? -1 : 1;
      if (in_array($kind, ['sale', 'sale_return'], TRUE)) {
        $sales += $sign * $taxable;
        $output += $sign * $vat;
      }
      else {
        $purchase += $sign * $taxable;
        $input += $sign * $vat;
      }
    }
    return [
      'taxable_sales' => $sales,
      'output_vat' => $output,
      'taxable_purchase' => $purchase,
      'input_vat' => $input,
      'net' => round($output - $input, 2),
    ];
  }

  /**
   * @return list<array{party: string, bill: string, days: int, bucket: string, amount: float}>
   */
  public function aging(): array {
    $now = \Drupal::time()->getRequestTime();
    $rows = [];
    foreach ($this->openSales() as $entry) {
      $split = $this->filters->settlement($entry);
      if ($split['remaining'] <= 0.009) {
        continue;
      }
      $days = (int) floor(max(0, $now - (int) $entry->get('created')->value) / 86400);
      $bucket = $days <= 15 ? '0–15d' : ($days <= 30 ? '16–30d' : '30d+');
      $rows[] = [
        'party' => (string) $entry->get('party_name')->value,
        'bill' => (string) $entry->label(),
        'days' => $days,
        'bucket' => $bucket,
        'amount' => $split['remaining'],
      ];
    }
    usort($rows, static fn(array $a, array $b): int => $b['days'] <=> $a['days']);
    return $rows;
  }

  /**
   * @return array<int, object>
   */
  public function recentBills(string $kind): array {
    $rows = [];
    foreach ($this->trades() as $entry) {
      if ((string) $entry->get('entry_kind')->value === $kind) {
        $rows[] = $entry;
      }
    }
    return array_slice($rows, 0, 40);
  }

  /**
   * @return array<int, array<int, float>>
   */
  private function buckets(): array {
    $map = $this->keyValue->get('hamro_crusher_yard_stock')->get('map', []);
    return is_array($map) ? $map : [];
  }

  /**
   * @param array<int, array<int, float>> $map
   */
  private function saveBuckets(array $map): void {
    $this->keyValue->get('hamro_crusher_yard_stock')->set('map', $map);
  }

  private function ensureBuckets(): void {
    if ($this->buckets() !== []) {
      return;
    }
    $plant = $this->activePlantId();
    if ($plant <= 0 || !$this->entities->hasDefinition('material_item')) {
      return;
    }
    $map = [];
    foreach ($this->entities->getStorage('material_item')->loadMultiple() as $item) {
      $map[$plant][(int) $item->id()] = (float) $item->get('live_stock_cft')->value;
    }
    $this->saveBuckets($map);
  }

  /**
   * @return array<int, object>
   */
  private function trades(): array {
    if (!$this->entities->hasDefinition('trade_entry')) {
      return [];
    }
    $storage = $this->entities->getStorage('trade_entry');
    $ids = $storage->getQuery()->accessCheck(FALSE)->sort('created', 'DESC')->range(0, 400)->execute();
    return array_values($storage->loadMultiple($ids));
  }

  /**
   * @return array<int, object>
   */
  private function openSales(): array {
    return array_values(array_filter(
      $this->trades(),
      static fn($entry): bool => (string) $entry->get('entry_kind')->value === 'sale',
    ));
  }

}
