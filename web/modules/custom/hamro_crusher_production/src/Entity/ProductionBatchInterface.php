<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_production\Entity;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityChangedInterface;
use Drupal\user\EntityOwnerInterface;

/**
 * Interface for production batch entities.
 */
interface ProductionBatchInterface extends ContentEntityInterface, EntityChangedInterface, EntityOwnerInterface {}
