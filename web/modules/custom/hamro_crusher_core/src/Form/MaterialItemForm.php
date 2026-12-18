<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_core\Form;

use Drupal\Core\Form\FormStateInterface;
use Drupal\hamro_crusher_core\Entity\MaterialItemInterface;

/**
 * Form controller for material item entities.
 */
final class MaterialItemForm extends CrusherEntityFormBase {

  /**
   * {@inheritdoc}
   */
  public function form(array $form, FormStateInterface $form_state): array {
    $form = parent::form($form, $form_state);
    if (isset($form['live_stock_cft']['widget'][0]['value'])) {
      $form['live_stock_cft']['widget'][0]['value']['#title'] = $this->t('Live stock (CFT / Pcs)');
      $form['live_stock_cft']['widget'][0]['value']['#step'] = 1;
      $form['live_stock_cft']['widget'][0]['value']['#attributes']['step'] = '1';
      $form['live_stock_cft']['widget'][0]['value']['#description'] = $this->t('Edit the yard balance directly when setting up stock. The change is written to the ledger. Use + Add Stock for ongoing additions.');
    }
    if (isset($form['live_stock_kg']['widget'][0]['value'])) {
      $form['live_stock_kg']['widget'][0]['value']['#step'] = 1;
      $form['live_stock_kg']['widget'][0]['value']['#attributes']['step'] = '1';
      $form['live_stock_kg']['widget'][0]['value']['#description'] = $this->t('Optional kg balance. CFT / Pcs is the primary ledger quantity.');
    }
    $entity = $this->getEntity();
    if ($entity->isNew()) {
      $form['#attributes']['class'][] = 'hc-material-form';
      $options = [];
      if ($this->entityTypeManager->hasDefinition('material_item')) {
        foreach ($this->entityTypeManager->getStorage('material_item')->loadMultiple() as $item) {
          if (!$item instanceof MaterialItemInterface) {
            continue;
          }
          $mode = $item->hasField('billing_mode') ? (string) $item->get('billing_mode')->value : 'cft';
          $unit = $mode === 'piece' ? 'Pcs' : 'CFT';
          $stock = number_format((float) $item->get('live_stock_cft')->value, 0);
          $options[$item->id()] = $item->label() . ' — Current: ' . $stock . ' ' . $unit;
        }
      }
      $form['hc_intent'] = [
        '#type' => 'radios',
        '#title' => $this->t('What do you want to do?'),
        '#options' => [
          'new' => $this->t('Create New Material'),
          'stock' => $this->t('Add Stock to Existing Material'),
        ],
        '#default_value' => 'new',
        '#weight' => -100,
        '#attributes' => ['class' => ['hc-intent']],
      ];
      $form['hc_existing'] = [
        '#type' => 'select',
        '#title' => $this->t('Existing material'),
        '#options' => $options,
        '#empty_option' => $this->t('- Choose a material -'),
        '#weight' => -90,
        '#attributes' => ['class' => ['hc-stock-only']],
        '#wrapper_attributes' => ['class' => ['hc-stock-only']],
      ];
      $form['hc_qty'] = [
        '#type' => 'number',
        '#title' => $this->t('Quantity to add'),
        '#min' => 1,
        '#step' => 1,
        '#weight' => -80,
        '#wrapper_attributes' => ['class' => ['hc-stock-only']],
      ];
      $form['hc_reason'] = [
        '#type' => 'textfield',
        '#title' => $this->t('Reason'),
        '#default_value' => 'Opening Stock',
        '#weight' => -70,
        '#wrapper_attributes' => ['class' => ['hc-stock-only']],
      ];
      $form['hc_match'] = [
        '#markup' => '<div class="hc-stock-match" data-material-match hidden></div>',
        '#weight' => -60,
      ];
    }
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    if ($this->getEntity()->isNew() && $form_state->getValue('hc_intent') === 'stock') {
      if ((int) $form_state->getValue('hc_existing') <= 0) {
        $form_state->setErrorByName('hc_existing', $this->t('Choose the material that should receive the stock.'));
      }
      if ((float) $form_state->getValue('hc_qty') <= 0) {
        $form_state->setErrorByName('hc_qty', $this->t('Enter how much stock to add.'));
      }
      return;
    }
    parent::validateForm($form, $form_state);
    $name = $this->submittedName($form_state);
    if ($name === '' || !$this->entityTypeManager->hasDefinition('material_item')) {
      return;
    }
    $current = (int) $this->getEntity()->id();
    foreach ($this->entityTypeManager->getStorage('material_item')->loadMultiple() as $item) {
      if ((int) $item->id() === $current) {
        continue;
      }
      if (mb_strtolower(trim($item->label())) === mb_strtolower($name)) {
        $form_state->setErrorByName('name', $this->t('"%name" is already in the catalog. Add stock to that material instead of creating a second one.', ['%name' => $item->label()]));
        return;
      }
    }
  }

