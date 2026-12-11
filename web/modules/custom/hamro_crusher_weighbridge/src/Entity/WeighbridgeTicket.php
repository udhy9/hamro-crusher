<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_weighbridge\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\ContentEntityDeleteForm;
use Drupal\Core\Entity\EntityChangedTrait;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\EntityViewBuilder;
use Drupal\Core\Entity\Routing\AdminHtmlRouteProvider;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\hamro_crusher_weighbridge\Form\WeighbridgeTicketForm;
use Drupal\hamro_crusher_weighbridge\WeighbridgeTicketListBuilder;
use Drupal\user\EntityOwnerTrait;

/**
 * Weighbridge ticket — Inward / Outward / Transfer with Gross/Tare/Net + CFT.
 */
#[ContentEntityType(
  id: 'weighbridge_ticket',
  label: new TranslatableMarkup('Weighbridge ticket'),
  label_collection: new TranslatableMarkup('Weighbridge tickets'),
  label_singular: new TranslatableMarkup('weighbridge ticket'),
  label_plural: new TranslatableMarkup('weighbridge tickets'),
  label_count: [
    'singular' => '@count weighbridge ticket',
    'plural' => '@count weighbridge tickets',
  ],
  handlers: [
    'view_builder' => EntityViewBuilder::class,
    'list_builder' => WeighbridgeTicketListBuilder::class,
    'form' => [
      'default' => WeighbridgeTicketForm::class,
      'add' => WeighbridgeTicketForm::class,
      'edit' => WeighbridgeTicketForm::class,
      'delete' => ContentEntityDeleteForm::class,
    ],
    'route_provider' => [
      'html' => AdminHtmlRouteProvider::class,
    ],
  ],
  base_table: 'weighbridge_ticket',
  admin_permission: 'administer weighbridge ticket',
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
    'label' => 'ticket_no',
    'owner' => 'uid',
  ],
  links: [
    'canonical' => '/admin/crusher/weighbridge/ticket/{weighbridge_ticket}',
    'add-form' => '/admin/crusher/weighbridge/ticket/add',
    'edit-form' => '/admin/crusher/weighbridge/ticket/{weighbridge_ticket}/edit',
    'delete-form' => '/admin/crusher/weighbridge/ticket/{weighbridge_ticket}/delete',
    'collection' => '/admin/crusher/weighbridge/tickets',
  ],
)]
class WeighbridgeTicket extends ContentEntityBase implements WeighbridgeTicketInterface {

  use EntityChangedTrait;
  use EntityOwnerTrait;

  public const DIRECTIONS = [
    self::DIRECTION_INWARD => 'Inward',
    self::DIRECTION_OUTWARD => 'Outward',
    self::DIRECTION_TRANSFER => 'Transfer',
  ];

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields += static::ownerBaseFieldDefinitions($entity_type);

