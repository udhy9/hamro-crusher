<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_ird_billing\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Drupal\hamro_crusher_ird_billing\Service\CbmsSandboxClient;
use Drupal\hamro_crusher_ird_billing\Service\CbmsSyncQueue;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;

/**
 * CBMS sandbox status + manual retry trigger.
 */
final class CbmsStatusController extends ControllerBase {

  public function __construct(
    private readonly CbmsSandboxClient $client,
    private readonly CbmsSyncQueue $queue,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('hamro_crusher_ird_billing.cbms_client'),
      $container->get('hamro_crusher_ird_billing.cbms_queue'),
    );
  }

  /**
   * Status page.
   */
  public function status(): array {
    $mode = $this->client->getMode();
    $pending = $this->entityTypeManager()->getStorage('ird_invoice')->getQuery()
      ->accessCheck(TRUE)
      ->condition('cbms_sync_status', ['queued', 'failed', 'offline', 'pending'], 'IN')
      ->count()
      ->execute();

    return [
      '#type' => 'container',
      'title' => ['#markup' => '<h1>' . $this->t('CBMS sync') . '</h1>'],
      'mode' => [
        '#markup' => '<p>' . $this->t('Sandbox mode: <strong>@mode</strong>', ['@mode' => $mode]) . '</p>',
      ],
      'pending' => [
        '#markup' => '<p>' . $this->t('Invoices pending sync: @n', ['@n' => $pending]) . '</p>',
      ],
      'hint' => [
        '#markup' => '<p>' . $this->t('Modes via state <code>@key</code>: sandbox_ok, sandbox_fail, offline. Queue worker <code>@q</code> retries on cron.', [
          '@key' => CbmsSandboxClient::STATE_MODE,
          '@q' => CbmsSyncQueue::QUEUE_NAME,
        ]) . '</p>',
      ],
      'retry' => [
        '#type' => 'link',
        '#title' => $this->t('Re-queue failed/offline invoices'),
        '#url' => Url::fromRoute('hamro_crusher_ird_billing.cbms_retry'),
        '#attributes' => ['class' => ['ac-btn']],
      ],
    ];
  }

  /**
   * Re-queue failed invoices.
   */
  public function retry(): RedirectResponse {
    $ids = $this->entityTypeManager()->getStorage('ird_invoice')->getQuery()
      ->accessCheck(TRUE)
      ->condition('cbms_sync_status', ['failed', 'offline', 'queued'], 'IN')
      ->execute();
    foreach ($ids as $id) {
      $this->queue->enqueue($id);
    }
    $this->messenger()->addStatus($this->t('Queued @n invoices for CBMS retry.', ['@n' => count($ids)]));
    return $this->redirect('hamro_crusher_ird_billing.cbms_status');
  }

}
