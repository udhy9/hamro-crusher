<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_fleet\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;

final class FleetController extends ControllerBase {

  public function board(): array {
    $rows = [];
    $storage = $this->entityTypeManager()->getStorage('plant_expense');
    $ids = $storage->getQuery()->accessCheck(FALSE)->sort('created', 'DESC')->range(0, 40)->execute();
    foreach ($storage->loadMultiple($ids) as $expense) {
      $rows[] = [
        $expense->get('expense_kind')->value,
        $expense->label(),
        $expense->get('vehicle_label')->value,
        $expense->get('amount_npr')->value,
        $expense->get('mileage')->value,
      ];
    }
    $links = [];
    foreach ([
      'fuel' => $this->t('Diesel / petrol'),
      'service' => $this->t('Servicing'),
      'payroll' => $this->t('Salary and bhatta'),
      'general' => $this->t('Plant expense'),
    ] as $kind => $label) {
      $links[] = [
        '#type' => 'link',
        '#title' => $label,
        '#url' => Url::fromRoute('hamro_crusher_fleet.add', ['expense_kind' => $kind]),
        '#prefix' => '<span class="hc-chip">',
        '#suffix' => '</span> ',
      ];
    }
    return [
      'actions' => $links,
      'table' => [
        '#type' => 'table',
        '#header' => [
          $this->t('Kind'),
          $this->t('Entry'),
          $this->t('Vehicle'),
          $this->t('NPR'),
          $this->t('km/L'),
        ],
        '#rows' => $rows,
        '#empty' => $this->t('No fuel, servicing, salary, or plant expenses yet.'),
      ],
    ];
  }

}
