<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_core\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Database\Connection;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * Drupal-aware /health for OTA post-update verification.
 */
final class HealthController extends ControllerBase {

  public function __construct(
    private readonly Connection $database,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('database'),
    );
  }

  public function health(): JsonResponse {
    $ok = TRUE;
    $detail = [];
    try {
      $this->database->query('SELECT 1')->fetchField();
      $detail['database'] = 'ok';
    }
    catch (\Throwable $e) {
      $ok = FALSE;
      $detail['database'] = $e->getMessage();
    }

    $modules = [
      'hamro_crusher_core',
      'hamro_crusher_weighbridge',
      'hamro_crusher_production',
      'hamro_crusher_ird_billing',
      'hamro_crusher_ota',
    ];
    foreach ($modules as $module) {
      $detail['modules'][$module] = $this->moduleHandler()->moduleExists($module);
    }

    return new JsonResponse([
      'ok' => $ok,
      'service' => 'hamro_crusher',
      'version' => getenv('CRUSHER_APP_VERSION') ?: '0.3.0',
      'sqlite' => getenv('CRUSHER_SQLITE') ?: '',
      'mode' => 'drupal',
      'time' => gmdate('c'),
      'detail' => $detail,
    ], $ok ? 200 : 503);
  }

}
