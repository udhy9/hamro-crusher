<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_ird_billing\Plugin\QueueWorker;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Queue\Attribute\QueueWorker;
use Drupal\Core\Queue\QueueWorkerBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\hamro_crusher_ird_billing\Entity\IrdInvoiceInterface;
use Drupal\hamro_crusher_ird_billing\EventSubscriber\ImmutableLedgerSubscriber;
use Drupal\hamro_crusher_ird_billing\Service\CbmsSyncQueue;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Processes offline CBMS retry queue (mock sandbox client).
 */
#[QueueWorker(
  id: 'crusher_cbms_sync',
  title: new TranslatableMarkup('CBMS invoice sync'),
  cron: ['time' => 60],
)]
final class CbmsSyncWorker extends QueueWorkerBase implements ContainerFactoryPluginInterface {

  public function __construct(
    array $configuration,
    $plugin_id,
    $plugin_definition,
    private readonly CbmsSyncQueue $syncQueue,
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ImmutableLedgerSubscriber $ledgerGuard,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('hamro_crusher_ird_billing.cbms_queue'),
      $container->get('entity_type.manager'),
      $container->get('hamro_crusher_ird_billing.ledger_guard'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function processItem($data): void {
    if (!is_array($data) || empty($data['invoice_id'])) {
      return;
    }
    $invoice = $this->entityTypeManager->getStorage('ird_invoice')->load($data['invoice_id']);
    if (!$invoice instanceof IrdInvoiceInterface) {
      return;
    }
    $data['invoice_number'] = $invoice->get('invoice_number')->value;

    $this->syncQueue->processItem($data, function (int $id, array $result) use ($invoice): void {
      $this->ledgerGuard->allowEngineMutation();
      try {
        $invoice->set('cbms_sync_status', $result['status']);
        if (!empty($result['ref'])) {
          $invoice->set('cbms_ref', $result['ref']);
        }
        $invoice->save();
      }
      finally {
        $this->ledgerGuard->clearEngineMutation();
      }
    });
  }

}
