<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_core\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Records a payment against a hired tipper's bhada.
 */
final class BhadaPaymentForm extends FormBase {

  public function getFormId(): string {
    return 'hamro_crusher_bhada_payment';
  }

  public function buildForm(array $form, FormStateInterface $form_state): array {
    $options = [];
    if (\Drupal::entityTypeManager()->hasDefinition('fleet_machinery')) {
      foreach (\Drupal::entityTypeManager()->getStorage('fleet_machinery')->loadMultiple() as $machine) {
        if (!$machine->hasField('ownership') || $machine->get('ownership')->value !== 'hired') {
          continue;
        }
        $plate = (string) ($machine->get('license_plate')->value ?: $machine->label());
        $owner = $machine->hasField('transporter') ? (string) $machine->get('transporter')->value : '';
        $options[$plate] = trim($machine->label() . ' · ' . $plate . ($owner !== '' ? ' · ' . $owner : ''));
      }
    }
    $form['#attributes']['class'][] = 'hc-bhada-pay';
    $form['vehicle'] = [
      '#type' => 'select',
      '#title' => $this->t('Hired vehicle'),
      '#options' => $options ?: ['' => $this->t('Mark a vehicle as Hired first')],
      '#required' => (bool) $options,
      '#disabled' => !$options,
    ];
    $form['amount'] = [
      '#type' => 'number',
      '#title' => $this->t('Paid amount (NPR)'),
      '#min' => 0.01,
      '#step' => '0.01',
      '#required' => TRUE,
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Record payment'),
      '#attributes' => ['class' => ['hc-btn-solid']],
    ];
    return $form;
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $plate = (string) $form_state->getValue('vehicle');
    $amount = (float) $form_state->getValue('amount');
    if ($plate === '' || $amount <= 0 || !\Drupal::entityTypeManager()->hasDefinition('plant_expense')) {
      return;
    }
    \Drupal::entityTypeManager()->getStorage('plant_expense')->create([
      'title' => 'Bhada paid · ' . $plate,
      'expense_kind' => 'general',
      'vehicle_label' => $plate,
      'detail' => 'Transporter bhada payment',
      'amount_npr' => $amount,
      'paid_at' => date('Y-m-d H:i'),
      'uid' => $this->currentUser()->id(),
    ])->save();
    $this->messenger()->addStatus($this->t('Recorded bhada payment for @plate.', ['@plate' => $plate]));
    $form_state->setRedirect('hamro_crusher_core.yard', ['tab' => 'bhada']);
  }

}
