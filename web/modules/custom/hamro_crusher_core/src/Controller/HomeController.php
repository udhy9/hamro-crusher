<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_core\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\hamro_crusher_core\Service\NepaliDateConverter;

/**
 * Executive depot dashboard.
 */
final class HomeController extends ControllerBase {

  private const BS_MONTHS_NP = [
    1 => 'बैशाख',
    2 => 'जेठ',
    3 => 'असार',
    4 => 'साउन',
    5 => 'भदौ',
    6 => 'असोज',
    7 => 'कात्तिक',
    8 => 'मंसिर',
    9 => 'पुस',
    10 => 'माघ',
    11 => 'फागुन',
    12 => 'चैत',
  ];

  public function home(): array {
    $dates = $this->dates();
    $now = $dates->now();
    $bs = $now['bs'];
    $filters = \Drupal::service('hamro_crusher_core.filters')->fromRequest(\Drupal::request(), '10');
    $trades = $this->loadRecent('trade_entry');
    $spent = $this->loadRecent('plant_expense');
    $entries = $this->narrowTrades($trades, $filters);
    $expenses = $this->narrowExpenses($spent, $filters);
    $monthTotals = $this->monthTotals($entries, $expenses, $dates);
    $week = $this->weekCounts($entries);

    return [
      '#theme' => 'hamro_dashboard',
      '#date' => $now,
      '#kpis' => [
        'incoming' => $week['in_now'],
        'outgoing' => $week['out_now'],
        'incoming_delta' => $this->delta($week['in_now'], $week['in_prev']),
        'outgoing_delta' => $this->delta($week['out_now'], $week['out_prev']),
        'clients' => $this->countSince('party_account', strtotime('-7 days')),
        'challans' => $week['out_now'],
        'invoices' => $this->countSince('ird_invoice', strtotime('-7 days')),
      ],
      '#months' => $monthTotals['months'],
      '#donut' => $monthTotals['donut'],
      '#ledger' => $this->ledger($entries, $dates),
      '#calendar' => $this->calendar($bs, $dates),
      '#stock' => $this->stock(),
      '#fleet' => $this->fleet(),
      '#cash' => $this->cashDesk($entries, $expenses, $dates),
      '#movement' => $this->movement($entries, $expenses, $dates),
      '#dues' => $this->dues($trades, $dates),
      '#filters' => $filters,
      '#alerts' => \Drupal::service('hamro_crusher_core.alerts')->active(),
      '#compare' => $this->compare($entries, $dates),
      '#cache' => ['max-age' => 0],
    ];
  }

  /**
   * @param array<int, object> $entries
   * @param array<int, object> $expenses
   * @return array<string, int|string>
   */
  private function cashDesk(array $entries, array $expenses, NepaliDateConverter $dates): array {
    $cash = 0.0;
    $credit = 0.0;
    $today = 0;
    foreach ($entries as $entry) {
      $today += max(1, (int) round((float) $entry->get('trips')->value));
      if ($entry->get('entry_kind')->value !== 'sale') {
        continue;
      }
      $split = \Drupal::service('hamro_crusher_core.filters')->settlement($entry);
      $cash += max(0, $split['received']);
      if ($split['remaining'] > 0) {
        $credit += $split['remaining'];
      }
    }
    $pump = 0.0;
    $out = 0.0;
    foreach ($expenses as $expense) {
      $amount = (float) $expense->get('amount_npr')->value;
      $out += $amount;
      if ($expense->get('expense_kind')->value !== 'fuel') {
        continue;
      }
      $advance = $expense->hasField('pump_advance') ? (float) $expense->get('pump_advance')->value : 0;
      $pump += $advance > 0 ? $advance : $amount;
    }
    return [
      'cash' => $dates->formatNpr($cash),
      'in' => $dates->formatNpr($cash),
      'out' => $dates->formatNpr($out),
      'credit' => $dates->formatNpr($credit),
      'today' => $today,
      'pump' => $dates->formatNpr($pump),
    ];
  }

  private function kathmandu(int $timestamp): \DateTimeImmutable {
    return (new \DateTimeImmutable('@' . $timestamp))->setTimezone(new \DateTimeZone('Asia/Kathmandu'));
  }

  private function dates(): NepaliDateConverter {
    return \Drupal::service('hamro_crusher_core.nepali_date_converter');
  }

