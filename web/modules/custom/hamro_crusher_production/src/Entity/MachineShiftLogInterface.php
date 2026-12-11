<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_production\Entity;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityChangedInterface;
use Drupal\user\EntityOwnerInterface;

/**
 * Interface for machine shift log entities.
 */
interface MachineShiftLogInterface extends ContentEntityInterface, EntityChangedInterface, EntityOwnerInterface {}
