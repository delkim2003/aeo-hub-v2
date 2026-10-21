<?php

declare(strict_types=1);

namespace Drupal\aeo_multihub\Entity;

use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityStorageException;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;

/**
 * Defines the Hub content entity.
 *
 * @ContentEntityType(
 *   id = "aeo_hub",
 *   label = @Translation("Hub"),
 *   handlers = {
 *     "list_builder" = "Drupal\aeo_multihub\HubListBuilder",
 *     "route_provider" = {
 *       "html" = "Drupal\Core\Entity\Routing\DefaultHtmlRouteProvider",
 *     },
 *     "form" = {
 *       "default" = "Drupal\aeo_multihub\Form\HubForm",
 *       "delete" = "Drupal\aeo_multihub\Form\HubDeleteForm",
 *     },
 *   },
 *   admin_permission = "administer aeo hub",
 *   base_table = "aeo_hub",
 *   links = {
 *     "add-form" = "/admin/aeo/hubs/add",
 *     "canonical" = "/admin/aeo/hubs/{aeo_hub}",
 *     "edit-form" = "/admin/aeo/hubs/{aeo_hub}/edit",
 *     "delete-form" = "/admin/aeo/hubs/{aeo_hub}/delete",
 *     "collection" = "/admin/aeo/hubs",
 *   },
 *   entity_keys = {
 *     "id" = "hub_id",
 *     "label" = "hub_name",
 *   },
 * )
 */
final class Hub extends ContentEntityBase {

