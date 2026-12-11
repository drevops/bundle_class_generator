<?php

declare(strict_types=1);

namespace Drupal\bundle_class_generator;

use Drupal\Core\Config\ConfigFactoryInterface;

/**
 * Provides the sanitized text configured for the bundle_class_generator module.
 */
class BundleClassGeneratorService {

  /**
   * Constructs a new BundleClassGeneratorService instance.
   */
  public function __construct(
    /**
     * The config factory.
     */
    protected ConfigFactoryInterface $configFactory,
  ) {
  }

  /**
   * Returns the configured text with HTML tags stripped.
   *
   * @return string
   *   The 'text' value of 'bundle_class_generator.settings', sanitized, or an
   *   empty string when 'text' is not set.
   */
  public function getText(): string {
    $text = $this->configFactory->get('bundle_class_generator.settings')->get('text') ?? '';

    return static::sanitize($text);
  }

  /**
   * Sanitizes text.
   *
   * @param string $string
   *   The string to be cleaned.
   *
   * @return string
   *   The sanitized string.
   */
  public static function sanitize(string $string): string {
    return strip_tags($string);
  }

}
