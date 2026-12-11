<?php

/**
 * @file
 * Lightweight /health endpoint for desktop OTA + process supervisors.
 *
 * Used by PHP built-in router before full Drupal bootstrap when possible.
 * Prefer Drupal route hamro_crusher_core.health when the kernel is available.
 */

declare(strict_types=1);

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

$sqlite = getenv('CRUSHER_SQLITE') ?: '';
$ok = TRUE;
$detail = [];

if ($sqlite !== '') {
  $detail['sqlite_path'] = $sqlite;
  $detail['sqlite_exists'] = file_exists($sqlite);
  // WAL sidecars are fine; missing DB is OK before first install.
}

$payload = [
  'ok' => $ok,
  'service' => 'hamro_crusher',
  'version' => getenv('CRUSHER_APP_VERSION') ?: '0.3.0',
  'sqlite' => $sqlite,
  'mode' => file_exists(__DIR__ . '/index.php') ? 'drupal-docroot' : 'fallback',
  'time' => gmdate('c'),
  'detail' => $detail,
];

http_response_code(200);
echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
