<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_core\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;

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
    $add = '/admin/crusher/materials/add';
    try {
      $add = Url::fromRoute('entity.material_item.add_form')->toString();
    }
    catch (\Throwable) {
      $add = '/admin/crusher/materials';
    }
    $dates = \Drupal::service('hamro_crusher_core.nepali_date_converter');
    $rows = [];
    if ($this->entityTypeManager()->hasDefinition('material_item')) {
      foreach ($this->entityTypeManager()->getStorage('material_item')->loadMultiple() as $item) {
        $type = (string) $item->get('material_type')->value;
        if ($family !== 'all' && $type !== $family) {
          continue;
        }
        $mode = $item->hasField('billing_mode') ? (string) $item->get('billing_mode')->value : 'cft';
        $unit = $mode === 'piece' ? 'Pcs' : 'CFT';
        $rows[] = [
          (string) $item->label(),
          $pills[$type] ?? $type,
          rtrim(rtrim(number_format((float) $item->get('kg_per_cft')->value, 2, '.', ''), '0'), '.') . ' kg/CFT',
          number_format((float) $item->get('live_stock_cft')->value, 0) . ' ' . $unit,
          $dates->formatNpr((float) $item->get('sale_rate_npr')->value) . ' / ' . $unit,
        ];
      }
    }
    return [
      'lead' => [
        '#markup' => '<div class="hc-catalog-bar"><div><h2>Materials &amp; rates</h2><p class="hc-lead">सामग्री र दर</p></div><a class="hc-btn-solid" href="' . htmlspecialchars($add, ENT_QUOTES) . '">+ Add Material</a></div><div class="hc-preset-tray">' . $links . '</div>',
      ],
      'table' => [
        '#type' => 'table',
        '#header' => ['Material', 'Category', 'Density', 'Yard stock', ['data' => 'Selling rate', 'class' => ['hc-num']]],
        '#rows' => array_map(static function (array $row): array {
          $row[4] = ['data' => $row[4], 'class' => ['hc-num']];
          return $row;
        }, $rows),
        '#empty' => $this->t('No materials in this category yet.'),
        '#attributes' => ['class' => ['hc-fin']],
      ],
      '#cache' => ['max-age' => 0],
    ];
  }

}
