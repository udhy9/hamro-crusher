<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_fleet\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\ContentEntityDeleteForm;
use Drupal\Core\Entity\EntityChangedTrait;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\EntityViewBuilder;
use Drupal\Core\Entity\Routing\AdminHtmlRouteProvider;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\hamro_crusher_fleet\Form\PlantExpenseEntityForm;
use Drupal\hamro_crusher_fleet\PlantExpenseListBuilder;
use Drupal\user\EntityOwnerInterface;
use Drupal\user\EntityOwnerTrait;

/**
 * Fuel, servicing, salary, or a general plant expense.
 */
#[ContentEntityType(
  id: 'plant_expense',
  label: new TranslatableMarkup('Plant expense'),
  label_collection: new TranslatableMarkup('Plant expenses'),
  handlers: [
    'view_builder' => EntityViewBuilder::class,
    'list_builder' => PlantExpenseListBuilder::class,
    'form' => [
      'default' => PlantExpenseEntityForm::class,
      'delete' => ContentEntityDeleteForm::class,
    ],
    'route_provider' => [
      'html' => AdminHtmlRouteProvider::class,
    ],
  ],
  base_table: 'plant_expense',
  admin_permission: 'administer plant expense',
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
    'label' => 'title',
    'owner' => 'uid',
  ],
  links: [
    'canonical' => '/admin/crusher/expense/{plant_expense}',
    'edit-form' => '/admin/crusher/expense/{plant_expense}/edit',
    'delete-form' => '/admin/crusher/expense/{plant_expense}/delete',
    'collection' => '/admin/crusher/expenses',
  ],
)]
class PlantExpense extends ContentEntityBase implements EntityOwnerInterface {

  use EntityChangedTrait;
  use EntityOwnerTrait;

  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields += static::ownerBaseFieldDefinitions($entity_type);

    $fields['title'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Title'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 255);
    $fields['expense_kind'] = BaseFieldDefinition::create('list_string')
      ->setLabel(new TranslatableMarkup('Kind'))
      ->setRequired(TRUE)
      ->setSettings(['allowed_values' => [
        'fuel' => 'Fuel',
        'service' => 'Servicing',
        'repair' => 'Repair',
        'payroll' => 'Salary',
        'general' => 'General',
      ]]);
    foreach ([
      'vehicle_label' => 'Vehicle',
      'counterparty' => 'Pump, workshop, or payee',
      'detail' => 'Detail',
      'driver_name' => 'Driver',
    ] as $name => $label) {
      $fields[$name] = BaseFieldDefinition::create('string')
        ->setLabel(new TranslatableMarkup($label))
        ->setSetting('max_length', 255);
    }
    foreach ([
      'liters' => 'Liters',
      'rate' => 'Rate',
      'opening_reading' => 'Opening KM or hours',
      'closing_reading' => 'Closing KM or hours',
      'mileage' => 'Mileage',
      'base_salary' => 'Base salary',
      'bhatta' => 'Trip allowance',
      'peski' => 'Advance',
      'pump_advance' => 'Pump advance',
      'amount_npr' => 'Amount NPR',
    ] as $name => $label) {
      $fields[$name] = BaseFieldDefinition::create('decimal')
        ->setLabel(new TranslatableMarkup($label))
        ->setSetting('precision', 14)
        ->setSetting('scale', 2);
    }
    $fields['part_name'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Replaced part'))
      ->setSetting('max_length', 255);
    $fields['paid_at'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Date and time'))
      ->setSetting('max_length', 64);
    $fields['next_due'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Next service due'))
      ->setSetting('max_length', 64);
    $fields['created'] = BaseFieldDefinition::create('created')->setLabel(new TranslatableMarkup('Created'));
    $fields['changed'] = BaseFieldDefinition::create('changed')->setLabel(new TranslatableMarkup('Changed'));
    return $fields;
  }

}
