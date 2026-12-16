<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_fleet\Form;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\hamro_crusher_core\Service\NepaliDateConverter;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * One form for diesel, servicing, salary, and general plant costs.
 */
final class PlantExpenseForm extends FormBase {

  public function __construct(
    private readonly EntityTypeManagerInterface $entities,
    private readonly NepaliDateConverter $money,
  ) {}

  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('entity_type.manager'),
      $container->get('hamro_crusher_core.nepali_date_converter'),
    );
  }

  public function getFormId(): string {
    return 'hamro_crusher_plant_expense';
  }

  public function buildForm(array $form, FormStateInterface $form_state, string $expense_kind = 'general'): array {
    $kind = in_array($expense_kind, ['fuel', 'service', 'payroll', 'general'], TRUE) ? $expense_kind : 'general';
    $titles = [
      'fuel' => $this->t('Petrol and diesel log'),
      'service' => $this->t('Vehicle servicing'),
      'payroll' => $this->t('Driver salary and bhatta'),
      'general' => $this->t('Plant expense'),
    ];
    $form['expense_kind'] = ['#type' => 'value', '#value' => $kind];
    $form['heading'] = ['#markup' => '<h2>' . $titles[$kind] . '</h2>'];
    $form['vehicle_label'] = ['#type' => 'textfield', '#title' => $this->t('Vehicle or machine')];
    $form['counterparty'] = [
      '#type' => 'textfield',
      '#title' => match ($kind) {
        'fuel' => $this->t('Pump or station'),
        'service' => $this->t('Garage or workshop'),
        'payroll' => $this->t('Pay period'),
        default => $this->t('Payee'),
      },
    ];
    $form['detail'] = [
      '#type' => 'textfield',
      '#title' => match ($kind) {
        'fuel' => $this->t('Fuel type'),
        'service' => $this->t('Service type'),
        'payroll' => $this->t('Notes'),
        default => $this->t('Expense (royalty, electricity, labour, office)'),
      },
      '#default_value' => $kind === 'fuel' ? 'Diesel' : '',
    ];
    if ($kind === 'fuel') {
      $form['detail']['#type'] = 'select';
      $form['detail']['#title'] = $this->t('Fuel type');
      $form['detail']['#options'] = ['Diesel' => 'Diesel', 'Petrol' => 'Petrol'];
      $form['detail']['#default_value'] = 'Diesel';
      $form['counterparty']['#title'] = $this->t('Pump name');
      $form['counterparty']['#required'] = TRUE;
      $form['liters'] = ['#type' => 'number', '#title' => $this->t('Liters'), '#step' => '0.01', '#required' => TRUE];
      $form['rate'] = ['#type' => 'number', '#title' => $this->t('Rate per liter'), '#step' => '0.01', '#required' => TRUE];
      $form['pump_advance'] = ['#type' => 'number', '#title' => $this->t('Pump advance (NPR)'), '#step' => '1', '#min' => 0, '#default_value' => 0, '#attributes' => ['placeholder' => '0']];
      $form['opening_reading'] = ['#type' => 'number', '#title' => $this->t('Opening KM or hour meter'), '#step' => '0.1'];
      $form['closing_reading'] = ['#type' => 'number', '#title' => $this->t('Closing KM or hour meter'), '#step' => '0.1'];
      $form['paid_at'] = ['#type' => 'textfield', '#title' => $this->t('Date and time'), '#default_value' => date('Y-m-d H:i')];
    }
    elseif ($kind === 'payroll') {
      [$fleetOptions, $fleetMap] = $this->salaryFleet();
      $form['vehicle_label']['#type'] = 'select';
      $form['vehicle_label']['#options'] = $fleetOptions;
      $form['vehicle_label']['#attributes']['data-salary-fleet'] = json_encode($fleetMap);
      $form['driver_name'] = ['#type' => 'textfield', '#title' => $this->t('Driver name'), '#required' => TRUE];
      $form['paid_at'] = [
        '#type' => 'textfield',
        '#title' => $this->t('Payout date and time'),
        '#default_value' => date('Y-m-d H:i'),
        '#required' => TRUE,
        '#attributes' => ['data-hc-date' => '1', 'data-hc-time' => '1'],
      ];
      $form['base_salary'] = ['#type' => 'number', '#title' => $this->t('Salary payout (NPR)'), '#step' => '1', '#min' => 0, '#default_value' => 0, '#attributes' => ['placeholder' => '0']];
      $form['bhatta'] = ['#type' => 'number', '#title' => $this->t('Trip allowance / bhatta'), '#step' => '1', '#min' => 0, '#default_value' => 0, '#attributes' => ['placeholder' => '0']];
      $form['peski'] = ['#type' => 'number', '#title' => $this->t('Peski already given'), '#step' => '1', '#min' => 0, '#default_value' => 0, '#attributes' => ['placeholder' => '0']];
      $form['net'] = ['#markup' => '<p class="hc-net" data-net-payout>Salary + Bhatta − Peski already given = रू 0</p>'];
    }
    else {
      $form['amount'] = ['#type' => 'number', '#title' => $this->t('Amount (NPR)'), '#step' => '1', '#min' => 0, '#default_value' => 0, '#required' => TRUE, '#attributes' => ['placeholder' => '0']];
      if ($kind === 'service') {
        $form['job'] = [
          '#type' => 'radios',
          '#title' => $this->t('Job'),
          '#options' => [
            'service' => $this->t('Servicing'),
            'repair' => $this->t('Repair · मर्मत'),
          ],
          '#default_value' => 'service',
          '#attributes' => ['class' => ['hc-segment']],
        ];
        $form['detail']['#title'] = $this->t('Service notes');
        $form['part_name'] = [
          '#type' => 'textfield',
          '#title' => $this->t('Replaced item / part'),
          '#states' => [
            'visible' => [':input[name="job"]' => ['value' => 'repair']],
          ],
        ];
        $form['paid_at'] = ['#type' => 'textfield', '#title' => $this->t('Date and time'), '#default_value' => date('Y-m-d H:i')];
        $form['next_due'] = ['#type' => 'textfield', '#title' => $this->t('Next service KM or date')];
      }
    }
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = ['#type' => 'submit', '#value' => $this->t('Save'), '#button_type' => 'primary'];
    return $form;
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $kind = (string) $form_state->getValue('expense_kind');
    if ($form_state->getValue('job') === 'repair') {
      $kind = 'repair';
    }
    $liters = (float) ($form_state->getValue('liters') ?? 0);
    $rate = (float) ($form_state->getValue('rate') ?? 0);
    $open = (float) ($form_state->getValue('opening_reading') ?? 0);
    $close = (float) ($form_state->getValue('closing_reading') ?? 0);
    $salary = (float) ($form_state->getValue('base_salary') ?? 0);
    $bhatta = (float) ($form_state->getValue('bhatta') ?? 0);
    $peski = (float) ($form_state->getValue('peski') ?? 0);
    $amount = match ($kind) {
      'fuel' => round($liters * $rate, 2),
      'payroll' => round(max(0, $salary + $bhatta - $peski), 2),
      default => round((float) $form_state->getValue('amount'), 2),
    };
    $distance = max(0, $close - $open);
    $mileage = ($kind === 'fuel' && $liters > 0 && $distance > 0) ? round($distance / $liters, 2) : 0;
    $title = match ($kind) {
      'fuel' => trim(($form_state->getValue('vehicle_label') ?: 'Fuel') . ' · ' . $liters . ' L'),
      'service', 'repair' => trim(($form_state->getValue('vehicle_label') ?: 'Service') . ' · ' . ($kind === 'repair' ? $form_state->getValue('part_name') : $form_state->getValue('detail'))),
      'payroll' => 'Salary · ' . $form_state->getValue('driver_name'),
      default => (string) ($form_state->getValue('detail') ?: 'Plant expense'),
    };
    $this->entities->getStorage('plant_expense')->create([
      'title' => $title,
      'expense_kind' => $kind,
      'vehicle_label' => $form_state->getValue('vehicle_label'),
      'counterparty' => $form_state->getValue('counterparty'),
      'detail' => $form_state->getValue('detail'),
      'driver_name' => $form_state->getValue('driver_name'),
      'liters' => $liters,
      'rate' => $rate,
      'opening_reading' => $open,
      'closing_reading' => $close,
      'mileage' => $mileage,
      'base_salary' => $salary,
      'bhatta' => $bhatta,
      'peski' => $peski,
      'pump_advance' => $form_state->getValue('pump_advance') ?? 0,
      'part_name' => $form_state->getValue('part_name'),
      'paid_at' => $form_state->getValue('paid_at'),
      'next_due' => $form_state->getValue('next_due'),
      'amount_npr' => $amount,
      'uid' => $this->currentUser()->id(),
    ])->save();
    $this->messenger()->addStatus($this->t('Saved @title for @amount.', [
      '@title' => $title,
      '@amount' => $this->money->formatNpr($amount),
    ]));
    $tab = match ($kind) {
      'fuel' => 'fuel',
      'service', 'repair' => 'service',
      'payroll' => 'salary',
      default => 'fuel',
    };
    $form_state->setRedirect('hamro_crusher_core.yard', ['tab' => $tab]);
  }

  /**
   * @return array{0: array<string, string>, 1: array<string, array<string, mixed>>}
   */
  private function salaryFleet(): array {
    $options = ['' => (string) $this->t('- Select a vehicle -')];
    $map = [];
    if (!$this->entities->hasDefinition('fleet_machinery')) {
      return [$options, $map];
    }
    $advances = [];
    $settled = [];
    if ($this->entities->hasDefinition('plant_expense')) {
      foreach ($this->entities->getStorage('plant_expense')->loadMultiple() as $row) {
        $name = mb_strtolower(trim((string) $row->get('driver_name')->value));
        $peski = (float) $row->get('peski')->value;
        if ($name === '' || $peski <= 0) {
          continue;
        }
        $title = (string) $row->label();
        if (str_starts_with($title, 'Peski')) {
          $advances[$name] = ($advances[$name] ?? 0) + $peski;
        }
        elseif (str_starts_with($title, 'Salary')) {
          $settled[$name] = ($settled[$name] ?? 0) + $peski;
        }
      }
    }
    foreach ($this->entities->getStorage('fleet_machinery')->loadMultiple() as $machine) {
      $driver = $machine->hasField('transporter') ? trim((string) $machine->get('transporter')->value) : '';
      $key = mb_strtolower($driver);
      $open = max(0, ($advances[$key] ?? 0) - ($settled[$key] ?? 0));
      $plate = (string) $machine->get('license_plate')->value;
      $options[$machine->label()] = trim($machine->label() . ($plate !== '' ? ' · ' . $plate : ''));
      $map[$machine->label()] = [
        'driver' => $driver,
        'peski' => (int) round($open),
      ];
    }
    return [$options, $map];
  }

}
