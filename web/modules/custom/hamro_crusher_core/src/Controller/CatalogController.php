<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_core\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Render\Markup;
use Drupal\Core\Url;
use Drupal\hamro_crusher_core\Entity\MaterialItemInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Materials and rates, one step under the dashboard.
 */
final class CatalogController extends ControllerBase {

  public function page(): array {
    $family = (string) \Drupal::request()->query->get('family', 'all');
    $pills = [
      'all' => 'All',
      'baluwa' => 'Baluwa',
      'roda' => 'Roda',
      'chips' => 'Chips',
      'itta' => 'Itta',
      'base' => 'Base',
      'sub_base' => 'Sub-Base',
      'dhunga' => 'Dhunga',
      'natural' => 'Natural',
    ];
    $links = '';
    foreach ($pills as $key => $label) {
      $active = $family === $key ? ' is-active' : '';
      $links .= '<a class="hc-filter' . $active . '" href="/crusher/materials?family=' . $key . '">' . $label . '</a>';
    }
    $add = '/admin/crusher/material/add';
    try {
      $add = Url::fromRoute('entity.material_item.add_form')->toString();
    }
    catch (\Throwable) {
      $add = '/admin/crusher/material/add';
    }
    $dates = \Drupal::service('hamro_crusher_core.nepali_date_converter');
    $rows = [];
    if ($this->entityTypeManager()->hasDefinition('material_item')) {
      foreach ($this->entityTypeManager()->getStorage('material_item')->loadMultiple() as $item) {
        if (!$item instanceof MaterialItemInterface) {
          continue;
        }
        $type = (string) $item->get('material_type')->value;
        if ($family !== 'all' && $type !== $family) {
          continue;
        }
        $mode = $item->hasField('billing_mode') ? (string) $item->get('billing_mode')->value : 'cft';
        $unit = $mode === 'piece' ? 'Pcs' : 'CFT';
        $stock = (float) $item->get('live_stock_cft')->value;
        $rate = (float) $item->get('sale_rate_npr')->value;
        $rateWhole = (string) (int) round($rate);
        $edit = '/admin/crusher/material/' . $item->id() . '/edit';
        try {
          $edit = Url::fromRoute('entity.material_item.edit_form', ['material_item' => $item->id()])->toString();
        }
        catch (\Throwable) {
        }
        $label = htmlspecialchars($dates->formatNpr($rate) . ' / ' . $unit, ENT_QUOTES);
        $safeName = htmlspecialchars($item->label(), ENT_QUOTES);
        $id = (int) $item->id();
        $rows[] = [
          (string) $item->label(),
          $pills[$type] ?? $type,
          rtrim(rtrim(number_format((float) $item->get('kg_per_cft')->value, 2, '.', ''), '0'), '.') . ' kg/CFT',
          [
            'data' => number_format($stock, 0) . ' ' . $unit,
            'class' => ['hc-num'],
          ],
          [
            'data' => Markup::create('<button type="button" class="hc-rate" data-material-rate data-id="' . $id . '" data-rate="' . $rateWhole . '" data-unit="' . htmlspecialchars($unit, ENT_QUOTES) . '">' . $label . '</button>'),
            'class' => ['hc-num'],
          ],
          [
            'data' => Markup::create('<span class="hc-row-actions"><button type="button" class="hc-row-action" data-add-stock data-id="' . $id . '" data-name="' . $safeName . '" data-unit="' . htmlspecialchars($unit, ENT_QUOTES) . '">+ Add Stock</button><button type="button" class="hc-row-action" data-stock-history data-id="' . $id . '" data-name="' . $safeName . '">History</button><a class="hc-row-action" href="' . htmlspecialchars($edit, ENT_QUOTES) . '">Edit</a></span>'),
            'class' => ['hc-actions'],
          ],
        ];
      }
    }
    return [
      'lead' => [
        '#markup' => '<div class="hc-catalog-bar"><h2 class="hc-catalog-title">Materials &amp; rates <span class="hc-lead">• सामग्री र दर</span></h2></div><div class="hc-preset-tray">' . $links . '</div>',
      ],
      'table' => [
        '#type' => 'table',
        '#header' => [
          'Material',
          'Category',
          'Density',
          ['data' => 'Yard stock', 'class' => ['hc-num']],
          ['data' => 'Selling rate', 'class' => ['hc-num']],
          ['data' => 'Actions', 'class' => ['hc-actions']],
        ],
        '#rows' => $rows,
        '#empty' => $this->t('No materials in this category yet.'),
        '#attributes' => [
          'class' => ['hc-fin'],
          'data-add-url' => $add,
          'data-add-label' => '+ Add Material',
        ],
      ],
      'stock_ui' => [
        '#markup' => Markup::create('<div class="hc-modal is-closed" id="hc-stock-modal"><div class="hc-modal-card"><h2>Add stock</h2><p data-stock-title></p><label>Quantity<input type="number" min="1" step="1" data-stock-qty value="1"></label><div class="hc-chips"><button type="button" data-stock-reason="Opening Stock">Opening Stock</button><button type="button" data-stock-reason="Extra Quarry Load">Extra Quarry Load</button><button type="button" data-stock-reason="Physical Yard Count Correction">Physical Yard Count Correction</button></div><label>Reason<input type="text" data-stock-note value="Opening Stock"></label><div class="hc-modal-actions"><button type="button" class="hc-ota-check" data-stock-save>Save stock</button><button type="button" class="hc-wipe-cancel" data-modal-close>Cancel</button></div></div></div><div class="hc-modal is-closed" id="hc-ledger-modal"><div class="hc-modal-card"><h2>Stock history</h2><p data-ledger-title></p><div data-ledger-body></div><div class="hc-modal-actions"><a class="hc-row-action" data-ledger-csv href="#">Export CSV</a><button type="button" class="hc-wipe-cancel" data-modal-close>Close</button></div></div></div>'),
      ],
      '#cache' => ['max-age' => 0],
    ];
  }

