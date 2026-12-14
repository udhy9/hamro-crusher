<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_fleet\Form;

use Drupal\Core\Entity\ContentEntityForm;
use Drupal\Core\Form\FormStateInterface;

final class PlantExpenseEntityForm extends ContentEntityForm {

  public function save(array $form, FormStateInterface $form_state): int {
    $result = parent::save($form, $form_state);
    $form_state->setRedirect('hamro_crusher_fleet.board');
    return $result;
  }

}
