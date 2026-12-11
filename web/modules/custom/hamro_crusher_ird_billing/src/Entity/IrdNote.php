<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_ird_billing\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityChangedTrait;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\EntityViewBuilder;
use Drupal\Core\Entity\Routing\AdminHtmlRouteProvider;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\hamro_crusher_ird_billing\Form\IrdNoteForm;
use Drupal\hamro_crusher_ird_billing\IrdNoteListBuilder;
use Drupal\user\EntityOwnerTrait;

/**
 * Credit / Debit note against a finalized tax invoice.
 */
#[ContentEntityType(
  id: 'ird_note',
  label: new TranslatableMarkup('IRD credit/debit note'),
  label_collection: new TranslatableMarkup('IRD credit/debit notes'),
  label_singular: new TranslatableMarkup('IRD note'),
  label_plural: new TranslatableMarkup('IRD notes'),
  label_count: [
    'singular' => '@count IRD note',
    'plural' => '@count IRD notes',
  ],
  handlers: [
    'view_builder' => EntityViewBuilder::class,
    'list_builder' => IrdNoteListBuilder::class,
    'form' => [
      'default' => IrdNoteForm::class,
      'add' => IrdNoteForm::class,
      'edit' => IrdNoteForm::class,
    ],
    'route_provider' => [
      'html' => AdminHtmlRouteProvider::class,
    ],
  ],
  base_table: 'ird_note',
  admin_permission: 'void ird invoice',
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
    'label' => 'note_number',
    'owner' => 'uid',
  ],
  links: [
    'canonical' => '/admin/crusher/ird/note/{ird_note}',
    'add-form' => '/admin/crusher/ird/note/add',
    'edit-form' => '/admin/crusher/ird/note/{ird_note}/edit',
    'collection' => '/admin/crusher/ird/notes',
  ],
)]
class IrdNote extends ContentEntityBase implements IrdNoteInterface {

  use EntityChangedTrait;
  use EntityOwnerTrait;

  public const TYPES = [
    self::TYPE_CREDIT => 'Credit note',
    self::TYPE_DEBIT => 'Debit note',
  ];

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields += static::ownerBaseFieldDefinitions($entity_type);

    $fields['note_number'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Note number'))
      ->setSetting('max_length', 64)
      ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => -30])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['note_type'] = BaseFieldDefinition::create('list_string')
      ->setLabel(new TranslatableMarkup('Note type'))
      ->setRequired(TRUE)
      ->setSettings(['allowed_values' => self::TYPES])
      ->setDisplayOptions('form', ['type' => 'options_select', 'weight' => -25])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['invoice'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(new TranslatableMarkup('Original invoice'))
      ->setSetting('target_type', 'ird_invoice')
      ->setRequired(TRUE)
      ->setDisplayOptions('form', [
        'type' => 'entity_reference_autocomplete',
        'weight' => -20,
        'settings' => ['match_operator' => 'CONTAINS', 'size' => 40, 'placeholder' => ''],
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['fiscal_year'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Fiscal year'))
      ->setSetting('max_length', 16)
      ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => -15])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['amount'] = BaseFieldDefinition::create('decimal')
      ->setLabel(new TranslatableMarkup('Amount (NPR)'))
      ->setSetting('precision', 14)
      ->setSetting('scale', 2)
      ->setRequired(TRUE)
      ->setDisplayOptions('form', ['type' => 'number', 'weight' => 0])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['reason'] = BaseFieldDefinition::create('string_long')
      ->setLabel(new TranslatableMarkup('Reason'))
      ->setRequired(TRUE)
      ->setDisplayOptions('form', ['type' => 'string_textarea', 'weight' => 10])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['status'] = BaseFieldDefinition::create('list_string')
      ->setLabel(new TranslatableMarkup('Status'))
      ->setSettings([
        'allowed_values' => [
          'draft' => 'Draft',
          'finalized' => 'Finalized',
        ],
      ])
      ->setDefaultValue('draft')
      ->setDisplayOptions('form', ['type' => 'options_select', 'weight' => 20])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(new TranslatableMarkup('Created'));
    $fields['changed'] = BaseFieldDefinition::create('changed')
      ->setLabel(new TranslatableMarkup('Changed'));

    return $fields;
  }

}
