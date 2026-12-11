<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_extensibility\Service;

use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Plugin\DefaultPluginManager;
use Drupal\hamro_crusher_extensibility\Attribute\CrusherFeature;
use Drupal\hamro_crusher_extensibility\Plugin\CrusherFeature\CrusherFeatureInterface;

/**
 * Plugin manager for #[CrusherFeature] plugins.
 *
 * @method \Drupal\hamro_crusher_extensibility\Plugin\CrusherFeature\CrusherFeatureInterface createInstance($plugin_id, array $configuration = [])
 */
final class CrusherFeaturePluginManager extends DefaultPluginManager {

  public function __construct(
    \Traversable $namespaces,
    CacheBackendInterface $cache_backend,
    ModuleHandlerInterface $module_handler,
  ) {
    parent::__construct(
      'Plugin/CrusherFeature',
      $namespaces,
      $module_handler,
      CrusherFeatureInterface::class,
      CrusherFeature::class,
    );
    $this->alterInfo('crusher_feature_info');
    $this->setCacheBackend($cache_backend, 'crusher_feature_plugins');
  }

  /**
   * Instantiate all enabled features.
   *
   * @return list<\Drupal\hamro_crusher_extensibility\Plugin\CrusherFeature\CrusherFeatureInterface>
   */
  public function getEnabledFeatures(): array {
    $enabled = [];
    foreach (array_keys($this->getDefinitions()) as $id) {
      $feature = $this->createInstance($id);
      if ($feature->isEnabled()) {
        $enabled[] = $feature;
      }
    }
    return $enabled;
  }

}
