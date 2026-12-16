<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_core\Form;

use Drupal\Core\Form\FormStateInterface;

/**
 * Form controller for material item entities.
 */
final class MaterialItemForm extends CrusherEntityFormBase {

  /**
   * {@inheritdoc}
   */
  public function save(array $form, FormStateInterface $form_state): int {
    $status = parent::save($form, $form_state);
    $form_state->setRedirect('hamro_crusher_core.materials');
    return $status;
  }

}
