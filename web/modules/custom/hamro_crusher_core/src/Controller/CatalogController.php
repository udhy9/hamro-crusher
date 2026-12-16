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
        $rows[] = [
          (string) $item->label(),
          $pills[$type] ?? $type,
          rtrim(rtrim(number_format((float) $item->get('kg_per_cft')->value, 2, '.', ''), '0'), '.') . ' kg/CFT',
          [
            'data' => number_format($stock, 0) . ' ' . $unit,
            'class' => ['hc-num'],
          ],
          [
            'data' => Markup::create('<button type="button" class="hc-rate" data-material-rate data-id="' . (int) $item->id() . '" data-rate="' . $rateWhole . '" data-unit="' . htmlspecialchars($unit, ENT_QUOTES) . '">' . $label . '</button>'),
            'class' => ['hc-num'],
          ],
          [
            'data' => Markup::create('<a class="hc-row-action" href="' . htmlspecialchars($edit, ENT_QUOTES) . '">Edit</a>'),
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
      '#cache' => ['max-age' => 0],
    ];
  }

  /**
   * Saves the current selling rate. Past bills keep the rate they were posted with.
   */
  public function saveRate(MaterialItemInterface $material_item, Request $request): JsonResponse {
    $payload = json_decode($request->getContent(), TRUE);
    $rate = max(0, (int) round((float) (is_array($payload) ? ($payload['rate'] ?? 0) : 0)));
    $material_item->set('sale_rate_npr', $rate);
    $material_item->save();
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