  /**
   * {@inheritdoc}
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = [];

    // ── IDENTITY ────────────────────────────────────────────────
    $fields['hub_id'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Hub ID'))
      ->setDescription(t('Unique machine name for this hub.'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 255)
      ->addConstraint('UniqueField')
      ->addPropertyConstraints('value', ['Length' => ['max' => 255]])
      ->setReadOnly(TRUE)
      ->setDisplayConfigurable('form', FALSE)
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => -50,
      ]);

    $fields['hub_name'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Hub Name'))
      ->setDescription(t('Human-readable display name for this hub.'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 255)
      ->addPropertyConstraints('value', ['Length' => ['max' => 255]])
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => -49,
      ]);

    // ── BRANDING ────────────────────────────────────────────────
    $fields['accent_color'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Accent Color'))
      ->setDescription(t('Primary accent color in hex format.'))
      ->setDefaultValue('#2563eb')
      ->setSetting('max_length', 255)
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => -40,
      ]);

    $fields['headline_font'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Headline Font'))
      ->setDescription(t('Font family for headlines.'))
      ->setDefaultValue('Inter')
      ->setSetting('max_length', 255)
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => -39,
      ]);

    $fields['body_font'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Body Font'))
      ->setDescription(t('Font family for body text.'))
      ->setDefaultValue('Inter')
      ->setSetting('max_length', 255)
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => -38,
      ]);

    $fields['mono_font'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Mono Font'))
      ->setDescription(t('Font family for code / monospaced text.'))
      ->setDefaultValue('JetBrains Mono')
      ->setSetting('max_length', 255)
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => -37,
      ]);

    $fields['logo_path'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Logo'))
      ->setDescription(t('Site logo image.'))
      ->setSetting('target_type', 'media')
      ->setSetting('handler', 'default:media')
      ->setSetting('handler_settings', ['target_bundles' => ['image' => 'image']])
      ->setDisplayOptions('form', [
        'type' => 'media_library_widget',
        'weight' => -36,
      ])
      ->setDisplayOptions('view', [
        'type' => 'entity_reference_entity_view',
        'weight' => -36,
      ])
      ->setCardinality(1);

    $fields['favicon_path'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Favicon'))
      ->setDescription(t('Site favicon image.'))
      ->setSetting('target_type', 'media')
      ->setSetting('handler', 'default:media')
      ->setSetting('handler_settings', ['target_bundles' => ['image' => 'image']])
      ->setDisplayOptions('form', [
        'type' => 'media_library_widget',
        'weight' => -35,
      ])
      ->setDisplayOptions('view', [
        'type' => 'entity_reference_entity_view',
        'weight' => -35,
      ])
      ->setCardinality(1);

    // ── HERO ────────────────────────────────────────────────────
    $fields['hero_title'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Hero Title'))
      ->setDescription(t('Main headline in the hero section.'))
      ->setSetting('max_length', 255)
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => -30,
      ]);

    $fields['hero_subtitle'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Hero Subtitle'))
      ->setDescription(t('Secondary text below the hero title.'))
      ->setSetting('max_length', 255)
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => -29,
      ]);

    $fields['tagline'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Tagline'))
      ->setDescription(t('Short brand tagline.'))
      ->setSetting('max_length', 255)
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => -28,
      ]);

    $fields['hero_image'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Hero Image'))
      ->setDescription(t('Hero section background or banner image.'))
      ->setSetting('target_type', 'media')
      ->setSetting('handler', 'default:media')
      ->setSetting('handler_settings', ['target_bundles' => ['image' => 'image']])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE)
      ->setDisplayOptions('form', [
        'type' => 'media_library_widget',
        'weight' => -27,
      ])
      ->setDisplayOptions('view', [
        'type' => 'entity_reference_entity_view',
        'weight' => -27,
      ])
      ->setCardinality(1);

    $fields['field_og_image'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('OG Image'))
      ->setDescription(t('Open Graph / social sharing image.'))
      ->setSetting('target_type', 'media')
      ->setSetting('handler', 'default:media')
      ->setSetting('handler_settings', ['target_bundles' => ['image' => 'image']])
      ->setDisplayOptions('form', [
        'type' => 'media_library_widget',
        'weight' => -26,
      ])
      ->setDisplayOptions('view', [
        'type' => 'entity_reference_entity_view',
        'weight' => -26,
      ])
      ->setCardinality(1);

    $fields['field_featured_blogs'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Featured Beiträge'))
      ->setDescription(t('Reihenfolge = Anzeige-Reihenfolge auf der Hub-Startseite; leer = die 3 neuesten Beiträge.'))
      ->setSetting('target_type', 'node')
      ->setSetting('handler', 'default:node')
      ->setSetting('handler_settings', ['target_bundles' => ['blog' => 'blog']])
      ->setDisplayOptions('form', [
        'type' => 'entity_reference_autocomplete_tags',
        'weight' => 19,
      ])
      ->setCardinality(-1);

    $fields['field_featured_products'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Featured Produkte'))
      ->setDescription(t('Reihenfolge = Anzeige-Reihenfolge; leer = bisheriges Verhalten (neueste/featured).'))
      ->setSetting('target_type', 'node')
      ->setSetting('handler', 'default:node')
      ->setSetting('handler_settings', ['target_bundles' => ['product' => 'product']])
      ->setDisplayOptions('form', [
        'type' => 'entity_reference_autocomplete_tags',
        'weight' => 20,
      ])
      ->setCardinality(-1);

    // ── CTA ─────────────────────────────────────────────────────
    $fields['cta_label'] = BaseFieldDefinition::create('string')
      ->setLabel(t('CTA Label'))
      ->setDescription(t('Primary call-to-action button text.'))
      ->setSetting('max_length', 255)
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => -20,
      ]);

    $fields['cta_url'] = BaseFieldDefinition::create('string')
      ->setLabel(t('CTA URL'))
      ->setDescription(t('Primary call-to-action destination.'))
      ->setSetting('max_length', 255)
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => -19,
      ]);

    $fields['cta_secondary_label'] = BaseFieldDefinition::create('string')
      ->setLabel(t('CTA Secondary Label'))
      ->setDescription(t('Secondary call-to-action button text.'))
      ->setSetting('max_length', 255)
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => -18,
      ]);

    $fields['cta_secondary_url'] = BaseFieldDefinition::create('string')
      ->setLabel(t('CTA Secondary URL'))
      ->setDescription(t('Secondary call-to-action destination.'))
      ->setSetting('max_length', 255)
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => -17,
      ]);

    $fields['nav_cta_label'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Nav CTA Label'))
      ->setDescription(t('Call-to-action text shown in the navigation bar.'))
      ->setSetting('max_length', 255)
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => -16,
      ]);

    $fields['nav_cta_url'] = BaseFieldDefinition::create('string')
      ->setLabel('Navbar-CTA-Link')
      ->setDescription('Linkziel des Buttons in der Navigation.')
      ->setTranslatable(TRUE);

    // ── SOCIAL ──────────────────────────────────────────────────
    $fields['social_facebook'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Facebook URL'))
      ->setSetting('max_length', 255)
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => -10,
      ]);

    $fields['social_instagram'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Instagram URL'))
      ->setSetting('max_length', 255)
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => -9,
      ]);

    $fields['social_youtube'] = BaseFieldDefinition::create('string')
      ->setLabel(t('YouTube URL'))
      ->setSetting('max_length', 255)
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => -8,
      ]);

    $fields['social_linkedin'] = BaseFieldDefinition::create('string')
      ->setLabel(t('LinkedIn URL'))
      ->setSetting('max_length', 255)
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => -7,
      ]);

    $fields['social_tiktok'] = BaseFieldDefinition::create('string')
      ->setLabel(t('TikTok URL'))
      ->setSetting('max_length', 255)
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => -6,
      ]);

    $fields['social_twitter'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Twitter / X URL'))
      ->setSetting('max_length', 255)
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => -5,
      ]);

    // ── FOOTER ──────────────────────────────────────────────────
    $fields['footer_company_name'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Footer Company Name'))
      ->setDescription(t('Company name displayed in the footer.'))
      ->setSetting('max_length', 255)
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => 0,
      ]);

    $fields['footer_tagline'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Footer Tagline'))
      ->setDescription(t('Short tagline shown in the footer.'))
      ->setSetting('max_length', 255)
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => 1,
      ]);

    $fields['footer_links_json'] = BaseFieldDefinition::create('string_long')
      ->setLabel(t('Footer Links JSON'))
      ->setDescription(t('Footer link structure as JSON.'))
      ->setDisplayOptions('form', [
        'type' => 'string_textarea',
        'weight' => 2,
      ]);

    $fields['footer_copyright'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Footer Copyright'))
      ->setDescription(t('Copyright text for the footer.'))
      ->setSetting('max_length', 255)
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => 3,
      ]);

    // ── FOOTER KONTAKT ──────────────────────────────────────────
    $fields['footer_email'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Kontakt-Email'))
      ->setDescription(t('Email-Adresse die im Footer angezeigt wird.'))
      ->setSetting('max_length', 255)
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => 4,
      ]);

    $fields['footer_phone'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Telefonnummer'))
      ->setDescription(t('Telefonnummer die im Footer angezeigt wird.'))
      ->setSetting('max_length', 50)
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => 5,
      ]);

    // ── FRONTPAGE SEKTIONEN ─────────────────────────────────────
    $fields['show_products'] = BaseFieldDefinition::create('boolean')
      ->setLabel(t('Produkte anzeigen'))
      ->setDescription(t('Zeigt die Produkte-Sektion auf der Startseite an.'))
      ->setDefaultValue(TRUE)
      ->setDisplayOptions('form', [
        'type' => 'boolean_checkbox',
        'weight' => 10,
      ]);

    $fields['products_title'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Produkte-Titel'))
      ->setDescription(t('Überschrift der Produkte-Sektion.'))
      ->setSetting('max_length', 255)
      ->setDefaultValue('Unsere Produkte')
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => 11,
      ]);

    $fields['show_promotions'] = BaseFieldDefinition::create('boolean')
      ->setLabel(t('Aktionen anzeigen'))
      ->setDescription(t('Zeigt den Aktionen-Slider auf der Startseite an.'))
      ->setDefaultValue(TRUE)
      ->setDisplayOptions('form', [
        'type' => 'boolean_checkbox',
        'weight' => 12,
      ]);

    $fields['promotions_title'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Aktionen-Titel'))
      ->setDescription(t('Überschrift der Aktionen-Sektion.'))
      ->setSetting('max_length', 255)
      ->setDefaultValue('Aktionen')
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => 13,
      ]);

    $fields['show_features'] = BaseFieldDefinition::create('boolean')
      ->setLabel(t('Warum-Wir-Sektion anzeigen'))
      ->setDescription(t('Zeigt die Feature-Sektion auf der Startseite an.'))
      ->setDefaultValue(TRUE)
      ->setDisplayOptions('form', [
        'type' => 'boolean_checkbox',
        'weight' => 14,
      ]);

    $fields['features_title'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Warum-Wir-Titel'))
      ->setDescription(t('Überschrift der Feature-Sektion.'))
      ->setSetting('max_length', 255)
      ->setDefaultValue('Warum Watercraft?')
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => 15,
      ]);

    $fields['show_blog'] = BaseFieldDefinition::create('boolean')
      ->setLabel(t('Blog-Beiträge anzeigen'))
      ->setDescription(t('Zeigt die Blog-Sektion auf der Startseite an.'))
      ->setDefaultValue(TRUE)
      ->setDisplayOptions('form', [
        'type' => 'boolean_checkbox',
        'weight' => 16,
      ]);

    $fields['blog_title'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Blog-Titel'))
      ->setDescription(t('Überschrift der Blog-Sektion.'))
      ->setSetting('max_length', 255)
      ->setDefaultValue('Neueste Beiträge')
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => 17,
      ]);

    $fields['show_instagram'] = BaseFieldDefinition::create('boolean')
      ->setLabel(t('Instagram-Feed anzeigen'))
      ->setDescription(t('Zeigt den Instagram-Block auf der Startseite an.'))
      ->setDefaultValue(TRUE)
      ->setDisplayOptions('form', [
        'type' => 'boolean_checkbox',
        'weight' => 18,
      ]);

    // ── MENÜ ────────────────────────────────────────────────────
    $fields['menu_entity_id'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(t('Hauptmenü'))
      ->setDescription(t('Wähle das Menü das in der Navigation angezeigt wird.'))
      ->setSetting('target_type', 'menu')
      ->setRequired(FALSE)
      ->setDefaultValue('')
      ->setDisplayOptions('form', [
        'type' => 'options_select',
        'weight' => 2,
      ]);

    // ── GOOGLE ──────────────────────────────────────────────────
    $fields['google_analytics_id'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Google Analytics ID'))
      ->setDescription(t('Google Analytics measurement or property ID.'))
      ->setSetting('max_length', 255)
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => 10,
      ]);

    $fields['google_tag_manager_id'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Google Tag Manager ID'))
      ->setDescription(t('Google Tag Manager container ID.'))
      ->setSetting('max_length', 255)
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => 11,
      ]);

    $fields['google_site_verification'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Google Site Verification'))
      ->setDescription(t('Google Search Console verification token.'))
      ->setSetting('max_length', 255)
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => 12,
      ]);

    // ── COOKIE ──────────────────────────────────────────────────
    $fields['cookie_banner_title'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Cookie Banner Title'))
      ->setDescription(t('Title for the cookie consent banner.'))
      ->setSetting('max_length', 255)
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => 20,
      ]);

    $fields['cookie_banner_text'] = BaseFieldDefinition::create('string_long')
      ->setLabel(t('Cookie Banner Text'))
      ->setDescription(t('Full text shown in the cookie consent banner.'))
      ->setDisplayOptions('form', [
        'type' => 'string_textarea',
        'weight' => 21,
      ]);

    $fields['cookie_privacy_page'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Cookie Privacy Page'))
      ->setDescription(t('Path or URL to the privacy policy page.'))
      ->setSetting('max_length', 255)
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => 22,
      ]);

    // ── ADVANCED ────────────────────────────────────────────────
    $fields['hub_brand_voice'] = BaseFieldDefinition::create('string_long')
      ->setLabel(t('Hub Brand Voice'))
      ->setDescription(t('Description of the brand voice and tone for this hub.'))
      ->setDisplayOptions('form', [
        'type' => 'string_textarea',
        'weight' => 30,
      ]);

    $fields['custom_css'] = BaseFieldDefinition::create('string_long')
      ->setLabel(t('Custom CSS'))
      ->setDescription(t('Hub-specific custom CSS rules.'))
      ->setDisplayOptions('form', [
        'type' => 'string_textarea',
        'weight' => 31,
      ]);

    $fields['shopify_domain'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Shopify Domain'))
      ->setDescription(t('Shopify store domain for webhook routing.'))
      ->setSetting('max_length', 255)
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => 32,
      ]);

    // The form widget is 'string_textfield' here; the actual password-style
    // rendering (#type password, autocomplete off) is applied in HubForm::form().
    $fields['shopify_api_secret'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Shopify API Secret'))
      ->setDescription(t('HMAC secret for Shopify webhook validation.'))
      ->setSetting('max_length', 255)
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => 33,
      ]);

    $fields['category_mapping'] = BaseFieldDefinition::create('string_long')
      ->setLabel(t('Category Mapping'))
      ->setDescription(t('JSON-Mapping für die automatische Produkt-Hub-Zuordnung.'))
      ->setDisplayOptions('form', [
        'type' => 'string_textarea',
        'weight' => 32,
      ]);

    $fields['sort_weight'] = BaseFieldDefinition::create('integer')
      ->setLabel(t('Sort Weight'))
      ->setDescription(t('Reihenfolge auf der /produkte-Seite (niedrig = zuerst).'))
      ->setDefaultValue(100)
      ->setDisplayOptions('form', [
        'type' => 'number',
        'weight' => 31,
      ]);

    // ── SUBDOMAIN & META ────────────────────────────────────────
    $subdomain_pattern = '/^[a-z0-9]([a-z0-9\-]*[a-z0-9])?$/';
    $subdomain_message = 'The subdomain must contain only lowercase letters, numbers, and hyphens, and must start and end with a letter or number.';

    $fields['subdomain'] = BaseFieldDefinition::create('string')
      ->setLabel(t('Subdomain'))
      ->setDescription(t('Subdomain prefix for this hub.'))
      ->setSetting('max_length', 255)
      ->addPropertyConstraints('value', ['Regex' => [
        'pattern' => $subdomain_pattern,
        'message' => $subdomain_message,
      ]])
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => 40,
      ]);

    $fields['robots_txt'] = BaseFieldDefinition::create('string_long')
      ->setLabel(t('Robots.txt'))
      ->setDescription(t('Hub-specific robots.txt content.'))
      ->setDisplayOptions('form', [
        'type' => 'string_textarea',
        'weight' => 41,
      ]);

    return $fields;
  }

  /**
   * {@inheritdoc}
   */
  public function preSave(EntityStorageInterface $storage): void {
    // Guard: if shopify_api_secret is empty on an existing entity, restore the
    // original value so a blank password field does not wipe the stored secret.
    if ($this->get('shopify_api_secret')->isEmpty() && isset($this->original)) {
      $this->set('shopify_api_secret', $this->original->get('shopify_api_secret')->value);
    }

    parent::preSave($storage);
    $violations = $this->validate();
    if ($violations->count() > 0) {
      throw new EntityStorageException(
        'Hub validation failed: ' . (string) $violations
      );
    }
  }

}
