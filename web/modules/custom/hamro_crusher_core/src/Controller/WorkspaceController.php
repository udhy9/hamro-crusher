<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_core\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Drupal\hamro_crusher_core\Form\BhadaPaymentForm;
use Drupal\hamro_crusher_core\Form\CrushingVoucherForm;
use Drupal\hamro_crusher_core\Form\ReturnNoteForm;
use Drupal\hamro_crusher_core\Form\YardTransferForm;
use Drupal\hamro_crusher_fleet\Form\PlantExpenseForm;
use Drupal\hamro_crusher_trade\Form\TradeEntryForm;

/**
 * Tabbed workspaces for purchase, fleet, cash, and reports.
 */
final class WorkspaceController extends ControllerBase {

  public function desk(string $tab = 'sale'): array {
    $body = match ($tab) {
      'purchase' => $this->formBuilder()->getForm(TradeEntryForm::class, 'purchase'),
      'bridge' => $this->bridgeCards(),
      'returns' => $this->formBuilder()->getForm(ReturnNoteForm::class),
      'crush' => [
        'crush' => $this->formBuilder()->getForm(CrushingVoucherForm::class),
        'transfer' => $this->formBuilder()->getForm(YardTransferForm::class),
      ],
      default => $this->formBuilder()->getForm(TradeEntryForm::class, 'sale'),
    };
    return $this->wrap('hamro_crusher_core.desk', [
      'sale' => ['Site delivery', 'tab.sale'],
      'purchase' => ['Purchase', 'tab.purchase'],
      'returns' => ['Credit & debit notes', 'tab.returns'],
      'crush' => ['Crushing & transfer', 'tab.crush'],
      'bridge' => ['Weighbridge and invoices', 'tab.bridge'],
    ], $tab, $body);
  }

  public function yard(string $tab = 'fuel'): array {
    $body = match ($tab) {
      'service' => $this->formBuilder()->getForm(PlantExpenseForm::class, 'service'),
      'salary' => $this->salary(),
      'vehicles' => $this->vehicles(),
      'bhada' => $this->bhada(),
      'pump-report' => $this->pumpReport(),
      default => $this->fuel(),
    };
    return $this->wrap('hamro_crusher_core.yard', [
      'fuel' => ['Fuel and pump', 'tab.fuel'],
      'service' => ['Servicing and repair', 'tab.service'],
      'salary' => ['Driver salary and Peski', 'tab.salary'],
      'vehicles' => ['Vehicles', 'tab.vehicles'],
      'bhada' => ['Transporter Bhada', 'tab.bhada'],
    ], $tab === 'pump-report' ? 'fuel' : $tab, $body);
  }

  public function preference(Request $request): JsonResponse {
    $uid = (int) $this->currentUser()->id();
    $store = \Drupal::service('user.data');
    if ($request->isMethod('POST')) {
      $payload = json_decode((string) $request->getContent(), TRUE);
      $payload = is_array($payload) ? $payload : [];
      $lang = ($payload['lang'] ?? '') === 'np' ? 'np' : 'en';
      $theme = ($payload['theme'] ?? '') === 'dark' ? 'dark' : 'light';
      $calendar = ($payload['calendar'] ?? '') === 'ad' ? 'ad' : 'bs';
      $store->set('hamro_crusher_core', $uid, 'ui_lang', $lang);
      $store->set('hamro_crusher_core', $uid, 'ui_theme', $theme);
      $store->set('hamro_crusher_core', $uid, 'ui_calendar', $calendar);
      if ($this->currentUser()->hasPermission('administer site configuration')) {
        \Drupal::configFactory()->getEditable('hamro_crusher.settings')->set('calendar', $calendar)->save();
      }
    }
    return new JsonResponse([
      'lang' => $store->get('hamro_crusher_core', $uid, 'ui_lang') ?: 'en',
      'theme' => $store->get('hamro_crusher_core', $uid, 'ui_theme') ?: 'light',
      'calendar' => $store->get('hamro_crusher_core', $uid, 'ui_calendar') ?: (\Drupal::config('hamro_crusher.settings')->get('calendar') ?: 'bs'),
    ]);
  }

