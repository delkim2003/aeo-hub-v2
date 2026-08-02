(function ($, Drupal) {
  Drupal.behaviors.aeoMultihubPreviewBacklink = {
    attach(context) {
      $(once('aeo-preview-backlink', '.aeo-preview-backlink', context)).on('click', function (e) {
        e.stopPropagation();
      });
    },
  };
})(jQuery, Drupal);