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
   *   as 1 space and each '*' followed by '/' split by a space.
   */
  public static function clean(string $label): string {
    $label = (string) preg_replace('/[\s\p{C}]+/u', ' ', mb_scrub($label, 'UTF-8'));

    return str_replace('*/', '* /', trim($label));
  }

}