  /**
   * @return array<int, object>
   */
  private function loadRecent(string $entityType): array {
    if (!$this->entityTypeManager()->hasDefinition($entityType)) {
      return [];
    }
    $storage = $this->entityTypeManager()->getStorage($entityType);
    $ids = $storage->getQuery()->accessCheck(FALSE)->sort('created', 'DESC')->range(0, 200)->execute();
    return array_values($storage->loadMultiple($ids));
  }

  /**
   * @param array<int, object> $entries
   * @param array<int, object> $expenses
   * @return array{months: list<array<string, mixed>>, donut: array<string, mixed>}
   */
  private function monthTotals(array $entries, array $expenses, NepaliDateConverter $dates): array {
    $order = [4, 5, 6, 7, 8, 9, 10, 11, 12, 1, 2, 3];
    $income = array_fill(1, 12, 0.0);
    $spend = array_fill(1, 12, 0.0);
    foreach ($entries as $entry) {
      $month = $dates->adToBs($this->kathmandu((int) $entry->get('created')->value))['month'];
      $amount = (float) $entry->get('total_npr')->value;
      if ($entry->get('entry_kind')->value === 'sale') {
        $income[$month] += $amount;
      }
      else {
        $spend[$month] += $amount;
      }
    }
    $fleetSpend = 0.0;
    foreach ($expenses as $expense) {
      $month = $dates->adToBs($this->kathmandu((int) $expense->get('created')->value))['month'];
      $amount = (float) $expense->get('amount_npr')->value;
      $spend[$month] += $amount;
      $fleetSpend += $amount;
    }
    $peak = 1.0;
    foreach ($order as $month) {
      $peak = max($peak, $income[$month], $spend[$month]);
    }
    $months = [];
    foreach ($order as $month) {
      $months[] = [
        'name' => NepaliDateConverter::BS_MONTHS[$month],
        'income' => $income[$month],
        'expense' => $spend[$month],
        'income_h' => (int) round($income[$month] / $peak * 100),
        'expense_h' => (int) round($spend[$month] / $peak * 100),
      ];
    }
    $sales = array_sum($income);
    $purchase = 0.0;
    foreach ($entries as $entry) {
      if ($entry->get('entry_kind')->value !== 'sale') {
        $purchase += (float) $entry->get('total_npr')->value;
      }
    }
    $total = max(1, $sales + $purchase + $fleetSpend);
    return [
      'months' => $months,
      'donut' => [
        'sales' => (int) round($sales / $total * 100),
        'purchase' => (int) round($purchase / $total * 100),
        'fleet' => (int) round($fleetSpend / $total * 100),
        'sales_label' => $dates->formatNpr($sales),
        'purchase_label' => $dates->formatNpr($purchase),
        'fleet_label' => $dates->formatNpr($fleetSpend),
      ],
    ];
  }

  /**
   * @param array<int, object> $entries
   * @return array{in_now: int, out_now: int, in_prev: int, out_prev: int}
   */
  private function weekCounts(array $entries): array {
    $counts = ['in_now' => 0, 'out_now' => 0, 'in_prev' => 0, 'out_prev' => 0];
    $now = \Drupal::time()->getRequestTime();
    foreach ($entries as $entry) {
      $created = (int) $entry->get('created')->value;
      $trips = max(1, (int) round((float) $entry->get('trips')->value));
      $key = $entry->get('entry_kind')->value === 'sale' ? 'out' : 'in';
      if ($created >= $now - 7 * 86400) {
        $counts[$key . '_now'] += $trips;
      }
      elseif ($created >= $now - 14 * 86400) {
        $counts[$key . '_prev'] += $trips;
      }
    }
    return $counts;
  }

  private function delta(int $current, int $previous): string {
    if ($previous === 0) {
      return $current > 0 ? '+100%' : '0%';
    }
    $change = (int) round(($current - $previous) / $previous * 100);
    return ($change >= 0 ? '+' : '') . $change . '%';
  }

  private function countSince(string $entityType, int $since): int {
    if (!$this->entityTypeManager()->hasDefinition($entityType)) {
      return 0;
    }
    $storage = $this->entityTypeManager()->getStorage($entityType);
    $query = $storage->getQuery()->accessCheck(FALSE)->condition('created', $since, '>=');
    return (int) $query->count()->execute();
  }

