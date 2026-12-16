<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_core\Controller;

use Drupal\Component\Utility\Html;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Drupal\hamro_crusher_core\Form\HandoverForm;
use Drupal\hamro_crusher_core\Service\DepotFilters;
use Drupal\hamro_crusher_core\Service\NepaliDateConverter;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Cash and credit workspace: audit, profit, daybook, flow, and udharo.
 */
final class FinanceController extends ControllerBase {

  public function __construct(
    private readonly DepotFilters $filters,
    private readonly NepaliDateConverter $dates,
  ) {}

  public static function create(\Symfony\Component\DependencyInjection\ContainerInterface $container): static {
    return new static(
      $container->get('hamro_crusher_core.filters'),
      $container->get('hamro_crusher_core.nepali_date_converter'),
    );
  }

  public function review(Request $request): JsonResponse {
    $payload = json_decode((string) $request->getContent(), TRUE);
    $id = is_array($payload) ? (string) ($payload['id'] ?? '') : '';
    \Drupal::service('hamro_crusher_core.alerts')->review($id);
    return new JsonResponse(['ok' => TRUE]);
  }

  public function page(string $tab = 'audit'): array {
    $filters = $this->filters->fromRequest(\Drupal::request(), 'month');
    $entries = $this->load('trade_entry', $filters);
    $expenses = $this->load('plant_expense', $filters);
    $body = match ($tab) {
      'profit' => $this->profit($entries, $expenses),
      'daybook' => $this->daybook($entries),
      'flow' => $this->flow($entries, $expenses),
      'ledger' => $this->ledger($entries),
      default => $this->audit($entries, $expenses, $filters),
    };
    return $this->wrap($tab, $filters, $body);
  }

  /**
   * @param array<int, object> $entries
   * @param array<int, object> $expenses
   */
  private function audit(array $entries, array $expenses, array $filters): array {
    $cash = $qr = $cheque = $credit = 0.0;
    foreach ($entries as $entry) {
      if ($entry->get('entry_kind')->value !== 'sale') {
        continue;
      }
      $split = $this->filters->settlement($entry);
      if ($split['received'] > 0) {
        match ($split['via']) {
          'qr' => $qr += $split['received'],
          'cheque' => $cheque += $split['received'],
          default => $cash += $split['received'],
        };
      }
      if ($split['remaining'] > 0) {
        $credit += $split['remaining'];
      }
    }
    $fuel = $peski = $service = 0.0;
    foreach ($expenses as $expense) {
      $amount = (float) $expense->get('amount_npr')->value;
      $kind = (string) $expense->get('expense_kind')->value;
      if ($kind === 'fuel') {
        $fuel += $amount;
      }
      elseif (in_array($kind, ['service', 'repair'], TRUE)) {
        $service += $amount;
      }
      if (str_starts_with((string) $expense->label(), 'Peski') || (float) $expense->get('peski')->value > 0 && str_starts_with((string) $expense->label(), 'Peski')) {
        $peski += $amount;
      }
    }
    $trips = 0;
    foreach ($entries as $entry) {
      $trips += max(0, (int) round((float) $entry->get('trips')->value));
    }
    $log = \Drupal::keyValue('hamro_crusher_handover')->get('log', []);
    $log = is_array($log) ? $log : [];
    $opening = 0.0;
    if ($log) {
      $last = end($log);
      $opening = is_array($last) ? (float) ($last['counted'] ?? 0) : 0.0;
    }
    $expected = round($opening + $cash - $fuel - $peski, 2);
    $rows = [
      ['Cash', $this->dates->formatNpr($cash)],
      ['QR', $this->dates->formatNpr($qr)],
      ['Cheque', $this->dates->formatNpr($cheque)],
      ['Credit', $this->dates->formatNpr($credit)],
      ['Fuel', $this->dates->formatNpr($fuel)],
      ['Peski', $this->dates->formatNpr($peski)],
      ['Servicing', $this->dates->formatNpr($service)],
    ];
    $history = [];
    foreach (array_reverse($log) as $entry) {
      if (!is_array($entry)) {
        continue;
      }
      $diff = (float) ($entry['variance'] ?? 0);
      $result = abs($diff) < 0.01 ? 'Exact match' : ($diff < 0 ? 'Shortage' : 'Excess');
      $when = isset($entry['at']) ? $this->readable((int) $entry['at']) : '';
      $history[] = [
        $when,
        (string) ($entry['name'] ?? ''),
        $this->dates->formatNpr((float) ($entry['expected'] ?? 0)),
        $this->dates->formatNpr((float) ($entry['counted'] ?? 0)),
        $result,
      ];
      if (count($history) >= 8) {
        break;
      }
    }
    return [
      'presets' => $this->presets($filters),
      'tools' => $this->auditTools($filters, $trips, $cash, $qr, $cheque, $credit, $fuel + $peski + $service, $expected),
      'table' => $this->table(['Channel', 'NPR'], $rows, [1]),
      'handover' => $this->formBuilder()->getForm(HandoverForm::class, $expected),
      'log' => $this->table(['When', 'Clerk', 'Expected', 'Counted', 'Result'], $history, [2, 3]),
    ];
  }

