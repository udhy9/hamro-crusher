<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_core\Form;

use Drupal\Core\Entity\ContentEntityForm;
use Drupal\Core\Form\FormStateInterface;

/**
 * Shared save messaging for crusher content entity forms.
 */
abstract class CrusherEntityFormBase extends ContentEntityForm {

  /**
   * {@inheritdoc}
   */
  public function save(array $form, FormStateInterface $form_state): int {
    $entity = $this->entity;
    $status = parent::save($form, $form_state);
    $label = $entity->label();

    $this->messenger()->addStatus(
      $status === SAVED_NEW
        ? $this->t('Created %label.', ['%label' => $label])
        : $this->t('Updated %label.', ['%label' => $label]),
    );

    $form_state->setRedirectUrl($entity->toUrl('collection'));
    return $status;
  }

}
