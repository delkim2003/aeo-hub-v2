<?php

declare(strict_types=1);

namespace Drupal\aeo_multihub\Form;

use Drupal\Core\Entity\ContentEntityForm;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Form\FormStateInterface;

/**
 * Form handler for Hub entities.
 */
final class HubForm extends ContentEntityForm {

  /**
   * {@inheritdoc}
   */
  public function form(array $form, FormStateInterface $form_state): array {
    $form = parent::form($form, $form_state);

    // ── Vertical Tabs ──────────────────────────────────────────
    $form['tabs'] = [
      '#type' => 'vertical_tabs',
      '#weight' => -100,
    ];

    // ── Identity ───────────────────────────────────────────────
    $form['group_identity'] = [
      '#type' => 'details',
      '#title' => $this->t('Identity'),
      '#group' => 'tabs',
      '#weight' => -50,
      '#open' => TRUE,
    ];
    $this->moveFieldInto($form, 'hub_id', 'group_identity');
    $this->moveFieldInto($form, 'hub_name', 'group_identity');
    $this->moveFieldInto($form, 'menu_entity_id', 'group_identity');

    // ── Branding ───────────────────────────────────────────────
    $form['group_branding'] = [
      '#type' => 'details',
      '#title' => $this->t('Branding'),
      '#group' => 'tabs',
      '#weight' => -40,
    ];
    $this->moveFieldInto($form, 'accent_color', 'group_branding');
    $this->moveFieldInto($form, 'headline_font', 'group_branding');
    $this->moveFieldInto($form, 'body_font', 'group_branding');
    $this->moveFieldInto($form, 'mono_font', 'group_branding');
    $this->moveFieldInto($form, 'logo_path', 'group_branding');
    $this->moveFieldInto($form, 'favicon_path', 'group_branding');

    // ── Hero ───────────────────────────────────────────────────
    $form['group_hero'] = [
      '#type' => 'details',
      '#title' => $this->t('Hero'),
      '#group' => 'tabs',
      '#weight' => -30,
    ];
    $this->moveFieldInto($form, 'hero_title', 'group_hero');
    $this->moveFieldInto($form, 'hero_subtitle', 'group_hero');
    $this->moveFieldInto($form, 'hero_image', 'group_hero');
    $this->moveFieldInto($form, 'tagline', 'group_hero');
    $this->moveFieldInto($form, 'field_og_image', 'group_hero');

    // ── CTA ────────────────────────────────────────────────────
    $form['group_cta'] = [
      '#type' => 'details',
      '#title' => $this->t('Call to Action'),
      '#group' => 'tabs',
      '#weight' => -20,
    ];
    $this->moveFieldInto($form, 'cta_label', 'group_cta');
    $this->moveFieldInto($form, 'cta_url', 'group_cta');
    $this->moveFieldInto($form, 'cta_secondary_label', 'group_cta');
    $this->moveFieldInto($form, 'cta_secondary_url', 'group_cta');
    $this->moveFieldInto($form, 'nav_cta_label', 'group_cta');

    // ── Social ─────────────────────────────────────────────────
    $form['group_social'] = [
      '#type' => 'details',
      '#title' => $this->t('Social Media'),
      '#group' => 'tabs',
      '#weight' => -10,
    ];
    $this->moveFieldInto($form, 'social_facebook', 'group_social');
    $this->moveFieldInto($form, 'social_instagram', 'group_social');
    $this->moveFieldInto($form, 'social_youtube', 'group_social');
    $this->moveFieldInto($form, 'social_linkedin', 'group_social');
    $this->moveFieldInto($form, 'social_tiktok', 'group_social');
    $this->moveFieldInto($form, 'social_twitter', 'group_social');

    // ── Footer ─────────────────────────────────────────────────
    $form['group_footer'] = [
      '#type' => 'details',
      '#title' => $this->t('Footer'),
      '#group' => 'tabs',
      '#weight' => 0,
    ];
    $this->moveFieldInto($form, 'footer_company_name', 'group_footer');
    $this->moveFieldInto($form, 'footer_tagline', 'group_footer');
    $this->moveFieldInto($form, 'footer_links_json', 'group_footer');
    $this->moveFieldInto($form, 'footer_copyright', 'group_footer');
    $this->moveFieldInto($form, 'footer_email', 'group_footer');
    $this->moveFieldInto($form, 'footer_phone', 'group_footer');

    // ── Frontpage ──────────────────────────────────────────────
    $form['group_frontpage'] = [
      '#type' => 'details',
      '#title' => $this->t('Frontpage'),
      '#group' => 'tabs',
      '#weight' => 10,
    ];
    $this->moveFieldInto($form, 'field_featured_count', 'group_frontpage');
    $this->moveFieldInto($form, 'field_promotions_enabled', 'group_frontpage');
    $this->moveFieldInto($form, 'field_frontpage_hero_style', 'group_frontpage');
    $this->moveFieldInto($form, 'show_products', 'group_frontpage');
    $this->moveFieldInto($form, 'products_title', 'group_frontpage');
    $this->moveFieldInto($form, 'show_promotions', 'group_frontpage');
    $this->moveFieldInto($form, 'promotions_title', 'group_frontpage');
    $this->moveFieldInto($form, 'show_features', 'group_frontpage');
    $this->moveFieldInto($form, 'features_title', 'group_frontpage');
    $this->moveFieldInto($form, 'show_blog', 'group_frontpage');
    $this->moveFieldInto($form, 'blog_title', 'group_frontpage');
    $this->moveFieldInto($form, 'show_instagram', 'group_frontpage');

    // ── Advanced ───────────────────────────────────────────────
    $form['group_advanced'] = [
      '#type' => 'details',
      '#title' => $this->t('Advanced'),
      '#group' => 'tabs',
      '#weight' => 20,
    ];
    $this->moveFieldInto($form, 'google_analytics_id', 'group_advanced');
    $this->moveFieldInto($form, 'google_tag_manager_id', 'group_advanced');
    $this->moveFieldInto($form, 'google_site_verification', 'group_advanced');
    $this->moveFieldInto($form, 'cookie_banner_title', 'group_advanced');
    $this->moveFieldInto($form, 'cookie_banner_text', 'group_advanced');
    $this->moveFieldInto($form, 'cookie_privacy_page', 'group_advanced');
    $this->moveFieldInto($form, 'custom_css', 'group_advanced');
    $this->moveFieldInto($form, 'hub_brand_voice', 'group_advanced');
    $this->moveFieldInto($form, 'robots_txt', 'group_advanced');
    $this->moveFieldInto($form, 'subdomain', 'group_advanced');
    $this->moveFieldInto($form, 'shopify_domain', 'group_advanced');
    $this->moveFieldInto($form, 'shopify_api_secret', 'group_advanced');
    $this->moveFieldInto($form, 'category_mapping', 'group_advanced');
    $this->moveFieldInto($form, 'sort_weight', 'group_advanced');

    // Password rendering for shopify_api_secret.
    if (isset($form['group_advanced']['shopify_api_secret']['widget'][0]['value'])) {
      $form['group_advanced']['shopify_api_secret']['widget'][0]['value']['#type'] = 'password';
      $form['group_advanced']['shopify_api_secret']['widget'][0]['value']['#attributes']['autocomplete'] = 'off';
      $form['group_advanced']['shopify_api_secret']['widget'][0]['value']['#description'] = $this->t('Leer lassen, um das bestehende Secret zu behalten.');
    }

    // Description for category_mapping.
    if (isset($form['group_advanced']['category_mapping']['widget'][0]['value'])) {
      $form['group_advanced']['category_mapping']['widget'][0]['value']['#description'] = $this->t('JSON-Mapping für die automatische Zuordnung von Shopify-Produkten zu diesem Hub. Beispiel: {"product_types": ["Boilie", "Pellets"], "tags": ["boilie", "pellets"]}');
    }

    return $form;
  }