  /**
   * @param array<int, object> $entries
   * @param array<int, object> $expenses
   */
  private function profit(array $entries, array $expenses): array {
    $sales = $purchases = 0.0;
    foreach ($entries as $entry) {
      $amount = (float) $entry->get('total_npr')->value;
      if ($entry->get('entry_kind')->value === 'sale') {
        $sales += $amount;
      }
      else {
        $purchases += $amount;
      }
    }
    $fuel = $service = $salary = $royalty = 0.0;
    foreach ($expenses as $expense) {
      $amount = (float) $expense->get('amount_npr')->value;
      $kind = (string) $expense->get('expense_kind')->value;
      $label = mb_strtolower((string) $expense->label() . ' ' . (string) $expense->get('detail')->value);
      if ($kind === 'fuel') {
        $fuel += $amount;
      }
      elseif (in_array($kind, ['service', 'repair'], TRUE)) {
        $service += $amount;
      }
      elseif ($kind === 'payroll') {
        $salary += $amount;
      }
      if (str_contains($label, 'royalty')) {
        $royalty += $amount;
      }
    }
    $margin = $sales - $purchases - $fuel - $service - $salary - $royalty;
    $rows = [
      ['Sales', $this->dates->formatNpr($sales)],
      ['Purchases', $this->dates->formatNpr($purchases)],
      ['Fuel', $this->dates->formatNpr($fuel)],
      ['Servicing', $this->dates->formatNpr($service)],
      ['Driver salary', $this->dates->formatNpr($salary)],
      ['Royalty', $this->dates->formatNpr($royalty)],
      ['Margin', $this->dates->formatNpr($margin)],
    ];
    return ['table' => $this->table(['Line', 'NPR'], $rows, [1])];
  }

  /**
   * @param array<int, object> $entries
   */
  private function daybook(array $entries): array {
    $book = [];
    foreach (['Baluwa', 'Roda', 'Chips', 'Itta', 'Base', 'Sub-Base', 'Dhunga', 'Natural'] as $family) {
      $book[$family] = ['in_trips' => 0, 'in_cft' => 0.0, 'out_trips' => 0, 'out_cft' => 0.0];
    }
    foreach ($entries as $entry) {
      $family = $this->family((string) $entry->get('material_label')->value);
      if (!isset($book[$family])) {
        continue;
      }
      $trips = max(0, (int) round((float) $entry->get('trips')->value));
      $mode = (string) $entry->get('pricing_mode')->value;
      $cft = $mode === 'piece'
        ? (float) $entry->get('pieces')->value
        : ($mode === 'cft'
          ? (float) $entry->get('quantity')->value
          : $trips * (float) $entry->get('vehicle_cft')->value);
      if ($entry->get('entry_kind')->value === 'purchase') {
        $book[$family]['in_trips'] += $trips;
        $book[$family]['in_cft'] += $cft;
      }
      else {
        $book[$family]['out_trips'] += $trips;
        $book[$family]['out_cft'] += $cft;
      }
    }
    $rows = [];
    foreach ($book as $family => $row) {
      $rows[] = [
        $family,
        (string) $row['in_trips'],
        number_format($row['in_cft'], 0) . ' CFT',
        (string) $row['out_trips'],
        number_format($row['out_cft'], 0) . ' CFT',
        number_format($row['in_cft'] - $row['out_cft'], 0) . ' CFT',
      ];
    }
    return ['table' => $this->table(['Material', 'Inward trips', 'Inward CFT', 'Outward trips', 'Outward CFT', 'Net Stock Change'], $rows, [1, 2, 3, 4, 5])];
  }

