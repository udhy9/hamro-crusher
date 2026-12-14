<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_trade\Form;

use Drupal\Core\Entity\ContentEntityForm;
use Drupal\Core\Form\FormStateInterface;

/**
 * Fallback entity form. The depot screens use TradeEntryForm.
 */
final class TradeEntryEntityForm extends ContentEntityForm {

  public function save(array $form, FormStateInterface $form_state): int {
    $result = parent::save($form, $form_state);
    $form_state->setRedirect('hamro_crusher_trade.collection');
    return $result;
  }

}
