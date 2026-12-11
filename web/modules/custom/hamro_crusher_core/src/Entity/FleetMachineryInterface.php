<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_core\Entity;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityChangedInterface;
use Drupal\user\EntityOwnerInterface;

/**
 * Provides an interface for fleet machinery entities.
 */
interface FleetMachineryInterface extends ContentEntityInterface, EntityChangedInterface, EntityOwnerInterface {}
