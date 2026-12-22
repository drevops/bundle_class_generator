<?php

declare(strict_types=1);

namespace Drupal\bundle_class_generator\Registry;

/**
 * Normalizes the label text that sources read from a site or config.
 */
final class Label {

  /**
   * Cleans a label for generated PHP comments and terminal output.
   *
   * @param string $label
   *   The label as the source read it.
   *
   * @return string
   *   The label on 1 line, with each run of whitespace and control characters
   *   as 1 space, each '*' followed by '/' split by a space, and a space
   *   after each '@'.
   */
  public static function clean(string $label): string {
    $label = (string) preg_replace('/[\s\p{C}]+/u', ' ', mb_scrub($label, 'UTF-8'));

    // Drupal reads '@Name' in a class docblock as a plugin annotation, but
    // not when a space follows the '@'.
    $label = (string) preg_replace('/@(?=\S)/u', '@ ', trim($label));

    return str_replace('*/', '* /', $label);
  }

}