  /**
   * @param array<int, object> $entries
   * @return list<array<string, string>>
   */
  private function ledger(array $entries, NepaliDateConverter $dates): array {
    $rows = [];
    foreach (array_slice($entries, 0, 6) as $entry) {
      $rows[] = [
        'party' => (string) $entry->get('party_name')->value,
        'material' => (string) $entry->get('material_label')->value,
        'kind' => (string) $entry->get('entry_kind')->value,
        'total' => $dates->formatNpr((float) $entry->get('total_npr')->value),
        'status' => (string) $entry->get('payment_status')->value,
      ];
    }
    return $rows;
  }

  /**
   * @param array{year: int, month: int, day: int, month_name: string, formatted: string} $bs
   * @return array<string, mixed>
   */
  private function calendar(array $bs, NepaliDateConverter $dates): array {
    $days = $dates->daysInMonth($bs['year'], $bs['month']);
    $start = (int) $dates->bsToAd($bs['year'], $bs['month'], 1)->format('w');
    $from = $dates->bsToAd($bs['year'], $bs['month'], 1)->getTimestamp();
    $to = $dates->bsToAd($bs['year'], $bs['month'], $days)->setTime(23, 59, 59)->getTimestamp();
    $book = [];
    for ($day = 1; $day <= $days; $day++) {
      $book[(string) $day] = [
        'in' => 0,
        'out' => 0,
        'cash' => 0.0,
        'spent' => 0.0,
        'rows' => [],
      ];
    }
    $active = [];
    foreach ($this->loadBetween('trade_entry', $from, $to) as $entry) {
      $stamp = $dates->adToBs($this->kathmandu((int) $entry->get('created')->value));
      if ($stamp['year'] !== $bs['year'] || $stamp['month'] !== $bs['month'] || !isset($book[(string) $stamp['day']])) {
        continue;
      }
      $key = (string) $stamp['day'];
      $active[$stamp['day']] = TRUE;
      $trips = (int) round((float) $entry->get('trips')->value);
      $count = $trips > 0 ? $trips : 1;
      if ($entry->get('entry_kind')->value === 'sale') {
        $book[$key]['out'] += $count;
        $split = \Drupal::service('hamro_crusher_core.filters')->settlement($entry);
        $book[$key]['cash'] += max(0, $split['received']);
      }
      else {
        $book[$key]['in'] += $count;
      }
      $book[$key]['rows'][] = $this->tradeRow($entry, $dates) + ['ts' => (int) $entry->get('created')->value];
    }
    foreach ($this->loadBetween('plant_expense', $from, $to) as $expense) {
      $stamp = $dates->adToBs($this->kathmandu((int) $expense->get('created')->value));
      if ($stamp['year'] !== $bs['year'] || $stamp['month'] !== $bs['month'] || !isset($book[(string) $stamp['day']])) {
        continue;
      }
      $key = (string) $stamp['day'];
      $active[$stamp['day']] = TRUE;
      $book[$key]['spent'] += (float) $expense->get('amount_npr')->value;
      $book[$key]['rows'][] = $this->expenseRow($expense, $dates) + ['ts' => (int) $expense->get('created')->value];
    }
    foreach ($book as $key => $day) {
      usort($day['rows'], static fn(array $a, array $b): int => $b['ts'] <=> $a['ts']);
      $rows = [];
      foreach (array_slice($day['rows'], 0, 12) as $row) {
        unset($row['ts']);
        $rows[] = $row;
      }
      $day['rows'] = $rows;
      $day['cash'] = $dates->formatNpr($day['cash']);
      $day['spent'] = $dates->formatNpr($day['spent']);
      $book[$key] = $day;
    }
    return [
      'label' => $bs['month_name'] . ' ' . $bs['year'],
      'offset' => $start,
      'days' => $days,
      'today' => $bs['day'],
      'active' => $active,
      'book' => [
        'month_en' => $bs['month_name'],
        'month_np' => self::BS_MONTHS_NP[$bs['month']] ?? $bs['month_name'],
        'year' => $bs['year'],
        'days' => $book,
      ],
    ];
  }

