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
use Drupal\hamro_crusher_core\Form\CrusherPlantForm;
use Drupal\hamro_crusher_core\CrusherPlantListBuilder;
use Drupal\user\EntityOwnerTrait;

/**
 * Defines the Crusher Plant entity (multi-yard configuration).
 */
#[ContentEntityType(
  id: 'crusher_plant',
  label: new TranslatableMarkup('Crusher plant'),
  label_collection: new TranslatableMarkup('Crusher plants'),
  label_singular: new TranslatableMarkup('crusher plant'),
  label_plural: new TranslatableMarkup('crusher plants'),
  label_count: [
    'singular' => '@count crusher plant',
    'plural' => '@count crusher plants',
  ],
  handlers: [
    'view_builder' => EntityViewBuilder::class,
    'list_builder' => CrusherPlantListBuilder::class,
    'form' => [
      'default' => CrusherPlantForm::class,
      'add' => CrusherPlantForm::class,
      'edit' => CrusherPlantForm::class,
      'delete' => ContentEntityDeleteForm::class,
    ],
    'route_provider' => [
      'html' => AdminHtmlRouteProvider::class,
    ],
  ],
  base_table: 'crusher_plant',
  admin_permission: 'administer crusher plant',
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
    'label' => 'name',
    'owner' => 'uid',
  ],
  links: [
    'canonical' => '/admin/crusher/plant/{crusher_plant}',
    'add-form' => '/admin/crusher/plant/add',
    'edit-form' => '/admin/crusher/plant/{crusher_plant}/edit',
    'delete-form' => '/admin/crusher/plant/{crusher_plant}/delete',
    'collection' => '/admin/crusher/plants',
  ],
  field_ui_base_route: 'entity.crusher_plant.collection',
)]
class CrusherPlant extends ContentEntityBase implements CrusherPlantInterface {

  use EntityChangedTrait;
  use EntityOwnerTrait;

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields += static::ownerBaseFieldDefinitions($entity_type);

    $fields['name'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Plant name'))
      ->setDescription(new TranslatableMarkup('Yard / plant display name.'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 255)
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => -20,
      ])
      ->setDisplayOptions('view', [
        'label' => 'hidden',
        'type' => 'string',
        'weight' => -20,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['code'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Plant code'))
      ->setDescription(new TranslatableMarkup('Short code for tickets and IRD references.'))
      ->setSetting('max_length', 32)
      ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => -18])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['palika'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Palika'))
      ->setDescription(new TranslatableMarkup('Gaunpalika / Nagarpalika.'))
      ->setSetting('max_length', 128)
      ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => -10])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['district'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('District'))
      ->setSetting('max_length', 128)
      ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => -9])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['province'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Province'))
      ->setSetting('max_length', 64)
      ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => -8])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['pan_vat_no'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('PAN / VAT No.'))
      ->setDescription(new TranslatableMarkup('IRD Permanent Account Number / VAT registration.'))
      ->setSetting('max_length', 32)
      ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => -5])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['default_cft_density'] = BaseFieldDefinition::create('decimal')
      ->setLabel(new TranslatableMarkup('Default CFT density factor'))
      ->setDescription(new TranslatableMarkup('Default kg per CFT used when material-specific density is absent.'))
      ->setSetting('precision', 12)
      ->setSetting('scale', 4)
      ->setDefaultValue('40.0000')
      ->setDisplayOptions('form', [
        'type' => 'number',
        'weight' => 0,
        'settings' => ['placeholder' => '40.0000'],
      ])
      ->setDisplayOptions('view', [
        'label' => 'inline',
        'type' => 'number_decimal',
        'weight' => 0,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['address'] = BaseFieldDefinition::create('string_long')
      ->setLabel(new TranslatableMarkup('Address'))
      ->setDisplayOptions('form', ['type' => 'string_textarea', 'weight' => 5])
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
      ->setLabel(new TranslatableMarkup('Created'))
      ->setDescription(new TranslatableMarkup('AD created timestamp (dual-store BS via NepaliDateConverter).'));

    $fields['changed'] = BaseFieldDefinition::create('changed')
      ->setLabel(new TranslatableMarkup('Changed'));

    return $fields;
  }

}
