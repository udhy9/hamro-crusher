<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_ird_billing\Access;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Entity\EntityAccessControlHandler;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Session\AccountInterface;

/**
 * Append-only: view/create via service; no update/delete.
 */
final class IrdAuditLogAccessControlHandler extends EntityAccessControlHandler {

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(EntityInterface $entity, $operation, AccountInterface $account): AccessResult {
    if (in_array($operation, ['update', 'delete'], TRUE)) {
      return AccessResult::forbidden('Audit log is append-only.')->cachePerPermissions();
    }
    return AccessResult::allowedIfHasPermission($account, 'access ird audit log');
  }

  /**
   * {@inheritdoc}
   */
  protected function checkCreateAccess(AccountInterface $account, array $context, $entity_bundle = NULL): AccessResult {
    // Created by AuditLogger service as system; allow authenticated with audit or invoice perms.
    return AccessResult::allowedIfHasPermissions($account, [
      'access ird audit log',
      'create ird invoice',
      'administer ird invoice',
    ], 'OR');
  }

}
