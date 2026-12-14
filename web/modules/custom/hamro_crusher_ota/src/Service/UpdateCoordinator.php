<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_ota\Service;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\State\StateInterface;

/**
 * Coordinates update intent with the desktop-shell updater.
 *
 * Drupal records the request; Tauri applies: backup SQLite → swap custom →
 * drush updb/cr → /health → rollback on failure.
 */
final class UpdateCoordinator {

  public const STATE_PENDING = 'hamro_crusher_ota.pending_apply';

  public function __construct(
    private readonly ManifestChecker $checker,
    private readonly StateInterface $state,
    private readonly LoggerChannelFactoryInterface $loggerFactory,
    private readonly TimeInterface $time,
  ) {}

  /**
   * Flag an update for the desktop shell to apply (atomic swap outside PHP).
   *
   * @return array<string, mixed>
   */
  public function requestApply(): array {
    $check = $this->checker->check(FALSE);
    if (empty($check['update_available'])) {
      return ['ok' => FALSE, 'message' => 'No update available', 'check' => $check];
    }
    $pending = [
      'requested_at' => $this->time->getRequestTime(),
      'target_version' => $check['latest'],
      'bundle_url' => $check['bundle_url'] ?? NULL,
      'sha256' => $check['sha256'] ?? NULL,
      'status' => 'pending_desktop_apply',
    ];
    $this->state->set(self::STATE_PENDING, $pending);
    $this->loggerFactory->get('hamro_crusher_ota')->notice('OTA apply requested for @v', [
      '@v' => $check['latest'],
    ]);
    return ['ok' => TRUE, 'message' => 'Desktop updater will apply on next cycle', 'pending' => $pending];
  }

  /**
   * Download, verify, swap custom code, update the database, or roll back.
   *
   * @return array<string, mixed>
   */
  public function apply(): array {
    @set_time_limit(180);
    $check = $this->checker->check(FALSE);
    if (empty($check['update_available'])) {
      return ['ok' => FALSE, 'message' => 'You are already on the latest version.', 'check' => $check];
    }
    $url = (string) ($check['download_url'] ?? $check['bundle_url'] ?? '');
    $expected = strtolower((string) ($check['sha256'] ?? ''));
    if ($url === '' || !preg_match('/^[a-f0-9]{64}$/', $expected)) {
      return ['ok' => FALSE, 'message' => 'The manifest is missing a download address or checksum. Nothing was changed.'];
    }
    if (!class_exists(\ZipArchive::class)) {
      return ['ok' => FALSE, 'message' => 'PHP zip is not enabled, so the update could not be opened.'];
    }
    $package = tempnam(sys_get_temp_dir(), 'hcota');
    if ($package === FALSE) {
      return ['ok' => FALSE, 'message' => 'Could not create a temporary file.'];
    }
    try {
      $response = \Drupal::httpClient()->request('GET', $url, ['timeout' => 60, 'http_errors' => FALSE]);
      if ($response->getStatusCode() >= 400) {
        return ['ok' => FALSE, 'message' => 'The update file could not be downloaded.'];
      }
      file_put_contents($package, (string) $response->getBody());
    }
    catch (\Throwable $e) {
      @unlink($package);
      return ['ok' => FALSE, 'message' => 'Download failed. Nothing was changed.'];
    }
    $actual = hash_file('sha256', $package) ?: '';
    if (!hash_equals($expected, $actual)) {
      @unlink($package);
      return ['ok' => FALSE, 'message' => 'The checksum did not match. Nothing was changed.'];
    }
    $web = DRUPAL_ROOT;
    $stamp = date('Ymd-His');
    $backup = sys_get_temp_dir() . '/hamro-crusher-rollback-' . $stamp;
    $sqlite = $this->sqlitePath();
    $sqliteBackup = $backup . '/hamro_crusher.sqlite';
    $this->copyTree($web . '/modules/custom', $backup . '/modules');
    $this->copyTree($web . '/themes/custom', $backup . '/themes');
    if (is_file($sqlite)) {
      @mkdir($backup, 0775, TRUE);
      if (!@copy($sqlite, $sqliteBackup)) {
        @unlink($package);
        return ['ok' => FALSE, 'message' => 'The database could not be backed up, so the update stopped.'];
      }
    }
    $extract = sys_get_temp_dir() . '/hamro-crusher-unpack-' . $stamp;
    $zip = new \ZipArchive();
    if ($zip->open($package) !== TRUE) {
      @unlink($package);
      return ['ok' => FALSE, 'message' => 'The update package could not be opened.'];
    }
    for ($i = 0; $i < $zip->numFiles; $i++) {
      $name = (string) $zip->getNameIndex($i);
      if (str_contains($name, '..') || str_starts_with($name, '/')) {
        $zip->close();
        @unlink($package);
        return ['ok' => FALSE, 'message' => 'The update package was rejected.'];
      }
    }
    $zip->extractTo($extract);
    $zip->close();
    @unlink($package);
    $modules = $this->findTree($extract, 'modules/custom');
    $themes = $this->findTree($extract, 'themes/custom');
    if ($modules === NULL || $themes === NULL) {
      return ['ok' => FALSE, 'message' => 'The package does not contain the plant modules and theme.'];
    }
    $this->replaceTree($modules, $web . '/modules/custom');
    $this->replaceTree($themes, $web . '/themes/custom');
    $failed = $this->drush('updb -y') ?? $this->drush('cr');
    if ($failed !== NULL) {
      $this->replaceTree($backup . '/modules', $web . '/modules/custom');
      $this->replaceTree($backup . '/themes', $web . '/themes/custom');
      if (is_file($sqliteBackup) && $sqlite !== '') {
        @copy($sqliteBackup, $sqlite);
      }
      $this->drush('cr');
      return ['ok' => FALSE, 'message' => 'The update failed and the previous version was restored. ' . $failed];
    }
    $this->loggerFactory->get('hamro_crusher_ota')->notice('Installed @v', ['@v' => $check['latest']]);
    return ['ok' => TRUE, 'message' => 'Updated to v' . $check['latest'] . '. A database backup is in the temporary folder.'];
  }

