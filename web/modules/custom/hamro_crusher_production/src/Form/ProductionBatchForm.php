<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_production\Form;

use Drupal\Core\Entity\ContentEntityForm;
use Drupal\Core\Form\FormStateInterface;
use Drupal\hamro_crusher_production\Service\BatchCostingService;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Production batch form with yield / unit cost recalculation.
 */
final class ProductionBatchForm extends ContentEntityForm {

  protected BatchCostingService $costing;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    $instance = parent::create($container);
    $instance->costing = $container->get('hamro_crusher_production.batch_costing');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function save(array $form, FormStateInterface $form_state): int {
    /** @var \Drupal\hamro_crusher_production\Entity\ProductionBatchInterface $entity */
    $entity = $this->entity;
    $this->costing->recalculate($entity);
    $status = parent::save($form, $form_state);
    $this->messenger()->addStatus($this->t('Batch %label saved — yield @yield%, unit cost रू @unit / MT.', [
      '%label' => $entity->label(),
      '@yield' => $entity->get('yield_percent')->value,
      '@unit' => $entity->get('unit_cost_npr_per_mt')->value,
    ]));
    $form_state->setRedirectUrl($entity->toUrl('collection'));
    return $status;
  }

}
