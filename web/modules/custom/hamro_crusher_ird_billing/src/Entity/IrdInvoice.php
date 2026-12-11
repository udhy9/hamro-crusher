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
use Drupal\hamro_crusher_ird_billing\Form\IrdInvoiceForm;
use Drupal\hamro_crusher_ird_billing\IrdInvoiceListBuilder;
use Drupal\user\EntityOwnerTrait;

/**
 * Annex-5/6 style tax invoice with gapless FY numbering.
 */
#[ContentEntityType(
  id: 'ird_invoice',
  label: new TranslatableMarkup('IRD tax invoice'),
  label_collection: new TranslatableMarkup('IRD tax invoices'),
  label_singular: new TranslatableMarkup('IRD tax invoice'),
  label_plural: new TranslatableMarkup('IRD tax invoices'),
  label_count: [
    'singular' => '@count IRD tax invoice',
    'plural' => '@count IRD tax invoices',
  ],
  handlers: [
    'view_builder' => EntityViewBuilder::class,
    'list_builder' => IrdInvoiceListBuilder::class,
    'form' => [
      'default' => IrdInvoiceForm::class,
      'add' => IrdInvoiceForm::class,
      'edit' => IrdInvoiceForm::class,
    ],
    'route_provider' => [
      'html' => AdminHtmlRouteProvider::class,
    ],
    'access' => 'Drupal\hamro_crusher_ird_billing\Access\IrdInvoiceAccessControlHandler',
  ],
  base_table: 'ird_invoice',
  admin_permission: 'administer ird invoice',
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
    'label' => 'invoice_number',
    'owner' => 'uid',
  ],
  links: [
    'canonical' => '/admin/crusher/ird/invoice/{ird_invoice}',
    'add-form' => '/admin/crusher/ird/invoice/add',
    'edit-form' => '/admin/crusher/ird/invoice/{ird_invoice}/edit',
    'collection' => '/admin/crusher/ird/invoices',
  ],
)]
class IrdInvoice extends ContentEntityBase implements IrdInvoiceInterface {

  use EntityChangedTrait;
  use EntityOwnerTrait;

  /**
   * {@inheritdoc}
   */
  public function isImmutable(): bool {
    $status = $this->get('status')->value;
    return in_array($status, [self::STATUS_FINALIZED, self::STATUS_VOID], TRUE);
  }

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields += static::ownerBaseFieldDefinitions($entity_type);

    $fields['invoice_number'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Invoice number'))
      ->setDescription(new TranslatableMarkup('Gapless FY number e.g. INV-2083/84-00001.'))
      ->setSetting('max_length', 64)
      ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => -40])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['fiscal_year'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Fiscal year'))
      ->setSetting('max_length', 16)
      ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => -35])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['plant'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(new TranslatableMarkup('Plant'))
      ->setSetting('target_type', 'crusher_plant')
      ->setRequired(TRUE)
      ->setDisplayOptions('form', [
        'type' => 'entity_reference_autocomplete',
        'weight' => -30,
        'settings' => ['match_operator' => 'CONTAINS', 'size' => 40, 'placeholder' => ''],
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['party'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(new TranslatableMarkup('Customer'))
      ->setSetting('target_type', 'party_account')
      ->setRequired(TRUE)
      ->setDisplayOptions('form', [
        'type' => 'entity_reference_autocomplete',
        'weight' => -28,
        'settings' => ['match_operator' => 'CONTAINS', 'size' => 40, 'placeholder' => ''],
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    // String ref avoids hard module cycle with hamro_crusher_weighbridge.
    $fields['ticket_ref'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Weighbridge ticket no.'))
      ->setSetting('max_length', 64)
      ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => -26])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['invoice_date_ad'] = BaseFieldDefinition::create('datetime')
      ->setLabel(new TranslatableMarkup('Invoice date (AD)'))
      ->setSettings(['datetime_type' => 'date'])
      ->setRequired(TRUE)
      ->setDisplayOptions('form', ['type' => 'datetime_default', 'weight' => -20])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['invoice_date_bs'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Invoice date (BS)'))
      ->setSetting('max_length', 32)
      ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => -19])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['taxable_amount'] = BaseFieldDefinition::create('decimal')
      ->setLabel(new TranslatableMarkup('Taxable amount (NPR)'))
      ->setSetting('precision', 14)
      ->setSetting('scale', 2)
      ->setRequired(TRUE)
      ->setDisplayOptions('form', ['type' => 'number', 'weight' => 0])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['vat_amount'] = BaseFieldDefinition::create('decimal')
      ->setLabel(new TranslatableMarkup('VAT 13% (NPR)'))
      ->setSetting('precision', 14)
      ->setSetting('scale', 2)
      ->setDisplayOptions('form', ['type' => 'number', 'weight' => 1])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['total_amount'] = BaseFieldDefinition::create('decimal')
      ->setLabel(new TranslatableMarkup('Total (NPR)'))
      ->setSetting('precision', 14)
      ->setSetting('scale', 2)
      ->setDisplayOptions('form', ['type' => 'number', 'weight' => 2])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['line_items_json'] = BaseFieldDefinition::create('string_long')
      ->setLabel(new TranslatableMarkup('Line items (JSON)'))
      ->setDisplayOptions('form', ['type' => 'string_textarea', 'weight' => 5])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['qr_payload'] = BaseFieldDefinition::create('string_long')
      ->setLabel(new TranslatableMarkup('Invoice QR payload'))
      ->setDisplayOptions('form', ['type' => 'string_textarea', 'weight' => 10])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['print_count'] = BaseFieldDefinition::create('integer')
      ->setLabel(new TranslatableMarkup('Print count'))
      ->setDefaultValue(0)
      ->setDisplayOptions('form', ['type' => 'number', 'weight' => 15])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['print_label'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Print label'))
      ->setDescription(new TranslatableMarkup('TAX INVOICE or COPY OF ORIGINAL (Reprint #N).'))
      ->setSetting('max_length', 128)
      ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => 16])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['status'] = BaseFieldDefinition::create('list_string')
      ->setLabel(new TranslatableMarkup('Status'))
      ->setSettings([
        'allowed_values' => [
          self::STATUS_DRAFT => 'Draft',
          self::STATUS_FINALIZED => 'Finalized',
          self::STATUS_VOID => 'Void',
        ],
      ])
      ->setDefaultValue(self::STATUS_DRAFT)
      ->setDisplayOptions('form', ['type' => 'options_select', 'weight' => 20])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['cbms_sync_status'] = BaseFieldDefinition::create('list_string')
      ->setLabel(new TranslatableMarkup('CBMS sync status'))
      ->setSettings([
        'allowed_values' => [
          'pending' => 'Pending',
          'queued' => 'Queued',
          'synced' => 'Synced',
          'failed' => 'Failed (retry)',
          'offline' => 'Offline',
        ],
      ])
      ->setDefaultValue('pending')
      ->setDisplayOptions('form', ['type' => 'options_select', 'weight' => 25])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['cbms_ref'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('CBMS reference'))
      ->setSetting('max_length', 128)
      ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => 26])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(new TranslatableMarkup('Created'));
    $fields['changed'] = BaseFieldDefinition::create('changed')
      ->setLabel(new TranslatableMarkup('Changed'));

    return $fields;
  }

}
