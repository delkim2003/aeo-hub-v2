<?php

declare(strict_types=1);

namespace Drupal\aeo_hub\Form;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Link;
use Drupal\Core\Mail\MailManagerInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\Url;
use Drupal\Core\Render\Markup;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Contact form for the Multi-Hub platform.
 */
class ContactForm extends FormBase {

  /**
   * The mail manager.
   *
   * @var \Drupal\Core\Mail\MailManagerInterface
   */
  protected $mailManager;

  /**
   * The logger channel.
   *
   * @var \Psr\Log\LoggerInterface
   */
  protected $logger;

  /**
   * The database connection.
   *
   * @var \Drupal\Core\Database\Connection
   */
  protected $database;

  /**
   * The time service.
   *
   * @var \Drupal\Component\Datetime\TimeInterface
   */
  protected $time;

  /**
   * The config factory.
   *
   * @var \Drupal\Core\Config\ConfigFactoryInterface
   */
  protected $configFactory;

  /**
   * The current user.
   *
   * @var \Drupal\Core\Session\AccountProxyInterface
   */
  protected $currentUser;

  /**
   * Constructs a ContactForm.
   *
   * @param \Drupal\Core\Mail\MailManagerInterface $mail_manager
   *   The mail manager.
   * @param \Psr\Log\LoggerInterface $logger
   *   The logger channel.
   * @param \Drupal\Core\Database\Connection $database
   *   The database connection.
   * @param \Drupal\Component\Datetime\TimeInterface $time
   *   The time service.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $config_factory
   *   The config factory.
   * @param \Drupal\Core\Session\AccountProxyInterface $current_user
   *   The current user.
   */
  public function __construct(
    MailManagerInterface $mail_manager,
    LoggerInterface $logger,
    Connection $database,
    TimeInterface $time,
    ConfigFactoryInterface $config_factory,
    AccountProxyInterface $current_user,
  ) {
    $this->mailManager = $mail_manager;
    $this->logger = $logger;
    $this->database = $database;
    $this->time = $time;
    $this->configFactory = $config_factory;
    $this->currentUser = $current_user;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('plugin.manager.mail'),
      $container->get('logger.channel.aeo_hub'),
      $container->get('database'),
      $container->get('datetime.time'),
      $container->get('config.factory'),
      $container->get('current_user'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId() {
    return 'aeo_hub_contact_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state) {
    $form['#attached']['library'][] = 'aeo_hub/contact_form';

    $form['#attributes']['class'][] = 'aeo-contact-form';

    $form['name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Name'),
      '#required' => TRUE,
      '#attributes' => ['placeholder' => $this->t('Ihr Name')],
    ];

    $form['email'] = [
      '#type' => 'email',
      '#title' => $this->t('E-Mail'),
      '#required' => TRUE,
      '#attributes' => ['placeholder' => $this->t('ihre@email.at')],
    ];

    $form['message'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Nachricht'),
      '#required' => TRUE,
      '#attributes' => ['placeholder' => $this->t('Ihre Nachricht an uns...'), 'rows' => 6],
    ];

    // DSGVO-Einverständnis (Pflichtfeld).
    $datenschutz_url = Url::fromUri('internal:/datenschutz');
    $datenschutz_link = Link::fromTextAndUrl($this->t('Datenschutzerklärung'), $datenschutz_url)->toString();
    $form['dsgvo'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Ich stimme der Verarbeitung meiner Daten gemäß der @datenschutz zu.', ['@datenschutz' => $datenschutz_link]),
      '#required' => TRUE,
      '#description' => $this->t('Ihre Daten werden ausschließlich zur Bearbeitung Ihrer Anfrage verwendet.'),
      '#attributes' => ['class' => ['aeo-contact-form__dsgvo']],
    ];

    // Honeypot-Feld: für menschliche Nutzer per CSS unsichtbar, Bots füllen es aus.
    $form['website'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Bitte dieses Feld leer lassen'),
      '#attributes' => [
        'tabindex' => -1,
        'autocomplete' => 'off',
        'aria-hidden' => 'true',
        'class' => ['aeo-contact-form__honeypot'],
      ],
      '#wrapper_attributes' => ['class' => ['aeo-contact-form__honeypot-wrapper'], 'aria-hidden' => 'true'],
    ];

    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Nachricht senden'),
      '#attributes' => ['class' => ['button', 'button--primary', 'aeo-contact-form__submit']],
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state) {
    $email = $form_state->getValue('email');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
      $form_state->setErrorByName('email', $this->t('Bitte gültige E-Mail-Adresse eingeben.'));
    }

    // Honeypot: falls ausgefüllt, validieren wir "erfolgreich", merken uns aber
    // den Bot-Treffer für submitForm, der die Verarbeitung dann leise verwirft.
    $honeypot = $form_state->getValue('website');
    if (!empty($honeypot)) {
      $this->logger->warning('Contact form honeypot triggered: @value (email=@email)', [
        '@value' => mb_substr((string) $honeypot, 0, 100),
        '@email' => $form_state->getValue('email'),
      ]);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state) {
    $values = $form_state->getValues();

    // Honeypot ausgelöst? Leise verwerfen, Bot nicht verraten.
    if (!empty($values['website'])) {
      $this->messenger()->addStatus($this->t('Vielen Dank! Ihre Nachricht wurde versendet. Wir melden uns innerhalb von 24 Stunden.'));
      $form_state->setRedirect('<front>');
      return;
    }

    // Filter user input before storage and email.
    $safe_name = strip_tags($values['name']);
    $safe_email = strip_tags($values['email']);
    $safe_message = strip_tags($values['message']);

    // Persist submission in DB so it survives mail failures.
    try {
      $this->database->insert('aeo_hub_contact_submission')
        ->fields([
          'name' => $safe_name,
          'email' => $safe_email,
          'message' => $safe_message,
          'created_at' => $this->time->getRequestTime(),
        ])
        ->execute();
    } catch (\Exception $e) {
      $this->logger->error('Contact submission could not be persisted: @msg', ['@msg' => $e->getMessage()]);
    }

    // Send notification mail.
    $mailManager = $this->mailManager;
    $module = 'aeo_hub';
    $key = 'contact_form';
    $to = $this->configFactory->get('aeo_hub.settings')->get('contact_email') ?: 'info@einfach-online.dev';
    $params = [
      'subject' => 'Kontakt: von ' . $safe_name,
      'body' => "Name: {$safe_name}\nE-Mail: {$safe_email}\n\n{$safe_message}",
    ];
    $langcode = $this->currentUser->getPreferredLangcode();

    try {
      $mailManager->mail($module, $key, $to, $langcode, $params);
      $this->messenger()->addStatus($this->t('Vielen Dank! Ihre Nachricht wurde versendet. Wir melden uns innerhalb von 24 Stunden.'));
    } catch (\Exception $e) {
      $this->logger->error('Contact mail failed for @email: @msg', ['@email' => $values['email'], '@msg' => $e->getMessage()]);
      $this->messenger()->addStatus($this->t('Vielen Dank! Ihre Nachricht wurde gespeichert.'));
    }

    $form_state->setRedirect('<front>');
  }

}