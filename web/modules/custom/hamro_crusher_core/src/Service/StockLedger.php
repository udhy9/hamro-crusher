<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_core\Service;

use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\hamro_crusher_core\Entity\MaterialItemInterface;

/**
 * Append-only stock history for material live stock movements.
 */
final class StockLedger {

  public function __construct(
    private readonly Connection $database,
    private readonly EntityTypeManagerInterface $entities,
    private readonly AccountProxyInterface $currentUser,
    private readonly NepaliDateConverter $dates,
  ) {}

  /**
   * Moves live stock and writes one ledger row.
   *
   * @return array<string, mixed>
   */
  public function apply(int $materialId, float $delta, string $action, string $reason, string $qtyLabel = ''): array {
    $item = $this->load($materialId);
    if (!$item) {
      return ['ok' => FALSE, 'message' => 'Material was not found.'];
    }
    $unit = $this->unit($item);
    $current = (float) $item->get('live_stock_cft')->value;
    $next = max(0, round($current + $delta, 3));
    $applied = round($next - $current, 3);
    $item->set('live_stock_cft', (string) $next);
    $density = (float) $item->get('kg_per_cft')->value;
    if ($unit !== 'Pcs' && $density > 0) {
      $item->set('live_stock_kg', (string) round($next * $density, 3));
    }
    $item->save();
    $label = $qtyLabel !== '' ? $qtyLabel : $this->formatChange($applied, $unit);
    $this->insert($item, $action, $applied, $label, $next, $reason);
    return [
      'ok' => TRUE,
      'balance' => $next,
      'unit' => $unit,
      'change' => $label,
    ];
  }

  /**
   * Records a rate or density edit without changing the quantity on hand.
   */
  public function note(int $materialId, string $action, string $change, string $reason): void {
    $item = $this->load($materialId);
    if (!$item) {
      return;
    }
    $this->insert($item, $action, 0, $change, (float) $item->get('live_stock_cft')->value, $reason);
  }

  /**
   * Writes an immutable ledger row after a direct live-stock edit on the form.
   *
   * Stock on the material entity must already be saved to $newQty.
   */
  public function recordManualEdit(int $materialId, float $oldQty, float $newQty, string $reason = 'Manual stock edit / opening balance update'): void {
    $item = $this->load($materialId);
    if (!$item) {
      return;
    }
    $old = round($oldQty, 3);
    $next = max(0, round($newQty, 3));
    $delta = round($next - $old, 3);
    if (abs($delta) < 0.001) {
      return;
    }
    $action = abs($old) < 0.001 ? 'opening_stock' : 'manual_edit';
    $unit = $this->unit($item);
    $this->insert($item, $action, $delta, $this->formatChange($delta, $unit), $next, $reason);
  }

  /**
   * @return list<array<string, mixed>>
   */
  public function history(int $materialId): array {
    if (!$this->database->schema()->tableExists('hamro_crusher_stock_ledger')) {
      return [];
    }
    $query = $this->database->select('hamro_crusher_stock_ledger', 'l')
      ->fields('l')
      ->condition('material_id', $materialId)
      ->orderBy('id', 'DESC');
    return $query->execute()->fetchAll(\PDO::FETCH_ASSOC) ?: [];
  }

  private function insert(MaterialItemInterface $item, string $action, float $delta, string $change, float $balance, string $reason): void {
    if (!$this->database->schema()->tableExists('hamro_crusher_stock_ledger')) {
      return;
    }
    $now = $this->dates->now();
    $name = $this->currentUser->getAccountName() ?: 'system';
    $this->database->insert('hamro_crusher_stock_ledger')->fields([
      'material_id' => (int) $item->id(),
      'date_bs' => (string) ($now['bs']['formatted'] ?? ''),
      'date_ad' => (string) ($now['ad'] ?? ''),
      'changed' => (int) ($now['ad_timestamp'] ?? time()),
      'action_type' => $action,
      'qty_change' => $change,
      'qty_delta' => $delta,
      'unit' => $this->unit($item),
      'balance_after' => $balance,
      'reference' => mb_substr($reason, 0, 255),
      'uid' => (int) $this->currentUser->id(),
      'username' => mb_substr($name, 0, 64),
    ])->execute();
  }

  private function load(int $materialId): ?MaterialItemInterface {
    if ($materialId <= 0 || !$this->entities->hasDefinition('material_item')) {
      return NULL;
    }
    $item = $this->entities->getStorage('material_item')->load($materialId);
    return $item instanceof MaterialItemInterface ? $item : NULL;
  }

  private function unit(MaterialItemInterface $item): string {
    $mode = $item->hasField('billing_mode') ? (string) $item->get('billing_mode')->value : 'cft';
    return $mode === 'piece' ? 'Pcs' : 'CFT';
  }

  private function formatChange(float $delta, string $unit): string {
    $shown = abs($delta - round($delta)) < 0.001 ? (string) (int) round($delta) : rtrim(rtrim(number_format($delta, 1, '.', ''), '0'), '.');
    if ($delta > 0 && !str_starts_with($shown, '+')) {
      $shown = '+' . $shown;
    }
    return $shown . ' ' . $unit;
  }

}
