<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_core\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\ContentEntityDeleteForm;
use Drupal\Core\Entity\EntityChangedTrait;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\EntityViewBuilder;
use Drupal\Core\Entity\Routing\AdminHtmlRouteProvider;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\hamro_crusher_core\Form\FleetMachineryForm;
use Drupal\hamro_crusher_core\FleetMachineryListBuilder;
use Drupal\user\EntityOwnerTrait;

/**
 * Defines the Fleet Machinery entity (tippers, excavators, loaders, crushers).
 */
#[ContentEntityType(
  id: 'fleet_machinery',
  label: new TranslatableMarkup('Fleet machinery'),
  label_collection: new TranslatableMarkup('Fleet machinery'),
  label_singular: new TranslatableMarkup('fleet machinery'),
  label_plural: new TranslatableMarkup('fleet machinery items'),
  label_count: [
    'singular' => '@count fleet machine',
    'plural' => '@count fleet machines',
  ],
  handlers: [
    'view_builder' => EntityViewBuilder::class,
    'list_builder' => FleetMachineryListBuilder::class,
    'form' => [
      'default' => FleetMachineryForm::class,
      'add' => FleetMachineryForm::class,
      'edit' => FleetMachineryForm::class,
      'delete' => ContentEntityDeleteForm::class,
    ],
    'route_provider' => [
      'html' => AdminHtmlRouteProvider::class,
    ],
  ],
  base_table: 'fleet_machinery',
  admin_permission: 'administer fleet machinery',
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
    'label' => 'name',
    'owner' => 'uid',
  ],
  links: [
    'canonical' => '/admin/crusher/fleet/{fleet_machinery}',
    'add-form' => '/admin/crusher/fleet/add',
    'edit-form' => '/admin/crusher/fleet/{fleet_machinery}/edit',
    'delete-form' => '/admin/crusher/fleet/{fleet_machinery}/delete',
    'collection' => '/admin/crusher/fleet',
  ],
  field_ui_base_route: 'entity.fleet_machinery.collection',
)]
class FleetMachinery extends ContentEntityBase implements FleetMachineryInterface {

  use EntityChangedTrait;
  use EntityOwnerTrait;

  public const MACHINE_TYPES = [
    'tipper' => 'Tipper',
    'nissan' => 'Nissan mini-tipper',
    'tractor' => 'Tractor',
    'excavator' => 'Excavator',
    'loader' => 'Loader',
    'crusher' => 'Crusher',
  ];

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields += static::ownerBaseFieldDefinitions($entity_type);

    $fields['name'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Display name'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 128)
      ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => -20])
      ->setDisplayOptions('view', ['label' => 'hidden', 'type' => 'string', 'weight' => -20])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['machine_type'] = BaseFieldDefinition::create('list_string')
      ->setLabel(new TranslatableMarkup('Machine type'))
      ->setRequired(TRUE)
      ->setSettings(['allowed_values' => self::MACHINE_TYPES])
      ->setDisplayOptions('form', ['type' => 'options_select', 'weight' => -15])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['license_plate'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('License plate'))
      ->setDescription(new TranslatableMarkup('Nepal vehicle registration / plant asset plate.'))
      ->setSetting('max_length', 32)
      ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => -10])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['ownership'] = BaseFieldDefinition::create('list_string')
      ->setLabel(new TranslatableMarkup('Ownership'))
      ->setRequired(TRUE)
      ->setDefaultValue('own')
      ->setSettings(['allowed_values' => [
        'own' => 'Own vehicle',
        'hired' => 'Hired (Bhada)',
      ]])
      ->setDisplayOptions('form', ['type' => 'options_buttons', 'weight' => -12])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['transporter'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Transporter / owner'))
      ->setDescription(new TranslatableMarkup('Who is paid when this tipper is hired on bhada.'))
      ->setSetting('max_length', 128)
      ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => -11])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    foreach ([
      'bluebook_expiry' => 'Bluebook expiry',
      'insurance_expiry' => 'Insurance (Beema) expiry',
      'permit_expiry' => 'Route permit expiry',
    ] as $name => $label) {
      $fields[$name] = BaseFieldDefinition::create('string')
        ->setLabel(new TranslatableMarkup($label))
        ->setSetting('max_length', 32)
        ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => 42])
        ->setDisplayConfigurable('form', TRUE)
        ->setDisplayConfigurable('view', TRUE);
    }

    $fields['plant'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(new TranslatableMarkup('Home plant'))
      ->setSetting('target_type', 'crusher_plant')
      ->setDisplayOptions('form', [
        'type' => 'entity_reference_autocomplete',
        'weight' => -8,
        'settings' => [
          'match_operator' => 'CONTAINS',
          'size' => 40,
          'placeholder' => '',
        ],
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['tare_weight'] = BaseFieldDefinition::create('decimal')
      ->setLabel(new TranslatableMarkup('Tare weight (kg)'))
      ->setDescription(new TranslatableMarkup('Empty vehicle / hopper tare for weighbridge netting.'))
      ->setSetting('precision', 12)
      ->setSetting('scale', 3)
      ->setDisplayOptions('form', ['type' => 'number', 'weight' => 0])
      ->setDisplayOptions('view', ['label' => 'inline', 'type' => 'number_decimal', 'weight' => 0])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['benchmark_liters_hr'] = BaseFieldDefinition::create('decimal')
      ->setLabel(new TranslatableMarkup('Benchmark liters / hr'))
      ->setDescription(new TranslatableMarkup('Expected fuel burn rate for efficiency tracking.'))
      ->setSetting('precision', 10)
      ->setSetting('scale', 2)
      ->setDisplayOptions('form', ['type' => 'number', 'weight' => 5])
      ->setDisplayOptions('view', ['label' => 'inline', 'type' => 'number_decimal', 'weight' => 5])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['capacity_cft'] = BaseFieldDefinition::create('decimal')
      ->setLabel(new TranslatableMarkup('Body capacity (CFT)'))
      ->setSetting('precision', 12)
      ->setSetting('scale', 2)
      ->setDisplayOptions('form', ['type' => 'number', 'weight' => 8])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['is_active'] = BaseFieldDefinition::create('boolean')
      ->setLabel(new TranslatableMarkup('Active'))
      ->setDefaultValue(TRUE)
      ->setDisplayOptions('form', [
        'type' => 'boolean_checkbox',
        'weight' => 50,
        'settings' => ['display_label' => TRUE],
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(new TranslatableMarkup('Created'));

    $fields['changed'] = BaseFieldDefinition::create('changed')
      ->setLabel(new TranslatableMarkup('Changed'));

    return $fields;
  }

}