  /**
   * @param array<int, object> $entries
   * @param array<int, object> $expenses
   */
  private function flow(array $entries, array $expenses): array {
    $in = ['cash' => 0.0, 'qr' => 0.0, 'cheque' => 0.0, 'advance' => 0.0];
    foreach ($entries as $entry) {
      if ($entry->get('entry_kind')->value !== 'sale') {
        continue;
      }
      $split = $this->filters->settlement($entry);
      if ($split['received'] > 0 && isset($in[$split['via']])) {
        $in[$split['via']] += $split['received'];
      }
      if ($split['remaining'] < 0) {
        $in['advance'] += abs($split['remaining']);
      }
    }
    $out = ['fuel' => 0.0, 'service' => 0.0, 'payroll' => 0.0, 'general' => 0.0];
    foreach ($expenses as $expense) {
      $kind = (string) $expense->get('expense_kind')->value;
      $bucket = $kind === 'repair' ? 'service' : (isset($out[$kind]) ? $kind : 'general');
      $out[$bucket] += (float) $expense->get('amount_npr')->value;
    }
    $rows = [];
    foreach ($in as $channel => $amount) {
      $rows[] = ['Inflow', $this->channelLabel($channel), $this->dates->formatNpr($amount)];
    }
    foreach ($out as $channel => $amount) {
      $rows[] = ['Outflow', $this->channelLabel($channel), $this->dates->formatNpr($amount)];
    }
    return ['table' => $this->table(['Direction', 'Channel', 'NPR'], $rows, [2])];
  }

  /**
   * @param array<int, object> $entries
   */
  private function ledger(array $entries): array {
    $byParty = [];
    $cheques = [];
    $now = \Drupal::time()->getRequestTime();
    foreach ($entries as $entry) {
      if ($entry->get('entry_kind')->value !== 'sale') {
        continue;
      }
      $party = (string) ($entry->get('party_name')->value ?: '—');
      $site = $entry->hasField('site_name') ? (string) $entry->get('site_name')->value : '';
      $key = $party . '|' . $site;
      $split = $this->filters->settlement($entry);
      $byParty[$key]['party'] = $party;
      $byParty[$key]['site'] = $site !== '' ? $site : '—';
      $byParty[$key]['cash'] = ($byParty[$key]['cash'] ?? 0) + max(0, $split['received']);
      $byParty[$key]['credit'] = ($byParty[$key]['credit'] ?? 0) + max(0, $split['remaining']);
      if ($split['remaining'] > 0) {
        $byParty[$key]['oldest'] = min($byParty[$key]['oldest'] ?? PHP_INT_MAX, (int) $entry->get('created')->value);
      }
      if ($split['mode'] === 'cheque' || $split['via'] === 'cheque') {
        $due = $entry->hasField('cheque_due') ? (string) $entry->get('cheque_due')->value : '';
        if ($due === '') {
          $due = date('Y-m-d', (int) $entry->get('created')->value + (7 * 86400));
        }
        $status = (string) ($entry->get('cheque_status')->value ?: 'pending');
        $cheques[] = [
          (string) $entry->get('cheque_no')->value,
          $party,
          $this->dates->formatNpr($split['mode'] === 'cheque' ? $split['total'] : $split['received']),
          $this->dualDate($due),
          ucfirst($status),
        ];
      }
    }
    $rows = [];
    foreach ($byParty as $row) {
      $aging = '';
      if (($row['credit'] ?? 0) > 0 && isset($row['oldest']) && ($now - $row['oldest']) > 15 * 86400) {
        $aging = 'Overdue';
      }
      elseif (($row['credit'] ?? 0) > 0) {
        $aging = 'Credit';
      }
      $rows[] = [
        $row['party'],
        $row['site'],
        $this->dates->formatNpr($row['cash']),
        $this->dates->formatNpr($row['credit']),
        $aging,
      ];
    }
    return [
      'split' => $this->table(['Party', 'Site', 'Cash / QR / Cheque', 'Credit', 'Aging'], $rows, [2, 3]),
      'cheques' => $this->table(['Cheque no.', 'Party', 'Amount', 'Due date', 'Status'], $cheques, [2]),
    ];
  }