  /**
   * Adds quantity and writes a ledger row for the signed-in user.
   */
  public function addStock(MaterialItemInterface $material_item, Request $request): JsonResponse {
    $payload = json_decode($request->getContent(), TRUE);
    $qty = (float) (is_array($payload) ? ($payload['qty'] ?? 0) : 0);
    $reason = trim((string) (is_array($payload) ? ($payload['reason'] ?? 'Opening Stock') : 'Opening Stock'));
    if ($qty <= 0) {
      return new JsonResponse(['ok' => FALSE, 'message' => 'Enter a quantity greater than zero.'], 422);
    }
    $result = \Drupal::service('hamro_crusher_core.stock_ledger')->apply((int) $material_item->id(), $qty, 'stock_added', $reason !== '' ? $reason : 'Opening Stock');
    return new JsonResponse($result);
  }

  /**
   * Ledger rows for the history drawer.
   */
  public function history(MaterialItemInterface $material_item): JsonResponse {
    return new JsonResponse([
      'ok' => TRUE,
      'name' => $material_item->label(),
      'rows' => \Drupal::service('hamro_crusher_core.stock_ledger')->history((int) $material_item->id()),
    ]);
  }

  /**
   * UTF-8 CSV of one material's stock history.
   */
  public function historyCsv(MaterialItemInterface $material_item): \Symfony\Component\HttpFoundation\Response {
    $rows = \Drupal::service('hamro_crusher_core.stock_ledger')->history((int) $material_item->id());
    $csv = "\xEF\xBB\xBF" . "Date BS,Date AD,Action,Change,New Balance,By User,Reason\n";
    foreach ($rows as $row) {
      $csv .= implode(',', array_map(static function ($value): string {
        return '"' . str_replace('"', '""', (string) $value) . '"';
      }, [
        $row['date_bs'] ?? '',
        $row['date_ad'] ?? '',
        $row['action_type'] ?? '',
        $row['qty_change'] ?? '',
        $row['balance_after'] ?? '',
        $row['username'] ?? '',
        $row['reference'] ?? '',
      ])) . "\n";
    }
    $safe = preg_replace('/[^A-Za-z0-9_-]+/', '-', strtolower($material_item->label())) ?: 'material';
    return new \Symfony\Component\HttpFoundation\Response($csv, 200, [
      'Content-Type' => 'text/csv; charset=UTF-8',
      'Content-Disposition' => 'attachment; filename="stock-' . $safe . '.csv"',
    ]);
  }

  /**
   * Warns when a new material name matches one already in the catalog.
   */
  public function similar(Request $request): JsonResponse {
    $query = mb_strtolower(trim((string) $request->query->get('q', '')));
    if ($query === '' || !$this->entityTypeManager()->hasDefinition('material_item')) {
      return new JsonResponse(['match' => NULL]);
    }
    $best = NULL;
    $bestScore = 0;
    foreach ($this->entityTypeManager()->getStorage('material_item')->loadMultiple() as $item) {
      if (!$item instanceof MaterialItemInterface) {
        continue;
      }
      $name = mb_strtolower(trim($item->label()));
      $score = 0;
      if ($name === $query) {
        $score = 100;
      }
      elseif (strlen($query) >= 4 && (str_contains($name, $query) || str_contains($query, $name))) {
        $score = 80;
      }
      elseif (strlen($query) >= 4 && levenshtein($name, $query) <= 2) {
        $score = 70;
      }
      if ($score > $bestScore) {
        $mode = $item->hasField('billing_mode') ? (string) $item->get('billing_mode')->value : 'cft';
        $bestScore = $score;
        $best = [
          'id' => (int) $item->id(),
          'name' => $item->label(),
          'stock' => number_format((float) $item->get('live_stock_cft')->value, 0),
          'unit' => $mode === 'piece' ? 'Pcs' : 'CFT',
        ];
      }
    }
    return new JsonResponse(['match' => $bestScore >= 70 ? $best : NULL]);
  }

  /**
   * Saves the current selling rate. Past bills keep the rate they were posted with.
   */
  public function saveRate(MaterialItemInterface $material_item, Request $request): JsonResponse {
    $payload = json_decode($request->getContent(), TRUE);
    $rate = max(0, (int) round((float) (is_array($payload) ? ($payload['rate'] ?? 0) : 0)));
    $old = (float) $material_item->get('sale_rate_npr')->value;
    $material_item->set('sale_rate_npr', $rate);
    $material_item->save();
    if (abs($old - $rate) >= 0.5) {
      \Drupal::service('hamro_crusher_core.stock_ledger')->note((int) $material_item->id(), 'rate_edit', 'Rate ' . (int) round($old) . ' → ' . $rate, 'Selling rate edit');
    }
    $mode = $material_item->hasField('billing_mode') ? (string) $material_item->get('billing_mode')->value : 'cft';
    $unit = $mode === 'piece' ? 'Pcs' : 'CFT';
    $label = \Drupal::service('hamro_crusher_core.nepali_date_converter')->formatNpr((float) $rate) . ' / ' . $unit;
    return new JsonResponse([
      'ok' => TRUE,
      'rate' => $rate,
      'label' => $label,
    ]);
  }

}
