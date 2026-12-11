<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_ird_billing\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\EntityViewBuilder;
use Drupal\Core\Entity\Routing\AdminHtmlRouteProvider;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\hamro_crusher_ird_billing\Access\IrdAuditLogAccessControlHandler;
use Drupal\hamro_crusher_ird_billing\IrdAuditLogListBuilder;

/**
 * Append-only audit trail (invoice create/reprint/void/login/override).
 *
 * No edit/delete forms — mutations blocked in access handler + hooks.
 */
#[ContentEntityType(
  id: 'ird_audit_log',
  label: new TranslatableMarkup('IRD audit log'),
  label_collection: new TranslatableMarkup('IRD audit logs'),
  label_singular: new TranslatableMarkup('IRD audit log entry'),
  label_plural: new TranslatableMarkup('IRD audit log entries'),
  label_count: [
    'singular' => '@count audit entry',
    'plural' => '@count audit entries',
  ],
  handlers: [
    'view_builder' => EntityViewBuilder::class,
    'list_builder' => IrdAuditLogListBuilder::class,
    'route_provider' => [
      'html' => AdminHtmlRouteProvider::class,
    ],
    'access' => IrdAuditLogAccessControlHandler::class,
  ],
  base_table: 'ird_audit_log',
  admin_permission: 'access ird audit log',
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
    'label' => 'action',
  ],
  links: [
    'canonical' => '/admin/crusher/ird/audit/{ird_audit_log}',
    'collection' => '/admin/crusher/ird/audit',
  ],
)]
class IrdAuditLog extends ContentEntityBase implements IrdAuditLogInterface {

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);

    $fields['action'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Action'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 64)
      ->setDisplayConfigurable('view', TRUE);

    $fields['message'] = BaseFieldDefinition::create('string_long')
      ->setLabel(new TranslatableMarkup('Message'))
      ->setRequired(TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['entity_type_ref'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Related entity type'))
      ->setSetting('max_length', 64)
      ->setDisplayConfigurable('view', TRUE);

    $fields['entity_id_ref'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Related entity id'))
      ->setSetting('max_length', 64)
      ->setDisplayConfigurable('view', TRUE);

    $fields['uid'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(new TranslatableMarkup('User'))
      ->setSetting('target_type', 'user')
      ->setDefaultValueCallback(static::class . '::getCurrentUserId')
      ->setDisplayConfigurable('view', TRUE);

    $fields['meta_json'] = BaseFieldDefinition::create('string_long')
      ->setLabel(new TranslatableMarkup('Metadata JSON'))
      ->setDisplayConfigurable('view', TRUE);

    $fields['bs_datetime'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('BS datetime'))
      ->setSetting('max_length', 64)
      ->setDisplayConfigurable('view', TRUE);

    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(new TranslatableMarkup('Created (AD)'));

    return $fields;
  }

  /**
   * Default value callback for uid.
   *
   * @return array<int, array{target_id: int}>
   */
  public static function getCurrentUserId(): array {
    return [['target_id' => \Drupal::currentUser()->id()]];
  }

}
