<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_trade\Form;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\hamro_crusher_core\Service\PricingCalculator;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Purchase or sale line with trip, CFT, and piece pricing.
 */
final class TradeEntryForm extends FormBase {

  public function __construct(
    private readonly EntityTypeManagerInterface $entities,
    private readonly PricingCalculator $pricing,
  ) {}

  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('entity_type.manager'),
      $container->get('hamro_crusher_core.pricing'),
    );
  }

  public function getFormId(): string {
    return 'hamro_crusher_trade_entry';
  }

  public function buildForm(array $form, FormStateInterface $form_state, string $entry_kind = 'sale'): array {
    $form['#attributes']['data-trade-form'] = '1';
    $form['#attached']['library'][] = 'hamro_crusher_trade/calculator';
    $kind = $entry_kind === 'purchase' ? 'purchase' : 'sale';
    $form['entry_kind'] = ['#type' => 'value', '#value' => $kind];

    $materials = [];
    $materialMeta = [];
    if ($this->entities->hasDefinition('material_item')) {
      foreach ($this->entities->getStorage('material_item')->loadMultiple() as $item) {
        $origin = $item->hasField('origin') ? $item->get('origin')->value : '';
        $materials[$item->id()] = trim($item->label() . ($origin ? ' — ' . $origin : ''));
        $mode = $item->hasField('billing_mode') ? (string) $item->get('billing_mode')->value : 'cft';
        $materialMeta[$item->id()] = [
          'mode' => $mode === 'piece' || $mode === 'trip' || $mode === 'cft' ? $mode : 'cft',
          'rate' => (float) $item->get('sale_rate_npr')->value,
          'name' => (string) $item->label(),
          'type' => $item->hasField('material_type') ? (string) $item->get('material_type')->value : '',
        ];
      }
    }

    $form['party_name'] = [
      '#type' => 'textfield',
      '#title' => $kind === 'purchase' ? $this->t('Supplier / quarry') : $this->t('Party'),
      '#required' => TRUE,
      '#attributes' => ['data-i18n-label' => $kind === 'purchase' ? 'field.supplier' : 'field.party'],
    ];
    $form['site_name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Delivery site'),
      '#access' => $kind === 'sale',
      '#attributes' => ['data-i18n-label' => 'field.site'],
      '#description' => $this->t('Site where the material was unloaded.'),
    ];
    $form['material'] = [
      '#type' => 'select',
      '#title' => $this->t('Material, origin, and size'),
      '#options' => $materials ?: ['' => $this->t('- Add materials first -')],
      '#required' => (bool) $materials,
      '#attributes' => [
        'data-material-pick' => '1',
        'data-materials' => json_encode($materialMeta),
      ],
    ];
    $form['vehicle_type'] = [
      '#type' => 'select',
      '#title' => $this->t('Vehicle Type / Size'),
      '#options' => [
        'tipper' => $this->t('Tipper (450 CFT)'),
        'nissan' => $this->t('Nissan (180 CFT)'),
        'tractor' => $this->t('Tractor (100 CFT)'),
      ],
      '#default_value' => 'tipper',
    ];
    $own = [];
    $hiredList = [];
    $fleetMap = [];
    if ($this->entities->hasDefinition('fleet_machinery')) {
      foreach ($this->entities->getStorage('fleet_machinery')->loadMultiple() as $machine) {
        $plate = (string) $machine->get('license_plate')->value;
        $hired = $machine->hasField('ownership') && $machine->get('ownership')->value === 'hired';
        $label = trim($machine->label() . ($plate !== '' ? ' · ' . $plate : '') . ($hired ? ' · Hired (Bhada)' : ' · Own'));
        if ($hired) {
          $hiredList[$machine->id()] = $label;
        }
        else {
          $own[$machine->id()] = $label;
        }
        $fleetMap[$machine->id()] = [
          'hired' => $hired,
          'plate' => $plate,
          'type' => (string) $machine->get('machine_type')->value,
          'cft' => (string) $machine->get('capacity_cft')->value,
          'driver' => $machine->hasField('transporter') ? (string) $machine->get('transporter')->value : '',
        ];
      }
    }
    $form['fleet_pick'] = [
      '#type' => 'select',
      '#title' => $this->t('Select Vehicle / Gadi No.'),
      '#options' => $own + $hiredList + ['walkin' => $this->t('+ Walk-in / Unregistered Gadi')],
      '#attributes' => [
        'data-fleet-pick' => '1',
        'data-fleet' => json_encode($fleetMap),
      ],
    ];
    $form['vehicle_no'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Vehicle number'),
      '#wrapper_attributes' => ['class' => ['hc-walkin'], 'hidden' => 'hidden'],
    ];
    $form['freight_npr'] = [
      '#type' => 'number',
      '#title' => $this->t('Freight / Bhada (NPR)'),
      '#step' => '1',
      '#min' => 0,
      '#default_value' => 0,
      '#wrapper_attributes' => ['class' => ['hc-bhada']],
      '#attributes' => ['data-i18n-label' => 'field.bhada'],
    ];
    $form['driver'] = ['#type' => 'textfield', '#title' => $this->t('Driver')];
    $form['pricing_mode'] = [
      '#type' => 'radios',
      '#title' => $this->t('Billing mode'),
      '#options' => [
        'trip' => $this->t('By trip count'),
        'cft' => $this->t('By volume (CFT)'),
        'piece' => $this->t('By piece (brick)'),
      ],
      '#default_value' => 'trip',
      '#attributes' => [
        'class' => ['hc-pills', 'hc-segment', 'hc-billing-mode'],
        'data-billing-mode' => '1',
      ],
    ];
    $cftVisible = [
      'visible' => [
        ':input[name="pricing_mode"]' => ['value' => 'cft'],
      ],
    ];
    $tripOrCft = [
      'visible' => [
        [':input[name="pricing_mode"]' => ['value' => 'trip']],
        'or',
        [':input[name="pricing_mode"]' => ['value' => 'cft']],
      ],
    ];
    $pieceVisible = [
      'visible' => [
        ':input[name="pricing_mode"]' => ['value' => 'piece'],
      ],
    ];
    $form['trips'] = [
      '#type' => 'number',
      '#title' => $this->t('Number of trips'),
      '#step' => '1',
      '#min' => 0,
      '#default_value' => 1,
      '#attributes' => ['data-billing-field' => 'trips'],
      '#states' => $tripOrCft,
    ];
    $form['vehicle_cft'] = [
      '#type' => 'number',
      '#title' => $this->t('Vehicle CFT capacity'),
      '#step' => '0.01',
      '#default_value' => 450,
      '#description' => $this->t('Used when billing by CFT and no manual volume is entered. Tipper 450, Nissan 180.'),
      '#attributes' => ['data-billing-field' => 'vehicle_cft'],
      '#states' => $cftVisible,
    ];
    $form['manual_cft'] = [
      '#type' => 'number',
      '#title' => $this->t('Manual CFT'),
      '#step' => '0.01',
      '#default_value' => 0,
      '#attributes' => ['data-billing-field' => 'manual_cft'],
      '#states' => $cftVisible,
    ];
    $form['pieces'] = [
      '#type' => 'number',
      '#title' => $this->t('Pieces'),
      '#step' => '1',
      '#min' => 0,
      '#default_value' => 0,
      '#attributes' => [
        'step' => '1',
        'data-billing-field' => 'pieces',
      ],
      '#states' => $pieceVisible,
    ];
    $form['rate'] = [
      '#type' => 'number',
      '#title' => $this->t('Rate (NPR / trip)'),
      '#step' => '1',
      '#min' => 0,
      '#required' => TRUE,
      '#default_value' => 0,
      '#attributes' => [
        'placeholder' => '0',
        'data-rate-input' => '1',
      ],
    ];
    $form['discount'] = [
      '#type' => 'number',
      '#title' => $this->t('Discount (NPR)'),
      '#step' => '1',
      '#min' => 0,
      '#default_value' => 0,
      '#attributes' => ['placeholder' => '0'],
    ];
    $form['royalty_slip'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Palika royalty slip'),
    ];
    $form['vat'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Add 13% VAT'),
    ];
    $form['payment_mode'] = [
      '#type' => 'radios',
      '#title' => $this->t('Payment mode'),
      '#options' => [
        'cash' => $this->t('Cash · नगद'),
        'qr' => 'QR',
        'cheque' => 'Cheque',
        'advance' => $this->t('Advance · पेश्की'),
        'credit' => $this->t('Credit · उधारो'),
      ],
      '#default_value' => $kind === 'purchase' ? 'cash' : 'credit',
      '#attributes' => ['data-i18n-label' => 'field.pay'],
    ];
    $form['split'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['hc-split'], 'data-pay-split' => '1'],
      'bill' => [
        '#type' => 'inline_template',
        '#template' => '<div class="hc-split-cell"><span data-i18n="pay.total">Total bill</span><b data-bill-total>रू 0</b></div>',
      ],
      'received_amount' => [
        '#type' => 'number',
        '#title' => $this->t('Received now'),
        '#step' => '1',
        '#min' => 0,
        '#default_value' => 0,
        '#attributes' => ['placeholder' => '0', 'data-i18n-label' => 'pay.received'],
      ],
      'received_via' => [
        '#type' => 'radios',
        '#title' => $this->t('Received as'),
        '#options' => [
          'cash' => 'Cash',
          'qr' => 'QR',
          'cheque' => 'Cheque',
        ],
        '#default_value' => 'cash',
        '#attributes' => ['class' => ['hc-subpills', 'hc-nowrap']],
      ],
      'due' => [
        '#type' => 'inline_template',
        '#template' => '<div class="hc-split-cell hc-split-due" data-bill-due-wrap="1"><span data-i18n="pay.due">Remaining due</span><b data-bill-due>रू 0</b><small data-bill-note></small></div>',
      ],
    ];
    $cheque = [
      '#wrapper_attributes' => ['class' => ['hc-cheque-field']],
    ];
    $form['cheque_no'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Cheque no.'),
      '#attributes' => ['data-i18n-label' => 'field.cheque', 'class' => ['hc-cheque']],
    ] + $cheque;
    $form['cheque_status'] = [
      '#type' => 'select',
      '#title' => $this->t('Cheque clearance'),
      '#options' => [
        'pending' => $this->t('Pending'),
        'cleared' => $this->t('Cleared'),
        'bounced' => $this->t('Bounced'),
      ],
      '#default_value' => 'pending',
      '#attributes' => ['class' => ['hc-cheque']],
    ] + $cheque;
    $form['cheque_due'] = [
      '#type' => 'date',
      '#title' => $this->t('Cheque due date'),
      '#attributes' => ['class' => ['hc-cheque']],
    ] + $cheque;
    $form['driver_peski'] = [
      '#type' => 'number',
      '#title' => $this->t('Driver advance (Peski)'),
      '#step' => '1',
      '#min' => 0,
      '#default_value' => 0,
      '#attributes' => ['placeholder' => '0', 'data-i18n-label' => 'field.peski'],
      '#access' => $kind === 'purchase',
      '#description' => $this->t('Posted to the driver ledger.'),
    ];
    $form['driver_expense'] = [
      '#type' => 'number',
      '#title' => $this->t('Driver trip expenses'),
      '#step' => '1',
      '#min' => 0,
      '#default_value' => 0,
      '#attributes' => ['placeholder' => '0', 'data-i18n-label' => 'field.driverExpense'],
      '#access' => $kind === 'purchase',
      '#description' => $this->t('Posted to the driver ledger.'),
    ];
    $form['total'] = [
      '#type' => 'html_tag',
      '#tag' => 'p',
      '#attributes' => ['class' => ['hc-quote'], 'data-trade-total' => '1'],
      '#value' => $this->t('Total appears as you type.'),
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $kind === 'purchase' ? $this->t('Save purchase') : $this->t('Save sale'),
      '#button_type' => 'primary',
    ];
    return $form;
  }

  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $mode = (string) $form_state->getValue('payment_mode');
    $via = (string) $form_state->getValue('received_via');
    $needsCheque = $mode === 'cheque' || (in_array($mode, ['advance', 'credit'], TRUE) && $via === 'cheque');
    if ($needsCheque && trim((string) $form_state->getValue('cheque_no')) === '') {
      $form_state->setErrorByName('cheque_no', $this->t('Cheque no. is required for a cheque payment.'));
    }
    if ((float) $form_state->getValue('received_amount') < 0) {
      $form_state->setErrorByName('received_amount', $this->t('Received amount cannot be negative.'));
    }
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $quote = $this->pricing->quote(
      (string) $form_state->getValue('pricing_mode'),
      (float) $form_state->getValue('trips'),
      (float) $form_state->getValue('rate'),
      (float) $form_state->getValue('vehicle_cft'),
      (float) $form_state->getValue('manual_cft'),
      (float) $form_state->getValue('pieces'),
      (float) $form_state->getValue('discount'),
      (bool) $form_state->getValue('vat'),
    );
    $material = '';
    $id = $form_state->getValue('material');
    if ($id && $this->entities->hasDefinition('material_item')) {
      $item = $this->entities->getStorage('material_item')->load($id);
      $material = $item ? $item->label() : '';
    }
    $kind = (string) $form_state->getValue('entry_kind');
    $mode = (string) $form_state->getValue('payment_mode');
    $total = (float) $quote['total'];
    if (in_array($mode, ['advance', 'credit'], TRUE)) {
      $received = max(0, (float) $form_state->getValue('received_amount'));
      $via = (string) $form_state->getValue('received_via');
      if (!in_array($via, ['cash', 'qr', 'cheque'], TRUE)) {
        $via = 'cash';
      }
      $remaining = round($total - $received, 2);
    }
    else {
      $received = $total;
      $via = in_array($mode, ['cash', 'qr', 'cheque'], TRUE) ? $mode : 'cash';
      $remaining = 0.0;
    }
    $status = $remaining > 0.009 ? ($received > 0 ? 'partial' : 'credit') : 'paid';
    $chequeMode = $mode === 'cheque' || $via === 'cheque';
    $freight = 0.0;
    $vehicleNo = trim((string) $form_state->getValue('vehicle_no'));
    $driver = trim((string) $form_state->getValue('driver'));
    $picked = (string) $form_state->getValue('fleet_pick');
    if ($picked !== '' && $picked !== 'walkin' && $this->entities->hasDefinition('fleet_machinery')) {
      $machine = $this->entities->getStorage('fleet_machinery')->load($picked);
      if ($machine) {
        if ($machine->hasField('ownership') && $machine->get('ownership')->value === 'hired') {
          $freight = max(0, (float) $form_state->getValue('freight_npr'));
        }
        if ($vehicleNo === '') {
          $vehicleNo = (string) $machine->get('license_plate')->value;
        }
        if ($driver === '' && $machine->hasField('transporter')) {
          $driver = (string) $machine->get('transporter')->value;
        }
      }
    }
    $entry = $this->entities->getStorage('trade_entry')->create([
      'title' => ucfirst($kind) . ' · ' . $form_state->getValue('party_name'),
      'entry_kind' => $kind,
      'party_name' => $form_state->getValue('party_name'),
      'site_name' => $form_state->getValue('site_name'),
      'payment_mode' => $mode,
      'cheque_no' => $chequeMode ? $form_state->getValue('cheque_no') : NULL,
      'cheque_status' => $chequeMode ? ($form_state->getValue('cheque_status') ?: 'pending') : NULL,
      'cheque_due' => $chequeMode ? $form_state->getValue('cheque_due') : NULL,
      'received_amount' => $received,
      'received_via' => $via,
      'remaining_due' => $remaining,
      'driver_peski' => $form_state->getValue('driver_peski') ?? 0,
      'driver_expense' => $form_state->getValue('driver_expense') ?? 0,
      'material_label' => $material,
      'vehicle_type' => $form_state->getValue('vehicle_type'),
      'vehicle_no' => $vehicleNo,
      'freight_npr' => $freight,
      'driver' => $driver,
      'pricing_mode' => $form_state->getValue('pricing_mode'),
      'trips' => $form_state->getValue('trips'),
      'vehicle_cft' => $form_state->getValue('vehicle_cft'),
      'manual_cft' => $form_state->getValue('manual_cft'),
      'pieces' => $form_state->getValue('pieces'),
      'rate' => $form_state->getValue('rate'),
      'discount' => $form_state->getValue('discount'),
      'quantity' => $quote['quantity'],
      'total_npr' => $quote['total'],
      'royalty_slip' => $form_state->getValue('royalty_slip'),
      'vat_applied' => (bool) $form_state->getValue('vat'),
      'payment_status' => $status,
      'uid' => $this->currentUser()->id(),
    ]);
    $entry->save();
    $moved = (float) ($quote['quantity'] ?? 0);
    if ($id && $moved > 0) {
      \Drupal::service('hamro_crusher_core.books')->adjustStock(
        (int) $id,
        $kind === 'purchase' ? $moved : -$moved,
        NULL,
        $kind === 'purchase' ? 'purchase' : 'sale',
        ucfirst($kind) . ' bill',
      );
    }
    $this->postDriverLedger($form_state, $kind);
    $this->messenger()->addStatus($this->t('Saved @kind for @total.', [
      '@kind' => $kind,
      '@total' => $quote['label'],
    ]));
    $form_state->setRedirect('hamro_crusher_core.desk', ['tab' => $kind === 'purchase' ? 'purchase' : 'sale']);
  }

  private function postDriverLedger(FormStateInterface $form_state, string $kind): void {
    if ($kind !== 'purchase' || !$this->entities->hasDefinition('plant_expense')) {
      return;
    }
    $driver = trim((string) $form_state->getValue('driver'));
    $rows = [
      [(float) $form_state->getValue('driver_peski'), 'Peski', 'payroll'],
      [(float) $form_state->getValue('driver_expense'), 'Trip expense', 'general'],
    ];
    $storage = $this->entities->getStorage('plant_expense');
    foreach ($rows as [$amount, $label, $expenseKind]) {
      if ($amount <= 0) {
        continue;
      }
      $storage->create([
        'title' => $label . ' · ' . ($driver !== '' ? $driver : 'Driver'),
        'expense_kind' => $expenseKind,
        'driver_name' => $driver,
        'vehicle_label' => $form_state->getValue('vehicle_no'),
        'detail' => $label . ' from inward trip',
        'peski' => $label === 'Peski' ? $amount : 0,
        'amount_npr' => $amount,
        'paid_at' => date('Y-m-d H:i'),
        'uid' => $this->currentUser()->id(),
      ])->save();
    }
  }

}
