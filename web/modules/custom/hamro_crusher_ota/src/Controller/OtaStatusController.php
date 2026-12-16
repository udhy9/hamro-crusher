<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_ota\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\hamro_crusher_ota\Service\ManifestChecker;
use Drupal\hamro_crusher_ota\Service\UpdateCoordinator;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * OTA status UI + JSON for the status-bar pill.
 */
final class OtaStatusController extends ControllerBase {

  public function __construct(
    private readonly ManifestChecker $checker,
    private readonly UpdateCoordinator $coordinator,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('hamro_crusher_ota.manifest_checker'),
      $container->get('hamro_crusher_ota.update_coordinator'),
    );
  }

  public function status(): array {
    $last = $this->checker->lastStatus();
    return [
      '#type' => 'container',
      '#attributes' => ['class' => ['hc-card', 'hc-ota']],
      'current' => ['#markup' => '<p>' . $this->t('Current: @v', ['@v' => $last['current'] ?? '—']) . '</p>'],
      'latest' => ['#markup' => '<p>' . $this->t('Latest: @v', ['@v' => $last['latest'] ?? '—']) . '</p>'],
      'available' => ['#markup' => '<p>' . $this->t('Update available: @y', ['@y' => !empty($last['update_available']) ? 'yes' : 'no']) . '</p>'],
      'source' => ['#markup' => '<p>' . $this->t('Source: @s', ['@s' => $last['source'] ?? '—']) . '</p>'],
      'notes' => ['#markup' => '<p>' . $this->t('Notes: @n', ['@n' => $last['notes'] ?? '—']) . '</p>'],
    ];
  }

  public function apiStatus(): JsonResponse {
    return new JsonResponse($this->checker->lastStatus());
  }

  public function apiCheck(): JsonResponse {
    return new JsonResponse($this->checker->check(FALSE));
  }

  /**
   * Settings-card check. The payload has no server address.
   */
  public function settingsCheck(): JsonResponse {
    return new JsonResponse($this->clientStatus($this->checker->check(FALSE)));
  }

  /**
   * Applies a published update, then the browser reloads.
   */
  public function settingsInstall(): JsonResponse {
    $result = $this->coordinator->apply();
    return new JsonResponse([
      'ok' => !empty($result['ok']),
      'message' => (string) ($result['message'] ?? ''),
    ]);
  }

  /**
   * @param array<string, mixed> $result
   * @return array<string, mixed>
   */
  private function clientStatus(array $result): array {
    $source = (string) ($result['source'] ?? 'none');
    $online = $source === 'cdn';
    return [
      'online' => $online,
      'update_available' => $online && !empty($result['update_available']),
      'current' => (string) ($result['current'] ?? ManifestChecker::APP_VERSION),
      'latest' => (string) ($result['latest'] ?? ''),
      'notes' => (string) ($result['changelog'] ?? $result['notes'] ?? ''),
    ];
  }

}
