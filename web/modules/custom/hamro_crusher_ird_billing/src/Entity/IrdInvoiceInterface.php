<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_ird_billing\Entity;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityChangedInterface;
use Drupal\user\EntityOwnerInterface;

/**
 * IRD tax invoice interface.
 */
interface IrdInvoiceInterface extends ContentEntityInterface, EntityChangedInterface, EntityOwnerInterface {

  public const STATUS_DRAFT = 'draft';
  public const STATUS_FINALIZED = 'finalized';
  public const STATUS_VOID = 'void';

  /**
   * Whether the invoice is locked against DELETE/UPDATE.
   */
  public function isImmutable(): bool;

}
