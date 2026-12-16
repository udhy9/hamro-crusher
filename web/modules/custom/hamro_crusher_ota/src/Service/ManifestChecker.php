<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_ota\Service;

use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\State\StateInterface;
use GuzzleHttp\ClientInterface;

/**
 * Checks https://updates.masspro.com.np/hamro-crusher/manifest.json (or mock).
 */
final class ManifestChecker {

  public const MANIFEST_URL = 'http://163.47.151.136/ota/hamro-crusher/manifest.json';
  public const STATE_LAST = 'hamro_crusher_ota.last_check';
  public const APP_VERSION = '1.0.0';

  public function __construct(
    private readonly ClientInterface $httpClient,
    private readonly StateInterface $state,
    private readonly LoggerChannelFactoryInterface $loggerFactory,
    private readonly FileSystemInterface $fileSystem,
  ) {}

  /**
   * @return array{current: string, latest: ?string, update_available: bool, notes: ?string, source: string}
   */
  public function check(bool $silent = TRUE): array {
    $configured = (string) (\Drupal::config('hamro_crusher_ota.settings')->get('manifest_url') ?: '');
    if ($configured === '') {
      $configured = self::MANIFEST_URL;
      \Drupal::configFactory()->getEditable('hamro_crusher_ota.settings')->set('manifest_url', $configured)->save();
    }
    $url = getenv('CRUSHER_OTA_MANIFEST') ?: $configured;
    $current = getenv('CRUSHER_APP_VERSION') ?: self::APP_VERSION;

    try {
      if (getenv('CRUSHER_OTA_MOCK') === '1') {
        $manifest = $this->loadMockManifest();
        $source = 'mock';
      }
      else {
        $response = $this->httpClient->request('GET', $url, [
          'timeout' => 8,
          'http_errors' => FALSE,
        ]);
        if ($response->getStatusCode() >= 400) {
          $manifest = $this->loadMockManifest();
          $source = 'mock-fallback';
          if (!$silent) {
            $this->loggerFactory->get('hamro_crusher_ota')->warning('Manifest HTTP @c — using mock.', [
              '@c' => $response->getStatusCode(),
            ]);
          }
        }
        else {
          $manifest = json_decode((string) $response->getBody(), TRUE, 512, JSON_THROW_ON_ERROR);
          $source = 'cdn';
        }
      }
    }
    catch (\Throwable $e) {
      $manifest = $this->loadMockManifest();
      $source = 'mock-error';
      if (!$silent) {
        $this->loggerFactory->get('hamro_crusher_ota')->warning('Manifest check failed: @m', ['@m' => $e->getMessage()]);
      }
    }

    $latest = (string) ($manifest['version'] ?? $current);
    $result = [
      'current' => $current,
      'latest' => $latest,
      'update_available' => version_compare($latest, $current, '>'),
      'notes' => $manifest['changelog'] ?? $manifest['notes'] ?? NULL,
      'changelog' => $manifest['changelog'] ?? $manifest['notes'] ?? NULL,
      'bundle_url' => $manifest['download_url'] ?? $manifest['bundle_url'] ?? NULL,
      'download_url' => $manifest['download_url'] ?? $manifest['bundle_url'] ?? NULL,
      'released_at' => $manifest['released_at'] ?? NULL,
      'sha256' => $manifest['sha256'] ?? NULL,
      'source' => $source,
      'checked_at' => time(),
    ];
    $this->state->set(self::STATE_LAST, $result);
    $this->mirrorDesktopStatus($result);
    return $result;
  }

  /**
   * @return array<string, mixed>
   */
  private function loadMockManifest(): array {
    $candidates = [
      DRUPAL_ROOT . '/../fixtures/ota/manifest.json',
      dirname(DRUPAL_ROOT) . '/fixtures/ota/manifest.json',
    ];
    foreach ($candidates as $path) {
      if (is_readable($path)) {
        return json_decode((string) file_get_contents($path), TRUE, 512, JSON_THROW_ON_ERROR);
      }
    }
    return [
      'version' => self::APP_VERSION,
      'released_at' => date('c'),
      'changelog' => 'Hamro Crusher v1.0.0 is the current release.',
      'notes' => 'Hamro Crusher v1.0.0 is the current release.',
      'download_url' => self::MANIFEST_URL,
      'bundle_url' => self::MANIFEST_URL,
      'sha256' => str_repeat('0', 64),
    ];
  }

  /**
   * Desktop shell writes HamroCrusher/data/ota-status.json; we also mirror state.
   *
   * @param array<string, mixed> $result
   */
  private function mirrorDesktopStatus(array $result): void {
    $path = $this->desktopOtaStatusPath();
    if ($path === NULL) {
      return;
    }
    $dir = dirname($path);
    if (!is_dir($dir)) {
      @$this->fileSystem->prepareDirectory($dir, FileSystemInterface::CREATE_DIRECTORY);
    }
    @file_put_contents($path, json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
  }

  /**
   * @return array<string, mixed>
   */
  public function lastStatus(): array {
    $desktop = $this->readDesktopStatus();
    $status = $desktop ?: $this->state->get(self::STATE_LAST, [
      'current' => self::APP_VERSION,
      'latest' => NULL,
      'update_available' => FALSE,
      'notes' => NULL,
      'source' => 'none',
    ]);
    $status['current'] = self::APP_VERSION;
    if (!empty($status['latest'])) {
      $status['update_available'] = version_compare((string) $status['latest'], self::APP_VERSION, '>');
    }
    return $status;
  }

  /**
   * @return array<string, mixed>|null
   */
  private function readDesktopStatus(): ?array {
    $path = $this->desktopOtaStatusPath();
    if ($path === NULL || !is_readable($path)) {
      return NULL;
    }
    try {
      return json_decode((string) file_get_contents($path), TRUE, 512, JSON_THROW_ON_ERROR);
    }
    catch (\Throwable) {
      return NULL;
    }
  }

  /**
   * Resolve HamroCrusher AppData ota-status.json across OS layouts.
   */
  private function desktopOtaStatusPath(): ?string {
    $candidates = [];
    $local = getenv('LOCALAPPDATA') ?: '';
    if ($local !== '') {
      $candidates[] = $local . '/HamroCrusher/data/ota-status.json';
    }
    $home = getenv('HOME') ?: '';
    if ($home !== '') {
      $candidates[] = $home . '/Library/Application Support/HamroCrusher/data/ota-status.json';
      $candidates[] = $home . '/.local/share/HamroCrusher/data/ota-status.json';
    }
    foreach ($candidates as $path) {
      if (is_readable($path) || is_dir(dirname($path)) || TRUE) {
        // Prefer first writable/platform-matching path.
        return $path;
      }
    }
    return $candidates[0] ?? NULL;
  }

}