  /**
   * {@inheritdoc}
   */
  public function save(array $form, FormStateInterface $form_state): int {
    $entity = $this->getEntity();
    if ($entity->isNew() && $form_state->getValue('hc_intent') === 'stock') {
      \Drupal::service('hamro_crusher_core.stock_ledger')->apply(
        (int) $form_state->getValue('hc_existing'),
        (float) $form_state->getValue('hc_qty'),
        'stock_added',
        (string) ($form_state->getValue('hc_reason') ?: 'Opening Stock'),
      );
      $this->messenger()->addStatus($this->t('Stock was added to the existing material.'));
      $form_state->setRedirect('hamro_crusher_core.materials');
      return SAVED_UPDATED;
    }

    $before = NULL;
    $oldQty = 0.0;
    if (!$entity->isNew()) {
      $before = $this->entityTypeManager->getStorage('material_item')->loadUnchanged($entity->id());
      if ($before instanceof MaterialItemInterface) {
        $oldQty = (float) $before->get('live_stock_cft')->value;
      }
    }
    else {
      $oldQty = 0.0;
    }

    $newQty = round((float) $entity->get('live_stock_cft')->value, 3);
    if ($newQty < 0) {
      $newQty = 0.0;
      $entity->set('live_stock_cft', '0');
    }

    $status = parent::save($form, $form_state);

    if ($entity instanceof MaterialItemInterface) {
      $ledger = \Drupal::service('hamro_crusher_core.stock_ledger');
      $savedQty = round((float) $entity->get('live_stock_cft')->value, 3);
      if (abs($savedQty - $oldQty) >= 0.001) {
        $ledger->recordManualEdit(
          (int) $entity->id(),
          $oldQty,
          $savedQty,
          'Manual stock edit / opening balance update',
        );
      }
      if ($before instanceof MaterialItemInterface) {
        $notes = [];
        $oldRate = (float) $before->get('sale_rate_npr')->value;
        $newRate = (float) $entity->get('sale_rate_npr')->value;
        if (abs($oldRate - $newRate) >= 0.5) {
          $notes[] = 'Rate ' . (int) round($oldRate) . ' → ' . (int) round($newRate);
        }
        $oldDensity = (float) $before->get('kg_per_cft')->value;
        $newDensity = (float) $entity->get('kg_per_cft')->value;
        if (abs($oldDensity - $newDensity) >= 0.01) {
          $notes[] = 'Density ' . $oldDensity . ' → ' . $newDensity . ' kg/CFT';
        }
        if ($notes) {
          $ledger->note((int) $entity->id(), 'rate_edit', implode('; ', $notes), 'Material edit');
        }
      }
    }

    $form_state->setRedirect('hamro_crusher_core.materials');
    return $status;
  }

  private function submittedName(FormStateInterface $form_state): string {
    $value = $form_state->getValue('name');
    if (is_array($value)) {
      return trim((string) ($value[0]['value'] ?? ''));
    }
    return trim((string) $value);
  }

}
