<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_trade\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Link;
use Drupal\Core\Url;

final class LedgerController extends ControllerBase {

  public function list(): array {
    $rows = [];
    $storage = $this->entityTypeManager()->getStorage('trade_entry');
    $ids = $storage->getQuery()->accessCheck(FALSE)->sort('created', 'DESC')->range(0, 40)->execute();
    foreach ($storage->loadMultiple($ids) as $entry) {
      $rows[] = [
        $entry->get('entry_kind')->value,
        $entry->get('party_name')->value,
        $entry->get('material_label')->value,
        $entry->get('pricing_mode')->value,
        $entry->get('quantity')->value,
        $entry->get('total_npr')->value,
        $entry->get('payment_status')->value,
      ];
    }
    return [
      '#type' => 'container',
      'links' => [
        '#theme' => 'item_list',
        '#items' => [
          Link::fromTextAndUrl($this->t('New purchase'), Url::fromRoute('hamro_crusher_trade.purchase')),
          Link::fromTextAndUrl($this->t('New sale'), Url::fromRoute('hamro_crusher_trade.sale')),
        ],
      ],
      'table' => [
        '#type' => 'table',
        '#header' => [
          $this->t('Kind'),
          $this->t('Party'),
          $this->t('Material'),
          $this->t('Mode'),
          $this->t('Qty'),
          $this->t('Total NPR'),
          $this->t('Status'),
        ],
        '#rows' => $rows,
        '#empty' => $this->t('No purchase or sale entries yet.'),
      ],
    ];
  }

}
