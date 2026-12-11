<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_ird_billing\Form;

use Drupal\Core\Entity\ContentEntityForm;
use Drupal\Core\Form\FormStateInterface;
use Drupal\hamro_crusher_ird_billing\Entity\IrdInvoiceInterface;
use Drupal\hamro_crusher_ird_billing\Service\InvoiceEngine;
use Drupal\hamro_crusher_ird_billing\Service\InvoiceNumberer;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Credit/Debit note — sole adjustment path for finalized invoices.
 */
final class IrdNoteForm extends ContentEntityForm {

  protected InvoiceNumberer $numberer;
  protected InvoiceEngine $engine;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    $instance = parent::create($container);
    $instance->numberer = $container->get('hamro_crusher_ird_billing.invoice_numberer');
    $instance->engine = $container->get('hamro_crusher_ird_billing.invoice_engine');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function save(array $form, FormStateInterface $form_state): int {
    /** @var \Drupal\hamro_crusher_ird_billing\Entity\IrdNoteInterface $entity */
    $entity = $this->entity;
    $now = new \DateTimeImmutable('now', new \DateTimeZone('Asia/Kathmandu'));
    if ($entity->get('note_number')->isEmpty()) {
      $alloc = $this->numberer->allocateNote($now, (string) $entity->get('note_type')->value);
      $entity->set('note_number', $alloc['number']);
      $entity->set('fiscal_year', $alloc['fiscal_year']);
    }
    $status = parent::save($form, $form_state);

    if ($entity->get('status')->value === 'finalized') {
      $invoice = $entity->get('invoice')->entity;
      if ($invoice instanceof IrdInvoiceInterface && $entity->get('note_type')->value === 'credit') {
        $this->engine->markVoid($invoice, (string) $entity->get('reason')->value);
      }
    }

    $this->messenger()->addStatus($this->t('Saved note %label.', ['%label' => $entity->label()]));
    $form_state->setRedirectUrl($entity->toUrl('collection'));
    return $status;
  }

}
