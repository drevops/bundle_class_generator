<?php

declare(strict_types=1);

namespace Drupal\Tests\bundle_class_generator\Unit\Fixtures;

use org\bovigo\vfs\vfsStream;
use org\bovigo\vfs\vfsStreamDirectory;
use org\bovigo\vfs\vfsStreamWrapper;

/**
 * A virtual filesystem that matches names without regard to letter case.
 *
 * An existing file keeps its name when another file is renamed over it. A
 * rename between 2 spellings of 1 file does nothing, as rename(2) specifies
 * for 2 names of the same file.
 */
final class CaseInsensitiveStream extends vfsStreamWrapper {

  /**
   * Replaces the case-sensitive virtual filesystem, keeping its files.
   *
   * Call vfsStreamWrapper::unregister() to remove it again.
   */
  public static function mount(): void {
    stream_wrapper_unregister(vfsStream::SCHEME);
    stream_wrapper_register(vfsStream::SCHEME, self::class);
  }

  /**
   * {@inheritdoc}
   */
  public function rename($path_from, $path_to): bool {
    $from = $this->spelling($this->resolvePath(vfsStream::path($path_from)));
    $to = $this->spelling($this->resolvePath(vfsStream::path($path_to)));

    return $from === $to || parent::rename(vfsStream::url($from), vfsStream::url($to));
  }

  /**
   * {@inheritdoc}
   */
  protected function getContent($path) {
    return parent::getContent($this->spelling((string) $path));
  }

  /**
   * {@inheritdoc}
   */
  protected function doUnlink($path): bool {
    return parent::doUnlink($this->spelling((string) $path));
  }

  /**
   * Spells each existing segment of a path as the filesystem stores it.
   */
  protected function spelling(string $path): string {
    $segments = explode('/', $path);
    $directory = vfsStreamWrapper::getRoot();

    foreach (array_slice($segments, 1, NULL, TRUE) as $index => $segment) {
      $children = $directory instanceof vfsStreamDirectory ? $directory->getChildren() : [];
      $directory = NULL;

      foreach ($children as $child) {
        if (strcasecmp((string) $child->getName(), $segment) === 0) {
          $segments[$index] = $child->getName();
          $directory = $child;
        }
      }
    }

    return implode('/', $segments);
  }

}
