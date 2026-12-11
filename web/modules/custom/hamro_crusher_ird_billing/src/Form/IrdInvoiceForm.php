<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_ird_billing\Form;

use Drupal\Core\Entity\ContentEntityForm;
use Drupal\Core\Form\FormStateInterface;
use Drupal\hamro_crusher_ird_billing\Service\CbmsSyncQueue;
use Drupal\hamro_crusher_ird_billing\Service\InvoiceEngine;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Tax invoice form — finalize issues gapless number and queues CBMS.
 */
final class IrdInvoiceForm extends ContentEntityForm {

  protected InvoiceEngine $engine;
  protected CbmsSyncQueue $cbmsQueue;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    $instance = parent::create($container);
    $instance->engine = $container->get('hamro_crusher_ird_billing.invoice_engine');
    $instance->cbmsQueue = $container->get('hamro_crusher_ird_billing.cbms_queue');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $form = parent::buildForm($form, $form_state);
    /** @var \Drupal\hamro_crusher_ird_billing\Entity\IrdInvoiceInterface $entity */
    $entity = $this->entity;
    if ($entity->isImmutable()) {
      foreach (array_keys($form) as $key) {
        if (is_array($form[$key]) && isset($form[$key]['#type']) || isset($form[$key]['widget'])) {
          $form[$key]['#disabled'] = TRUE;
        }
      }
      $form['actions']['submit']['#access'] = FALSE;
    }
    else {
      $form['actions']['finalize'] = [
        '#type' => 'submit',
        '#value' => $this->t('Finalize TAX INVOICE'),
        '#submit' => ['::submitFinalize'],
        '#button_type' => 'primary',
        '#weight' => -5,
      ];
    }
    return $form;
  }

  /**
   * Save draft only.
   */
  public function save(array $form, FormStateInterface $form_state): int {
    /** @var \Drupal\hamro_crusher_ird_billing\Entity\IrdInvoiceInterface $entity */
    $entity = $this->entity;
    $this->engine->syncDualDates($entity);
    $this->engine->computeTax($entity);
    $status = parent::save($form, $form_state);
    $this->messenger()->addStatus($this->t('Draft invoice saved.'));
    $form_state->setRedirectUrl($entity->toUrl('collection'));
    return $status;
  }

  /**
   * Finalize submit handler.
   */
  public function submitFinalize(array &$form, FormStateInterface $form_state): void {
    /** @var \Drupal\hamro_crusher_ird_billing\Entity\IrdInvoiceInterface $entity */
    $entity = $this->entity;
    // Persist field values first as draft.
    parent::submitForm($form, $form_state);
    if ($entity->isNew()) {
      $entity->save();
    }
    else {
      $entity->save();
    }
    $this->engine->finalize($entity);
    $this->cbmsQueue->enqueue($entity->id());
    $this->messenger()->addStatus($this->t('Finalized @num — @label. CBMS queued.', [
      '@num' => $entity->label(),
      '@label' => $entity->get('print_label')->value,
    ]));
    $form_state->setRedirectUrl($entity->toUrl('canonical'));
  }

}
