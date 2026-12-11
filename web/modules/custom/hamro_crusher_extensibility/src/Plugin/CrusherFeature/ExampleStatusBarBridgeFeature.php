<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_extensibility\Plugin\CrusherFeature;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\hamro_crusher_extensibility\Attribute\CrusherFeature;

/**
 * Example feature — documents the #[CrusherFeature] discovery path.
 */
#[CrusherFeature(
  id: 'example_status_bar_bridge',
  label: new TranslatableMarkup('Example status bar bridge'),
  description: new TranslatableMarkup('Placeholder feature showing how desktop-shell pills can register.'),
  category: 'hardware',
)]
final class ExampleStatusBarBridgeFeature extends CrusherFeatureBase {

  /**
   * {@inheritdoc}
   */
  public function isEnabled(): bool {
    // Disabled by default — enable in plant config later.
    return FALSE;
  }

}
