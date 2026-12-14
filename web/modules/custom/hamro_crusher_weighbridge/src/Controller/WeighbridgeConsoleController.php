<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_weighbridge\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Drupal\hamro_crusher_weighbridge\Service\ScaleBridge;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Keyboard-first weighbridge console.
 *
 * Hotkeys (client): Alt+N new, Enter capture scale, Ctrl+P print challan.
 */
final class WeighbridgeConsoleController extends ControllerBase {

  public function __construct(
    private readonly ScaleBridge $scaleBridge,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('hamro_crusher_weighbridge.scale_bridge'),
    );
  }

  /**
   * Console shell page.
   */
  public function console(): array {
    $last = $this->entityTypeManager()
      ->getStorage('weighbridge_ticket')
      ->getQuery()
      ->accessCheck(TRUE)
      ->sort('created', 'DESC')
      ->range(0, 8)
      ->execute();
    $loaded = $last
      ? $this->entityTypeManager()->getStorage('weighbridge_ticket')->loadMultiple($last)
      : [];
    $tickets = [];
    foreach ($loaded as $ticket) {
      if ($ticket === NULL) {
        continue;
      }
      $value = static function ($ticket, string $field): string {
        return $ticket->hasField($field) ? (string) ($ticket->get($field)->value ?? '') : '';
      };
      $tickets[] = [
        'url' => $ticket->toUrl()->toString(),
        'label' => (string) ($ticket->label() ?: $value($ticket, 'ticket_no')),
        'direction' => ucfirst($value($ticket, 'direction')),
        'net_kg' => $value($ticket, 'net_kg') !== '' ? number_format((float) $value($ticket, 'net_kg'), 2) : '',
        'net_cft' => $value($ticket, 'net_cft') !== '' ? number_format((float) $value($ticket, 'net_cft'), 2) : '',
        'royalty' => $value($ticket, 'royalty_slip_no') !== '' ? $value($ticket, 'royalty_slip_no') : '—',
        'status' => ucfirst($value($ticket, 'status')),
      ];
    }

    return [
      '#theme' => 'weighbridge_console',
      '#tickets' => $tickets,
      '#add_url' => Url::fromRoute('entity.weighbridge_ticket.add_form')->toString(),
      '#attached' => [
        'library' => ['hamro_crusher_weighbridge/console'],
        'drupalSettings' => [
          'crusherWeighbridge' => [
            'scaleCaptureUrl' => Url::fromRoute('hamro_crusher_weighbridge.scale_capture')->toString(),
            'addTicketUrl' => Url::fromRoute('entity.weighbridge_ticket.add_form')->toString(),
            'canOverride' => $this->currentUser()->hasPermission('override weighbridge weight'),
            'canPrint' => $this->currentUser()->hasPermission('print weighbridge challan'),
          ],
        ],
      ],
      '#cache' => [
        'contexts' => ['user.permissions'],
        'tags' => ['weighbridge_ticket_list'],
      ],
    ];
  }

  /**
   * JSON: capture current scale reading.
   */
  public function scaleCapture(Request $request): JsonResponse {
    $kg = $this->scaleBridge->captureKg();
    if ($kg === NULL) {
      // Sandbox fallback so console UX is testable without hardware.
      $kg = 0.0;
      return new JsonResponse([
        'ok' => FALSE,
        'kg' => $kg,
        'message' => 'No live scale reading (desktop-shell bridge idle).',
      ], 503);
    }
    return new JsonResponse([
      'ok' => TRUE,
      'kg' => $kg,
      'message' => 'Scale captured',
    ]);
  }

}
