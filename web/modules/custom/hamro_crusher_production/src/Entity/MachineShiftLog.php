<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_production\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\ContentEntityDeleteForm;
use Drupal\Core\Entity\EntityChangedTrait;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\EntityViewBuilder;
use Drupal\Core\Entity\Routing\AdminHtmlRouteProvider;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\hamro_crusher_production\Form\MachineShiftLogForm;
use Drupal\hamro_crusher_production\MachineShiftLogListBuilder;
use Drupal\user\EntityOwnerTrait;

/**
 * Machine shift log — hour meter, diesel, expected vs actual burn variance.
 */
#[ContentEntityType(
  id: 'machine_shift_log',
  label: new TranslatableMarkup('Machine shift log'),
  label_collection: new TranslatableMarkup('Machine shift logs'),
  label_singular: new TranslatableMarkup('machine shift log'),
  label_plural: new TranslatableMarkup('machine shift logs'),
  label_count: [
    'singular' => '@count machine shift log',
    'plural' => '@count machine shift logs',
  ],
  handlers: [
    'view_builder' => EntityViewBuilder::class,
    'list_builder' => MachineShiftLogListBuilder::class,
    'form' => [
      'default' => MachineShiftLogForm::class,
      'add' => MachineShiftLogForm::class,
      'edit' => MachineShiftLogForm::class,
      'delete' => ContentEntityDeleteForm::class,
    ],
    'route_provider' => [
      'html' => AdminHtmlRouteProvider::class,
    ],
  ],
  base_table: 'machine_shift_log',
  admin_permission: 'administer machine shift log',
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
    'label' => 'shift_label',
    'owner' => 'uid',
  ],
  links: [
    'canonical' => '/admin/crusher/production/shift/{machine_shift_log}',
    'add-form' => '/admin/crusher/production/shift/add',
    'edit-form' => '/admin/crusher/production/shift/{machine_shift_log}/edit',
    'delete-form' => '/admin/crusher/production/shift/{machine_shift_log}/delete',
    'collection' => '/admin/crusher/production/shifts',
  ],
)]
class MachineShiftLog extends ContentEntityBase implements MachineShiftLogInterface {

  use EntityChangedTrait;
  use EntityOwnerTrait;

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields += static::ownerBaseFieldDefinitions($entity_type);

    $fields['shift_label'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Shift label'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 128)
      ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => -30])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['plant'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(new TranslatableMarkup('Plant'))
      ->setSetting('target_type', 'crusher_plant')
      ->setDisplayOptions('form', [
        'type' => 'entity_reference_autocomplete',
        'weight' => -25,
        'settings' => ['match_operator' => 'CONTAINS', 'size' => 40, 'placeholder' => ''],
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['machine'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(new TranslatableMarkup('Machine'))
      ->setSetting('target_type', 'fleet_machinery')
      ->setRequired(TRUE)
      ->setDisplayOptions('form', [
        'type' => 'entity_reference_autocomplete',
        'weight' => -20,
        'settings' => ['match_operator' => 'CONTAINS', 'size' => 40, 'placeholder' => ''],
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['operator_name'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Operator'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 128)
      ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => -15])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['opening_hour_meter'] = BaseFieldDefinition::create('decimal')
      ->setLabel(new TranslatableMarkup('Opening hour meter'))
      ->setSetting('precision', 12)
      ->setSetting('scale', 2)
      ->setDisplayOptions('form', ['type' => 'number', 'weight' => 0])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['closing_hour_meter'] = BaseFieldDefinition::create('decimal')
      ->setLabel(new TranslatableMarkup('Closing hour meter'))
      ->setSetting('precision', 12)
      ->setSetting('scale', 2)
      ->setDisplayOptions('form', ['type' => 'number', 'weight' => 1])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['hours_run'] = BaseFieldDefinition::create('decimal')
      ->setLabel(new TranslatableMarkup('Hours run'))
      ->setSetting('precision', 10)
      ->setSetting('scale', 2)
      ->setDisplayOptions('form', ['type' => 'number', 'weight' => 2])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['diesel_issued_l'] = BaseFieldDefinition::create('decimal')
      ->setLabel(new TranslatableMarkup('Diesel issued (L)'))
      ->setSetting('precision', 12)
      ->setSetting('scale', 2)
      ->setDisplayOptions('form', ['type' => 'number', 'weight' => 10])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['remaining_fuel_l'] = BaseFieldDefinition::create('decimal')
      ->setLabel(new TranslatableMarkup('Remaining fuel (L)'))
      ->setSetting('precision', 12)
      ->setSetting('scale', 2)
      ->setDisplayOptions('form', ['type' => 'number', 'weight' => 11])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['actual_burn_l'] = BaseFieldDefinition::create('decimal')
      ->setLabel(new TranslatableMarkup('Actual burn (L)'))
      ->setDescription(new TranslatableMarkup('diesel_issued − remaining (plus tank delta if tracked).'))
      ->setSetting('precision', 12)
      ->setSetting('scale', 2)
      ->setDisplayOptions('form', ['type' => 'number', 'weight' => 12])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['expected_burn_l'] = BaseFieldDefinition::create('decimal')
      ->setLabel(new TranslatableMarkup('Expected burn (L)'))
      ->setDescription(new TranslatableMarkup('hours_run × machine benchmark L/hr.'))
      ->setSetting('precision', 12)
      ->setSetting('scale', 2)
      ->setDisplayOptions('form', ['type' => 'number', 'weight' => 13])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['burn_variance_l'] = BaseFieldDefinition::create('decimal')
      ->setLabel(new TranslatableMarkup('Burn variance (L)'))
      ->setSetting('precision', 12)
      ->setSetting('scale', 2)
      ->setDisplayOptions('form', ['type' => 'number', 'weight' => 14])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['burn_variance_alert'] = BaseFieldDefinition::create('boolean')
      ->setLabel(new TranslatableMarkup('Variance alert'))
      ->setDescription(new TranslatableMarkup('Set when |variance| exceeds threshold vs expected.'))
      ->setDefaultValue(FALSE)
      ->setDisplayOptions('form', [
        'type' => 'boolean_checkbox',
        'weight' => 15,
        'settings' => ['display_label' => TRUE],
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['notes'] = BaseFieldDefinition::create('string_long')
      ->setLabel(new TranslatableMarkup('Notes'))
      ->setDisplayOptions('form', ['type' => 'string_textarea', 'weight' => 40])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(new TranslatableMarkup('Created'));
    $fields['changed'] = BaseFieldDefinition::create('changed')
      ->setLabel(new TranslatableMarkup('Changed'));

    return $fields;
  }

}