  public function reports(): array {
    $books = \Drupal::service('hamro_crusher_core.books');
    $dates = \Drupal::service('hamro_crusher_core.nepali_date_converter');
    $requested = (string) \Drupal::request()->query->get('fy', '');
    if ($requested !== '' && isset($books->fiscalOptions()[$requested])) {
      $books->setFiscalYear($requested);
    }
    $fy = $books->fiscalYear();
    $links = [];
    foreach ($books->fiscalOptions() as $label => $title) {
      $links[] = '<a class="hc-filter' . ($label === $fy ? ' is-active' : '') . '" href="/crusher/reports?fy=' . rawurlencode($label) . '">' . $title . '</a>';
    }
    $vat = $books->vatSummary($fy);
    $cards = '';
    foreach ([
      'Taxable sales' => $vat['taxable_sales'],
      '13% output VAT' => $vat['output_vat'],
      'Taxable purchases' => $vat['taxable_purchase'],
      '13% input VAT' => $vat['input_vat'],
      'Net VAT payable to IRD' => $vat['net'],
    ] as $label => $amount) {
      $cards .= '<article><span>' . $label . '</span><b>' . $dates->formatNpr($amount) . '</b></article>';
    }
    $rows = [];
    foreach ($books->aging() as $row) {
      $rows[] = [$row['party'], $row['bill'], $row['bucket'], (string) $row['days'], $dates->formatNpr($row['amount'])];
    }
    $plants = $books->plants();
    $active = $plants[$books->activePlantId()] ?? '';
    return [
      'switcher' => [
        '#markup' => '<div class="hc-report-bar"><span class="hc-badge">Yard · ' . htmlspecialchars($active, ENT_QUOTES) . '</span><nav class="hc-preset-tray">' . implode('', $links) . '</nav></div>',
      ],
      'vat' => [
        '#markup' => '<section class="hc-card hc-vat"><header>Nepal VAT summary · FY ' . htmlspecialchars($fy, ENT_QUOTES) . '</header><div class="hc-move-stats">' . $cards . '</div></section>',
      ],
      'aging' => [
        '#type' => 'table',
        '#caption' => $this->t('Bill-by-bill receivable aging'),
        '#header' => [$this->t('Party'), $this->t('Bill'), $this->t('Bucket'), $this->t('Days'), $this->t('Udharo')],
        '#rows' => $rows,
        '#empty' => $this->t('No open udharo.'),
      ],
      'pump' => $this->pumpReport()['table'],
      'sites' => $this->siteReport(),
      'maintain' => $this->maintenanceReport(),
      'ird' => [
        '#markup' => '<p><a class="hc-text-link" href="/admin/crusher/ird">IRD sales and purchase register</a></p>',
      ],
      '#cache' => ['max-age' => 0],
    ];
  }

  /**
   * @param array<string, array{0: string, 1: string}> $tabs
   */
  private function wrap(string $route, array $tabs, string $active, array $body): array {
    $links = [];
    foreach ($tabs as $id => [$label, $key]) {
      $links[$id] = [
        '#type' => 'link',
        '#title' => $label,
        '#url' => Url::fromRoute($route, ['tab' => $id]),
        '#attributes' => [
          'class' => ['hc-tab', $id === $active ? 'is-active' : ''],
          'data-i18n' => $key,
        ],
      ];
    }
    return [
      'tabs' => [
        '#type' => 'container',
        '#attributes' => ['class' => ['hc-tabs']],
        'links' => $links,
      ],
      'body' => $body,
      '#cache' => ['max-age' => 0],
    ];
  }

