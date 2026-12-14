<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_core\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\hamro_crusher_core\Service\Books;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Move stock from the crusher plant to a sister sales yard.
 */
final class YardTransferForm extends FormBase {

  public function __construct(private readonly Books $books) {}

  public static function create(ContainerInterface $container): static {
    return new static($container->get('hamro_crusher_core.books'));
  }

  public function getFormId(): string {
    return 'hamro_crusher_yard_transfer';
  }

  public function buildForm(array $form, FormStateInterface $form_state): array {
    $plants = $this->books->plants();
    $form['#attributes']['class'][] = 'hc-form';
    $form['heading'] = [
      '#markup' => '<h2>Inter-yard transfer</h2><p class="hc-lead">Move stock from the crusher to the sales depot. The company total does not change.</p>',
    ];
    if (count($plants) < 2) {
      $form['need'] = [
        '#markup' => '<p>' . $this->t('Add a sister yard in Settings before transferring stock.') . '</p>',
      ];
      return $form;
    }
    $form['from_yard'] = [
      '#type' => 'select',
      '#title' => $this->t('From yard'),
      '#options' => $plants,
      '#default_value' => $this->books->activePlantId(),
      '#required' => TRUE,
    ];
    $form['to_yard'] = [
      '#type' => 'select',
      '#title' => $this->t('To yard'),
      '#options' => $plants,
      '#required' => TRUE,
    ];
    $form['material'] = [
      '#type' => 'select',
      '#title' => $this->t('Material'),
      '#options' => $this->books->materials(),
      '#required' => TRUE,
    ];
    $form['qty'] = [
      '#type' => 'number',
      '#title' => $this->t('Quantity (CFT or pcs)'),
      '#min' => 0.01,
      '#step' => 0.01,
      '#required' => TRUE,
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Transfer stock'),
      '#button_type' => 'primary',
    ];
    return $form;
  }

  public function validateForm(array &$form, FormStateInterface $form_state): void {
    if ((int) $form_state->getValue('from_yard') === (int) $form_state->getValue('to_yard')) {
      $form_state->setErrorByName('to_yard', $this->t('Choose a different destination yard.'));
    }
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    try {
      $this->books->transfer(
        (int) $form_state->getValue('from_yard'),
        (int) $form_state->getValue('to_yard'),
        (int) $form_state->getValue('material'),
        (float) $form_state->getValue('qty'),
      );
    }
    catch (\RuntimeException $e) {
      $this->messenger()->addError($e->getMessage());
      return;
    }
    $this->messenger()->addStatus($this->t('Stock transferred.'));
  }

}
