<?php

/**
 * @file
 * Database lives in the Windows user profile, not in the project folder.
 */

$data = getenv('CRUSHER_DATA_DIR');
if (!$data) {
  $local = getenv('LOCALAPPDATA');
  if ($local) {
    $data = $local . '/HamroCrusher/data';
  }
  else {
    $data = (getenv('HOME') ?: '') . '/Library/Application Support/HamroCrusher/data';
  }
}
$sqlite = getenv('CRUSHER_SQLITE') ?: ($data . '/hamro_crusher.sqlite');
foreach ([$data, $data . '/private', $data . '/config-sync', dirname($sqlite)] as $dir) {
  if (!is_dir($dir)) {
    mkdir($dir, 0775, TRUE);
  }
}

$databases['default']['default'] = [
  'database' => $sqlite,
  'driver' => 'sqlite',
  'prefix' => '',
  'namespace' => 'Drupal\\sqlite\\Driver\\Database\\sqlite',
  'autoload' => 'core/modules/sqlite/src/Driver/Database/sqlite/',
  'init_commands' => [
    'isolation_level' => 'PRAGMA journal_mode=WAL',
    'synchronous' => 'PRAGMA synchronous=NORMAL',
    'busy_timeout' => 'PRAGMA busy_timeout=5000',
    'foreign_keys' => 'PRAGMA foreign_keys=ON',
  ],
];

$settings['hash_salt'] = '__HASH_SALT__';
$settings['config_sync_directory'] = $data . '/config-sync';
$settings['file_private_path'] = $data . '/private';
$settings['update_fetch_with_http_fallback'] = FALSE;
$settings['allow_authorize_operations'] = FALSE;
$settings['trusted_host_patterns'] = [
  '^127\\.0\\.0\\.1$',
  '^localhost$',
];
