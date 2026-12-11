<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_ird_billing\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\hamro_crusher_ird_billing\Entity\IrdInvoiceInterface;
use Drupal\hamro_crusher_ird_billing\Service\InvoiceEngine;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Reprint flow — updates print label to COPY OF ORIGINAL (Reprint #N).
 */
final class InvoicePrintController extends ControllerBase {

  public function __construct(
    private readonly InvoiceEngine $engine,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('hamro_crusher_ird_billing.invoice_engine'));
  }

  /**
   * Record reprint and show print view.
   */
  public function reprint(IrdInvoiceInterface $ird_invoice): array {
    $label = $this->engine->recordPrint($ird_invoice);
    return [
      '#theme' => 'ird_invoice_print',
      '#invoice' => $ird_invoice,
      '#print_label' => $label,
      '#attached' => [
        'library' => ['hamro_crusher_ird_billing/invoice_print'],
      ],
    ];
  }

}
