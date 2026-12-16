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
   * Reference epoch: BS 2000-01-01 == AD 1943-04-14.
   *
   * Day counts below cover BS 1970–2090 for local ERP use.
   *
   * @var array<int, list<int>>
   */
  private const BS_DAYS_IN_MONTH = [
    1970 => [31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30],
    1971 => [31, 31, 32, 31, 32, 30, 30, 29, 30, 29, 30, 30],
    1972 => [31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 31],
    1973 => [30, 32, 31, 32, 31, 30, 30, 30, 29, 30, 29, 31],
    1974 => [31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30],
    1975 => [31, 31, 32, 32, 31, 30, 30, 29, 30, 29, 30, 30],
    1976 => [31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 31],
    1977 => [30, 32, 31, 32, 31, 30, 30, 30, 29, 30, 29, 31],
    1978 => [31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30],
    1979 => [31, 31, 32, 32, 31, 30, 30, 29, 30, 29, 30, 30],
    1980 => [31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 31],
    1981 => [31, 31, 31, 32, 31, 31, 29, 30, 30, 29, 30, 30],
    1982 => [31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30],
    1983 => [31, 31, 32, 32, 31, 30, 30, 29, 30, 29, 30, 30],
    1984 => [31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 31],
    1985 => [31, 31, 31, 32, 31, 31, 29, 30, 30, 29, 30, 30],
    1986 => [31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30],
    1987 => [31, 32, 31, 32, 31, 30, 30, 29, 30, 29, 30, 30],
    1988 => [31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 31],
    1989 => [31, 31, 31, 32, 31, 31, 29, 30, 30, 29, 30, 30],
    1990 => [31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30],
    1991 => [31, 32, 31, 32, 31, 30, 30, 29, 30, 29, 30, 30],
    1992 => [31, 32, 31, 32, 31, 30, 30, 30, 29, 30, 29, 31],
    1993 => [31, 31, 31, 32, 31, 31, 30, 29, 30, 29, 30, 30],
    1994 => [31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30],
    1995 => [31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 30],
    1996 => [31, 32, 31, 32, 31, 30, 30, 30, 29, 30, 29, 31],
    1997 => [31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30],
    1998 => [31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30],
    1999 => [31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 31],
    2000 => [30, 32, 31, 32, 31, 30, 30, 30, 29, 30, 29, 31],
    2001 => [31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30],
    2002 => [31, 31, 32, 32, 31, 30, 30, 29, 30, 29, 30, 30],
    2003 => [31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 31],
    2004 => [30, 32, 31, 32, 31, 30, 30, 30, 29, 30, 29, 31],
    2005 => [31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30],
    2006 => [31, 31, 32, 32, 31, 30, 30, 29, 30, 29, 30, 30],
    2007 => [31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 31],
    2008 => [31, 31, 31, 32, 31, 31, 29, 30, 30, 29, 29, 31],
    2009 => [31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30],
    2010 => [31, 31, 32, 32, 31, 30, 30, 29, 30, 29, 30, 30],
    2011 => [31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 31],
    2012 => [31, 31, 31, 32, 31, 31, 29, 30, 30, 29, 30, 30],
    2013 => [31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30],
    2014 => [31, 31, 32, 32, 31, 30, 30, 29, 30, 29, 30, 30],
    2015 => [31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 31],
    2016 => [31, 31, 31, 32, 31, 31, 29, 30, 30, 29, 30, 30],
    2017 => [31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30],
    2018 => [31, 32, 31, 32, 31, 30, 30, 29, 30, 29, 30, 30],
    2019 => [31, 32, 31, 32, 31, 30, 30, 30, 29, 30, 29, 31],
    2020 => [31, 31, 31, 32, 31, 31, 30, 29, 30, 29, 30, 30],
    2021 => [31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30],
    2022 => [31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 30],
    2023 => [31, 32, 31, 32, 31, 30, 30, 30, 29, 30, 29, 31],
    2024 => [31, 31, 31, 32, 31, 31, 30, 29, 30, 29, 30, 30],
    2025 => [31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30],
    2026 => [31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 31],
    2027 => [30, 32, 31, 32, 31, 30, 30, 30, 29, 30, 29, 31],
    2028 => [31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30],
    2029 => [31, 31, 32, 31, 32, 30, 30, 29, 30, 29, 30, 30],
    2030 => [31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 31],
    2031 => [30, 32, 31, 32, 31, 30, 30, 30, 29, 30, 29, 31],
    2032 => [31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30],
    2033 => [31, 31, 32, 32, 31, 30, 30, 29, 30, 29, 30, 30],
    2034 => [31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 31],
    2035 => [30, 32, 31, 32, 31, 31, 29, 30, 30, 29, 29, 31],
    2036 => [31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30],
    2037 => [31, 31, 32, 32, 31, 30, 30, 29, 30, 29, 30, 30],
    2038 => [31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 31],
    2039 => [31, 31, 31, 32, 31, 31, 29, 30, 30, 29, 30, 30],
    2040 => [31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30],
    2041 => [31, 31, 32, 32, 31, 30, 30, 29, 30, 29, 30, 30],
    2042 => [31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 31],
    2043 => [31, 31, 31, 32, 31, 31, 29, 30, 30, 29, 30, 30],
    2044 => [31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30],
    2045 => [31, 32, 31, 32, 31, 30, 30, 29, 30, 29, 30, 30],
    2046 => [31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 31],
    2047 => [31, 31, 31, 32, 31, 31, 30, 29, 30, 29, 30, 30],
    2048 => [31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30],
    2049 => [31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 30],
    2050 => [31, 32, 31, 32, 31, 30, 30, 30, 29, 30, 29, 31],
    2051 => [31, 31, 31, 32, 31, 31, 30, 29, 30, 29, 30, 30],
    2052 => [31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30],
    2053 => [31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 30],
    2054 => [31, 32, 31, 32, 31, 30, 30, 30, 29, 30, 29, 31],
    2055 => [31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30],
    2056 => [31, 31, 32, 31, 32, 30, 30, 29, 30, 29, 30, 30],
    2057 => [31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 31],
    2058 => [30, 32, 31, 32, 31, 30, 30, 30, 29, 30, 29, 31],
    2059 => [31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30],
    2060 => [31, 31, 32, 32, 31, 30, 30, 29, 30, 29, 30, 30],
    2061 => [31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 31],
    2062 => [30, 32, 31, 32, 31, 31, 29, 30, 29, 30, 29, 31],
    2063 => [31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30],
    2064 => [31, 31, 32, 32, 31, 30, 30, 29, 30, 29, 30, 30],
    2065 => [31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 31],
    2066 => [31, 31, 31, 32, 31, 31, 29, 30, 30, 29, 29, 31],
    2067 => [31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30],
    2068 => [31, 31, 32, 32, 31, 30, 30, 29, 30, 29, 30, 30],
    2069 => [31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 31],
    2070 => [31, 31, 31, 32, 31, 31, 29, 30, 30, 29, 30, 30],
    2071 => [31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30],
    2072 => [31, 32, 31, 32, 31, 30, 30, 29, 30, 29, 30, 30],
    2073 => [31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 31],
    2074 => [31, 31, 31, 32, 31, 31, 30, 29, 30, 29, 30, 30],
    2075 => [31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30],
    2076 => [31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 30],
    2077 => [31, 32, 31, 32, 31, 30, 30, 30, 29, 30, 29, 31],
    2078 => [31, 31, 31, 32, 31, 31, 30, 29, 30, 29, 30, 30],
    2079 => [31, 31, 32, 31, 31, 31, 30, 29, 30, 29, 30, 30],
    2080 => [31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 30],
    2081 => [31, 31, 32, 32, 31, 30, 30, 30, 29, 30, 30, 30],
    2082 => [31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 30],
    2083 => [31, 32, 31, 32, 31, 30, 30, 29, 29, 30, 30, 30],
    2084 => [31, 31, 32, 31, 31, 30, 30, 30, 29, 30, 30, 30],
    2085 => [31, 31, 32, 32, 31, 30, 30, 30, 29, 30, 30, 30],
    2086 => [31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 30],
    2087 => [31, 32, 31, 32, 31, 30, 30, 30, 29, 30, 30, 30],
    2088 => [31, 31, 32, 31, 31, 31, 30, 30, 29, 30, 30, 30],
    2089 => [30, 31, 32, 32, 31, 30, 30, 30, 29, 30, 30, 30],
    2090 => [31, 32, 31, 32, 31, 30, 30, 30, 29, 29, 30, 30],
  ];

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
    $adDate = \DateTimeImmutable::createFromInterface($ad)->setTime(0, 0, 0);
    $epoch = new \DateTimeImmutable(self::AD_EPOCH, new \DateTimeZone('Asia/Kathmandu'));
    $days = (int) $epoch->diff($adDate)->format('%r%a');

    if ($days < 0) {
      throw new \InvalidArgumentException('AD date is before supported BS epoch.');
    }

    $year = 2000;
    while ($year <= 2090 && isset(self::BS_DAYS_IN_MONTH[$year])) {
      $yearDays = array_sum(self::BS_DAYS_IN_MONTH[$year]);
      if ($days < $yearDays) {
        break;
      }
      $days -= $yearDays;
      $year++;
    }

    if (!isset(self::BS_DAYS_IN_MONTH[$year])) {
      throw new \OutOfRangeException('AD date is outside supported BS calendar range.');
    }

    $month = 1;
    foreach (self::BS_DAYS_IN_MONTH[$year] as $index => $monthDays) {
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
    if (!isset(self::BS_DAYS_IN_MONTH[$year])) {
      throw new \OutOfRangeException("BS year {$year} is outside supported range.");
    }
    if ($month < 1 || $month > 12) {
      throw new \InvalidArgumentException('BS month must be 1–12.');
    }
    $maxDay = self::BS_DAYS_IN_MONTH[$year][$month - 1];
    if ($day < 1 || $day > $maxDay) {
      throw new \InvalidArgumentException("BS day {$day} invalid for {$year}-{$month}.");
    }

    $total = 0;
    for ($y = 2000; $y < $year; $y++) {
      $total += array_sum(self::BS_DAYS_IN_MONTH[$y]);
    }
    for ($m = 0; $m < $month - 1; $m++) {
      $total += self::BS_DAYS_IN_MONTH[$year][$m];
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
    $row = self::BS_DAYS_IN_MONTH[$year] ?? NULL;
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
    $endYear = $fyStartBsYear + 1;
    if (!isset(self::BS_DAYS_IN_MONTH[$fyStartBsYear], self::BS_DAYS_IN_MONTH[$endYear])) {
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
        'day' => self::BS_DAYS_IN_MONTH[$endYear][2],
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
    foreach (self::BS_DAYS_IN_MONTH as $year => $months) {
      if ($year < 2000 || $year > 2090) {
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
