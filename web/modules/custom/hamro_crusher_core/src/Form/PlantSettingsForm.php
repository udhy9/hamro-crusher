<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_core\Form;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\hamro_crusher_core\Service\NepaliDateConverter;
use Drupal\Core\Url;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Company profile, layout, weighbridge, and tax settings for the plant.
 */
final class PlantSettingsForm extends FormBase {

  public function __construct(
    ConfigFactoryInterface $configFactory,
    private readonly EntityTypeManagerInterface $entities,
    private readonly NepaliDateConverter $dates,
  ) {
    $this->setConfigFactory($configFactory);
  }

  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('config.factory'),
      $container->get('entity_type.manager'),
      $container->get('hamro_crusher_core.nepali_date_converter'),
    );
  }

  public function getFormId(): string {
    return 'hamro_crusher_settings';
  }

  public function buildForm(array $form, FormStateInterface $form_state): array {
    $config = $this->config('hamro_crusher.settings');
    $plant = $this->plant();
    $fiscal = (string) ($config->get('ird.fiscal_year') ?: $this->dates->now()['fiscal_year']);
    $layout = (string) ($config->get('default_layout') ?: 'vertical');

    $form['#attributes']['class'][] = 'hc-settings-form';

    $form['company'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['hc-setting-card']],
    ];
    $form['company']['heading'] = [
      '#markup' => '<h2>Company &amp; plant profile</h2><p class="hc-lead">Name, district, palika, and PAN or VAT printed on challans.</p>',
    ];
    $form['company']['name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Plant name'),
      '#default_value' => $plant ? $plant->label() : '',
      '#required' => TRUE,
    ];
    $form['company']['district'] = [
      '#type' => 'textfield',
      '#title' => $this->t('District'),
      '#default_value' => $plant ? $plant->get('district')->value : '',
    ];
    $form['company']['palika'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Palika'),
      '#default_value' => $plant ? $plant->get('palika')->value : '',
    ];
    $form['company']['pan_vat'] = [
      '#type' => 'textfield',
      '#title' => $this->t('PAN / VAT'),
      '#default_value' => $plant ? $plant->get('pan_vat_no')->value : '',
    ];
    $books = \Drupal::service('hamro_crusher_core.books');
    $yards = $books->plants();
    if ($yards) {
      $form['company']['active_yard'] = [
        '#type' => 'select',
        '#title' => $this->t('Active yard'),
        '#options' => $yards,
        '#default_value' => $books->activePlantId(),
        '#description' => $this->t('Switch between the crusher and a sister sales depot.'),
      ];
    }
    $form['company']['sister_yard'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Add a sister firm'),
      '#description' => $this->t('Example: Construction / Sales Depot. Leave blank to keep the current yards.'),
    ];

    $form['appearance'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['hc-setting-card', 'hc-layout-card']],
    ];
    $form['appearance']['heading'] = [
      '#markup' => '<h2>Appearance &amp; layout</h2><p class="hc-lead">The choice is saved for this plant and kept on this computer.</p>',
    ];
    $form['appearance']['default_layout'] = [
      '#type' => 'radios',
      '#title' => $this->t('Default layout'),
      '#title_display' => 'invisible',
      '#options' => [
        'vertical' => $this->t('Vertical sidebar'),
        'horizontal' => $this->t('Horizontal top bar'),
      ],
      '#default_value' => $layout === 'horizontal' ? 'horizontal' : 'vertical',
      '#attributes' => ['class' => ['hc-layout-choices']],
    ];

    $form['staff'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['hc-setting-card']],
    ];
    $form['staff']['heading'] = [
      '#markup' => '<h2>Staff &amp; roles</h2><p class="hc-lead">People who can sign in at the plant, and the roles they hold.</p><p><a class="hc-text-link" href="' . Url::fromRoute('hamro_crusher_core.staff')->toString() . '">Open staff</a></p>',
    ];

    $form['weighbridge'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['hc-setting-card']],
    ];
    $form['weighbridge']['heading'] = [
      '#markup' => '<h2>Weighbridge &amp; printers</h2><p class="hc-lead">Scale port and the paper used for gate passes and challans.</p>',
    ];
    $form['weighbridge']['com_port'] = [
      '#type' => 'textfield',
      '#title' => $this->t('COM / serial port'),
      '#default_value' => (string) ($config->get('weighbridge.com_port') ?: ''),
      '#description' => $this->t('Example: COM3 on Windows, or a USB serial path on Mac.'),
    ];
    $form['weighbridge']['paper'] = [
      '#type' => 'radios',
      '#title' => $this->t('Paper'),
      '#options' => [
        '80mm' => $this->t('80mm thermal'),
        'a5' => $this->t('A5 challan'),
      ],
      '#default_value' => (string) ($config->get('weighbridge.paper') ?: '80mm'),
    ];

    $form['tax'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['hc-setting-card']],
    ];
    $form['tax']['heading'] = [
      '#markup' => '<h2>IRD CBMS &amp; tax</h2><p class="hc-lead">VAT rate and the fiscal year used on tax invoices.</p>',
    ];
    $form['tax']['vat_rate'] = [
      '#type' => 'number',
      '#title' => $this->t('VAT percent'),
      '#step' => '0.01',
      '#min' => 0,
      '#default_value' => (string) ($config->get('ird.vat_rate') ?? '13'),
    ];
    $form['tax']['fiscal_year'] = [
      '#type' => 'select',
      '#title' => $this->t('Fiscal year'),
      '#options' => \Drupal::service('hamro_crusher_core.books')->fiscalOptions(),
      '#default_value' => $fiscal,
      '#description' => $this->t('Nepal fiscal year. Shrawan 1 opens the new year.'),
    ];
    $form['tax']['cbms'] = [
      '#markup' => '<p><a class="hc-text-link" href="' . Url::fromRoute('hamro_crusher_ird_billing.cbms_status')->toString() . '">Open CBMS sync</a></p>',
    ];

    $form['catalog'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['hc-setting-card']],
    ];
    $form['catalog']['heading'] = [
      '#markup' => '<h2 data-i18n="set.catalog">Material catalog</h2><p class="hc-lead">Baluwa, Roda, Chips, Itta, Base, Sub-Base, Dhunga, Natural.</p><p><a class="hc-text-link" href="/admin/crusher/materials">Open catalog</a></p>',
    ];

    $sqlite = getenv('CRUSHER_SQLITE') ?: ($this->homeDataDir() . '/hamro_crusher.sqlite');
    $ota = \Drupal::service('hamro_crusher_ota.manifest_checker')->lastStatus();
    $version = (string) ($ota['current'] ?? '1.0.0');
    $manifest = (string) (\Drupal::config('hamro_crusher_ota.settings')->get('manifest_url') ?: 'http://163.47.151.136/ota/hamro-crusher/manifest.json');
    $changelog = '';
    if (!empty($ota['update_available'])) {
      $note = (string) ($ota['changelog'] ?? $ota['notes'] ?? '');
      $changelog = '<p class="hc-lead"><strong>v' . htmlspecialchars((string) ($ota['latest'] ?? ''), ENT_QUOTES) . '</strong> ' . htmlspecialchars($note, ENT_QUOTES) . '</p>';
    }
    $form['backups'] = [
      '#type' => 'container',
      '#attributes' => ['class' => ['hc-setting-card']],
    ];
    $form['backups']['heading'] = [
      '#markup' => '<h2>Backups &amp; OTA updates <span class="hc-badge">v' . htmlspecialchars($version, ENT_QUOTES) . '</span></h2><p class="hc-lead">The plant database stays on this computer. An update backs it up, checks the file, and rolls back if install fails.</p><p class="hc-path">' . htmlspecialchars($sqlite, ENT_QUOTES) . '</p>' . $changelog,
    ];
    $form['backups']['manifest_url'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Update server'),
      '#default_value' => $manifest,
      '#description' => $this->t('Rocky Linux manifest. Example: http://163.47.151.136/ota/hamro-crusher/manifest.json'),
    ];

    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Save settings'),
      '#button_type' => 'primary',
    ];
    $form['actions']['check_update'] = [
      '#type' => 'submit',
      '#value' => $this->t('Check for updates'),
      '#submit' => ['::checkUpdates'],
      '#limit_validation_errors' => [],
      '#attributes' => ['class' => ['button', 'button--primary']],
    ];
    if (!empty($ota['update_available'])) {
      $form['actions']['install_update'] = [
        '#type' => 'submit',
        '#value' => $this->t('Download & install update'),
        '#submit' => ['::installUpdate'],
        '#limit_validation_errors' => [],
      ];
    }
    $form['actions']['close_year'] = [
      '#type' => 'submit',
      '#value' => $this->t('Close year and carry forward'),
      '#submit' => ['::closeYear'],
      '#limit_validation_errors' => [],
      '#attributes' => ['class' => ['button']],
    ];
    return $form;
  }

  public function checkUpdates(array &$form, FormStateInterface $form_state): void {
    $result = \Drupal::service('hamro_crusher_ota.manifest_checker')->check(FALSE);
    if (!empty($result['update_available'])) {
      $this->messenger()->addStatus($this->t('Version @v is ready to install.', ['@v' => $result['latest']]));
    }
    else {
      $this->messenger()->addStatus($this->t('You are on v@version. No newer release was found.', ['@version' => $result['current']]));
    }
    $form_state->setRedirect('system.admin');
  }

  public function installUpdate(array &$form, FormStateInterface $form_state): void {
    $result = \Drupal::service('hamro_crusher_ota.update_coordinator')->apply();
    if (!empty($result['ok'])) {
      $this->messenger()->addStatus((string) ($result['message'] ?? $this->t('Update installed.')));
    }
    else {
      $this->messenger()->addError((string) ($result['message'] ?? $this->t('The update was not installed.')));
    }
    $form_state->setRedirect('system.admin');
  }

  public function closeYear(array &$form, FormStateInterface $form_state): void {
    $next = \Drupal::service('hamro_crusher_core.books')->closeYear();
    $this->messenger()->addStatus($this->t('Year closed on a Shrawan 1 carry-forward. Working year is now FY @fy. Earlier bills stay in the books.', ['@fy' => $next]));
    $form_state->setRedirect('system.admin');
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $layout = (string) $form_state->getValue('default_layout');
    if (!in_array($layout, ['vertical', 'horizontal'], TRUE)) {
      $layout = 'vertical';
    }
    $paper = (string) $form_state->getValue('paper');
    $this->configFactory->getEditable('hamro_crusher.settings')
      ->set('default_layout', $layout)
      ->set('weighbridge.com_port', (string) $form_state->getValue('com_port'))
      ->set('weighbridge.paper', $paper === 'a5' ? 'a5' : '80mm')
      ->set('ird.vat_rate', (float) $form_state->getValue('vat_rate'))
      ->set('ird.fiscal_year', (string) $form_state->getValue('fiscal_year'))
      ->save();

    $plant = $this->plant();
    if ($plant === NULL && $this->entities->hasDefinition('crusher_plant')) {
      $created = $this->entities->getStorage('crusher_plant')->create([
        'code' => 'PLANT-1',
        'is_active' => TRUE,
        'uid' => $this->currentUser()->id(),
      ]);
      $plant = $created instanceof ContentEntityInterface ? $created : NULL;
    }
    if ($plant !== NULL) {
      $plant->set('name', $form_state->getValue('name'));
      $plant->set('district', $form_state->getValue('district'));
      $plant->set('palika', $form_state->getValue('palika'));
      $plant->set('pan_vat_no', $form_state->getValue('pan_vat'));
      $plant->save();
    }
    $books = \Drupal::service('hamro_crusher_core.books');
    $active = (int) $form_state->getValue('active_yard');
    if ($active > 0) {
      $books->setActivePlant($active);
    }
    $sister = trim((string) $form_state->getValue('sister_yard'));
    if ($sister !== '') {
      $books->addPlant($sister);
    }
    $manifest = trim((string) $form_state->getValue('manifest_url'));
    if ($manifest !== '') {
      $this->configFactory->getEditable('hamro_crusher_ota.settings')->set('manifest_url', $manifest)->save();
    }
    $this->messenger()->addStatus($this->t('Settings saved.'));
  }

  private function plant(): ?ContentEntityInterface {
    if (!$this->entities->hasDefinition('crusher_plant')) {
      return NULL;
    }
    $ids = $this->entities->getStorage('crusher_plant')->getQuery()
      ->accessCheck(FALSE)
      ->sort('id')
      ->range(0, 1)
      ->execute();
    $id = reset($ids);
    $loaded = $id ? $this->entities->getStorage('crusher_plant')->load($id) : NULL;
    return $loaded instanceof ContentEntityInterface ? $loaded : NULL;
  }

  private function homeDataDir(): string {
    $home = getenv('HOME') ?: '';
    if (PHP_OS_FAMILY === 'Windows') {
      $local = getenv('LOCALAPPDATA') ?: $home;
      return $local . DIRECTORY_SEPARATOR . 'HamroCrusher' . DIRECTORY_SEPARATOR . 'data';
    }
    return $home . '/Library/Application Support/HamroCrusher/data';
  }

}
