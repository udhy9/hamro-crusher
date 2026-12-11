<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_extensibility\Plugin\CrusherFeature;

use Drupal\Component\Plugin\PluginBase;

/**
 * Base class for Crusher feature plugins.
 */
abstract class CrusherFeatureBase extends PluginBase implements CrusherFeatureInterface {

  /**
   * {@inheritdoc}
   */
  public function id(): string {
    return $this->getPluginId();
  }

  /**
   * {@inheritdoc}
   */
  public function isEnabled(): bool {
    return TRUE;
  }

  /**
   * {@inheritdoc}
   */
  public function boot(): void {}

}
