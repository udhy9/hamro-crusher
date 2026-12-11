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
use Drupal\hamro_crusher_production\Form\ProductionBatchForm;
use Drupal\hamro_crusher_production\ProductionBatchListBuilder;
use Drupal\user\EntityOwnerTrait;

/**
 * Production batch: Raw Boulder MT → graded outputs + yield % + unit cost.
 */
#[ContentEntityType(
  id: 'production_batch',
  label: new TranslatableMarkup('Production batch'),
  label_collection: new TranslatableMarkup('Production batches'),
  label_singular: new TranslatableMarkup('production batch'),
  label_plural: new TranslatableMarkup('production batches'),
  label_count: [
    'singular' => '@count production batch',
    'plural' => '@count production batches',
  ],
  handlers: [
    'view_builder' => EntityViewBuilder::class,
    'list_builder' => ProductionBatchListBuilder::class,
    'form' => [
      'default' => ProductionBatchForm::class,
      'add' => ProductionBatchForm::class,
      'edit' => ProductionBatchForm::class,
      'delete' => ContentEntityDeleteForm::class,
    ],
    'route_provider' => [
      'html' => AdminHtmlRouteProvider::class,
    ],
  ],
  base_table: 'production_batch',
  admin_permission: 'administer production batch',
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
    'label' => 'batch_no',
    'owner' => 'uid',
  ],
  links: [
    'canonical' => '/admin/crusher/production/batch/{production_batch}',
    'add-form' => '/admin/crusher/production/batch/add',
    'edit-form' => '/admin/crusher/production/batch/{production_batch}/edit',
    'delete-form' => '/admin/crusher/production/batch/{production_batch}/delete',
    'collection' => '/admin/crusher/production/batches',
  ],
)]
class ProductionBatch extends ContentEntityBase implements ProductionBatchInterface {

  use EntityChangedTrait;
  use EntityOwnerTrait;

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields += static::ownerBaseFieldDefinitions($entity_type);

    $fields['batch_no'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Batch no.'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 64)
      ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => -30])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['plant'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(new TranslatableMarkup('Plant'))
      ->setSetting('target_type', 'crusher_plant')
      ->setRequired(TRUE)
      ->setDisplayOptions('form', [
        'type' => 'entity_reference_autocomplete',
        'weight' => -25,
        'settings' => ['match_operator' => 'CONTAINS', 'size' => 40, 'placeholder' => ''],
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['crusher_machine'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(new TranslatableMarkup('Crusher'))
      ->setSetting('target_type', 'fleet_machinery')
      ->setDisplayOptions('form', [
        'type' => 'entity_reference_autocomplete',
        'weight' => -20,
        'settings' => ['match_operator' => 'CONTAINS', 'size' => 40, 'placeholder' => ''],
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['input_boulder_mt'] = BaseFieldDefinition::create('decimal')
      ->setLabel(new TranslatableMarkup('Raw Boulder input (MT)'))
      ->setRequired(TRUE)
      ->setSetting('precision', 14)
      ->setSetting('scale', 3)
      ->setDisplayOptions('form', ['type' => 'number', 'weight' => 0])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['input_cost_npr'] = BaseFieldDefinition::create('decimal')
      ->setLabel(new TranslatableMarkup('Input cost (NPR)'))
      ->setDescription(new TranslatableMarkup('Total cost attributed to this batch input.'))
      ->setSetting('precision', 14)
      ->setSetting('scale', 2)
      ->setDisplayOptions('form', ['type' => 'number', 'weight' => 1])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    // Graded outputs (MT).
    foreach ([
      'out_10mm_mt' => '10mm output (MT)',
      'out_20mm_mt' => '20mm output (MT)',
      'out_40mm_mt' => '40mm output (MT)',
      'out_dust_mt' => 'Crusher Dust output (MT)',
      'out_wmm_mt' => 'WMM output (MT)',
    ] as $name => $label) {
      $fields[$name] = BaseFieldDefinition::create('decimal')
        ->setLabel(new TranslatableMarkup($label))
        ->setSetting('precision', 14)
        ->setSetting('scale', 3)
        ->setDefaultValue('0.000')
        ->setDisplayOptions('form', ['type' => 'number', 'weight' => 10])
        ->setDisplayConfigurable('form', TRUE)
        ->setDisplayConfigurable('view', TRUE);
    }

    $fields['total_output_mt'] = BaseFieldDefinition::create('decimal')
      ->setLabel(new TranslatableMarkup('Total graded output (MT)'))
      ->setSetting('precision', 14)
      ->setSetting('scale', 3)
      ->setDisplayOptions('form', ['type' => 'number', 'weight' => 20])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['yield_percent'] = BaseFieldDefinition::create('decimal')
      ->setLabel(new TranslatableMarkup('Yield %'))
      ->setDescription(new TranslatableMarkup('total_output_mt ÷ input_boulder_mt × 100.'))
      ->setSetting('precision', 8)
      ->setSetting('scale', 2)
      ->setDisplayOptions('form', ['type' => 'number', 'weight' => 21])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['unit_cost_npr_per_mt'] = BaseFieldDefinition::create('decimal')
      ->setLabel(new TranslatableMarkup('Dynamic unit cost (NPR / MT)'))
      ->setDescription(new TranslatableMarkup('input_cost_npr ÷ total_output_mt.'))
      ->setSetting('precision', 14)
      ->setSetting('scale', 2)
      ->setDisplayOptions('form', ['type' => 'number', 'weight' => 22])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['status'] = BaseFieldDefinition::create('list_string')
      ->setLabel(new TranslatableMarkup('Status'))
      ->setSettings([
        'allowed_values' => [
          'draft' => 'Draft',
          'posted' => 'Posted',
          'void' => 'Void',
        ],
      ])
      ->setDefaultValue('draft')
      ->setDisplayOptions('form', ['type' => 'options_select', 'weight' => 40])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['notes'] = BaseFieldDefinition::create('string_long')
      ->setLabel(new TranslatableMarkup('Notes'))
      ->setDisplayOptions('form', ['type' => 'string_textarea', 'weight' => 50])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(new TranslatableMarkup('Created'));
    $fields['changed'] = BaseFieldDefinition::create('changed')
      ->setLabel(new TranslatableMarkup('Changed'));

    return $fields;
  }

}