  /**
   * @param list<array<int, mixed>> $rows
   */
  private function table(array $header, array $rows, array $numeric = []): array {
    $head = [];
    foreach (array_values($header) as $index => $label) {
      $head[] = in_array($index, $numeric, TRUE) ? ['data' => $label, 'class' => ['hc-num']] : $label;
    }
    $body = [];
    foreach ($rows as $row) {
      $line = [];
      foreach (array_values($row) as $index => $cell) {
        $line[] = in_array($index, $numeric, TRUE) ? ['data' => $cell, 'class' => ['hc-num']] : $cell;
      }
      $body[] = $line;
    }
    return [
      '#type' => 'table',
      '#header' => $head,
      '#rows' => $body,
      '#empty' => $this->t('Nothing in this period.'),
      '#attributes' => ['class' => ['hc-fin']],
    ];
  }

  private function family(string $label): string {
    $text = mb_strtolower($label);
    $map = [
      'sub-base' => 'Sub-Base',
      'sub base' => 'Sub-Base',
      'subbase' => 'Sub-Base',
      'baluwa' => 'Baluwa',
      'sand' => 'Baluwa',
      'बालु' => 'Baluwa',
      'chips' => 'Chips',
      'itta' => 'Itta',
      'brick' => 'Itta',
      'इटा' => 'Itta',
      'dhunga' => 'Dhunga',
      'boulder' => 'Dhunga',
      'ढु' => 'Dhunga',
      'roda' => 'Roda',
      'रोडा' => 'Roda',
      'natural' => 'Natural',
      'base' => 'Base',
    ];
    foreach ($map as $needle => $family) {
      if (str_contains($text, $needle)) {
        return $family;
      }
    }
    return 'Other';
  }

