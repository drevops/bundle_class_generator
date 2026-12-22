<?php

declare(strict_types=1);

namespace Drupal\bundle_class_generator\Generator;

use Symfony\Component\Filesystem\Exception\IOException;

/**
 * Keeps file access below a directory from passing through symbolic links.
 */
final class LinkGuard {

  /**
   * Refuses a path that passes through a symbolic link below a directory.
   *
   * Reading, writing or deleting through a link would reach a file outside
   * the directory.
   *
   * @param string $directory
   *   The directory. A link to the directory itself is allowed.
   * @param string $path
   *   The path relative to the directory.
   *
   * @throws \Symfony\Component\Filesystem\Exception\IOException
   *   When a directory or file on the path is a symbolic link.
   */
  public static function check(string $directory, string $path): void {
    $current = $directory;

    foreach (explode('/', $path) as $segment) {
      $current .= '/' . $segment;

      if (is_link($current)) {
        throw new IOException(sprintf('%s is a symbolic link, so nothing was written. Replace it with a real file or directory.', $current), 0, NULL, $current);
      }
    }
  }

}
