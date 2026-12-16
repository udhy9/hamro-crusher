<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_core\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Drupal\hamro_crusher_core\Form\PlantSettingsForm;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

/**
 * White-labeled settings, staff, and a quiet developer page.
 */
final class SettingsController extends ControllerBase {

  public function denyPasswordReset(): RedirectResponse {
    return new RedirectResponse('/user/login');
  }

  public function page(): array {
    return [
      'form' => $this->formBuilder()->getForm(PlantSettingsForm::class),
      'developer' => [
        '#type' => 'link',
        '#title' => $this->t('Developer tools'),
        '#url' => Url::fromRoute('hamro_crusher_core.developer'),
        '#access' => $this->currentUser()->hasPermission('administer site configuration'),
        '#attributes' => ['class' => ['hc-dev-link']],
      ],
      '#cache' => ['max-age' => 0],
    ];
  }

  public function staff(): array {
    $rows = [];
    $storage = $this->entityTypeManager()->getStorage('user');
    $ids = $storage->getQuery()->accessCheck(FALSE)->sort('name')->execute();
    foreach ($storage->loadMultiple($ids) as $account) {
      if ((int) $account->id() === 0) {
        continue;
      }
      $roles = $account->getRoles(TRUE);
      $rows[] = [
        $account->getDisplayName(),
        $roles ? implode(', ', $roles) : $this->t('Signed-in user'),
        $account->isActive() ? $this->t('Active') : $this->t('Blocked'),
        [
          'data' => [
            '#type' => 'link',
            '#title' => $this->t('Edit'),
            '#url' => $account->toUrl('edit-form'),
            '#attributes' => ['class' => ['hc-pill-btn']],
          ],
        ],
      ];
    }
    return [
      'intro' => [
        '#markup' => '<p class="hc-lead">People who sign in on this computer.</p>',
      ],
      'add' => [
        '#type' => 'link',
        '#title' => $this->t('+ Add'),
        '#url' => Url::fromRoute('user.admin_create'),
        '#attributes' => ['class' => ['hc-add', 'hc-add-inline']],
      ],
      'table' => [
        '#type' => 'table',
        '#header' => [
          $this->t('Name'),
          $this->t('Roles'),
          $this->t('Status'),
          $this->t('Action'),
        ],
        '#rows' => $rows,
        '#empty' => $this->t('No staff accounts yet.'),
      ],
    ];
  }

  public function developer(): array {
    $links = [
      ['Status', '/admin/reports/status'],
      ['Recent log messages', '/admin/reports/dblog'],
      ['Modules', '/admin/modules'],
    ];
    $items = [];
    foreach ($links as [$label, $path]) {
      $items[] = [
        '#type' => 'link',
        '#title' => $label,
        '#url' => Url::fromUserInput($path),
        '#attributes' => ['class' => ['hc-text-link']],
        '#prefix' => '<p>',
        '#suffix' => '</p>',
      ];
    }
    return [
      'note' => [
        '#markup' => '<p class="hc-lead">Internal tools for the people who maintain this install.</p>',
      ],
      'links' => $items,
    ];
  }

  public function downloadBackup(): BinaryFileResponse {
    $path = (string) \Drupal::state()->get('hamro_crusher.backup_file');
    if ($path === '' || !is_file($path)) {
      $path = hamro_crusher_core_create_backup()['path'];
    }
    $response = new BinaryFileResponse($path);
    $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, basename($path));
    return $response;
  }

}
