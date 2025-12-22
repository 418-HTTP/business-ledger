<?php

namespace Drupal\business_ledger\Entity;

use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityChangedTrait;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\user\UserInterface;

/**
 * Defines the Client entity.
 *
 * @ingroup business_ledger
 *
 * @ContentEntityType(
 *   id = "bl_client",
 *   label = @Translation("Client"),
 *   label_collection = @Translation("Clients"),
 *   label_singular = @Translation("client"),
 *   label_plural = @Translation("clients"),
 *   label_count = @PluralTranslation(
 *     singular = "@count client",
 *     plural = "@count clients",
 *   ),
 *   handlers = {
 *     "view_builder" = "Drupal\Core\Entity\EntityViewBuilder",
 *     "list_builder" = "Drupal\business_ledger\ClientListBuilder",
 *     "views_data" = "Drupal\business_ledger\Entity\ClientViewsData",
 *     "form" = {
 *       "default" = "Drupal\business_ledger\Form\ClientForm",
 *       "add" = "Drupal\business_ledger\Form\ClientForm",
 *       "edit" = "Drupal\business_ledger\Form\ClientForm",
 *       "delete" = "Drupal\business_ledger\Form\ClientDeleteForm",
 *     },
 *     "access" = "Drupal\business_ledger\ClientAccessControlHandler",
 *     "route_provider" = {
 *       "html" = "Drupal\Core\Entity\Routing\AdminHtmlRouteProvider",
 *     },
 *   },
 *   base_table = "bl_client",
 *   admin_permission = "administer clients",
 *   entity_keys = {
 *     "id" = "id",
 *     "label" = "name",
 *     "uuid" = "uuid",
 *     "uid" = "user_id",
 *     "status" = "status",
 *   },
 *   links = {
 *     "canonical" = "/admin/business-ledger/client/{bl_client}",
 *     "add-form" = "/admin/business-ledger/client/add",
 *     "edit-form" = "/admin/business-ledger/client/{bl_client}/edit",
 *     "delete-form" = "/admin/business-ledger/client/{bl_client}/delete",
 *     "collection" = "/admin/business-ledger/clients",
 *   },
 *   field_ui_base_route = "entity.bl_client.settings"
 * )
 */
class Client extends ContentEntityBase implements ClientInterface {

  use EntityChangedTrait;

