<?php

/**
 * @file
 * Fresh-install finish for Hamro Crusher v1.0.0.
 *
 * Run with: drush php:script scripts/finish-install.php
 */

declare(strict_types=1);

$storage = \Drupal::entityTypeManager()->getStorage('block');
$ids = $storage->getQuery()
  ->condition('plugin', ['system_branding_block', 'system_menu_block:tools', 'system_menu_block:admin'], 'IN')
  ->accessCheck(FALSE)
  ->execute();
if ($ids) {
  $storage->delete($storage->loadMultiple($ids));
}

\Drupal::configFactory()->getEditable('system.theme.global')
  ->set('favicon.use_default', FALSE)
  ->set('favicon.path', '')
  ->save();

$home = getenv('HOME') ?: '';
$local = getenv('LOCALAPPDATA') ?: '';
$dir = '';
if (PHP_OS_FAMILY === 'Windows' && is_dir('G:\\My Drive')) {
  $dir = 'G:\\My Drive\\HamroCrusher-Backups';
}
if ($dir === '' && is_dir($home . '/Library/CloudStorage')) {
  foreach (glob($home . '/Library/CloudStorage/GoogleDrive-*/My Drive') ?: [] as $drive) {
    $dir = $drive . '/HamroCrusher-Backups';
    break;
  }
}
if ($dir === '') {
  $dir = PHP_OS_FAMILY === 'Windows'
    ? (($local !== '' ? $local : $home) . '\\HamroCrusher\\backups')
    : ($home . '/Library/Application Support/HamroCrusher/backups');
}
if (!is_dir($dir)) {
  mkdir($dir, 0775, TRUE);
}
\Drupal::configFactory()->getEditable('hamro_crusher.settings')
  ->set('backup_dir', $dir)
  ->save();

echo "Hamro Crusher v1.0.0 ready\n";
