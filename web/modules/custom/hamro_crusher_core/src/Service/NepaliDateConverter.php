<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_core\Service;

use Drupal\Component\Datetime\TimeInterface;

/**
 * Bikram Sambat ↔ AD conversion, Nepal fiscal year, and NPR formatting.
 *
 * Dual storage convention for entities / invoices (Phase 2+):
 * - Store AD as Unix timestamp or ISO date for Drupal/SQLite sorting.
 * - Store BS year/month/day (or formatted string) alongside for IRD display.
 *
 * Fiscal year: Shrawan 1 → Ashadh end (BS months 4 → 3 of next year).
 */
final class NepaliDateConverter {

  /**
   * BS month names (1-indexed).
   */
  public const BS_MONTHS = [
    1 => 'Baishakh',
    2 => 'Jestha',
    3 => 'Ashadh',
    4 => 'Shrawan',
    5 => 'Bhadra',
    6 => 'Ashwin',
    7 => 'Kartik',
    8 => 'Mangsir',
    9 => 'Poush',
    10 => 'Magh',
    11 => 'Falgun',
    12 => 'Chaitra',
  ];

  /**
   * Loaded once from data/bs_calendar_2000_2099.json.
   *
   * @var array<int, list<int>>|null
   */
  private static ?array $monthTable = NULL;

  /**
   * @return array<int, list<int>>
   */
  private function monthTable(): array {
    if (self::$monthTable !== NULL) {
      return self::$monthTable;
    }
    $path = dirname(__DIR__, 2) . '/data/bs_calendar_2000_2099.json';
    $decoded = json_decode((string) file_get_contents($path), TRUE, 512, JSON_THROW_ON_ERROR);
    $table = [];
    foreach ($decoded['days'] as $year => $months) {
      $table[(int) $year] = array_values(array_map('intval', $months));
    }
    self::$monthTable = $table;
    return $table;
  }

  /**
   * AD date corresponding to BS 2000-01-01.
   */
  private const AD_EPOCH = '1943-04-14';

  public function __construct(
    private readonly TimeInterface $time,
  ) {}

  /**
   * Convert an AD DateTimeInterface to BS components.
   *
   * @return array{year: int, month: int, day: int, month_name: string, formatted: string}
   */
  public function adToBs(\DateTimeInterface $ad): array {
    $table = $this->monthTable();
    $adDate = \DateTimeImmutable::createFromInterface($ad)->setTime(0, 0, 0);
    $epoch = new \DateTimeImmutable(self::AD_EPOCH, new \DateTimeZone('Asia/Kathmandu'));
    $days = (int) $epoch->diff($adDate)->format('%r%a');

    if ($days < 0) {
      throw new \InvalidArgumentException('AD date is before supported BS epoch.');
    }

    $year = 2000;
    while ($year <= 2099 && isset($table[$year])) {
      $yearDays = array_sum($table[$year]);
      if ($days < $yearDays) {
        break;
      }
      $days -= $yearDays;
      $year++;
    }

    if (!isset($table[$year])) {
      throw new \OutOfRangeException('AD date is outside supported BS calendar range.');
    }

    $month = 1;
    foreach ($table[$year] as $index => $monthDays) {
      if ($days < $monthDays) {
        $month = $index + 1;
        $day = $days + 1;
        return [
          'year' => $year,
          'month' => $month,
          'day' => $day,
          'month_name' => self::BS_MONTHS[$month],
          'formatted' => sprintf('%04d-%02d-%02d', $year, $month, $day),
        ];
      }
      $days -= $monthDays;
    }

    throw new \RuntimeException('Failed to resolve BS date.');
  }

  /**
   * Convert BS Y-m-d components to AD DateTimeImmutable (Asia/Kathmandu midnight).
   */
  public function bsToAd(int $year, int $month, int $day): \DateTimeImmutable {
    $table = $this->monthTable();
    if (!isset($table[$year])) {
      throw new \OutOfRangeException("BS year {$year} is outside supported range.");
    }
    if ($month < 1 || $month > 12) {
      throw new \InvalidArgumentException('BS month must be 1–12.');
    }
    $maxDay = $table[$year][$month - 1];
    if ($day < 1 || $day > $maxDay) {
      throw new \InvalidArgumentException("BS day {$day} invalid for {$year}-{$month}.");
    }

    $total = 0;
    for ($y = 2000; $y < $year; $y++) {
      $total += array_sum($table[$y]);
    }
    for ($m = 0; $m < $month - 1; $m++) {
      $total += $table[$year][$m];
    }
    $total += $day - 1;

    $epoch = new \DateTimeImmutable(self::AD_EPOCH, new \DateTimeZone('Asia/Kathmandu'));
    return $epoch->modify("+{$total} days");
  }

