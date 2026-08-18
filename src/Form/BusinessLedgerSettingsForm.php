<?php

namespace Drupal\business_ledger\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Configure Business Ledger settings for this site.
 */
class BusinessLedgerSettingsForm extends ConfigFormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'business_ledger_settings';
  }

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames() {
    return ['business_ledger.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    $config = $this->config('business_ledger.settings');

    // Company Information section
    $form['company_info'] = [
      '#type' => 'details',
      '#title' => $this->t('Company Information'),
      '#description' => $this->t('This information will appear on all invoices and PDF exports.'),
      '#open' => TRUE,
    ];

    $form['company_info']['company_name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Company Name'),
      '#description' => $this->t('Your company or business name.'),
      '#default_value' => $config->get('company_name') ?: '',
      '#required' => TRUE,
      '#maxlength' => 255,
    ];

    $form['company_info']['company_address'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Street Address'),
      '#default_value' => $config->get('company_address') ?: '',
      '#maxlength' => 255,
    ];

    $form['company_info']['company_city'] = [
      '#type' => 'textfield',
      '#title' => $this->t('City'),
      '#default_value' => $config->get('company_city') ?: '',
      '#maxlength' => 100,
    ];

    $form['company_info']['company_postal_code'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Postal Code'),
      '#default_value' => $config->get('company_postal_code') ?: '',
      '#maxlength' => 20,
    ];

    $form['company_info']['company_country'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Country'),
      '#default_value' => $config->get('company_country') ?: '',
      '#maxlength' => 100,
    ];

    $form['company_info']['company_tax_id'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Tax ID (PIB)'),
      '#description' => $this->t('Your company tax identification number (PIB - Poreski Identifikacioni Broj).'),
      '#default_value' => $config->get('company_tax_id') ?: '',
      '#maxlength' => 50,
    ];

    $form['company_info']['company_registration_number'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Registration Number (MB)'),
      '#description' => $this->t('Your company registration number (Matični broj).'),
      '#default_value' => $config->get('company_registration_number') ?: '',
      '#maxlength' => 50,
    ];

    $form['company_info']['company_bank_account'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Bank Account (RSD)'),
      '#description' => $this->t('Your company bank account number for receiving RSD payments.'),
      '#default_value' => $config->get('company_bank_account') ?: '',
      '#maxlength' => 100,
    ];

    // EUR Payment Information section
    $form['eur_payment'] = [
      '#type' => 'details',
      '#title' => $this->t('EUR Payment Instructions'),
      '#description' => $this->t('SWIFT payment instructions for receiving EUR payments. Shown on EUR invoices.'),
      '#open' => FALSE,
    ];

    $form['eur_payment']['company_eur_intermediary_bank'] = [
      '#type' => 'textfield',
      '#title' => $this->t('56A: Intermediary Bank'),
      '#description' => $this->t('Intermediary/correspondent bank name (e.g., COMMERZBANK AG, FRANKFURT AM MAIN).'),
      '#default_value' => $config->get('company_eur_intermediary_bank') ?: '',
      '#maxlength' => 255,
    ];

    $form['eur_payment']['company_eur_intermediary_swift'] = [
      '#type' => 'textfield',
      '#title' => $this->t('56A: Intermediary SWIFT Code'),
      '#description' => $this->t('SWIFT code of the intermediary bank.'),
      '#default_value' => $config->get('company_eur_intermediary_swift') ?: '',
      '#maxlength' => 20,
    ];

    $form['eur_payment']['company_eur_bank'] = [
      '#type' => 'textfield',
      '#title' => $this->t('57A: Account with Institution (Bank Name)'),
      '#description' => $this->t('Your bank name (e.g., OTP BANKA SRBIJA).'),
      '#default_value' => $config->get('company_eur_bank') ?: '',
      '#maxlength' => 255,
    ];

    $form['eur_payment']['company_eur_swift'] = [
      '#type' => 'textfield',
      '#title' => $this->t('57A: Bank SWIFT Code'),
      '#description' => $this->t('SWIFT/BIC code of your bank.'),
      '#default_value' => $config->get('company_eur_swift') ?: '',
      '#maxlength' => 20,
    ];

    $form['eur_payment']['company_eur_iban'] = [
      '#type' => 'textfield',
      '#title' => $this->t('59: Beneficiary Account (IBAN)'),
      '#description' => $this->t('Your IBAN for EUR payments.'),
      '#default_value' => $config->get('company_eur_iban') ?: '',
      '#maxlength' => 50,
    ];

    $form['company_info']['company_email'] = [
      '#type' => 'email',
      '#title' => $this->t('Email'),
      '#default_value' => $config->get('company_email') ?: '',
      '#maxlength' => 255,
    ];

    $form['company_info']['company_phone'] = [
      '#type' => 'tel',
      '#title' => $this->t('Phone'),
      '#default_value' => $config->get('company_phone') ?: '',
      '#maxlength' => 50,
    ];

    $form['company_info']['company_website'] = [
      '#type' => 'url',
      '#title' => $this->t('Website'),
      '#default_value' => $config->get('company_website') ?: '',
      '#maxlength' => 255,
    ];

    // Invoice Settings section
    $form['invoice_settings'] = [
      '#type' => 'details',
      '#title' => $this->t('Invoice Settings'),
      '#open' => FALSE,
    ];

    $form['invoice_settings']['invoice_prefix'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Invoice Number Prefix'),
      '#description' => $this->t('The prefix for invoice numbers (e.g., "INV" will generate INV-2025/001). Changing this will not affect existing invoices.'),
      '#default_value' => $config->get('invoice_prefix') ?: 'INV',
      '#required' => TRUE,
      '#size' => 10,
      '#maxlength' => 10,
    ];

    $form['invoice_settings']['vat_rate'] = [
      '#type' => 'number',
      '#title' => $this->t('VAT Rate (%)'),
      '#description' => $this->t('The default VAT rate to apply when the "Apply VAT" checkbox is checked on invoices. Serbian standard rate is 20%.'),
      '#default_value' => $config->get('vat_rate') ?: 20,
      '#required' => TRUE,
      '#min' => 0,
      '#max' => 100,
      '#step' => 0.01,
    ];

    $form['invoice_settings']['invoice_footer_text'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Invoice Footer Text'),
      '#description' => $this->t('Optional text to display at the bottom of invoices (e.g., payment terms, thank you message).'),
      '#default_value' => $config->get('invoice_footer_text') ?: '',
      '#rows' => 3,
    ];

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $this->config('business_ledger.settings')
      // Company information
      ->set('company_name', $form_state->getValue('company_name'))
      ->set('company_address', $form_state->getValue('company_address'))
      ->set('company_city', $form_state->getValue('company_city'))
      ->set('company_postal_code', $form_state->getValue('company_postal_code'))
      ->set('company_country', $form_state->getValue('company_country'))
      ->set('company_tax_id', $form_state->getValue('company_tax_id'))
      ->set('company_registration_number', $form_state->getValue('company_registration_number'))
      ->set('company_bank_account', $form_state->getValue('company_bank_account'))
      ->set('company_eur_intermediary_bank', $form_state->getValue('company_eur_intermediary_bank'))
      ->set('company_eur_intermediary_swift', $form_state->getValue('company_eur_intermediary_swift'))
      ->set('company_eur_bank', $form_state->getValue('company_eur_bank'))
      ->set('company_eur_swift', $form_state->getValue('company_eur_swift'))
      ->set('company_eur_iban', $form_state->getValue('company_eur_iban'))
      ->set('company_email', $form_state->getValue('company_email'))
      ->set('company_phone', $form_state->getValue('company_phone'))
      ->set('company_website', $form_state->getValue('company_website'))
      // Invoice settings
      ->set('invoice_prefix', $form_state->getValue('invoice_prefix'))
      ->set('vat_rate', $form_state->getValue('vat_rate'))
      ->set('invoice_footer_text', $form_state->getValue('invoice_footer_text'))
      ->save();

    parent::submitForm($form, $form_state);
  }

}