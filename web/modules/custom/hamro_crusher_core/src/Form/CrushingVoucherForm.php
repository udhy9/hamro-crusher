<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_core\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\hamro_crusher_core\Service\Books;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Boulder in, graded aggregate out, with yield and unit cost.
 */
final class CrushingVoucherForm extends FormBase {

  public function __construct(private readonly Books $books) {}

  public static function create(ContainerInterface $container): static {
    return new static($container->get('hamro_crusher_core.books'));
  }

  public function getFormId(): string {
    return 'hamro_crusher_crushing_voucher';
  }

  public function buildForm(array $form, FormStateInterface $form_state): array {
    $materials = $this->books->materials();
    $form['#attributes']['class'][] = 'hc-form';
    $form['heading'] = [
      '#markup' => '<h2>Crushing voucher</h2><p class="hc-lead">Boulder leaves the yard on the left. Chips, roda, and baluwa arrive on the right.</p>',
    ];
    $form['panels'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['hc-panels']],
    ];
    $form['panels']['consumed'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['hc-setting-card']],
      'title' => ['#markup' => '<h3>Items consumed</h3>'],
      'input_material' => [
        '#type' => 'select',
        '#title' => $this->t('Raw material'),
        '#options' => $materials,
        '#required' => TRUE,
      ],
      'input_qty' => [
        '#type' => 'number',
        '#title' => $this->t('Quantity (CFT)'),
        '#min' => 0.01,
        '#step' => 0.01,
        '#required' => TRUE,
      ],
      'input_cost' => [
        '#type' => 'number',
        '#title' => $this->t('Cost of this load (NPR)'),
        '#min' => 0,
        '#step' => 0.01,
        '#default_value' => 0,
      ],
    ];
    $form['panels']['generated'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['hc-setting-card']],
      'title' => ['#markup' => '<h3>Items generated</h3>'],
    ];
    for ($i = 1; $i <= 4; $i++) {
      $form['panels']['generated']['line_' . $i] = [
        '#type' => 'container',
        '#attributes' => ['class' => ['hc-line']],
        'material_' . $i => [
          '#type' => 'select',
          '#title' => $this->t('Output @n', ['@n' => $i]),
          '#options' => ['' => $this->t('- None -')] + $materials,
        ],
        'qty_' . $i => [
          '#type' => 'number',
          '#title' => $this->t('CFT'),
          '#min' => 0,
          '#step' => 0.01,
          '#default_value' => 0,
        ],
      ];
    }
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Post crushing voucher'),
      '#button_type' => 'primary',
    ];
    $names = $materials;
    if ($log = $this->books->recentCrush()) {
      $items = [];
      foreach (array_slice($log, 0, 5) as $row) {
        $items[] = $this->t('@in → yield @y% · रू @u / CFT', [
          '@in' => $names[(int) $row['in']] ?? 'Material',
          '@y' => $row['yield'],
          '@u' => number_format((float) $row['unit'], 2),
        ]);
      }
      $form['recent'] = [
        '#theme' => 'item_list',
        '#title' => $this->t('Recent vouchers'),
        '#items' => $items,
      ];
    }
    return $form;
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $outputs = [];
    for ($i = 1; $i <= 4; $i++) {
      $material = (int) $form_state->getValue('material_' . $i);
      $qty = (float) $form_state->getValue('qty_' . $i);
      if ($material > 0 && $qty > 0) {
        $outputs[] = ['material' => $material, 'qty' => $qty];
      }
    }
    try {
      $result = $this->books->crush(
        (int) $form_state->getValue('input_material'),
        (float) $form_state->getValue('input_qty'),
        $outputs,
        (float) $form_state->getValue('input_cost'),
      );
    }
    catch (\RuntimeException $e) {
      $this->messenger()->addError($e->getMessage());
      return;
    }
    $this->messenger()->addStatus($this->t('Crushing posted. Yield @y%. Unit cost रू @u per CFT.', [
      '@y' => $result['yield'],
      '@u' => number_format($result['unit'], 2),
    ]));
  }

}
