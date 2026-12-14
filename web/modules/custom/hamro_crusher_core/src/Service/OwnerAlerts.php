<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_core\Service;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\KeyValueStore\KeyValueFactoryInterface;

/**
 * Operational warnings for the plant owner.
 */
final class OwnerAlerts {

  public function __construct(
    private readonly EntityTypeManagerInterface $entities,
    private readonly NepaliDateConverter $dates,
    private readonly KeyValueFactoryInterface $keyValue,
    private readonly TimeInterface $time,
  ) {}

  /**
   * @return list<array{id: string, level: string, en: string, np: string, url: string}>
   */
  public function active(): array {
    $reviewed = $this->reviewed();
    $alerts = array_merge(
      $this->cheques(),
      $this->credit(),
      $this->diesel(),
      $this->peski(),
      $this->servicing(),
      $this->pump(),
      $this->ird(),
      $this->documents(),
    );
    return array_values(array_filter(
      $alerts,
      static fn(array $alert): bool => !in_array($alert['id'], $reviewed, TRUE),
    ));
  }

  public function review(string $id): void {
    $id = trim((string) (preg_replace('/[^\p{L}\p{N}:._ -]/u', '', $id) ?? ''));
    if ($id === '') {
      return;
    }
    $store = $this->keyValue->get('hamro_crusher_alerts');
    $reviewed = $this->reviewed();
    $reviewed[] = $id;
    $store->set('reviewed', array_values(array_unique($reviewed)));
  }

  /**
   * @return list<string>
   */
  private function reviewed(): array {
    $stored = $this->keyValue->get('hamro_crusher_alerts')->get('reviewed', []);
    return is_array($stored) ? array_values(array_filter($stored, 'is_string')) : [];
  }

  /**
   * @return list<array{id: string, level: string, en: string, np: string, url: string}>
   */
  private function cheques(): array {
    $alerts = [];
    foreach ($this->load('trade_entry') as $entry) {
      if (!$entry->hasField('payment_mode') || $entry->get('payment_mode')->value !== 'cheque') {
        continue;
      }
      $status = (string) ($entry->get('cheque_status')->value ?: 'pending');
      if ($status !== 'pending') {
        continue;
      }
      $created = (int) $entry->get('created')->value;
      $dueRaw = $entry->hasField('cheque_due') ? (string) $entry->get('cheque_due')->value : '';
      $due = $dueRaw !== '' ? strtotime($dueRaw . ' 23:59:59') : $created + (7 * 86400);
      $age = $this->time->getRequestTime() - $created;
      $dueToday = $due !== FALSE && date('Y-m-d', (int) $due) === date('Y-m-d');
      if (!$dueToday && $age <= 3 * 86400) {
        continue;
      }
      $party = (string) $entry->get('party_name')->value;
      $number = (string) $entry->get('cheque_no')->value;
      $alerts[] = $this->alert(
        'cheque:' . $entry->id(),
        'high',
        $dueToday
          ? "Cheque {$number} from {$party} is due for deposit today."
          : "Cheque {$number} from {$party} has been pending for more than 3 days.",
        $dueToday
          ? "Cheque {$number} ({$party}) आज जम्मा गर्नुपर्ने।"
          : "Cheque {$number} ({$party}) तीन दिनभन्दा बढी पेन्डिङ।",
        '/crusher/accounts/ledger',
      );
    }
    return $alerts;
  }

  /**
   * @return list<array{id: string, level: string, en: string, np: string, url: string}>
   */
  private function credit(): array {
    $limits = [];
    foreach ($this->load('party_account') as $party) {
      $limits[mb_strtolower((string) $party->label())] = (float) $party->get('credit_limit_npr')->value;
    }
    $open = [];
    foreach ($this->load('trade_entry') as $entry) {
      if ($entry->get('entry_kind')->value !== 'sale') {
        continue;
      }
      $mode = $entry->hasField('payment_mode') ? (string) $entry->get('payment_mode')->value : '';
      $credit = $mode === 'credit' || ($mode === '' && $entry->get('payment_status')->value === 'credit');
      if (!$credit) {
        continue;
      }
      $name = (string) $entry->get('party_name')->value;
      $key = mb_strtolower($name);
      $open[$key]['name'] = $name;
      $open[$key]['amount'] = ($open[$key]['amount'] ?? 0) + (float) $entry->get('total_npr')->value;
      $open[$key]['oldest'] = min($open[$key]['oldest'] ?? PHP_INT_MAX, (int) $entry->get('created')->value);
    }
    $alerts = [];
    foreach ($open as $key => $row) {
      $limit = $limits[$key] ?? 0;
      $overLimit = $limit > 0 && $row['amount'] > $limit;
      $overdue = ($this->time->getRequestTime() - $row['oldest']) > 15 * 86400;
      if (!$overLimit && !$overdue) {
        continue;
      }
      $money = $this->dates->formatNpr($row['amount']);
      $alerts[] = $this->alert(
        'credit:' . $key,
        'high',
        $overLimit
          ? "{$row['name']} udharo {$money} is over the credit limit."
          : "{$row['name']} udharo {$money} is unpaid for more than 15 days.",
        $overLimit
          ? "{$row['name']} को उधारो {$money} सीमा नाघ्यो।"
          : "{$row['name']} को उधारो {$money} १५ दिनभन्दा बढी बाँकी।",
        '/crusher/accounts/ledger',
      );
    }
    return $alerts;
  }

