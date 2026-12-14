<?php

declare(strict_types=1);

namespace Drupal\hamro_crusher_core\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\user\UserInterface;

/**
 * Current, new, and confirm password with show/hide toggles.
 */
final class AccountPasswordForm extends FormBase {

  public function getFormId(): string {
    return 'hamro_crusher_account_password';
  }

  public function buildForm(array $form, FormStateInterface $form_state): array {
    $user = $this->user();
    $form['#attributes']['class'][] = 'hc-form';
    $form['#attributes']['class'][] = 'hc-account-form';
    $form['hc_header'] = [
      '#theme' => 'hamro_account',
      '#account' => \hamro_crusher_core_account($user),
      '#tab' => 'password',
      '#weight' => -100,
    ];
    $form['current'] = $this->secret('current', $this->t('Current password'));
    $form['new'] = $this->secret('new', $this->t('New password'));
    $form['confirm'] = $this->secret('confirm', $this->t('Confirm new password'));
    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Update password'),
      '#button_type' => 'primary',
    ];
    return $form;
  }

  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $user = $this->user();
    $current = (string) $form_state->getValue('current');
    if (!\Drupal::service('password')->check($current, $user->getPassword())) {
      $form_state->setErrorByName('current', $this->t('The current password is not right.'));
    }
    $new = (string) $form_state->getValue('new');
    if (strlen($new) < 8) {
      $form_state->setErrorByName('new', $this->t('Use at least 8 characters.'));
    }
    if ($new !== (string) $form_state->getValue('confirm')) {
      $form_state->setErrorByName('confirm', $this->t('The new passwords do not match.'));
    }
  }

  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $user = $this->user();
    $user->setPassword((string) $form_state->getValue('new'));
    $user->save();
    $this->messenger()->addStatus($this->t('Password updated.'));
    $form_state->setRedirect('hamro_crusher_core.account_password');
  }

  /**
   * @return array<string, mixed>
   */
  private function secret(string $name, mixed $title): array {
    return [
      '#type' => 'password',
      '#title' => $title,
      '#required' => TRUE,
      '#attributes' => ['autocomplete' => 'off'],
      '#prefix' => '<div class="hc-secret">',
      '#suffix' => '<span class="hc-reveal" data-reveal role="button" tabindex="0">' . $this->t('Show') . '</span></div>',
    ];
  }

  private function user(): UserInterface {
    $user = \Drupal::entityTypeManager()->getStorage('user')->load((int) $this->currentUser()->id());
    if (!$user instanceof UserInterface) {
      throw new \RuntimeException('Account is missing.');
    }
    return $user;
  }

}