  private function fuel(): array {
    return [
      'report' => [
        '#type' => 'link',
        '#title' => $this->t('Pump-wise report'),
        '#url' => Url::fromRoute('hamro_crusher_core.yard', ['tab' => 'pump-report']),
        '#attributes' => ['class' => ['hc-text-link'], 'data-i18n' => 'tab.pumpReport'],
        '#prefix' => '<p>',
        '#suffix' => '</p>',
      ],
      'form' => $this->formBuilder()->getForm(PlantExpenseForm::class, 'fuel'),
    ];
  }

  private function salary(): array {
    $rows = [];
    if ($this->entityTypeManager()->hasDefinition('plant_expense')) {
      $storage = $this->entityTypeManager()->getStorage('plant_expense');
      $ids = $storage->getQuery()->accessCheck(FALSE)->sort('created', 'DESC')->range(0, 40)->execute();
      foreach ($storage->loadMultiple($ids) as $expense) {
        $kind = (string) $expense->get('expense_kind')->value;
        if (!in_array($kind, ['payroll', 'general'], TRUE) && (float) $expense->get('peski')->value <= 0) {
          continue;
        }
        if ($kind === 'fuel' || $kind === 'service' || $kind === 'repair') {
          continue;
        }
        $rows[] = [
          $expense->get('driver_name')->value ?: $expense->label(),
          $expense->get('paid_at')->value,
          $expense->get('peski')->value,
          $expense->get('amount_npr')->value,
        ];
      }
    }
    return [
      'summary' => [
        '#type' => 'table',
        '#caption' => $this->t('Peski and payouts already on the driver ledger'),
        '#header' => [$this->t('Driver'), $this->t('When'), $this->t('Peski'), $this->t('Amount')],
        '#rows' => $rows,
        '#empty' => $this->t('No driver peski or salary yet.'),
      ],
      'form' => $this->formBuilder()->getForm(PlantExpenseForm::class, 'payroll'),
    ];
  }

  private function vehicles(): array {
    $rows = [];
    if ($this->entityTypeManager()->hasDefinition('fleet_machinery')) {
      foreach ($this->entityTypeManager()->getStorage('fleet_machinery')->loadMultiple() as $machine) {
        $ownership = $machine->hasField('ownership') ? (string) $machine->get('ownership')->value : 'own';
        $rows[] = [
          $machine->label(),
          ucfirst((string) $machine->get('machine_type')->value),
          $ownership === 'hired' ? 'Hired' : 'Own',
          $machine->get('license_plate')->value,
          $machine->get('capacity_cft')->value . ' CFT',
          [
            'data' => [
              '#type' => 'link',
              '#title' => $this->t('Edit'),
              '#url' => $machine->toUrl('edit-form'),
              '#attributes' => ['class' => ['hc-row-action']],
            ],
          ],
        ];
      }
    }
    return [
      'add' => [
        '#type' => 'link',
        '#title' => $this->t('+ Add'),
        '#url' => Url::fromRoute('entity.fleet_machinery.add_form'),
        '#attributes' => ['class' => ['hc-add', 'hc-add-inline']],
      ],
      'table' => [
        '#type' => 'table',
        '#header' => [$this->t('Vehicle'), $this->t('Type'), $this->t('Ownership'), $this->t('Gadi no.'), $this->t('CFT'), $this->t('Action')],
        '#rows' => $rows,
        '#empty' => $this->t('No vehicles yet.'),
      ],
    ];
  }