  /**
   * @return list<array{id: string, level: string, en: string, np: string, url: string}>
   */
  private function diesel(): array {
    $groups = [];
    foreach ($this->load('plant_expense') as $expense) {
      if ($expense->get('expense_kind')->value !== 'fuel') {
        continue;
      }
      $mileage = (float) $expense->get('mileage')->value;
      if ($mileage <= 0) {
        continue;
      }
      $vehicle = (string) ($expense->get('vehicle_label')->value ?: 'Vehicle');
      $groups[$vehicle][] = $mileage;
    }
    $alerts = [];
    foreach ($groups as $vehicle => $samples) {
      if (count($samples) < 2) {
        continue;
      }
      $latest = array_shift($samples);
      $average = array_sum($samples) / count($samples);
      if ($average <= 0 || $latest >= $average * 0.85) {
        continue;
      }
      $alerts[] = $this->alert(
        'fuel:' . md5($vehicle),
        'medium',
        "{$vehicle} diesel burn is more than 15% above its usual km per liter.",
        "{$vehicle} को डिजेल खपत सामान्यभन्दा १५% बढी।",
        '/crusher/yard/fuel',
      );
    }
    return $alerts;
  }

  /**
   * @return list<array{id: string, level: string, en: string, np: string, url: string}>
   */
  private function peski(): array {
    $salary = [];
    $advance = [];
    foreach ($this->load('plant_expense') as $expense) {
      $driver = trim((string) $expense->get('driver_name')->value);
      if ($driver === '') {
        continue;
      }
      $kind = (string) $expense->get('expense_kind')->value;
      $title = (string) $expense->label();
      if ($kind === 'payroll' && str_starts_with($title, 'Salary') && (float) $expense->get('base_salary')->value > 0 && !isset($salary[$driver])) {
        $salary[$driver] = (float) $expense->get('base_salary')->value;
      }
      if (str_starts_with($title, 'Peski') || ($kind === 'payroll' && str_starts_with($title, 'Peski'))) {
        $advance[$driver] = ($advance[$driver] ?? 0) + (float) $expense->get('amount_npr')->value;
      }
    }
    $alerts = [];
    foreach ($advance as $driver => $amount) {
      $pay = $salary[$driver] ?? 0;
      if ($pay <= 0 || $amount <= ($pay * 0.5)) {
        continue;
      }
      $alerts[] = $this->alert(
        'peski:' . md5($driver),
        'medium',
        "{$driver} unadjusted Peski is over half of the monthly salary.",
        "{$driver} को पेश्की मासिक तलबको आधाभन्दा बढी।",
        '/crusher/yard/salary',
      );
    }
    return $alerts;
  }

