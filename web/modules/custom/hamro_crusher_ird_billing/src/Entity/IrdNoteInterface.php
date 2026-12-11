<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_ird_billing\Entity;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityChangedInterface;
use Drupal\user\EntityOwnerInterface;

/**
 * Credit / Debit note interface (only path to adjust finalized invoices).
 */
interface IrdNoteInterface extends ContentEntityInterface, EntityChangedInterface, EntityOwnerInterface {

  public const TYPE_CREDIT = 'credit';
  public const TYPE_DEBIT = 'debit';

}