    $fields['ticket_no'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Ticket no.'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 64)
      ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => -30])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['direction'] = BaseFieldDefinition::create('list_string')
      ->setLabel(new TranslatableMarkup('Direction'))
      ->setRequired(TRUE)
      ->setSettings(['allowed_values' => self::DIRECTIONS])
      ->setDefaultValue(self::DIRECTION_OUTWARD)
      ->setDisplayOptions('form', ['type' => 'options_select', 'weight' => -25])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['plant'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(new TranslatableMarkup('Plant'))
      ->setSetting('target_type', 'crusher_plant')
      ->setRequired(TRUE)
      ->setDisplayOptions('form', [
        'type' => 'entity_reference_autocomplete',
        'weight' => -20,
        'settings' => ['match_operator' => 'CONTAINS', 'size' => 40, 'placeholder' => ''],
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['party'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(new TranslatableMarkup('Party'))
      ->setSetting('target_type', 'party_account')
      ->setDisplayOptions('form', [
        'type' => 'entity_reference_autocomplete',
        'weight' => -18,
        'settings' => ['match_operator' => 'CONTAINS', 'size' => 40, 'placeholder' => ''],
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['material'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(new TranslatableMarkup('Material'))
      ->setSetting('target_type', 'material_item')
      ->setDisplayOptions('form', [
        'type' => 'entity_reference_autocomplete',
        'weight' => -16,
        'settings' => ['match_operator' => 'CONTAINS', 'size' => 40, 'placeholder' => ''],
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['vehicle'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(new TranslatableMarkup('Vehicle / machinery'))
      ->setSetting('target_type', 'fleet_machinery')
      ->setDisplayOptions('form', [
        'type' => 'entity_reference_autocomplete',
        'weight' => -14,
        'settings' => ['match_operator' => 'CONTAINS', 'size' => 40, 'placeholder' => ''],
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['license_plate'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('License plate'))
      ->setSetting('max_length', 32)
      ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => -12])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['gross_kg'] = BaseFieldDefinition::create('decimal')
      ->setLabel(new TranslatableMarkup('Gross (kg)'))
      ->setSetting('precision', 14)
      ->setSetting('scale', 3)
      ->setDisplayOptions('form', ['type' => 'number', 'weight' => 0])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['tare_kg'] = BaseFieldDefinition::create('decimal')
      ->setLabel(new TranslatableMarkup('Tare (kg)'))
      ->setSetting('precision', 14)
      ->setSetting('scale', 3)
      ->setDisplayOptions('form', ['type' => 'number', 'weight' => 1])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['net_kg'] = BaseFieldDefinition::create('decimal')
      ->setLabel(new TranslatableMarkup('Net (kg)'))
      ->setDescription(new TranslatableMarkup('Computed Gross − Tare.'))
      ->setSetting('precision', 14)
      ->setSetting('scale', 3)
      ->setDisplayOptions('form', ['type' => 'number', 'weight' => 2])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['net_cft'] = BaseFieldDefinition::create('decimal')
      ->setLabel(new TranslatableMarkup('Net (CFT)'))
      ->setDescription(new TranslatableMarkup('Auto from net kg ÷ material kg_per_cft.'))
      ->setSetting('precision', 14)
      ->setSetting('scale', 3)
      ->setDisplayOptions('form', ['type' => 'number', 'weight' => 3])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['weight_source'] = BaseFieldDefinition::create('list_string')
      ->setLabel(new TranslatableMarkup('Weight source'))
      ->setSettings([
        'allowed_values' => [
          'scale' => 'Scale capture',
          'manual' => 'Manual override',
        ],
      ])
      ->setDefaultValue('scale')
      ->setDisplayOptions('form', ['type' => 'options_select', 'weight' => 4])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['manual_override'] = BaseFieldDefinition::create('boolean')
      ->setLabel(new TranslatableMarkup('Manual override'))
      ->setDefaultValue(FALSE)
      ->setDisplayOptions('form', [
        'type' => 'boolean_checkbox',
        'weight' => 5,
        'settings' => ['display_label' => TRUE],
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['royalty_slip_no'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Palika Royalty Slip No.'))
      ->setSetting('max_length', 64)
      ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => 10])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['gate_pass_qr'] = BaseFieldDefinition::create('string_long')
      ->setLabel(new TranslatableMarkup('Gate Pass QR payload'))
      ->setDescription(new TranslatableMarkup('Encoded ticket identity for gate QR print.'))
      ->setDisplayOptions('form', ['type' => 'string_textarea', 'weight' => 12])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['status'] = BaseFieldDefinition::create('list_string')
      ->setLabel(new TranslatableMarkup('Status'))
      ->setSettings([
        'allowed_values' => [
          'open' => 'Open',
          'weighed' => 'Weighed',
          'printed' => 'Challan printed',
          'void' => 'Void',
        ],
      ])
      ->setDefaultValue('open')
      ->setDisplayOptions('form', ['type' => 'options_select', 'weight' => 20])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['notes'] = BaseFieldDefinition::create('string_long')
      ->setLabel(new TranslatableMarkup('Notes'))
      ->setDisplayOptions('form', ['type' => 'string_textarea', 'weight' => 30])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(new TranslatableMarkup('Created'));

    $fields['changed'] = BaseFieldDefinition::create('changed')
      ->setLabel(new TranslatableMarkup('Changed'));

    return $fields;
  }

}