  /**
   * @return list<array{id: string, level: string, en: string, np: string, url: string}>
   */
  private function servicing(): array {
    $alerts = [];
    foreach ($this->load('plant_expense') as $expense) {
      if (!in_array($expense->get('expense_kind')->value, ['service', 'repair'], TRUE)) {
        continue;
      }
      $due = trim((string) $expense->get('next_due')->value);
      $vehicle = (string) ($expense->get('vehicle_label')->value ?: 'Vehicle');
      $soon = FALSE;
      if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $due) === 1) {
        $when = strtotime($due . ' 00:00:00');
        $soon = $when !== FALSE && $when <= $this->time->getRequestTime() + (3 * 86400);
      }
      elseif (is_numeric($due)) {
        $closing = (float) $expense->get('closing_reading')->value;
        $soon = $closing > 0 && ((float) $due - $closing) <= 200;
      }
      if (!$soon) {
        continue;
      }
      $alerts[] = $this->alert(
        'service:' . $expense->id(),
        'medium',
        "{$vehicle} servicing is due within 3 days or 200 km.",
        "{$vehicle} सर्भिसिङ ३ दिन वा २०० किमिभित्र बाँकी।",
        '/crusher/yard/service',
      );
    }
    return $alerts;
  }

  /**
   * @return list<array{id: string, level: string, en: string, np: string, url: string}>
   */
  private function pump(): array {
    $given = [];
    $spent = [];
    foreach ($this->load('plant_expense') as $expense) {
      if ($expense->get('expense_kind')->value !== 'fuel') {
        continue;
      }
      $pump = (string) ($expense->get('counterparty')->value ?: 'Pump');
      $advance = $expense->hasField('pump_advance') ? (float) $expense->get('pump_advance')->value : 0;
      $given[$pump] = ($given[$pump] ?? 0) + $advance;
      $spent[$pump] = ($spent[$pump] ?? 0) + (float) $expense->get('amount_npr')->value;
    }
    $alerts = [];
    foreach ($given as $pump => $advance) {
      if ($advance <= 0 || ($advance - ($spent[$pump] ?? 0)) >= 2000) {
        continue;
      }
      $alerts[] = $this->alert(
        'pump:' . md5($pump),
        'medium',
        "{$pump} prepaid advance is below the threshold.",
        "{$pump} पम्प पेश्की न्यून छ।",
        '/crusher/yard/fuel',
      );
    }
    return $alerts;
  }

  /**
   * @return list<array{id: string, level: string, en: string, np: string, url: string}>
   */
  private function ird(): array {
    $alerts = [];
    $cutoff = $this->time->getRequestTime() - 86400;
    foreach ($this->load('ird_invoice') as $invoice) {
      if (!$invoice->hasField('cbms_sync_status')) {
        continue;
      }
      $status = (string) $invoice->get('cbms_sync_status')->value;
      if (in_array($status, ['synced', ''], TRUE) || (int) $invoice->get('created')->value > $cutoff) {
        continue;
      }
      $number = (string) ($invoice->get('invoice_number')->value ?: $invoice->label());
      $alerts[] = $this->alert(
        'ird:' . $invoice->id(),
        'high',
        "IRD invoice {$number} has been unsynced for more than 24 hours.",
        "IRD बिल {$number} २४ घण्टाभन्दा बढी सिंक भएन।",
        '/admin/crusher/ird',
      );
    }
    return $alerts;
  }

  /**
   * @return list<array{id: string, level: string, en: string, np: string, url: string}>
   */
  private function documents(): array {
    $alerts = [];
    $labels = [
      'bluebook_expiry' => ['Bluebook', 'ब्लुबुक'],
      'insurance_expiry' => ['Insurance (Beema)', 'बीमा'],
      'permit_expiry' => ['Route permit', 'रुट परमिट'],
    ];
    $today = strtotime(date('Y-m-d'));
    foreach ($this->load('fleet_machinery') as $machine) {
      $plate = trim((string) ($machine->get('license_plate')->value ?: $machine->label()));
      foreach ($labels as $field => [$en, $np]) {
        if (!$machine->hasField($field)) {
          continue;
        }
        $raw = substr((string) $machine->get($field)->value, 0, 10);
        $stamp = $raw !== '' ? strtotime($raw) : FALSE;
        if ($stamp === FALSE || $today === FALSE) {
          continue;
        }
        $days = (int) round(($stamp - $today) / 86400);
        if ($days > 15) {
          continue;
        }
        $whenEn = $days < 0 ? 'has expired' : ($days === 0 ? 'expires today' : "expires in {$days} days");
        $whenNp = $days < 0 ? 'म्याद सकियो' : ($days === 0 ? 'आज म्याद सकिन्छ' : "{$days} दिनमा म्याद सकिन्छ");
        $alerts[] = $this->alert(
          'doc:' . $machine->id() . ':' . $field,
          $days < 0 ? 'high' : 'medium',
          "{$plate} {$en} {$whenEn}.",
          "{$plate} को {$np} {$whenNp}।",
          '/crusher/yard/vehicles',
        );
      }
    }
    return $alerts;
  }

  /**
   * @return array{id: string, level: string, en: string, np: string, url: string}
   */
  private function alert(string $id, string $level, string $en, string $np, string $url): array {
    return [
      'id' => $id,
      'level' => $level,
      'en' => $en,
      'np' => $np,
      'url' => $url,
    ];
  }

  /**
   * @return array<int, object>
   */
  private function load(string $type): array {
    if (!$this->entities->hasDefinition($type)) {
      return [];
    }
    $storage = $this->entities->getStorage($type);
    $ids = $storage->getQuery()->accessCheck(FALSE)->sort('created', 'DESC')->range(0, 300)->execute();
    return array_values($storage->loadMultiple($ids));
  }

}