  /**
   * Dual payload for entity / invoice storage.
   *
   * @return array{ad: string, ad_timestamp: int, bs: array{year: int, month: int, day: int, month_name: string, formatted: string}, fiscal_year: string}
   */
  public function dualFromAd(\DateTimeInterface $ad): array {
    $bs = $this->adToBs($ad);
    return [
      'ad' => $ad->format('Y-m-d'),
      'ad_timestamp' => $ad->getTimestamp(),
      'bs' => $bs,
      'fiscal_year' => $this->fiscalYearLabelFromBs($bs['year'], $bs['month']),
    ];
  }

  /**
   * Nepal fiscal year label from a BS date (e.g. "2081/82").
   *
   * FY starts Shrawan (month 4). Dates in Baishakh–Ashadh belong to prior FY.
   */
  public function daysInMonth(int $year, int $month): int {
    $table = $this->monthTable();
    $row = $table[$year] ?? NULL;
    if ($row === NULL || $month < 1 || $month > 12) {
      return 30;
    }
    return $row[$month - 1];
  }

  public function fiscalYearLabelFromBs(int $bsYear, int $bsMonth): string {
    if ($bsMonth >= 4) {
      $start = $bsYear;
      $end = ($bsYear + 1) % 100;
    }
    else {
      $start = $bsYear - 1;
      $end = $bsYear % 100;
    }
    return sprintf('%d/%02d', $start, $end);
  }

  /**
   * Fiscal year label for an AD date.
   */
  public function fiscalYearLabelFromAd(\DateTimeInterface $ad): string {
    $bs = $this->adToBs($ad);
    return $this->fiscalYearLabelFromBs($bs['year'], $bs['month']);
  }

  /**
   * BS start (Shrawan 1) and end (Ashadh last day) for a fiscal year start year.
   *
   * @return array{start: array{year: int, month: int, day: int}, end: array{year: int, month: int, day: int}, label: string}
   */
  public function fiscalYearBounds(int $fyStartBsYear): array {
    $table = $this->monthTable();
    $endYear = $fyStartBsYear + 1;
    if (!isset($table[$fyStartBsYear], $table[$endYear])) {
      throw new \OutOfRangeException('Fiscal year outside supported BS range.');
    }
    return [
      'start' => [
        'year' => $fyStartBsYear,
        'month' => 4,
        'day' => 1,
      ],
      'end' => [
        'year' => $endYear,
        'month' => 3,
        'day' => $table[$endYear][2],
      ],
      'label' => sprintf('%d/%02d', $fyStartBsYear, $endYear % 100),
    ];
  }

  /**
   * Current dual date in Asia/Kathmandu.
   *
   * @return array{ad: string, ad_timestamp: int, bs: array{year: int, month: int, day: int, month_name: string, formatted: string}, fiscal_year: string}
   */
  /**
   * Month lengths the browser calendar needs to draw Bikram Sambat.
   *
   * @return array{epoch: string, months: list<string>, days: array<string, list<int>>}
   */
  public function calendarPayload(): array {
    $days = [];
    foreach ($this->monthTable() as $year => $months) {
      if ($year < 2000 || $year > 2099) {
        continue;
      }
      $days[(string) $year] = array_values($months);
    }
    return [
      'epoch' => self::AD_EPOCH,
      'months' => array_values(self::BS_MONTHS),
      'days' => $days,
    ];
  }

  public function now(): array {
    $ad = (new \DateTimeImmutable('@' . $this->time->getRequestTime()))
      ->setTimezone(new \DateTimeZone('Asia/Kathmandu'));
    return $this->dualFromAd($ad);
  }

  /**
   * Format NPR with Indian/Nepali grouping: रू 1,25,000.00
   */
  public function formatNpr(float|int|string $amount, bool $withSymbol = TRUE): string {
    $value = round((float) $amount, 2);
    $negative = $value < 0;
    $value = abs($value);
    $parts = explode('.', number_format($value, 2, '.', ''));
    $int = $parts[0];
    $dec = $parts[1] ?? '00';

    if (strlen($int) <= 3) {
      $grouped = $int;
    }
    else {
      $last3 = substr($int, -3);
      $rest = substr($int, 0, -3);
      $grouped = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest) . ',' . $last3;
    }

    $formatted = $dec === '00' ? $grouped : $grouped . '.' . $dec;
    if ($withSymbol) {
      $formatted = 'रू ' . $formatted;
    }
    return $negative ? '-' . $formatted : $formatted;
  }

}
