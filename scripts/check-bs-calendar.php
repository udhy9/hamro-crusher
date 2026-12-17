<?php

/**
 * Confirms the shared BS calendar joins Mangsir and Poush 2083 without a gap.
 *
 * Usage: php scripts/check-bs-calendar.php
 */

declare(strict_types=1);

$json = dirname(__DIR__) . '/web/modules/custom/hamro_crusher_core/data/bs_calendar_2000_2099.json';
$data = json_decode((string) file_get_contents($json), TRUE, 512, JSON_THROW_ON_ERROR);
$days = $data['days'];

function hc_bs_next(int $year, int $month, int $day, array $days): array {
  $row = $days[(string) $year] ?? NULL;
  if ($row === NULL) {
    throw new RuntimeException("Missing BS {$year}");
  }
  $day++;
  if ($day > $row[$month - 1]) {
    $day = 1;
    $month++;
    if ($month > 12) {
      $month = 1;
      $year++;
    }
  }
  return [$year, $month, $day];
}

function hc_bs_to_ad(int $year, int $month, int $day, array $days, string $epoch): string {
  $total = 0;
  for ($y = 2000; $y < $year; $y++) {
    $total += array_sum($days[(string) $y]);
  }
  for ($m = 0; $m < $month - 1; $m++) {
    $total += $days[(string) $year][$m];
  }
  $total += $day - 1;
  return (new DateTimeImmutable($epoch))->modify('+' . $total . ' days')->format('Y-m-d');
}

$mangsir = (int) $days['2083'][7];
$poush = (int) $days['2083'][8];
if ($mangsir !== 29 || $poush !== 30) {
  fwrite(STDERR, "2083 month lengths are Mangsir {$mangsir}, Poush {$poush}.\n");
  exit(1);
}

$afterMangsir = hc_bs_next(2083, 8, 29, $days);
$afterPoush = hc_bs_next(2083, 9, 30, $days);
if ($afterMangsir !== [2083, 9, 1] || $afterPoush !== [2083, 10, 1]) {
  fwrite(STDERR, "Month rollover failed.\n");
  exit(1);
}

$epoch = (string) $data['epoch'];
$pairs = [
  [2083, 8, 29],
  [2083, 9, 1],
  [2083, 9, 30],
  [2083, 10, 1],
];
$ad = [];
foreach ($pairs as $part) {
  $ad[] = hc_bs_to_ad($part[0], $part[1], $part[2], $days, $epoch);
}
$one = new DateTimeImmutable($ad[0]);
$two = new DateTimeImmutable($ad[1]);
$three = new DateTimeImmutable($ad[2]);
$four = new DateTimeImmutable($ad[3]);
if ($one->modify('+1 day')->format('Y-m-d') !== $ad[1] || $three->modify('+1 day')->format('Y-m-d') !== $ad[3]) {
  fwrite(STDERR, "AD dates do not follow the BS rollover.\n");
  exit(1);
}

echo "2083-08-29 BS = {$ad[0]} -> 2083-09-01 BS = {$ad[1]}\n";
echo "2083-09-30 BS = {$ad[2]} -> 2083-10-01 BS = {$ad[3]}\n";
echo "Mangsir 2083 = 29, Poush 2083 = 30. Calendar check passed.\n";
