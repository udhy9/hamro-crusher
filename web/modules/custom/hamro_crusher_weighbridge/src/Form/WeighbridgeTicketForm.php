<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_weighbridge\Form;

use Drupal\Core\Entity\ContentEntityForm;
use Drupal\Core\Form\FormStateInterface;
use Drupal\hamro_crusher_weighbridge\Service\TicketCalculator;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Weighbridge ticket form with CFT calc and supervisor override gate.
 */
final class WeighbridgeTicketForm extends ContentEntityForm {

  protected TicketCalculator $calculator;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    $instance = parent::create($container);
    $instance->calculator = $container->get('hamro_crusher_weighbridge.ticket_calculator');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form = parent::buildForm($form, $form_state);
    $form['#attributes']['class'][] = 'wb-ticket-form';
    $form['#attached']['library'][] = 'hamro_crusher_weighbridge/console';

    if (!$this->currentUser()->hasPermission('override weighbridge weight')) {
      if (isset($form['gross_kg']['widget'][0]['value'])) {
        $form['gross_kg']['widget'][0]['value']['#attributes']['readonly'] = 'readonly';
      }
      if (isset($form['tare_kg']['widget'][0]['value'])) {
        $form['tare_kg']['widget'][0]['value']['#attributes']['readonly'] = 'readonly';
      }
      $form['manual_override']['#access'] = FALSE;
      if (isset($form['weight_source']['widget'])) {
        $form['weight_source']['widget']['#disabled'] = TRUE;
      }
    }

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    parent::validateForm($form, $form_state);
    /** @var \Drupal\hamro_crusher_weighbridge\Entity\WeighbridgeTicketInterface $entity */
    $entity = $this->entity;

    $manual = (bool) $form_state->getValue(['manual_override', 0, 'value']);
    $source = $form_state->getValue(['weight_source', 0, 'value']);
    if (($manual || $source === 'manual') && !$this->currentUser()->hasPermission('override weighbridge weight')) {
      $form_state->setErrorByName('manual_override', $this->t('Supervisor role required for manual weight override.'));
    }

    $entity->set('gross_kg', $form_state->getValue(['gross_kg', 0, 'value']));
    $entity->set('tare_kg', $form_state->getValue(['tare_kg', 0, 'value']));
    $this->calculator->recalculate($entity);
    $form_state->setValue(['net_kg', 0, 'value'], $entity->get('net_kg')->value);
    $form_state->setValue(['net_cft', 0, 'value'], $entity->get('net_cft')->value);
  }

  /**
   * {@inheritdoc}
   */
  public function save(array $form, FormStateInterface $form_state): int {
    /** @var \Drupal\hamro_crusher_weighbridge\Entity\WeighbridgeTicketInterface $entity */
    $entity = $this->entity;
    $this->calculator->recalculate($entity);
    $entity->set('gate_pass_qr', $this->calculator->buildGatePassQr($entity));
    $status = parent::save($form, $form_state);
    $this->messenger()->addStatus($this->t('Saved ticket %label (Net @net kg / @cft CFT).', [
      '%label' => $entity->label(),
      '@net' => $entity->get('net_kg')->value,
      '@cft' => $entity->get('net_cft')->value,
    ]));
    $form_state->setRedirect('hamro_crusher_weighbridge.console');
    return $status;
  }

}
