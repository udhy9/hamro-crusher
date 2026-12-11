<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_ird_billing\Access;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Entity\EntityAccessControlHandler;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\hamro_crusher_ird_billing\Entity\IrdInvoiceInterface;

/**
 * Blocks delete; update only for drafts (engine print bumps use bypass).
 */
final class IrdInvoiceAccessControlHandler extends EntityAccessControlHandler {

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(EntityInterface $entity, $operation, AccountInterface $account): AccessResult {
    assert($entity instanceof IrdInvoiceInterface);

    if ($operation === 'delete') {
      return AccessResult::forbidden('Finalized invoices cannot be deleted. Use Credit/Debit notes.')
        ->cachePerPermissions();
    }

    if ($operation === 'update' && $entity->isImmutable()) {
      // Allow users with administer only if draft — immutable stays forbidden.
      return AccessResult::forbidden('Finalized invoices are immutable. Use Credit/Debit notes or reprint.')
        ->addCacheableDependency($entity)
        ->cachePerPermissions();
    }

    return parent::checkAccess($entity, $operation, $account);
  }

  /**
   * {@inheritdoc}
   */
  protected function checkCreateAccess(AccountInterface $account, array $context, $entity_bundle = NULL): AccessResult {
    return AccessResult::allowedIfHasPermission($account, 'create ird invoice');
  }

}