  /**
   * Moves a field widget into a vertical tab group.
   */
  private function moveFieldInto(array &$form, string $field_name, string $group): void {
    if (isset($form[$field_name])) {
      $form[$group][$field_name] = $form[$field_name];
      unset($form[$field_name]);
    }
  }

  /**
   * {@inheritdoc}
   */
  public function save(array $form, FormStateInterface $form_state): int {
    /** @var \Drupal\aeo_multihub\Entity\Hub $entity */
    $entity = $this->getEntity();
    $status = parent::save($form, $form_state);

    $this->messenger()->addStatus($this->t('Hub %label wurde gespeichert.', [
      '%label' => $entity->label(),
    ]));

    $form_state->setRedirectUrl($entity->toUrl('collection'));
    return $status;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state): ?ContentEntityInterface {
    parent::validateForm($form, $form_state);
    $value = $form_state->getValue('category_mapping');
    if ($value && is_array($value) && !empty($value[0]['value'])) {
      $json = $value[0]['value'];
      if ($json !== '' && !json_validate($json)) {
        $error = json_last_error_msg();
        $form_state->setErrorByName('category_mapping', $this->t('Ungültiges JSON im Category Mapping: @error', [
          '@error' => $error,
        ]));
      }
    }
    return NULL;
  }

}