  /**
   * {@inheritdoc}
   */
  public static function preCreate(EntityStorageInterface $storage_controller, array &$values) {
    parent::preCreate($storage_controller, $values);
    $values += [
      'user_id' => \Drupal::currentUser()->id(),
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function getName() {
    return $this->get('name')->value;
  }

  /**
   * {@inheritdoc}
   */
  public function setName($name) {
    $this->set('name', $name);
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getCreatedTime() {
    return $this->get('created')->value;
  }

  /**
   * {@inheritdoc}
   */
  public function setCreatedTime($timestamp) {
    $this->set('created', $timestamp);
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getOwner() {
    return $this->get('user_id')->entity;
  }

  /**
   * {@inheritdoc}
   */
  public function getOwnerId() {
    return $this->get('user_id')->target_id;
  }

  /**
   * {@inheritdoc}
   */
  public function setOwnerId($uid) {
    $this->set('user_id', $uid);
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function setOwner(UserInterface $account) {
    $this->set('user_id', $account->id());
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function isPublished() {
    return (bool) $this->getEntityKey('status');
  }

  /**
   * {@inheritdoc}
   */
  public function setPublished($published = TRUE) {
    $this->set('status', $published ? TRUE : FALSE);
    return $this;
  }

  /**
   * Gets a list of countries with their calling codes.
   *
   * @return array
   *   An associative array of country names keyed by country name.
   */
  public static function getCountryList() {
    return [
      'Afghanistan' => 'Afghanistan (+93)',
      'Albania' => 'Albania (+355)',
      'Algeria' => 'Algeria (+213)',
      'Andorra' => 'Andorra (+376)',
      'Angola' => 'Angola (+244)',
      'Argentina' => 'Argentina (+54)',
      'Armenia' => 'Armenia (+374)',
      'Australia' => 'Australia (+61)',
      'Austria' => 'Austria (+43)',
      'Azerbaijan' => 'Azerbaijan (+994)',
      'Bahamas' => 'Bahamas (+1-242)',
      'Bahrain' => 'Bahrain (+973)',
      'Bangladesh' => 'Bangladesh (+880)',
      'Barbados' => 'Barbados (+1-246)',
      'Belarus' => 'Belarus (+375)',
      'Belgium' => 'Belgium (+32)',
      'Belize' => 'Belize (+501)',
      'Benin' => 'Benin (+229)',
      'Bhutan' => 'Bhutan (+975)',
      'Bolivia' => 'Bolivia (+591)',
      'Bosnia and Herzegovina' => 'Bosnia and Herzegovina (+387)',
      'Botswana' => 'Botswana (+267)',
      'Brazil' => 'Brazil (+55)',
      'Brunei' => 'Brunei (+673)',
      'Bulgaria' => 'Bulgaria (+359)',
      'Burkina Faso' => 'Burkina Faso (+226)',
      'Burundi' => 'Burundi (+257)',
      'Cambodia' => 'Cambodia (+855)',
      'Cameroon' => 'Cameroon (+237)',
      'Canada' => 'Canada (+1)',
      'Cape Verde' => 'Cape Verde (+238)',
      'Central African Republic' => 'Central African Republic (+236)',
      'Chad' => 'Chad (+235)',
      'Chile' => 'Chile (+56)',
      'China' => 'China (+86)',
      'Colombia' => 'Colombia (+57)',
      'Comoros' => 'Comoros (+269)',
      'Congo' => 'Congo (+242)',
      'Costa Rica' => 'Costa Rica (+506)',
      'Croatia' => 'Croatia (+385)',
      'Cuba' => 'Cuba (+53)',
      'Cyprus' => 'Cyprus (+357)',
      'Czech Republic' => 'Czech Republic (+420)',
      'Denmark' => 'Denmark (+45)',
      'Djibouti' => 'Djibouti (+253)',
      'Dominica' => 'Dominica (+1-767)',
      'Dominican Republic' => 'Dominican Republic (+1-809)',
      'East Timor' => 'East Timor (+670)',
      'Ecuador' => 'Ecuador (+593)',
      'Egypt' => 'Egypt (+20)',
      'El Salvador' => 'El Salvador (+503)',
      'Equatorial Guinea' => 'Equatorial Guinea (+240)',
      'Eritrea' => 'Eritrea (+291)',
      'Estonia' => 'Estonia (+372)',
      'Ethiopia' => 'Ethiopia (+251)',
      'Fiji' => 'Fiji (+679)',
      'Finland' => 'Finland (+358)',
      'France' => 'France (+33)',
      'Gabon' => 'Gabon (+241)',
      'Gambia' => 'Gambia (+220)',
      'Georgia' => 'Georgia (+995)',
      'Germany' => 'Germany (+49)',
      'Ghana' => 'Ghana (+233)',
      'Greece' => 'Greece (+30)',
      'Grenada' => 'Grenada (+1-473)',
      'Guatemala' => 'Guatemala (+502)',
      'Guinea' => 'Guinea (+224)',
      'Guinea-Bissau' => 'Guinea-Bissau (+245)',
      'Guyana' => 'Guyana (+592)',
      'Haiti' => 'Haiti (+509)',
      'Honduras' => 'Honduras (+504)',
      'Hungary' => 'Hungary (+36)',
      'Iceland' => 'Iceland (+354)',
      'India' => 'India (+91)',
      'Indonesia' => 'Indonesia (+62)',
      'Iran' => 'Iran (+98)',
      'Iraq' => 'Iraq (+964)',
      'Ireland' => 'Ireland (+353)',
      'Israel' => 'Israel (+972)',
      'Italy' => 'Italy (+39)',
      'Jamaica' => 'Jamaica (+1-876)',
      'Japan' => 'Japan (+81)',
      'Jordan' => 'Jordan (+962)',
      'Kazakhstan' => 'Kazakhstan (+7)',
      'Kenya' => 'Kenya (+254)',
      'Kiribati' => 'Kiribati (+686)',
      'Kosovo' => 'Kosovo (+383)',
      'Kuwait' => 'Kuwait (+965)',
      'Kyrgyzstan' => 'Kyrgyzstan (+996)',
      'Laos' => 'Laos (+856)',
      'Latvia' => 'Latvia (+371)',
      'Lebanon' => 'Lebanon (+961)',
      'Lesotho' => 'Lesotho (+266)',
      'Liberia' => 'Liberia (+231)',
      'Libya' => 'Libya (+218)',
      'Liechtenstein' => 'Liechtenstein (+423)',
      'Lithuania' => 'Lithuania (+370)',
      'Luxembourg' => 'Luxembourg (+352)',
      'Madagascar' => 'Madagascar (+261)',
      'Malawi' => 'Malawi (+265)',
      'Malaysia' => 'Malaysia (+60)',
      'Maldives' => 'Maldives (+960)',
      'Mali' => 'Mali (+223)',
      'Malta' => 'Malta (+356)',
      'Marshall Islands' => 'Marshall Islands (+692)',
      'Mauritania' => 'Mauritania (+222)',
      'Mauritius' => 'Mauritius (+230)',
      'Mexico' => 'Mexico (+52)',
      'Micronesia' => 'Micronesia (+691)',
      'Moldova' => 'Moldova (+373)',
      'Monaco' => 'Monaco (+377)',
      'Mongolia' => 'Mongolia (+976)',
      'Montenegro' => 'Montenegro (+382)',
      'Morocco' => 'Morocco (+212)',
      'Mozambique' => 'Mozambique (+258)',
      'Myanmar' => 'Myanmar (+95)',
      'Namibia' => 'Namibia (+264)',
      'Nauru' => 'Nauru (+674)',
      'Nepal' => 'Nepal (+977)',
      'Netherlands' => 'Netherlands (+31)',
      'New Zealand' => 'New Zealand (+64)',
      'Nicaragua' => 'Nicaragua (+505)',
      'Niger' => 'Niger (+227)',
      'Nigeria' => 'Nigeria (+234)',
      'North Korea' => 'North Korea (+850)',
      'North Macedonia' => 'North Macedonia (+389)',
      'Norway' => 'Norway (+47)',
      'Oman' => 'Oman (+968)',
      'Pakistan' => 'Pakistan (+92)',
      'Palau' => 'Palau (+680)',
      'Palestine' => 'Palestine (+970)',
      'Panama' => 'Panama (+507)',
      'Papua New Guinea' => 'Papua New Guinea (+675)',
      'Paraguay' => 'Paraguay (+595)',
      'Peru' => 'Peru (+51)',
      'Philippines' => 'Philippines (+63)',
      'Poland' => 'Poland (+48)',
      'Portugal' => 'Portugal (+351)',
      'Qatar' => 'Qatar (+974)',
      'Romania' => 'Romania (+40)',
      'Russia' => 'Russia (+7)',
      'Rwanda' => 'Rwanda (+250)',
      'Saint Kitts and Nevis' => 'Saint Kitts and Nevis (+1-869)',
      'Saint Lucia' => 'Saint Lucia (+1-758)',
      'Saint Vincent and the Grenadines' => 'Saint Vincent and the Grenadines (+1-784)',
      'Samoa' => 'Samoa (+685)',
      'San Marino' => 'San Marino (+378)',
      'Sao Tome and Principe' => 'Sao Tome and Principe (+239)',
      'Saudi Arabia' => 'Saudi Arabia (+966)',
      'Senegal' => 'Senegal (+221)',
      'Serbia' => 'Serbia (+381)',
      'Seychelles' => 'Seychelles (+248)',
      'Sierra Leone' => 'Sierra Leone (+232)',
      'Singapore' => 'Singapore (+65)',
      'Slovakia' => 'Slovakia (+421)',
      'Slovenia' => 'Slovenia (+386)',
      'Solomon Islands' => 'Solomon Islands (+677)',
      'Somalia' => 'Somalia (+252)',
      'South Africa' => 'South Africa (+27)',
      'South Korea' => 'South Korea (+82)',
      'South Sudan' => 'South Sudan (+211)',
      'Spain' => 'Spain (+34)',
      'Sri Lanka' => 'Sri Lanka (+94)',
      'Sudan' => 'Sudan (+249)',
      'Suriname' => 'Suriname (+597)',
      'Sweden' => 'Sweden (+46)',
      'Switzerland' => 'Switzerland (+41)',
      'Syria' => 'Syria (+963)',
      'Taiwan' => 'Taiwan (+886)',
      'Tajikistan' => 'Tajikistan (+992)',
      'Tanzania' => 'Tanzania (+255)',
      'Thailand' => 'Thailand (+66)',
      'Togo' => 'Togo (+228)',
      'Tonga' => 'Tonga (+676)',
      'Trinidad and Tobago' => 'Trinidad and Tobago (+1-868)',
      'Tunisia' => 'Tunisia (+216)',
      'Turkey' => 'Turkey (+90)',
      'Turkmenistan' => 'Turkmenistan (+993)',
      'Tuvalu' => 'Tuvalu (+688)',
      'Uganda' => 'Uganda (+256)',
      'Ukraine' => 'Ukraine (+380)',
      'United Arab Emirates' => 'United Arab Emirates (+971)',
      'United Kingdom' => 'United Kingdom (+44)',
      'United States' => 'United States (+1)',
      'Uruguay' => 'Uruguay (+598)',
      'Uzbekistan' => 'Uzbekistan (+998)',
      'Vanuatu' => 'Vanuatu (+678)',
      'Vatican City' => 'Vatican City (+379)',
      'Venezuela' => 'Venezuela (+58)',
      'Vietnam' => 'Vietnam (+84)',
      'Yemen' => 'Yemen (+967)',
      'Zambia' => 'Zambia (+260)',
      'Zimbabwe' => 'Zimbabwe (+263)',
    ];
  }

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type) {
    $fields = parent::baseFieldDefinitions($entity_type);

    $fields['user_id'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Authored by'))
      ->setDescription(t('The user ID of author of the Client entity.'))
      ->setRevisionable(TRUE)
      ->setSetting('target_type', 'user')
      ->setSetting('handler', 'default')
      ->setDisplayOptions('view', [
        'label' => 'hidden',
        'type' => 'author',
        'weight' => 0,
      ])
      ->setDisplayOptions('form', [
        'type' => 'entity_reference_autocomplete',
        'weight' => 5,
        'settings' => [
          'match_operator' => 'CONTAINS',
          'size' => '60',
          'autocomplete_type' => 'tags',
          'placeholder' => '',
        ],
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['name'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Name'))
      ->setDescription(t('The name of the Client (individual or company).'))
      ->setRequired(TRUE)
      ->setSettings([
        'max_length' => 255,
        'text_processing' => 0,
      ])
      ->setDefaultValue('')
      ->setDisplayOptions('view', [
        'label' => 'above',
        'type' => 'string',
        'weight' => -10,
      ])
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => -10,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['email'] = BaseFieldDefinition::create('email')
      ->setLabel(t('Email'))
      ->setDescription(t('The email address of the Client.'))
      ->setSettings([
        'max_length' => 255,
      ])
      ->setDefaultValue('')
      ->setDisplayOptions('view', [
        'label' => 'above',
        'type' => 'string',
        'weight' => -9,
      ])
      ->setDisplayOptions('form', [
        'type' => 'email_default',
        'weight' => -9,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['invoicing_email'] = BaseFieldDefinition::create('email')
      ->setLabel(t('Invoicing Email'))
      ->setDescription(t('The email address to send invoices to. If empty, the main email address will be used.'))
      ->setSettings([
        'max_length' => 255,
      ])
      ->setDefaultValue('')
      ->setDisplayOptions('view', [
        'label' => 'above',
        'type' => 'string',
        'weight' => -8,
      ])
      ->setDisplayOptions('form', [
        'type' => 'email_default',
        'weight' => -8,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['address'] = BaseFieldDefinition::create('string_long')
      ->setLabel(t('Address'))
      ->setDescription(t('The street address of the Client.'))
      ->setSettings([
        'max_length' => 500,
      ])
      ->setDefaultValue('')
      ->setDisplayOptions('view', [
        'label' => 'above',
        'type' => 'basic_string',
        'weight' => -8,
      ])
      ->setDisplayOptions('form', [
        'type' => 'string_textarea',
        'weight' => -8,
        'settings' => [
          'rows' => 3,
        ],
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['city'] = BaseFieldDefinition::create('string')
      ->setLabel(t('City'))
      ->setDescription(t('The city where the Client is located.'))
      ->setSettings([
        'max_length' => 100,
        'text_processing' => 0,
      ])
      ->setDefaultValue('')
      ->setDisplayOptions('view', [
        'label' => 'inline',
        'type' => 'string',
        'weight' => -7,
      ])
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => -7,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['postal_code'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Postal Code'))
      ->setDescription(t('The postal code of the Client.'))
      ->setSettings([
        'max_length' => 20,
        'text_processing' => 0,
      ])
      ->setDefaultValue('')
      ->setDisplayOptions('view', [
        'label' => 'inline',
        'type' => 'string',
        'weight' => -6,
      ])
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => -6,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['country'] = BaseFieldDefinition::create('list_string')
      ->setLabel(t('Country'))
      ->setDescription(t('The country where the Client is located. The calling code is shown for reference when entering the phone number.'))
      ->setSettings([
        'allowed_values_function' => 'business_ledger_country_allowed_values',
      ])
      ->setDefaultValue('Serbia')
      ->setDisplayOptions('view', [
        'label' => 'inline',
        'type' => 'string',
        'weight' => -5,
      ])
      ->setDisplayOptions('form', [
        'type' => 'options_select',
        'weight' => -5,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['phone'] = BaseFieldDefinition::create('telephone')
      ->setLabel(t('Phone'))
      ->setDescription(t('The phone number of the Client. The country calling code will be automatically added based on the selected country above (e.g., +381 for Serbia). Enter only the phone number without the country code.'))
      ->setSettings([
        'max_length' => 50,
      ])
      ->setDefaultValue('')
      ->setDisplayOptions('view', [
        'label' => 'above',
        'type' => 'string',
        'weight' => -4,
      ])
      ->setDisplayOptions('form', [
        'type' => 'telephone_default',
        'weight' => -4,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['tax_id'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Tax ID (PIB)'))
      ->setDescription(t('The tax identification number (PIB - Poreski Identifikacioni Broj).'))
      ->setSettings([
        'max_length' => 50,
        'text_processing' => 0,
      ])
      ->setDefaultValue('')
      ->setDisplayOptions('view', [
        'label' => 'inline',
        'type' => 'string',
        'weight' => -3,
      ])
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => -3,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['registration_number'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Registration Number'))
      ->setDescription(t('The registration number (Matični broj).'))
      ->setSettings([
        'max_length' => 50,
        'text_processing' => 0,
      ])
      ->setDefaultValue('')
      ->setDisplayOptions('view', [
        'label' => 'inline',
        'type' => 'string',
        'weight' => -2,
      ])
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => -2,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['notes'] = BaseFieldDefinition::create('text_long')
      ->setLabel(t('Notes'))
      ->setDescription(t('Internal notes about the Client.'))
      ->setDisplayOptions('view', [
        'label' => 'above',
        'type' => 'text_default',
        'weight' => -1,
      ])
      ->setDisplayOptions('form', [
        'type' => 'text_textarea',
        'weight' => -1,
        'settings' => [
          'rows' => 4,
        ],
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['status'] = BaseFieldDefinition::create('boolean')
      ->setLabel(t('Published'))
      ->setDescription(t('A boolean indicating whether the Client is published.'))
      ->setDefaultValue(TRUE)
      ->setDisplayOptions('form', [
        'type' => 'boolean_checkbox',
        'weight' => 10,
      ])
      ->setDisplayConfigurable('form', TRUE);

    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(t('Created'))
      ->setDescription(t('The time that the entity was created.'));

    $fields['changed'] = BaseFieldDefinition::create('changed')
      ->setLabel(t('Changed'))
      ->setDescription(t('The time that the entity was last edited.'));

    return $fields;
  }

}
