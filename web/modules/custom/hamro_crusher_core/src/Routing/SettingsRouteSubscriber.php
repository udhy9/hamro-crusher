<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_core\Routing;

use Drupal\Core\Routing\RouteSubscriberBase;
use Symfony\Component\Routing\RouteCollection;

/**
 * Serves the plant settings center on Drupal's admin front doors.
 */
final class SettingsRouteSubscriber extends RouteSubscriberBase {

  protected function alterRoutes(RouteCollection $collection): void {
    foreach (['system.admin', 'system.admin_config'] as $name) {
      $route = $collection->get($name);
      if ($route === NULL) {
        continue;
      }
      $route->setDefault('_controller', '\Drupal\hamro_crusher_core\Controller\SettingsController::page');
      $route->setDefault('_title', 'Settings');
      $route->setDefault('_title_callback', NULL);
    }
    $pass = $collection->get('user.pass');
    if ($pass !== NULL) {
      $defaults = $pass->getDefaults();
      unset($defaults['_form']);
      $defaults['_controller'] = '\Drupal\hamro_crusher_core\Controller\SettingsController::denyPasswordReset';
      $defaults['_title'] = 'Sign in';
      $pass->setDefaults($defaults);
    }
  }

}