  /**
   * @param array<int, object> $entries
   * @param array<int, object> $expenses
   * @return array<string, mixed>
   */
  private function movement(array $entries, array $expenses, NepaliDateConverter $dates): array {
    $incoming = 0;
    $outgoing = 0;
    $cash = 0.0;
    $rows = [];
    foreach ($entries as $entry) {
      $trips = (int) round((float) $entry->get('trips')->value);
      $count = $trips > 0 ? $trips : 1;
      if ($entry->get('entry_kind')->value === 'sale') {
        $outgoing += $count;
        $split = \Drupal::service('hamro_crusher_core.filters')->settlement($entry);
        $cash += max(0, $split['received']);
      }
      else {
        $incoming += $count;
      }
      $rows[] = $this->tradeRow($entry, $dates) + ['ts' => (int) $entry->get('created')->value];
    }
    $spent = 0.0;
    foreach ($expenses as $expense) {
      $spent += (float) $expense->get('amount_npr')->value;
      $rows[] = $this->expenseRow($expense, $dates) + ['ts' => (int) $expense->get('created')->value];
    }
    usort($rows, static fn(array $a, array $b): int => $b['ts'] <=> $a['ts']);
    $clean = [];
    foreach (array_slice($rows, 0, 8) as $row) {
      unset($row['ts']);
      $clean[] = $row;
    }
    return [
      'in' => $incoming,
      'out' => $outgoing,
      'cash' => $dates->formatNpr($cash),
      'spent' => $dates->formatNpr($spent),
      'rows' => $clean,
    ];
  }

  /**
   * @param array<int, object> $entries
   * @return list<array{party: string, amount: string}>
   */
  private function dues(array $entries, NepaliDateConverter $dates): array {
    $byParty = [];
    foreach ($entries as $entry) {
      if ($entry->get('entry_kind')->value !== 'sale') {
        continue;
      }
      $split = \Drupal::service('hamro_crusher_core.filters')->settlement($entry);
      if ($split['remaining'] <= 0.009) {
        continue;
      }
      $party = trim((string) $entry->get('party_name')->value) ?: 'Credit';
      $byParty[$party] = ($byParty[$party] ?? 0) + $split['remaining'];
    }
    arsort($byParty);
    $rows = [];
    foreach (array_slice($byParty, 0, 4, TRUE) as $party => $amount) {
      $rows[] = [
        'party' => (string) $party,
        'amount' => $dates->formatNpr($amount),
      ];
    }
    return $rows;
  }

  /**
   * @return array<string, string>
   */
  private function tradeRow(object $entry, NepaliDateConverter $dates): array {
    $trips = (int) round((float) $entry->get('trips')->value);
    $pieces = $entry->hasField('pieces') ? (int) round((float) $entry->get('pieces')->value) : 0;
    $vehicle = trim((string) $entry->get('vehicle_no')->value);
    $bits = [];
    if ($trips > 0) {
      $bits[] = $trips . ($trips === 1 ? ' trip' : ' trips');
    }
    elseif ($pieces > 0) {
      $bits[] = number_format($pieces) . ' pcs';
    }
    if ($vehicle !== '') {
      $bits[] = $vehicle;
    }
    return [
      'kind' => (string) $entry->get('entry_kind')->value,
      'who' => (string) $entry->get('party_name')->value,
      'site' => trim((string) $entry->get('site_name')->value),
      'what' => (string) $entry->get('material_label')->value,
      'meta' => implode(' · ', $bits),
      'amount' => $dates->formatNpr((float) $entry->get('total_npr')->value),
      'tag' => (string) ($entry->get('payment_status')->value ?: $entry->get('entry_kind')->value),
    ];
  }

  /**
   * @return array<string, string>
   */
  private function expenseRow(object $expense, NepaliDateConverter $dates): array {
    $kind = (string) $expense->get('expense_kind')->value;
    $labels = [
      'fuel' => 'Fuel',
      'service' => 'Servicing',
      'repair' => 'Repair',
      'payroll' => 'Salary',
      'general' => 'Expense',
    ];
    $who = trim((string) $expense->get('counterparty')->value);
    if ($who === '') {
      $who = trim((string) $expense->get('vehicle_label')->value);
    }
    return [
      'kind' => $kind,
      'who' => $who,
      'site' => trim((string) $expense->get('vehicle_label')->value),
      'what' => $labels[$kind] ?? 'Expense',
      'meta' => trim((string) $expense->get('detail')->value),
      'amount' => $dates->formatNpr((float) $expense->get('amount_npr')->value),
      'tag' => $kind !== '' ? $kind : 'general',
    ];
  }

  /**
   * @return array<int, object>
   */
  private function loadBetween(string $entityType, int $from, int $to): array {
    if (!$this->entityTypeManager()->hasDefinition($entityType)) {
      return [];
    }
    $storage = $this->entityTypeManager()->getStorage($entityType);
    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('created', [$from, $to], 'BETWEEN')
      ->sort('created', 'DESC')
      ->execute();
    return array_values($storage->loadMultiple($ids));
  }