  /**
   * @return array<string, mixed>
   */
  private function bhada(): array {
    $hired = [];
    if ($this->entityTypeManager()->hasDefinition('fleet_machinery')) {
      foreach ($this->entityTypeManager()->getStorage('fleet_machinery')->loadMultiple() as $machine) {
        if (!$machine->hasField('ownership') || $machine->get('ownership')->value !== 'hired') {
          continue;
        }
        $plate = mb_strtolower(trim((string) ($machine->get('license_plate')->value ?: $machine->label())));
        $hired[$plate] = [
          'name' => $machine->label(),
          'owner' => (string) ($machine->get('transporter')->value ?: ''),
          'plate' => (string) ($machine->get('license_plate')->value ?: $machine->label()),
          'trips' => 0,
          'gross' => 0.0,
          'deducted' => 0.0,
          'paid' => 0.0,
        ];
      }
    }
    $match = static function (string $label) use ($hired): ?string {
      $key = mb_strtolower(trim($label));
      if ($key === '') {
        return NULL;
      }
      foreach ($hired as $plate => $row) {
        if ($key === $plate || str_contains($key, $plate) || str_contains($plate, $key)) {
          return $plate;
        }
      }
      return NULL;
    };
    if ($hired && $this->entityTypeManager()->hasDefinition('trade_entry')) {
      foreach ($this->entityTypeManager()->getStorage('trade_entry')->loadMultiple() as $entry) {
        $plate = $match((string) $entry->get('vehicle_no')->value);
        if ($plate === NULL) {
          continue;
        }
        $hired[$plate]['trips'] += max(0, (int) round((float) $entry->get('trips')->value));
        $hired[$plate]['gross'] += $entry->hasField('freight_npr') ? (float) $entry->get('freight_npr')->value : 0;
      }
    }
    if ($hired && $this->entityTypeManager()->hasDefinition('plant_expense')) {
      foreach ($this->entityTypeManager()->getStorage('plant_expense')->loadMultiple() as $expense) {
        $plate = $match((string) $expense->get('vehicle_label')->value);
        if ($plate === NULL) {
          continue;
        }
        $amount = (float) $expense->get('amount_npr')->value;
        $title = (string) $expense->label();
        if (str_starts_with($title, 'Bhada paid')) {
          $hired[$plate]['paid'] += $amount;
        }
        elseif ($expense->get('expense_kind')->value === 'fuel' || (float) $expense->get('peski')->value > 0) {
          $hired[$plate]['deducted'] += $amount;
        }
      }
    }
    $dates = \Drupal::service('hamro_crusher_core.nepali_date_converter');
    $rows = [];
    foreach ($hired as $row) {
      $net = $row['gross'] - $row['deducted'] - $row['paid'];
      $rows[] = [
        $row['name'] . ($row['owner'] !== '' ? ' · ' . $row['owner'] : ''),
        $row['plate'],
        $row['trips'],
        $dates->formatNpr($row['gross']),
        $dates->formatNpr($row['deducted']),
        $dates->formatNpr($row['paid']),
        $dates->formatNpr($net),
      ];
    }
    return [
      'table' => [
        '#type' => 'table',
        '#caption' => $this->t('Hired tipper freight'),
        '#header' => [
          $this->t('Vehicle / owner'),
          $this->t('Gadi no.'),
          $this->t('Trips'),
          $this->t('Gross bhada'),
          $this->t('Diesel / peski'),
          $this->t('Paid'),
          $this->t('Net payable'),
        ],
        '#rows' => $rows,
        '#empty' => $this->t('No hired vehicles yet. Mark a vehicle as Hired (Bhada) on the Vehicles tab.'),
      ],
      'pay' => $this->formBuilder()->getForm(BhadaPaymentForm::class),
    ];
  }

  /**
   * @return array<string, mixed>
   */
  private function pumpReport(): array {
    $groups = [];
    if ($this->entityTypeManager()->hasDefinition('plant_expense')) {
      $storage = $this->entityTypeManager()->getStorage('plant_expense');
      $ids = $storage->getQuery()->accessCheck(FALSE)->condition('expense_kind', 'fuel')->execute();
      foreach ($storage->loadMultiple($ids) as $expense) {
        $pump = (string) ($expense->get('counterparty')->value ?: 'Pump');
        $groups[$pump]['liters'] = ($groups[$pump]['liters'] ?? 0) + (float) $expense->get('liters')->value;
        $groups[$pump]['amount'] = ($groups[$pump]['amount'] ?? 0) + (float) $expense->get('amount_npr')->value;
        $advance = $expense->hasField('pump_advance') ? (float) $expense->get('pump_advance')->value : 0;
        $groups[$pump]['advance'] = ($groups[$pump]['advance'] ?? 0) + $advance;
      }
    }
    $rows = [];
    foreach ($groups as $pump => $totals) {
      $rows[] = [$pump, $totals['liters'], number_format($totals['amount'], 2), number_format($totals['advance'], 2)];
    }
    return [
      'table' => [
        '#type' => 'table',
        '#caption' => $this->t('Pump-wise fuel'),
        '#header' => [$this->t('Pump'), $this->t('Liters'), $this->t('Amount NPR'), $this->t('Pump advance')],
        '#rows' => $rows,
        '#empty' => $this->t('No fuel entries yet.'),
      ],
    ];
  }