  /**
   * @return array<string, mixed>
   */
  private function dualDate(string $ad): array {
    $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $ad, new \DateTimeZone('Asia/Kathmandu'));
    if (!$parsed) {
      return ['data' => $ad];
    }
    $dual = $this->dates->dualFromAd($parsed);
    $bs = Html::escape($dual['bs']['formatted']);
    $day = Html::escape($dual['ad']);
    return ['data' => ['#markup' => '<time data-ad="' . $day . '" data-bs="' . $bs . '">' . $bs . '</time>']];
  }

  /**
   * @return array<int, object>
   */
  private function load(string $type, array $filters): array {
    if (!$this->entityTypeManager()->hasDefinition($type)) {
      return [];
    }
    $storage = $this->entityTypeManager()->getStorage($type);
    $ids = $storage->getQuery()->accessCheck(FALSE)->sort('created', 'DESC')->range(0, 400)->execute();
    $rows = [];
    foreach ($storage->loadMultiple($ids) as $entity) {
      if ($this->filters->contains((int) $entity->get('created')->value, $filters)) {
        $rows[] = $entity;
      }
    }
    return $rows;
  }

  /**
   * @param array<string, mixed> $body
   */
  private function wrap(string $active, array $filters, array $body): array {
    $tabs = [
      'audit' => ['Daily audit', 'tab.audit'],
      'profit' => ['Profit and loss', 'tab.profit'],
      'daybook' => ['Item daybook', 'tab.daybook'],
      'flow' => ['Cash flow', 'tab.flow'],
      'ledger' => ['Accounts and credits', 'tab.ledger'],
    ];
    $links = [];
    foreach ($tabs as $id => [$label, $key]) {
      $links[$id] = [
        '#type' => 'link',
        '#title' => $label,
        '#url' => Url::fromRoute('hamro_crusher_core.accounts_tab', ['tab' => $id], [
          'query' => array_filter([
            'range' => $filters['range'],
            'from' => $filters['from'],
            'to' => $filters['to'],
          ]),
        ]),
        '#attributes' => [
          'class' => ['hc-tab', $id === $active ? 'is-active' : ''],
          'data-i18n' => $key,
        ],
      ];
    }
    return [
      'tabs' => [
        '#type' => 'container',
        '#attributes' => ['class' => ['hc-tabs']],
        'links' => $links,
      ],
      'body' => $body,
      '#cache' => ['max-age' => 0],
    ];
  }

  private function channelLabel(string $channel): string {
    return match ($channel) {
      'qr' => 'QR',
      'cft' => 'CFT',
      default => ucfirst($channel),
    };
  }

  private function presets(array $filters): array {
    $links = [];
    foreach ([
      'today' => ['Today', 'filter.today'],
      '5' => ['Last 5 days', 'filter.5'],
      '10' => ['Last 10 days', 'filter.10'],
      'month' => ['This Nepali month', 'filter.month'],
    ] as $id => [$label, $key]) {
      $links[$id] = [
        '#type' => 'link',
        '#title' => $label,
        '#url' => Url::fromRoute('hamro_crusher_core.accounts_tab', ['tab' => 'audit'], ['query' => ['range' => $id]]),
        '#attributes' => [
          'class' => ['hc-filter', $filters['range'] === $id ? 'is-active' : ''],
          'data-i18n' => $key,
        ],
      ];
    }
    return [
      '#type' => 'container',
      '#attributes' => ['class' => ['hc-filters', 'hc-datebar']],
      'links' => [
        '#type' => 'container',
        '#attributes' => ['class' => ['hc-preset-tray']],
        'items' => $links,
      ],
      'custom' => [
        '#type' => 'inline_template',
        '#template' => '<form class="hc-range hc-datebar-form" method="get" action="/crusher/accounts/audit"><input type="hidden" name="range" value="custom"><label><span data-i18n="filter.from">From</span><input type="date" name="from" value="{{ from }}" data-range-start aria-label="From"></label><label><span data-i18n="filter.to">To</span><input type="date" name="to" value="{{ to }}" data-range-end aria-label="To"></label><button type="submit" class="hc-btn-solid" data-i18n="filter.view">Filter view</button></form>',
        '#context' => [
          'from' => $filters['from_iso'] ?? $filters['from'],
          'to' => $filters['to_iso'] ?? $filters['to'],
        ],
      ],
    ];
  }

  /**
   * @param array<string, mixed> $filters
   */
  private function auditTools(array $filters, int $trips, float $cash, float $qr, float $cheque, float $credit, float $expenses, float $drawer): array {
    $from = $this->readableStamp((string) ($filters['from_iso'] ?? ''));
    $to = $this->readableStamp((string) ($filters['to_iso'] ?? ''));
    $when = $from === $to ? $from : $from . ' – ' . $to;
    $lines = [
      'Hamro Crusher — Daily hisab',
      'Date: ' . $when,
      'Total trips: ' . $trips,
      'Cash received: ' . $this->dates->formatNpr($cash),
      'QR received: ' . $this->dates->formatNpr($qr),
      'Cheque received: ' . $this->dates->formatNpr($cheque),
      'New udharo: ' . $this->dates->formatNpr($credit),
      'Fuel and expenses: ' . $this->dates->formatNpr($expenses),
      'Closing cash drawer: ' . $this->dates->formatNpr($drawer),
    ];
    $text = implode("\n", $lines);
    return [
      '#type' => 'inline_template',
      '#template' => '<div class="hc-audit-tools"><button type="button" class="hc-filter" data-modal-open="hc-hisab" data-i18n="audit.hisab">Copy / WhatsApp summary</button><button type="button" class="hc-btn-solid" data-modal-open="hc-handover" data-i18n="audit.close">Close day / handover</button></div><dialog class="hc-modal" id="hc-hisab"><div class="hc-modal-card"><h2 data-i18n="audit.hisabTitle">Daily hisab</h2><pre data-hisab-text>{{ text }}</pre><div class="hc-modal-actions"><button type="button" class="hc-btn-solid" data-hisab-copy data-i18n="audit.copy">Copy</button><a class="hc-filter" href="{{ wa }}" target="_blank" rel="noopener" data-i18n="audit.whatsapp">Send via WhatsApp</a><button type="button" class="hc-filter" data-modal-close data-i18n="audit.closeModal">Close</button></div></div></dialog>',
      '#context' => [
        'text' => $text,
        'wa' => 'https://wa.me/?text=' . rawurlencode($text),
      ],
    ];
  }

  private function readableStamp(string $iso): string {
    $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $iso, new \DateTimeZone('Asia/Kathmandu'));
    if (!$parsed) {
      return $iso;
    }
    $bs = $this->dates->adToBs($parsed);
    return $bs['day'] . ' ' . $bs['month_name'] . ' ' . $bs['year'];
  }

  private function readable(int $timestamp): string {
    $stamp = (new \DateTimeImmutable('@' . $timestamp))->setTimezone(new \DateTimeZone('Asia/Kathmandu'));
    return $this->readableStamp($stamp->format('Y-m-d')) . ' ' . $stamp->format('H:i');
  }

}
