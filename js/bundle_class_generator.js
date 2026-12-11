/**
 * @file
 * Bundle Class Generator behaviors.
 */

/**
 * @param {Object} Drupal  The Drupal object.
 */
((Drupal) => {
  Drupal.behaviors.bundleClassGenerator = {
    formatLoadTime(date) {
      return `Page loaded: ${date.toLocaleString()}`;
    },
    attach(context) {
      const elements = context.querySelectorAll(
        '[data-bundle_class_generator-time]:not(.bundle_class_generator-processed)',
      );

      elements.forEach((element) => {
        element.classList.add('bundle_class_generator-processed');
        element.textContent = this.formatLoadTime(new Date());
      });
    },
  };
})(Drupal);
