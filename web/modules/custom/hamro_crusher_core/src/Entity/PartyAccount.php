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
use Drupal\hamro_crusher_core\Form\PartyAccountForm;
use Drupal\hamro_crusher_core\PartyAccountListBuilder;
use Drupal\user\EntityOwnerTrait;

/**
 * Defines the Party Account entity (customers, contractors, suppliers, transporters).
 */
#[ContentEntityType(
  id: 'party_account',
  label: new TranslatableMarkup('Party account'),
  label_collection: new TranslatableMarkup('Party accounts'),
  label_singular: new TranslatableMarkup('party account'),
  label_plural: new TranslatableMarkup('party accounts'),
  label_count: [
    'singular' => '@count party account',
    'plural' => '@count party accounts',
  ],
  handlers: [
    'view_builder' => EntityViewBuilder::class,
    'list_builder' => PartyAccountListBuilder::class,
    'form' => [
      'default' => PartyAccountForm::class,
      'add' => PartyAccountForm::class,
      'edit' => PartyAccountForm::class,
      'delete' => ContentEntityDeleteForm::class,
    ],
    'route_provider' => [
      'html' => AdminHtmlRouteProvider::class,
    ],
  ],
  base_table: 'party_account',
  admin_permission: 'administer party account',
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
    'label' => 'name',
    'owner' => 'uid',
  ],
  links: [
    'canonical' => '/admin/crusher/party/{party_account}',
    'add-form' => '/admin/crusher/party/add',
    'edit-form' => '/admin/crusher/party/{party_account}/edit',
    'delete-form' => '/admin/crusher/party/{party_account}/delete',
    'collection' => '/admin/crusher/parties',
  ],
  field_ui_base_route: 'entity.party_account.collection',
)]
class PartyAccount extends ContentEntityBase implements PartyAccountInterface {

  use EntityChangedTrait;
  use EntityOwnerTrait;

  public const PARTY_TYPES = [
    'customer' => 'Customer',
    'quarry_contractor' => 'Quarry contractor',
    'fuel_supplier' => 'Fuel supplier',
    'transporter' => 'Transporter',
  ];

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields += static::ownerBaseFieldDefinitions($entity_type);

    $fields['name'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Party name'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 255)
      ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => -20])
      ->setDisplayOptions('view', ['label' => 'hidden', 'type' => 'string', 'weight' => -20])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['party_type'] = BaseFieldDefinition::create('list_string')
      ->setLabel(new TranslatableMarkup('Party type'))
      ->setRequired(TRUE)
      ->setSettings(['allowed_values' => self::PARTY_TYPES])
      ->setDisplayOptions('form', ['type' => 'options_select', 'weight' => -15])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['pan_vat_no'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('PAN / VAT No.'))
      ->setSetting('max_length', 32)
      ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => -10])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['phone'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Phone'))
      ->setSetting('max_length', 32)
      ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => -8])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['address'] = BaseFieldDefinition::create('string_long')
      ->setLabel(new TranslatableMarkup('Address'))
      ->setDisplayOptions('form', ['type' => 'string_textarea', 'weight' => -5])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['district'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('District'))
      ->setSetting('max_length', 128)
      ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => -4])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['credit_limit_npr'] = BaseFieldDefinition::create('decimal')
      ->setLabel(new TranslatableMarkup('NPR credit limit'))
      ->setDescription(new TranslatableMarkup('Maximum outstanding credit in Nepalese Rupees.'))
      ->setSetting('precision', 14)
      ->setSetting('scale', 2)
      ->setDefaultValue('0.00')
      ->setDisplayOptions('form', ['type' => 'number', 'weight' => 0])
      ->setDisplayOptions('view', ['label' => 'inline', 'type' => 'number_decimal', 'weight' => 0])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['credit_balance_npr'] = BaseFieldDefinition::create('decimal')
      ->setLabel(new TranslatableMarkup('NPR credit balance'))
      ->setSetting('precision', 14)
      ->setSetting('scale', 2)
      ->setDefaultValue('0.00')
      ->setDisplayOptions('form', ['type' => 'number', 'weight' => 1])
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
