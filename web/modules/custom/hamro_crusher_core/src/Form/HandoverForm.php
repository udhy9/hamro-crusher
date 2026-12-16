<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_core\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\hamro_crusher_core\Service\NepaliDateConverter;

/**
 * Immutable end-of-shift cash drawer count.
 */
final class HandoverForm extends FormBase {

  public function getFormId(): string {
    return 'hamro_crusher_handover';
  }

  public function buildForm(array $form, FormStateInterface $form_state, float $expected = 0.0): array {
    $dates = \Drupal::service('hamro_crusher_core.nepali_date_converter');
    $form['#attributes']['class'][] = 'hc-modal-form';
    $form['#prefix'] = '<dialog class="hc-modal" id="hc-handover"><div class="hc-modal-card">';
    $form['#suffix'] = '</div></dialog>';
    $form['expected'] = ['#type' => 'value', '#value' => $expected];
    $form['intro'] = [
      '#markup' => '<div class="hc-expected"><p class="hc-micro">System expected cash</p><b class="hc-kpi-value">' . $dates->formatNpr($expected) . '</b><p class="hc-kpi-sub">Opening drawer plus cash in, minus cash expenses and peski.</p></div>',
    ];
    $form['counted'] = [
      '#type' => 'number',
      '#title' => $this->t('Physical cash counted (NPR)'),
      '#required' => TRUE,
      '#min' => 0,
      '#step' => '1',
      '#default_value' => 0,
      '#attributes' => [
        'placeholder' => '0',
        'data-counted' => '1',
        'data-expected' => (string) $expected,
      ],
    ];
    $form['variance'] = [
      '#markup' => '<p class="hc-variance" data-variance></p>',
    ];
    $form['notes'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Handover notes'),
      '#rows' => 3,
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Save handover'),
      '#attributes' => ['class' => ['hc-btn-solid']],
    ];
    $form['actions']['close'] = [
      '#type' => 'inline_template',
      '#template' => '<button type="button" class="hc-filter" data-modal-close>{{ label }}</button>',
      '#context' => ['label' => $this->t('Close')],
    ];
    return $form;
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $expected = round((float) $form_state->getValue('expected'), 2);
    $counted = round((float) $form_state->getValue('counted'), 2);
    $diff = round($counted - $expected, 2);
    $store = \Drupal::keyValue('hamro_crusher_handover');
    $log = $store->get('log', []);
    $log = is_array($log) ? $log : [];
    $log[] = [
      'uid' => (int) $this->currentUser()->id(),
      'name' => $this->currentUser()->getDisplayName(),
      'at' => \Drupal::time()->getRequestTime(),
      'expected' => $expected,
      'counted' => $counted,
      'variance' => $diff,
      'notes' => trim((string) $form_state->getValue('notes')),
    ];
    $store->set('log', $log);
    $dates = \Drupal::service('hamro_crusher_core.nepali_date_converter');
    assert($dates instanceof NepaliDateConverter);
    if (abs($diff) < 0.01) {
      $message = $this->t('Exact match. Drawer closed at @amount.', ['@amount' => $dates->formatNpr($counted)]);
    }
    elseif ($diff < 0) {
      $message = $this->t('Shortage of @amount against the expected drawer.', ['@amount' => $dates->formatNpr(abs($diff))]);
    }
    else {
      $message = $this->t('Excess of @amount against the expected drawer.', ['@amount' => $dates->formatNpr($diff)]);
    }
    $this->messenger()->addStatus($message);
    $form_state->setRedirect('hamro_crusher_core.accounts_tab', ['tab' => 'audit']);
  }

}
