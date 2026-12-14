<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_core\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\user\UserInterface;

/**
 * Personal calendar, language, theme, and WhatsApp defaults.
 */
final class AccountPreferencesForm extends FormBase {

  public function getFormId(): string {
    return 'hamro_crusher_account_preferences';
  }

  public function buildForm(array $form, FormStateInterface $form_state): array {
    $user = $this->user();
    $uid = (int) $user->id();
    $store = \Drupal::service('user.data');
    $form['#attributes']['class'][] = 'hc-form';
    $form['#attributes']['class'][] = 'hc-account-form';
    $form['hc_header'] = [
      '#theme' => 'hamro_account',
      '#account' => \hamro_crusher_core_account($user),
      '#tab' => 'preferences',
      '#weight' => -100,
    ];
    $form['calendar'] = [
      '#type' => 'radios',
      '#title' => $this->t('Default calendar'),
      '#options' => ['bs' => $this->t('BS'), 'ad' => $this->t('AD')],
      '#default_value' => $store->get('hamro_crusher_core', $uid, 'ui_calendar') ?: 'bs',
    ];
    $form['lang'] = [
      '#type' => 'radios',
      '#title' => $this->t('Default language'),
      '#options' => ['en' => 'EN', 'np' => 'ने'],
      '#default_value' => $store->get('hamro_crusher_core', $uid, 'ui_lang') ?: 'en',
    ];
    $form['theme'] = [
      '#type' => 'radios',
      '#title' => $this->t('Theme'),
      '#options' => ['light' => $this->t('Light'), 'dark' => $this->t('Dark')],
      '#default_value' => $store->get('hamro_crusher_core', $uid, 'ui_theme') ?: 'light',
    ];
    $form['whatsapp'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Owner WhatsApp number for daily summaries'),
      '#default_value' => (string) ($store->get('hamro_crusher_core', $uid, 'whatsapp') ?: ''),
      '#field_prefix' => '+977',
      '#description' => $this->t('Used when you send the daily hisab from Cash and credit.'),
    ];
    if (\Drupal::request()->query->get('saved') === '1') {
      $form['#suffix'] = '<script>try{localStorage.setItem("hc-lang",' . json_encode($form['lang']['#default_value']) . ');localStorage.setItem("hc-theme",' . json_encode($form['theme']['#default_value']) . ');localStorage.setItem("hc-calendar",' . json_encode($form['calendar']['#default_value']) . ');document.documentElement.classList.toggle("hc-dark",' . json_encode($form['theme']['#default_value']) . '==="dark");}catch(e){}</script>';
    }
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Save preferences'),
      '#button_type' => 'primary',
    ];
    return $form;
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $uid = (int) $this->currentUser()->id();
    $store = \Drupal::service('user.data');
    $lang = $form_state->getValue('lang') === 'np' ? 'np' : 'en';
    $theme = $form_state->getValue('theme') === 'dark' ? 'dark' : 'light';
    $calendar = $form_state->getValue('calendar') === 'ad' ? 'ad' : 'bs';
    $store->set('hamro_crusher_core', $uid, 'ui_lang', $lang);
    $store->set('hamro_crusher_core', $uid, 'ui_theme', $theme);
    $store->set('hamro_crusher_core', $uid, 'ui_calendar', $calendar);
    $store->set('hamro_crusher_core', $uid, 'whatsapp', preg_replace('/\s+/', '', (string) $form_state->getValue('whatsapp')) ?? '');
    if ($this->currentUser()->hasPermission('administer site configuration')) {
      $this->configFactory()->getEditable('hamro_crusher.settings')->set('calendar', $calendar)->save();
    }
    $this->messenger()->addStatus($this->t('Preferences saved.'));
    $form_state->setRedirect('hamro_crusher_core.account_preferences', [], ['query' => ['saved' => '1']]);
  }

  private function user(): UserInterface {
    $user = \Drupal::entityTypeManager()->getStorage('user')->load((int) $this->currentUser()->id());
    if (!$user instanceof UserInterface) {
      throw new \RuntimeException('Account is missing.');
    }
    return $user;
  }

}
