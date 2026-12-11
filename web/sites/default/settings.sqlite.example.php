<?php

/**
 * @file
 * Example SQLite WAL settings for local desktop embedding.
 *
 * Copy relevant lines into settings.php after `composer install` + site install.
 * Target runtime: PHP 8.3 + SQLite 3.45 (WAL mode).
 */

$databases['default']['default'] = [
  // Prefer HamroCrusher AppData path from the desktop shell (CRUSHER_SQLITE).
  'database' => getenv('CRUSHER_SQLITE') ?: '../private/hamro_crusher.sqlite',
  'driver' => 'sqlite',
  'prefix' => '',
  'namespace' => 'Drupal\\sqlite\\Driver\\Database\\sqlite',
  'autoload' => 'core/modules/sqlite/src/Driver/Database/sqlite/',
  'init_commands' => [
    // Enforce Write-Ahead Logging for concurrent desktop reads.
    'isolation_level' => 'PRAGMA journal_mode=WAL',
    'synchronous' => 'PRAGMA synchronous=NORMAL',
    'busy_timeout' => 'PRAGMA busy_timeout=5000',
    'foreign_keys' => 'PRAGMA foreign_keys=ON',
  ],
];

$settings['file_private_path'] = '../private';
$settings['config_sync_directory'] = '../config/sync';

// Offline-first desktop: skip expensive external checks.
$settings['update_fetch_with_http_fallback'] = FALSE;
$settings['allow_authorize_operations'] = FALSE;
