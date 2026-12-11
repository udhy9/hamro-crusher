<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_weighbridge\Entity;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityChangedInterface;
use Drupal\user\EntityOwnerInterface;

/**
 * Interface for weighbridge ticket entities.
 */
interface WeighbridgeTicketInterface extends ContentEntityInterface, EntityChangedInterface, EntityOwnerInterface {

  public const DIRECTION_INWARD = 'inward';
  public const DIRECTION_OUTWARD = 'outward';
  public const DIRECTION_TRANSFER = 'transfer';

}
