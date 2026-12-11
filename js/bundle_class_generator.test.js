/**
 * @file
 * Tests for Bundle Class Generator behaviors.
 */

describe('Drupal.behaviors.bundleClassGenerator', () => {
  beforeEach(() => {
    global.Drupal = { behaviors: {} };

    // Re-execute the IIFE in an isolated module registry so each test
    // re-registers the behavior against the fresh global.Drupal.
    jest.isolateModules(() => {
      require('./bundle_class_generator.js');
    });
  });

  afterEach(() => {
    delete global.Drupal;
  });

  describe('formatLoadTime', () => {
    it('should format a date into a load time string', () => {
      const date = new Date('2025-01-15T10:30:00');
      const result = Drupal.behaviors.bundleClassGenerator.formatLoadTime(date);
      expect(result).toMatch(/^Page loaded: /);
      expect(result).toContain('2025');
    });
  });

  describe('attach', () => {
    it('should set text content using formatLoadTime', () => {
      const mockDate = new Date('2025-06-15T12:00:00');
      jest.spyOn(global, 'Date').mockImplementation(() => mockDate);

      document.body.innerHTML = '<div data-bundle_class_generator-time></div>';
      Drupal.behaviors.bundleClassGenerator.attach(document);

      const el = document.querySelector('[data-bundle_class_generator-time]');
      expect(el.classList.contains('bundle_class_generator-processed')).toBe(
        true,
      );
      expect(el.textContent).toBe(
        Drupal.behaviors.bundleClassGenerator.formatLoadTime(mockDate),
      );

      jest.restoreAllMocks();
    });

    it('should not re-process already processed elements', () => {
      document.body.innerHTML =
        '<div data-bundle_class_generator-time class="bundle_class_generator-processed">original</div>';
      Drupal.behaviors.bundleClassGenerator.attach(document);

      const el = document.querySelector('[data-bundle_class_generator-time]');
      expect(el.textContent).toBe('original');
    });
  });
});
