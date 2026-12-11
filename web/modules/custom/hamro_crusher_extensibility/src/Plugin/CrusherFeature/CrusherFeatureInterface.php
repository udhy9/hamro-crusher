<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_extensibility\Plugin\CrusherFeature;

/**
 * Interface for Crusher feature plugins.
 */
interface CrusherFeatureInterface {

  /**
   * Feature machine id.
   */
  public function id(): string;

  /**
   * Whether this feature is enabled for the active plant context.
   */
  public function isEnabled(): bool;

  /**
   * Optional boot hook when feature is enabled.
   */
  public function boot(): void;

}
