<?php

declare(strict_types=1);

namespace Drupal\Tests\bundle_class_generator\Unit;

use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the fixture modules of the skill evals.
 */
#[CoversNothing]
#[Group('bundle_class_generator')]
class SkillFixturesTest extends UnitTestCase {

  /**
   * Tests no fixture module has an info file that Drupal.org can detect.
   *
   * Drupal.org publishes a package for each info file in the repository.
   */
  public function testInfoFileNames(): void {
    // Act.
    $info_files = ['.info.yml' => [], '.info.yml.txt' => []];

    foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__, 3) . '/skills', \FilesystemIterator::SKIP_DOTS)) as $file) {
      foreach (array_keys($info_files) as $suffix) {
        if ($file instanceof \SplFileInfo && str_ends_with($file->getFilename(), $suffix)) {
          $info_files[$suffix][] = $file->getPathname();
        }
      }
    }

    // Assert.
    $this->assertSame([], $info_files['.info.yml']);
    $this->assertNotSame([], $info_files['.info.yml.txt']);
  }

}