  /**
   * @return list<array<string, mixed>>
   */
  private function stock(): array {
    if (!$this->entityTypeManager()->hasDefinition('material_item')) {
      return [];
    }
    $rows = [];
    $peak = 1.0;
    foreach ($this->entityTypeManager()->getStorage('material_item')->loadMultiple() as $item) {
      $cft = (float) $item->get('live_stock_cft')->value;
      $peak = max($peak, $cft);
      $piece = $item->hasField('billing_mode') && $item->get('billing_mode')->value === 'piece';
      $rows[] = [
        'name' => $item->label(),
        'ne' => $item->hasField('name_ne') ? (string) $item->get('name_ne')->value : '',
        'cft' => $cft,
        'unit' => $piece ? 'pcs' : 'CFT',
      ];
    }
    foreach ($rows as &$row) {
      $row['pct'] = (int) round($row['cft'] / $peak * 100);
    }
    usort($rows, static fn(array $a, array $b): int => $b['cft'] <=> $a['cft']);
    return array_slice($rows, 0, 8);
  }

  /**
   * @return list<array<string, string>>
   */
  private function fleet(): array {
    if (!$this->entityTypeManager()->hasDefinition('fleet_machinery')) {
      return [];
    }
    $rows = [];
    foreach ($this->entityTypeManager()->getStorage('fleet_machinery')->loadMultiple() as $machine) {
      $rows[] = [
        'name' => $machine->label(),
        'plate' => (string) $machine->get('license_plate')->value,
        'type' => (string) $machine->get('machine_type')->value,
        'state' => $machine->get('is_active')->value ? 'Running' : 'Parked',
      ];
    }
    return $rows;
  }

  /**
   * @param array<int, object> $entries
   * @param array<string, mixed> $filters
   * @return array<int, object>
   */
  private function narrowTrades(array $entries, array $filters): array {
    $window = \Drupal::service('hamro_crusher_core.filters');
    return array_values(array_filter($entries, function ($entry) use ($filters, $window): bool {
      if (!$window->contains((int) $entry->get('created')->value, $filters)) {
        return FALSE;
      }
      if ($filters['pay'] === 'all' || $entry->get('entry_kind')->value !== 'sale') {
        return TRUE;
      }
      return $window->matchesPay($entry, (string) $filters['pay']);
    }));
  }

  /**
   * @param array<int, object> $expenses
   * @param array<string, mixed> $filters
   * @return array<int, object>
   */
  private function narrowExpenses(array $expenses, array $filters): array {
    if (!in_array($filters['pay'], ['all', 'cash'], TRUE)) {
      return [];
    }
    $window = \Drupal::service('hamro_crusher_core.filters');
    return array_values(array_filter(
      $expenses,
      static fn ($expense): bool => $window->contains((int) $expense->get('created')->value, $filters),
    ));
  }

  /**
   * @param array<int, object> $entries
   * @return array<string, mixed>
   */
  private function compare(array $entries, NepaliDateConverter $dates): array {
    $sales = 0.0;
    $purchases = 0.0;
    $days = [];
    foreach ($entries as $entry) {
      $kind = (string) $entry->get('entry_kind')->value;
      if (!in_array($kind, ['sale', 'purchase'], TRUE)) {
        continue;
      }
      $amount = (float) $entry->get('total_npr')->value;
      if ($kind === 'sale') {
        $sales += $amount;
      }
      else {
        $purchases += $amount;
      }
      $day = date('j', (int) $entry->get('created')->value);
      $days[$day][$kind] = ($days[$day][$kind] ?? 0) + $amount;
    }
    $max = 1.0;
    foreach ($days as $row) {
      $max = max($max, (float) ($row['sale'] ?? 0), (float) ($row['purchase'] ?? 0));
    }
    $bars = [];
    foreach ($days as $day => $row) {
      $sale = (float) ($row['sale'] ?? 0);
      $purchase = (float) ($row['purchase'] ?? 0);
      $bars[] = [
        'day' => (string) $day,
        'sales_h' => (int) round($sale / $max * 100),
        'purchases_h' => (int) round($purchase / $max * 100),
      ];
    }
    return [
      'sales' => $dates->formatNpr($sales),
      'purchases' => $dates->formatNpr($purchases),
      'margin' => $dates->formatNpr($sales - $purchases),
      'bars' => $bars,
    ];
  }

}
