<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_core\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\user\UserInterface;

/**
 * Inline owner profile on the account card.
 */
final class AccountProfileForm extends FormBase {

  public function getFormId(): string {
    return 'hamro_crusher_account_profile';
  }

  public function buildForm(array $form, FormStateInterface $form_state, ?UserInterface $user = NULL): array {
    $user = $user ?? $this->accountUser();
    $store = \Drupal::service('user.data');
    $uid = (int) $user->id();
    $mail = (string) $user->getEmail();
    $form['#attributes']['class'][] = 'hc-form';
    $form['#attributes']['class'][] = 'hc-account-sheet';
    $form['full_name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Full name'),
      '#default_value' => (string) ($store->get('hamro_crusher_core', $uid, 'full_name') ?: ''),
      '#required' => TRUE,
    ];
    $form['username'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Username'),
      '#default_value' => $user->getAccountName(),
      '#required' => TRUE,
    ];
    $form['mobile'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Mobile no.'),
      '#default_value' => (string) ($store->get('hamro_crusher_core', $uid, 'mobile') ?: ''),
      '#field_prefix' => '+977',
      '#placeholder' => '98XXXXXXXX',
    ];
    $form['mail'] = [
      '#type' => 'email',
      '#title' => $this->t('Email'),
      '#default_value' => $mail === 'admin@example.com' ? '' : $mail,
      '#placeholder' => 'you@yourplant.com.np',
      '#required' => TRUE,
    ];
    $form['designation'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Designation'),
      '#default_value' => (string) ($store->get('hamro_crusher_core', $uid, 'designation') ?: 'Plant Owner'),
    ];
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Save profile'),
      '#button_type' => 'primary',
    ];
    $form_state->set('account_uid', $uid);
    return $form;
  }

  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $name = trim((string) $form_state->getValue('username'));
    $uid = (int) $form_state->get('account_uid');
    $taken = \Drupal::entityTypeManager()->getStorage('user')->loadByProperties(['name' => $name]);
    $other = $taken ? reset($taken) : NULL;
    if ($other && (int) $other->id() !== $uid) {
      $form_state->setErrorByName('username', $this->t('That username is already in use.'));
    }
    $mobile = preg_replace('/\s+/', '', (string) $form_state->getValue('mobile')) ?? '';
    if ($mobile !== '' && !preg_match('/^[0-9]{8,12}$/', $mobile)) {
      $form_state->setErrorByName('mobile', $this->t('Enter the mobile number after +977, digits only.'));
    }
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $user = $this->accountUser((int) $form_state->get('account_uid'));
    $store = \Drupal::service('user.data');
    $uid = (int) $user->id();
    $user->setUsername(trim((string) $form_state->getValue('username')));
    $user->setEmail((string) $form_state->getValue('mail'));
    $user->save();
    $store->set('hamro_crusher_core', $uid, 'full_name', trim((string) $form_state->getValue('full_name')));
    $store->set('hamro_crusher_core', $uid, 'mobile', preg_replace('/\s+/', '', (string) $form_state->getValue('mobile')) ?? '');
    $store->set('hamro_crusher_core', $uid, 'designation', trim((string) $form_state->getValue('designation')));
    $this->configFactory()->getEditable('hamro_crusher.settings')->set('owner_email', (string) $form_state->getValue('mail'))->save();
    $this->messenger()->addStatus($this->t('Profile saved.'));
  }

  private function accountUser(int $uid = 0): UserInterface {
    $id = $uid > 0 ? $uid : (int) $this->currentUser()->id();
    $user = \Drupal::entityTypeManager()->getStorage('user')->load($id);
    if (!$user instanceof UserInterface) {
      throw new \RuntimeException('Account is missing.');
    }
    return $user;
  }

}
