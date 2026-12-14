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
use Drupal\hamro_crusher_core\Form\MaterialItemForm;
use Drupal\hamro_crusher_core\MaterialItemListBuilder;
use Drupal\user\EntityOwnerTrait;

/**
 * Defines the Material Item entity (aggregates & live stock).
 */
#[ContentEntityType(
  id: 'material_item',
  label: new TranslatableMarkup('Material item'),
  label_collection: new TranslatableMarkup('Material items'),
  label_singular: new TranslatableMarkup('material item'),
  label_plural: new TranslatableMarkup('material items'),
  label_count: [
    'singular' => '@count material item',
    'plural' => '@count material items',
  ],
  handlers: [
    'view_builder' => EntityViewBuilder::class,
    'list_builder' => MaterialItemListBuilder::class,
    'form' => [
      'default' => MaterialItemForm::class,
      'add' => MaterialItemForm::class,
      'edit' => MaterialItemForm::class,
      'delete' => ContentEntityDeleteForm::class,
    ],
    'route_provider' => [
      'html' => AdminHtmlRouteProvider::class,
    ],
  ],
  base_table: 'material_item',
  admin_permission: 'administer material item',
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
    'label' => 'name',
    'owner' => 'uid',
  ],
  links: [
    'canonical' => '/admin/crusher/material/{material_item}',
    'add-form' => '/admin/crusher/material/add',
    'edit-form' => '/admin/crusher/material/{material_item}/edit',
    'delete-form' => '/admin/crusher/material/{material_item}/delete',
    'collection' => '/admin/crusher/materials',
  ],
  field_ui_base_route: 'entity.material_item.collection',
)]
class MaterialItem extends ContentEntityBase implements MaterialItemInterface {

  use EntityChangedTrait;
  use EntityOwnerTrait;

  /**
   * Standard crusher product catalog keys.
   */
  public const CATALOG = [
    'baluwa' => 'वालुवा (Sand)',
    'roda' => 'रोडा (Aggregate)',
    'chips' => 'चिप्स (Stone chips)',
    'itta' => 'इट्टा (Brick)',
    'base' => 'बेस (Road base)',
    'sub_base' => 'सब-बेस (Sub-base)',
    'dhunga' => 'ढुङ्गा (Boulder)',
    'natural' => 'नेचुरल (Riverbed mix)',
    'raw_boulder' => 'Raw Boulder',
    'riverbed_mix' => 'Riverbed Mix',
    'agg_10mm' => '10mm Aggregate',
    'agg_20mm' => '20mm Aggregate',
    'agg_40mm' => '40mm Aggregate',
    'crusher_dust' => 'Crusher Dust',
    'wmm' => 'WMM',
  ];

  public const BILLING_MODES = [
    'trip' => 'Per trip (Tipper / Nissan)',
    'cft' => 'Per cubic foot (CFT)',
    'piece' => 'Per piece',
  ];

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields += static::ownerBaseFieldDefinitions($entity_type);

    $fields['name'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Material name'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 128)
      ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => -20])
      ->setDisplayOptions('view', ['label' => 'hidden', 'type' => 'string', 'weight' => -20])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['sku'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('SKU / code'))
      ->setSetting('max_length', 64)
      ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => -18])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['material_type'] = BaseFieldDefinition::create('list_string')
      ->setLabel(new TranslatableMarkup('Material type'))
      ->setRequired(TRUE)
      ->setSettings([
        'allowed_values' => self::CATALOG,
      ])
      ->setDisplayOptions('form', ['type' => 'options_select', 'weight' => -15])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['plant'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(new TranslatableMarkup('Plant'))
      ->setSetting('target_type', 'crusher_plant')
      ->setDisplayOptions('form', [
        'type' => 'entity_reference_autocomplete',
        'weight' => -12,
        'settings' => [
          'match_operator' => 'CONTAINS',
          'size' => 40,
          'placeholder' => '',
        ],
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['kg_per_cft'] = BaseFieldDefinition::create('decimal')
      ->setLabel(new TranslatableMarkup('kg per CFT'))
      ->setDescription(new TranslatableMarkup('Density factor for weight ↔ CFT conversion.'))
      ->setRequired(TRUE)
      ->setSetting('precision', 12)
      ->setSetting('scale', 4)
      ->setDefaultValue('40.0000')
      ->setDisplayOptions('form', ['type' => 'number', 'weight' => 0])
      ->setDisplayOptions('view', ['label' => 'inline', 'type' => 'number_decimal', 'weight' => 0])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['live_stock_kg'] = BaseFieldDefinition::create('decimal')
      ->setLabel(new TranslatableMarkup('Live stock (kg)'))
      ->setSetting('precision', 16)
      ->setSetting('scale', 3)
      ->setDefaultValue('0.000')
      ->setDisplayOptions('form', ['type' => 'number', 'weight' => 5])
      ->setDisplayOptions('view', ['label' => 'inline', 'type' => 'number_decimal', 'weight' => 5])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['live_stock_cft'] = BaseFieldDefinition::create('decimal')
      ->setLabel(new TranslatableMarkup('Live stock (CFT)'))
      ->setSetting('precision', 16)
      ->setSetting('scale', 3)
      ->setDefaultValue('0.000')
      ->setDisplayOptions('form', ['type' => 'number', 'weight' => 6])
      ->setDisplayOptions('view', ['label' => 'inline', 'type' => 'number_decimal', 'weight' => 6])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['sale_rate_npr'] = BaseFieldDefinition::create('decimal')
      ->setLabel(new TranslatableMarkup('Sale rate (NPR / unit)'))
      ->setSetting('precision', 14)
      ->setSetting('scale', 2)
      ->setDisplayOptions('form', ['type' => 'number', 'weight' => 10])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['name_ne'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Nepali name'))
      ->setSetting('max_length', 128)
      ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => -19])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['origin'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Origin / variant'))
      ->setDescription(new TranslatableMarkup('Example: Dhading Roda (Black), Wash Sand, Local Chinese Brick.'))
      ->setSetting('max_length', 128)
      ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => -14])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['size_grade'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Size / grade'))
      ->setDescription(new TranslatableMarkup('Example: 20mm, Fine, Standard unit.'))
      ->setSetting('max_length', 64)
      ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => -13])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['billing_mode'] = BaseFieldDefinition::create('list_string')
      ->setLabel(new TranslatableMarkup('Default billing mode'))
      ->setSettings(['allowed_values' => self::BILLING_MODES])
      ->setDefaultValue('cft')
      ->setDisplayOptions('form', ['type' => 'options_select', 'weight' => -11])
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
