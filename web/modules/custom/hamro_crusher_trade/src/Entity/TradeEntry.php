<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_trade\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\ContentEntityDeleteForm;
use Drupal\Core\Entity\EntityChangedTrait;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\EntityViewBuilder;
use Drupal\Core\Entity\Routing\AdminHtmlRouteProvider;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\hamro_crusher_trade\Form\TradeEntryEntityForm;
use Drupal\hamro_crusher_trade\TradeEntryListBuilder;
use Drupal\user\EntityOwnerInterface;
use Drupal\user\EntityOwnerTrait;

/**
 * A purchase or sale line for a Nepali aggregate depot.
 */
#[ContentEntityType(
  id: 'trade_entry',
  label: new TranslatableMarkup('Trade entry'),
  label_collection: new TranslatableMarkup('Trade entries'),
  handlers: [
    'view_builder' => EntityViewBuilder::class,
    'list_builder' => TradeEntryListBuilder::class,
    'form' => [
      'default' => TradeEntryEntityForm::class,
      'delete' => ContentEntityDeleteForm::class,
    ],
    'route_provider' => [
      'html' => AdminHtmlRouteProvider::class,
    ],
  ],
  base_table: 'trade_entry',
  admin_permission: 'administer trade entry',
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
    'label' => 'title',
    'owner' => 'uid',
  ],
  links: [
    'canonical' => '/admin/crusher/trade/{trade_entry}',
    'edit-form' => '/admin/crusher/trade/{trade_entry}/edit',
    'delete-form' => '/admin/crusher/trade/{trade_entry}/delete',
    'collection' => '/admin/crusher/trade',
  ],
)]
class TradeEntry extends ContentEntityBase implements EntityOwnerInterface {

  use EntityChangedTrait;
  use EntityOwnerTrait;

  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields += static::ownerBaseFieldDefinitions($entity_type);

    $string = static function (string $label, int $weight, bool $required = FALSE) {
      $field = BaseFieldDefinition::create('string')
        ->setLabel(new TranslatableMarkup($label))
        ->setSetting('max_length', 128)
        ->setDisplayConfigurable('form', TRUE)
        ->setDisplayConfigurable('view', TRUE);
      if ($required) {
        $field->setRequired(TRUE);
      }
      return $field;
    };

    $fields['title'] = $string('Title', -20, TRUE);
    $fields['entry_kind'] = BaseFieldDefinition::create('list_string')
      ->setLabel(new TranslatableMarkup('Kind'))
      ->setRequired(TRUE)
      ->setSettings(['allowed_values' => [
        'purchase' => 'Purchase',
        'sale' => 'Sale',
        'purchase_return' => 'Debit note',
        'sale_return' => 'Credit note',
      ]]);
    $fields['party_name'] = $string('Party', -10);
    $fields['site_name'] = $string('Delivery site', -9);
    $fields['payment_mode'] = BaseFieldDefinition::create('list_string')
      ->setLabel(new TranslatableMarkup('Payment mode'))
      ->setSettings(['allowed_values' => [
        'cash' => 'Cash',
        'qr' => 'QR',
        'cheque' => 'Cheque',
        'advance' => 'Advance',
        'credit' => 'Credit',
      ]])
      ->setDefaultValue('credit');
    $fields['cheque_no'] = $string('Cheque no.', 2);
    $fields['cheque_status'] = BaseFieldDefinition::create('list_string')
      ->setLabel(new TranslatableMarkup('Cheque status'))
      ->setSettings(['allowed_values' => [
        'pending' => 'Pending',
        'cleared' => 'Cleared',
        'bounced' => 'Bounced',
      ]])
      ->setDefaultValue('pending');
    $fields['cheque_due'] = $string('Cheque due', 3);
    $fields['received_amount'] = BaseFieldDefinition::create('decimal')
      ->setLabel(new TranslatableMarkup('Received now'))
      ->setSetting('precision', 14)
      ->setSetting('scale', 2);
    $fields['received_via'] = BaseFieldDefinition::create('list_string')
      ->setLabel(new TranslatableMarkup('Received as'))
      ->setSettings(['allowed_values' => [
        'cash' => 'Cash',
        'qr' => 'QR',
        'cheque' => 'Cheque',
      ]]);
    $fields['remaining_due'] = BaseFieldDefinition::create('decimal')
      ->setLabel(new TranslatableMarkup('Remaining due'))
      ->setSetting('precision', 14)
      ->setSetting('scale', 2);
    $fields['driver_peski'] = BaseFieldDefinition::create('decimal')
      ->setLabel(new TranslatableMarkup('Driver advance'))
      ->setSetting('precision', 14)
      ->setSetting('scale', 2);
    $fields['driver_expense'] = BaseFieldDefinition::create('decimal')
      ->setLabel(new TranslatableMarkup('Driver trip expense'))
      ->setSetting('precision', 14)
      ->setSetting('scale', 2);
    $fields['material_label'] = $string('Material', -9);
    $fields['origin'] = $string('Origin', -8);
    $fields['size_grade'] = $string('Size', -7);
    $fields['vehicle_type'] = BaseFieldDefinition::create('list_string')
      ->setLabel(new TranslatableMarkup('Vehicle'))
      ->setSettings(['allowed_values' => [
        'tipper' => 'Tipper',
        'nissan' => 'Nissan',
        'tractor' => 'Tractor',
      ]]);
    $fields['vehicle_no'] = $string('Vehicle no.', 0);
    $fields['freight_npr'] = BaseFieldDefinition::create('decimal')
      ->setLabel(new TranslatableMarkup('Freight / Bhada'))
      ->setSetting('precision', 14)
      ->setSetting('scale', 2)
      ->setDefaultValue(0);
    $fields['driver'] = $string('Driver', 1);
    $fields['pricing_mode'] = BaseFieldDefinition::create('list_string')
      ->setLabel(new TranslatableMarkup('Pricing mode'))
      ->setSettings(['allowed_values' => [
        'trip' => 'Per trip',
        'cft' => 'Per CFT',
        'piece' => 'Per piece',
      ]]);
    foreach ([
      'trips' => 'Trips',
      'vehicle_cft' => 'Vehicle CFT',
      'manual_cft' => 'Manual CFT',
      'pieces' => 'Pieces',
      'rate' => 'Rate',
      'discount' => 'Discount',
      'quantity' => 'Quantity',
      'total_npr' => 'Total NPR',
    ] as $name => $label) {
      $fields[$name] = BaseFieldDefinition::create('decimal')
        ->setLabel(new TranslatableMarkup($label))
        ->setSetting('precision', 14)
        ->setSetting('scale', 2);
    }
    $fields['royalty_slip'] = $string('Palika royalty slip', 20);
    $fields['source_ref'] = $string('Original bill', 21);
    $fields['vat_applied'] = BaseFieldDefinition::create('boolean')
      ->setLabel(new TranslatableMarkup('13% VAT'))
      ->setDefaultValue(FALSE);
    $fields['payment_status'] = BaseFieldDefinition::create('list_string')
      ->setLabel(new TranslatableMarkup('Payment'))
      ->setSettings(['allowed_values' => [
        'paid' => 'Paid',
        'partial' => 'Partial',
        'credit' => 'Credit',
      ]])
      ->setDefaultValue('credit');
    $fields['created'] = BaseFieldDefinition::create('created')->setLabel(new TranslatableMarkup('Created'));
    $fields['changed'] = BaseFieldDefinition::create('changed')->setLabel(new TranslatableMarkup('Changed'));
    return $fields;
  }

}
