<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_core\Service;

use Symfony\Component\HttpFoundation\Request;

/**
 * Shared date-window and payment-mode filters for the depot screens.
 */
final class DepotFilters {

  public function __construct(
    private readonly NepaliDateConverter $dates,
  ) {}

  /**
   * @return array{range: string, pay: string, from: string, to: string, from_iso: string, to_iso: string, start: int, end: int, today_bs: string, today_ad: string}
   */
  public function fromRequest(Request $request, string $default = '10'): array {
    $allowed = ['today', '5', '10', 'month', 'custom'];
    $range = (string) $request->query->get('range', $default);
    if (!in_array($range, $allowed, TRUE)) {
      $range = $default;
    }
    $pay = (string) $request->query->get('pay', 'all');
    if (!in_array($pay, ['all', 'cash', 'qr', 'cheque', 'credit'], TRUE)) {
      $pay = 'all';
    }
    $zone = new \DateTimeZone('Asia/Kathmandu');
    $today = new \DateTimeImmutable('today', $zone);
    $end = $today->setTime(23, 59, 59);
    $start = $today;
    $from = (string) $request->query->get('from', '');
    $to = (string) $request->query->get('to', '');

    if ($range === '5') {
      $start = $today->modify('-4 days');
    }
    elseif ($range === '10') {
      $start = $today->modify('-9 days');
    }
    elseif ($range === 'month') {
      $bs = $this->dates->now()['bs'];
      $start = $this->dates->bsToAd($bs['year'], $bs['month'], 1);
      $end = $this->dates->bsToAd($bs['year'], $bs['month'], $this->dates->daysInMonth($bs['year'], $bs['month']))->setTime(23, 59, 59);
    }
    elseif ($range === 'custom') {
      $parsedFrom = \DateTimeImmutable::createFromFormat('!Y-m-d', $from, $zone) ?: $today->modify('-9 days');
      $parsedTo = \DateTimeImmutable::createFromFormat('!Y-m-d', $to, $zone) ?: $today;
      $start = $parsedFrom->setTime(0, 0, 0);
      $end = $parsedTo->setTime(23, 59, 59);
      if ($start > $end) {
        $end = $start->setTime(23, 59, 59);
      }
    }

    $now = $this->dates->now();
    return [
      'range' => $range,
      'pay' => $pay,
      'from' => $from,
      'to' => $to,
      'from_iso' => $start->format('Y-m-d'),
      'to_iso' => $end->format('Y-m-d'),
      'start' => $start->getTimestamp(),
      'end' => $end->getTimestamp(),
      'today_bs' => $now['bs']['formatted'],
      'today_ad' => $now['ad'],
    ];
  }

  public function contains(int $timestamp, array $filters): bool {
    return $timestamp >= (int) $filters['start'] && $timestamp <= (int) $filters['end'];
  }

  public function payMode(object $entry): string {
    $mode = $entry->hasField('payment_mode') ? (string) $entry->get('payment_mode')->value : '';
    if ($mode !== '') {
      return $mode;
    }
    return $entry->get('payment_status')->value === 'credit' ? 'credit' : 'cash';
  }

  /**
   * Split a sale into what was received and what is still due.
   *
   * Older rows have no split columns, so credit stays fully outstanding and
   * every other mode stays fully received.
   *
   * @return array{total: float, received: float, via: string, remaining: float, mode: string}
   */
  public function settlement(object $entry): array {
    $total = (float) $entry->get('total_npr')->value;
    $mode = $this->payMode($entry);
    $raw = $entry->hasField('received_amount') ? $entry->get('received_amount')->value : NULL;
    $stored = $raw !== NULL && $raw !== '';
    if (in_array($mode, ['advance', 'credit'], TRUE) && $stored) {
      $received = max(0, (float) $raw);
      $via = (string) ($entry->get('received_via')->value ?: 'cash');
      if (!in_array($via, ['cash', 'qr', 'cheque'], TRUE)) {
        $via = 'cash';
      }
      $dueRaw = $entry->hasField('remaining_due') ? $entry->get('remaining_due')->value : NULL;
      $remaining = ($dueRaw !== NULL && $dueRaw !== '') ? (float) $dueRaw : ($total - $received);
    }
    elseif ($mode === 'credit') {
      $received = 0.0;
      $via = 'cash';
      $remaining = $total;
    }
    else {
      $received = $total;
      $via = in_array($mode, ['cash', 'qr', 'cheque'], TRUE) ? $mode : 'cash';
      $remaining = 0.0;
    }
    return [
      'total' => $total,
      'received' => $received,
      'via' => $via,
      'remaining' => $remaining,
      'mode' => $mode,
    ];
  }

  public function matchesPay(object $entry, string $pay): bool {
    if ($pay === 'all' || $entry->get('entry_kind')->value !== 'sale') {
      return TRUE;
    }
    $split = $this->settlement($entry);
    if ($pay === 'credit') {
      return $split['remaining'] > 0.009;
    }
    if (in_array($split['mode'], ['advance', 'credit'], TRUE)) {
      return $split['received'] > 0.009 && $split['via'] === $pay;
    }
    return $split['mode'] === $pay;
  }

}
