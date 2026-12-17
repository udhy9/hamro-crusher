<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_core\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\hamro_crusher_core\Service\Books;
use Drupal\hamro_crusher_core\Service\NepaliDateConverter;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Credit note for a rejected sale, or debit note for a purchase return.
 */
final class ReturnNoteForm extends FormBase {

  public function __construct(
    private readonly Books $books,
    private readonly NepaliDateConverter $dates,
  ) {}

  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('hamro_crusher_core.books'),
      $container->get('hamro_crusher_core.nepali_date_converter'),
    );
  }

  public function getFormId(): string {
    return 'hamro_crusher_return_note';
  }

  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form['#attributes']['class'][] = 'hc-form';
    $form['#attributes']['data-return-form'] = '1';
    $form['note'] = [
      '#type' => 'radios',
      '#title' => $this->t('What is coming back?'),
      '#options' => [
        'sale_return' => $this->t('Customer Return (बिक्री फिर्ता) · Credit Note'),
        'purchase_return' => $this->t('Return to Supplier (खरिद फिर्ता) · Debit Note'),
      ],
      '#default_value' => 'sale_return',
      '#required' => TRUE,
      '#attributes' => ['class' => ['hc-pills']],
    ];
    $options = [];
    $bills = [];
    foreach (['sale', 'purchase'] as $kind) {
      foreach ($this->books->recentBills($kind) as $entry) {
        $qty = (float) $entry->get('quantity')->value;
        if ($qty <= 0) {
          $trips = (float) $entry->get('trips')->value;
          $cft = (float) $entry->get('vehicle_cft')->value;
          $qty = ($trips > 0 && $cft > 0) ? $trips * $cft : (float) $entry->get('pieces')->value;
        }
        $id = (int) $entry->id();
        $options[$id] = $entry->get('party_name')->value . ' · ' . $entry->get('material_label')->value . ' · ' . $this->dates->formatNpr((float) $entry->get('total_npr')->value);
        $bills[$id] = [
          'kind' => $kind,
          'party' => (string) $entry->get('party_name')->value,
          'material' => (string) $entry->get('material_label')->value,
          'qty' => $qty,
          'rate' => $entry->hasField('rate') ? (float) $entry->get('rate')->value : 0,
          'total' => (float) $entry->get('total_npr')->value,
          'vat' => (bool) $entry->get('vat_applied')->value,
        ];
      }
    }
    $form['bill'] = [
      '#type' => 'select',
      '#title' => $this->t('Original bill'),
      '#options' => $options,
      '#required' => TRUE,
      '#empty_option' => $this->t('- Select a bill -'),
      '#attributes' => ['data-bills' => json_encode($bills)],
    ];
    $form['summary'] = [
      '#markup' => '<div class="hc-bill-strip" data-bill-strip hidden></div><p class="hc-preview" data-return-preview hidden></p>',
    ];
    $form['scope'] = [
      '#type' => 'radios',
      '#title' => $this->t('How much is returned?'),
      '#options' => [
        'full' => $this->t('Full Bill Return'),
        'partial' => $this->t('Partial Return (by Trips / CFT / Pcs)'),
      ],
      '#default_value' => 'full',
      '#attributes' => ['class' => ['hc-pills']],
    ];
    $form['return_qty'] = [
      '#type' => 'number',
      '#title' => $this->t('Returned quantity'),
      '#min' => 0,
      '#step' => '0.01',
      '#default_value' => 0,
      '#states' => [
        'visible' => [':input[name="scope"]' => ['value' => 'partial']],
      ],
    ];
    $form['amount'] = [
      '#type' => 'number',
      '#title' => $this->t('Return amount (NPR)'),
      '#min' => 0,
      '#step' => 1,
      '#default_value' => 0,
      '#attributes' => ['readonly' => 'readonly'],
    ];
    $form['reason'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Reason'),
    ];
    $form['chips'] = [
      '#markup' => '<div class="hc-chips" data-reason-chips><button type="button">Wet / Rejected load</button><button type="button">Broken bricks</button><button type="button">Wrong size</button><button type="button">Short measurement</button></div>',
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Post note'),
      '#button_type' => 'primary',
    ];
    return $form;
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $storage = $this->entityTypeManager()->getStorage('trade_entry');
    $original = $storage->load((int) $form_state->getValue('bill'));
    if (!$original) {
      $this->messenger()->addError($this->t('That bill could not be found.'));
      return;
    }
    $kind = (string) $form_state->getValue('note');
    $originalKind = (string) $original->get('entry_kind')->value;
    if (($kind === 'sale_return' && $originalKind !== 'sale') || ($kind === 'purchase_return' && $originalKind !== 'purchase')) {
      $this->messenger()->addError($this->t('Pick a sales bill for a credit note, or a purchase bill for a debit note.'));
      return;
    }
    $total = (float) $original->get('total_npr')->value;
    $qty = (float) $original->get('quantity')->value;
    if ($qty <= 0) {
      $trips = (float) $original->get('trips')->value;
      $cft = (float) $original->get('vehicle_cft')->value;
      $qty = ($trips > 0 && $cft > 0) ? $trips * $cft : (float) $original->get('pieces')->value;
    }
    if ($form_state->getValue('scope') === 'partial') {
      $returned = max(0, (float) $form_state->getValue('return_qty'));
      $share = $qty > 0 ? min(1, $returned / $qty) : 0;
      $amount = round($total * $share, 2);
    }
    else {
      $amount = $total;
    }
    $amount = min($total, $amount);
    if ($amount <= 0) {
      $this->messenger()->addError($this->t('Enter a return amount.'));
      return;
    }
    $share = $total > 0 ? $amount / $total : 1;
    $moved = round($qty * $share, 2);
    $materialId = $this->matchMaterial((string) $original->get('material_label')->value);
    if ($materialId) {
      $this->books->adjustStock($materialId, $kind === 'sale_return' ? $moved : -$moved, NULL, 'return', $kind === 'sale_return' ? 'Sale return' : 'Purchase return');
    }
    $split = \Drupal::service('hamro_crusher_core.filters')->settlement($original);
    $remaining = max(0, round($split['remaining'] - $amount, 2));
    if ($original->hasField('remaining_due')) {
      $original->set('remaining_due', (string) $remaining);
    }
    if ($remaining <= 0.009 && $split['remaining'] > 0) {
      $original->set('payment_status', 'paid');
    }
    $original->save();
    $label = $kind === 'sale_return' ? 'Credit note' : 'Debit note';
    $note = $storage->create([
      'title' => $label . ' · ' . $original->get('party_name')->value,
      'entry_kind' => $kind,
      'party_name' => $original->get('party_name')->value,
      'site_name' => (string) $original->get('site_name')->value,
      'material_label' => $original->get('material_label')->value,
      'vehicle_type' => $original->get('vehicle_type')->value ?: 'tipper',
      'vehicle_no' => $original->get('vehicle_no')->value,
      'pricing_mode' => 'cft',
      'quantity' => $moved,
      'total_npr' => $amount,
      'vat_applied' => (bool) $original->get('vat_applied')->value,
      'payment_status' => 'paid',
      'payment_mode' => 'credit',
      'received_amount' => 0,
      'remaining_due' => 0,
      'source_ref' => (string) $original->id(),
      'royalty_slip' => (string) $form_state->getValue('reason'),
      'uid' => $this->currentUser()->id(),
    ]);
    $note->save();
    $this->messenger()->addStatus($this->t('@note posted for @amount. Stock and the original udharo were adjusted.', [
      '@note' => $label,
      '@amount' => $this->dates->formatNpr($amount),
    ]));
  }

  private function matchMaterial(string $label): int {
    $needle = mb_strtolower(trim($label));
    foreach ($this->books->materials() as $id => $name) {
      if ($needle !== '' && str_contains(mb_strtolower($name), $needle)) {
        return (int) $id;
      }
    }
    return 0;
  }

  private function entityTypeManager(): \Drupal\Core\Entity\EntityTypeManagerInterface {
    return \Drupal::entityTypeManager();
  }

}