  private function sqlitePath(): string {
    $explicit = getenv('CRUSHER_SQLITE') ?: '';
    if ($explicit !== '') {
      return $explicit;
    }
    $data = getenv('CRUSHER_DATA_DIR') ?: '';
    if ($data === '') {
      $local = getenv('LOCALAPPDATA') ?: '';
      if ($local !== '') {
        $data = $local . '/HamroCrusher/data';
      }
      else {
        $data = (getenv('HOME') ?: '') . '/Library/Application Support/HamroCrusher/data';
      }
    }
    return $data . '/hamro_crusher.sqlite';
  }

  private function drush(string $args): ?string {
    $php = PHP_BINARY;
    $drush = dirname(DRUPAL_ROOT) . '/vendor/bin/drush';
    if (!is_file($drush)) {
      return 'Drush was not found.';
    }
    $command = escapeshellarg($php) . ' ' . escapeshellarg($drush) . ' --root=' . escapeshellarg(DRUPAL_ROOT) . ' ' . $args;
    $output = [];
    $code = 0;
    exec($command . ' 2>&1', $output, $code);
    return $code === 0 ? NULL : trim(implode("\n", array_slice($output, -8)));
  }

  private function findTree(string $root, string $suffix): ?string {
    $direct = $root . '/web/' . $suffix;
    if (is_dir($direct)) {
      return $direct;
    }
    $flat = $root . '/' . $suffix;
    return is_dir($flat) ? $flat : NULL;
  }

  private function copyTree(string $from, string $to): void {
    if (!is_dir($from)) {
      return;
    }
    $iterator = new \RecursiveIteratorIterator(
      new \RecursiveDirectoryIterator($from, \FilesystemIterator::SKIP_DOTS),
      \RecursiveIteratorIterator::SELF_FIRST,
    );
    foreach ($iterator as $item) {
      $target = $to . substr($item->getPathname(), strlen($from));
      if ($item->isDir()) {
        @mkdir($target, 0775, TRUE);
      }
      else {
        @mkdir(dirname($target), 0775, TRUE);
        @copy($item->getPathname(), $target);
      }
    }
  }

  private function replaceTree(string $from, string $to): void {
    if (!is_dir($from)) {
      return;
    }
    $this->deleteTree($to);
    @rmdir($to);
    $this->copyTree($from, $to);
  }

  private function deleteTree(string $path): void {
    if (!is_dir($path)) {
      return;
    }
    $iterator = new \RecursiveIteratorIterator(
      new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
      \RecursiveIteratorIterator::CHILD_FIRST,
    );
    foreach ($iterator as $item) {
      $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
    }
  }

  /**
   * @return array<string, mixed>|null
   */
  public function pending(): ?array {
    return $this->state->get(self::STATE_PENDING);
  }

}
