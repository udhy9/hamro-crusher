<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_ird_billing\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\hamro_crusher_ird_billing\Service\RegisterExportService;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * CSV export endpoints + PDF shape stubs for IRD registers.
 */
final class RegisterExportController extends ControllerBase {

  public function __construct(
    private readonly RegisterExportService $exports,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static($container->get('hamro_crusher_ird_billing.register_export'));
  }

  public function sales(): Response {
    $data = $this->exports->salesRegisterCsv();
    return $this->csvResponse($this->exports->toCsvString($data), 'ird-sales-register.csv');
  }

  public function purchase(): Response {
    $data = $this->exports->purchaseRegisterCsv();
    $csv = $this->exports->toCsvString($data);
    return $this->csvResponse($csv, 'ird-purchase-register.csv');
  }

  public function audit(): Response {
    $data = $this->exports->auditTrailCsv();
    return $this->csvResponse($this->exports->toCsvString($data), 'ird-audit-trail.csv');
  }

  private function csvResponse(string $csv, string $filename): Response {
    return new Response($csv, 200, [
      'Content-Type' => 'text/csv; charset=UTF-8',
      'Content-Disposition' => 'attachment; filename="' . $filename . '"',
    ]);
  }

}
