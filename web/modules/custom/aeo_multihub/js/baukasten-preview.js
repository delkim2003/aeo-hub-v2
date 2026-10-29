/**
 * @file
 * Live-Vorschau für Startseiten-Section-Edit-Form und Frontpage-Preview-Toggle.
 *
 * Zeigt eingegebene Texte live in der SVG-Skizze an und steuert Desktop/Handy-Toggle.
 */

(function (Drupal, once) {
  'use strict';

  Drupal.behaviors.baukastenPreview = {
    attach: function (context, settings) {
      // Einmal-Initialisierung auf dem Formular (Edit).
      const forms = once('baukasten-preview', 'form.baukasten-edit', context);
      
      forms.forEach(function (form) {
        // Alle Text-Inputs mit name^=field_section_ finden.
        const inputs = form.querySelectorAll('input[name^="field_section_"], textarea[name^="field_section_"]');
        
        inputs.forEach(function (input) {
          // Slot-Name aus Input-Name ableiten.
          const fieldName = input.getAttribute('name');
          let slotName = null;
          
          if (fieldName.includes('field_section_eyebrow')) {
            slotName = 'eyebrow';
          } else if (fieldName.includes('field_section_title')) {
            slotName = 'title';
          } else if (fieldName.includes('field_section_subtitle')) {
            slotName = 'subtitle';
          } else if (fieldName.includes('field_section_note')) {
            slotName = 'note';
          }
          
          if (!slotName) {
            return;
          }
          
          // Slot-Element finden.
          const slot = form.querySelector('[data-slot="' + slotName + '"]');
          
          if (!slot) {
            return;
          }
          
          // Update-Funktion.
          const updateSlot = function () {
            const value = input.value.trim();
            
            if (value === '') {
              slot.textContent = '(leer)';
              slot.classList.add('preview-slot--empty');
            } else {
              // Text kürzen, falls zu lang (SVG-Breite beachten).
              const maxLength = 40;
              const displayValue = value.length > maxLength 
                ? value.substring(0, maxLength) + '...' 
                : value;
              
              slot.textContent = displayValue;
              slot.classList.remove('preview-slot--empty');
            }
          };
          
          // Initial-Update.
          updateSlot();
          
          // Event-Listener.
          input.addEventListener('keyup', updateSlot);
          input.addEventListener('change', updateSlot);
          input.addEventListener('input', updateSlot);
        });
      });
    }
  };

  Drupal.behaviors.baukastenFrontPreview = {
    attach: function (context, settings) {
      // Einmal-Initialisierung für Frontpage-Preview-Panel.
      const previews = once('baukasten-frontpreview', '.baukasten-frontpreview', context);
      
      previews.forEach(function (preview) {
        const desktopBtn = preview.querySelector('[data-device="desktop"]');
        const mobileBtn = preview.querySelector('[data-device="mobile"]');
        const iframeWrapper = preview.querySelector('.baukasten-frontpreview__iframe-wrapper');
        
        if (!desktopBtn || !mobileBtn || !iframeWrapper) {
          return;
        }
        
        // Toggle-Handler.
        desktopBtn.addEventListener('click', function (e) {
          e.preventDefault();
          iframeWrapper.classList.remove('is-mobile');
          desktopBtn.classList.add('is-active');
          mobileBtn.classList.remove('is-active');
        });
        
        mobileBtn.addEventListener('click', function (e) {
          e.preventDefault();
          iframeWrapper.classList.add('is-mobile');
          mobileBtn.classList.add('is-active');
          desktopBtn.classList.remove('is-active');
        });
      });
    }
  };

})(Drupal, once);
