<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_production\Form;

use Drupal\Core\Entity\ContentEntityForm;
use Drupal\Core\Form\FormStateInterface;
use Drupal\hamro_crusher_core\Entity\FleetMachineryInterface;
use Drupal\hamro_crusher_production\Service\FuelVarianceService;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Machine shift log form with fuel variance alert.
 */
final class MachineShiftLogForm extends ContentEntityForm {

  protected FuelVarianceService $fuelVariance;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    $instance = parent::create($container);
    $instance->fuelVariance = $container->get('hamro_crusher_production.fuel_variance');
    return $instance;
  }

  /**
   * {@inheritdoc}
   */
  public function save(array $form, FormStateInterface $form_state): int {
    /** @var \Drupal\hamro_crusher_production\Entity\MachineShiftLogInterface $entity */
    $entity = $this->entity;
    $machine = NULL;
    if ($mid = $entity->get('machine')->target_id) {
      $loaded = $this->entityTypeManager->getStorage('fleet_machinery')->load($mid);
      if ($loaded instanceof FleetMachineryInterface) {
        $machine = $loaded;
      }
    }
    $this->fuelVariance->recalculate($entity, $machine);
    $status = parent::save($form, $form_state);

    if ((bool) $entity->get('burn_variance_alert')->value) {
      $this->messenger()->addWarning($this->t('Fuel burn variance alert on %label: actual @a L vs expected @e L (Δ @v L).', [
        '%label' => $entity->label(),
        '@a' => $entity->get('actual_burn_l')->value,
        '@e' => $entity->get('expected_burn_l')->value,
        '@v' => $entity->get('burn_variance_l')->value,
      ]));
    }
    else {
      $this->messenger()->addStatus($this->t('Shift log %label saved.', ['%label' => $entity->label()]));
    }
    $form_state->setRedirectUrl($entity->toUrl('collection'));
    return $status;
  }

}