  private function siteReport(): array {
    $groups = [];
    if ($this->entityTypeManager()->hasDefinition('trade_entry')) {
      $storage = $this->entityTypeManager()->getStorage('trade_entry');
      $ids = $storage->getQuery()->accessCheck(FALSE)->condition('entry_kind', 'sale')->execute();
      foreach ($storage->loadMultiple($ids) as $entry) {
        $site = $entry->hasField('site_name') ? (string) $entry->get('site_name')->value : '';
        $site = $site !== '' ? $site : (string) $entry->get('party_name')->value;
        $groups[$site] = ($groups[$site] ?? 0) + (float) $entry->get('total_npr')->value;
      }
    }
    $rows = [];
    foreach ($groups as $site => $total) {
      $rows[] = [$site, number_format($total, 2)];
    }
    return [
      '#type' => 'table',
      '#caption' => $this->t('Site-wise delivery'),
      '#header' => [$this->t('Site'), $this->t('NPR')],
      '#rows' => $rows,
      '#empty' => $this->t('No deliveries yet.'),
    ];
  }

  private function maintenanceReport(): array {
    $groups = [];
    if ($this->entityTypeManager()->hasDefinition('plant_expense')) {
      $storage = $this->entityTypeManager()->getStorage('plant_expense');
      $ids = $storage->getQuery()->accessCheck(FALSE)->condition('expense_kind', ['service', 'repair'], 'IN')->execute();
      foreach ($storage->loadMultiple($ids) as $expense) {
        $vehicle = (string) ($expense->get('vehicle_label')->value ?: 'Vehicle');
        $groups[$vehicle] = ($groups[$vehicle] ?? 0) + (float) $expense->get('amount_npr')->value;
      }
    }
    $rows = [];
    foreach ($groups as $vehicle => $total) {
      $rows[] = [$vehicle, number_format($total, 2)];
    }
    return [
      '#type' => 'table',
      '#caption' => $this->t('Vehicle maintenance cost'),
      '#header' => [$this->t('Gadi no.'), $this->t('NPR')],
      '#rows' => $rows,
      '#empty' => $this->t('No servicing or repair yet.'),
    ];
  }

  private function bridgeCards(): array {
    return [
      '#type' => 'container',
      '#attributes' => ['class' => ['hc-bento-grid']],
      'scale' => [
        '#type' => 'inline_template',
        '#template' => '<a class="hc-bento hc-bento-body" href="{{ url }}"><h2>{{ title }}</h2><p>{{ text }}</p></a>',
        '#context' => [
          'url' => Url::fromRoute('hamro_crusher_weighbridge.console')->toString(),
          'title' => $this->t('Weighbridge'),
          'text' => $this->t('Gross, tare, and net at the gate.'),
        ],
      ],
      'ird' => [
        '#type' => 'inline_template',
        '#template' => '<a class="hc-bento hc-bento-body" href="{{ url }}"><h2>{{ title }}</h2><p>{{ text }}</p></a>',
        '#context' => [
          'url' => Url::fromRoute('hamro_crusher_ird_billing.overview')->toString(),
          'title' => $this->t('IRD invoices'),
          'text' => $this->t('VAT and PAN tax invoices.'),
        ],
      ],
    ];
  }

}
