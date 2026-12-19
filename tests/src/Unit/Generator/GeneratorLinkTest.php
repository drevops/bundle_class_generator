<?php

declare(strict_types=1);

namespace Drupal\Tests\bundle_class_generator\Unit\Generator;

use Drupal\bundle_class_generator\Generator\FileResult;
use Drupal\bundle_class_generator\Generator\Generator;
use Drupal\bundle_class_generator\Scheme\GeneratedFile;
use Drupal\bundle_class_generator\Scheme\HierarchySchemeInterface;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Tests the generator refuses paths through symbolic links.
 *
 * The virtual file system of the other generator tests has no links, so
 * these tests use a scratch directory on disk.
 */
#[CoversClass(Generator::class)]
#[Group('bundle_class_generator')]
class GeneratorLinkTest extends UnitTestCase {

  /**
   * A scratch directory holding the module, the outside files and templates.
   */
  protected string $scratch;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->scratch = $this->root . '/sites/simpletest/bcg-links-' . getmypid();
    (new Filesystem())->remove($this->scratch);
    mkdir($this->scratch . '/templates/stub', 0777, TRUE);
    mkdir($this->scratch . '/module/src', 0777, TRUE);
    mkdir($this->scratch . '/outside', 0777, TRUE);
    file_put_contents($this->scratch . '/templates/stub/file.twig', '{{ value }}');
    file_put_contents($this->scratch . '/outside/Target.php', 'outside');
    symlink($this->scratch . '/outside', $this->scratch . '/module/src/Linked');
    symlink($this->scratch . '/outside/Target.php', $this->scratch . '/module/src/LinkedFile.php');
    symlink($this->scratch . '/module', $this->scratch . '/module-link');
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    (new Filesystem())->remove($this->scratch);

    parent::tearDown();
  }

  /**
   * Tests a generated or retired path through a link is refused.
   *
   * @param list<string> $paths
   *   The paths of the generated files.
   * @param array<string, array{hash: string, members: array<string, string>}> $records
   *   The recorded files of the module, keyed by path.
   * @param string $link
   *   The link the error names, relative to the module directory.
   */
  #[DataProvider('dataProviderCompareThroughLink')]
  public function testCompareThroughLink(array $paths, array $records, string $link): void {
    $generator = new Generator($this->scratch . '/templates');
    $files = array_map(static fn(string $path): GeneratedFile => new GeneratedFile('ct', $path, 'file.twig', ['value' => 'generated']), $paths);

    try {
      $generator->compare(self::scheme(), $files, ['ct' => $this->scratch . '/module'], NULL, ['ct' => $records]);
      $this->fail('A path through a symbolic link was not refused.');
    }
    catch (IOException $exception) {
      $this->assertSame(sprintf('%s/module/%s is a symbolic link, so nothing was written. Replace it with a real file or directory.', $this->scratch, $link), $exception->getMessage());
    }

    $this->assertSame('outside', file_get_contents($this->scratch . '/outside/Target.php'));
  }

  /**
   * Data provider for testCompareThroughLink.
   */
  public static function dataProviderCompareThroughLink(): \Iterator {
    $record = ['hash' => 'x', 'members' => []];

    yield 'generated file in a linked directory' => [['src/Linked/Target.php'], [], 'src/Linked'];
    yield 'generated file that is a link' => [['src/LinkedFile.php'], [], 'src/LinkedFile.php'];
    yield 'retired file in a linked directory' => [[], ['src/Linked/Target.php' => $record], 'src/Linked'];
    yield 'retired file that is a link' => [[], ['src/LinkedFile.php' => $record], 'src/LinkedFile.php'];
  }

  /**
   * Tests a link that replaces a directory after the comparison is refused.
   *
   * @param list<string> $paths
   *   The paths of the generated files, relative to the module directory.
   * @param list<string> $statuses
   *   The statuses the comparison gives the results.
   */
  #[DataProvider('dataProviderApplyThroughLink')]
  public function testApplyThroughLink(array $paths, array $statuses): void {
    $generator = new Generator($this->scratch . '/templates');
    mkdir($this->scratch . '/module/src/Swapped', 0777, TRUE);

    // The record matches the content, so the merge treats the file as
    // unedited generated code.
    file_put_contents($this->scratch . '/module/src/Swapped/Target.php', 'outside');
    $records = ['ct' => ['src/Swapped/Target.php' => $generator->record('outside')]];

    $files = array_map(static fn(string $path): GeneratedFile => new GeneratedFile('ct', $path, 'file.twig', ['value' => 'generated']), $paths);
    $results = $generator->compare(self::scheme(), $files, ['ct' => $this->scratch . '/module'], NULL, $records);
    $this->assertSame($statuses, array_map(static fn(FileResult $result): string => $result->status, $results));

    (new Filesystem())->remove($this->scratch . '/module/src/Swapped');
    symlink($this->scratch . '/outside', $this->scratch . '/module/src/Swapped');

    try {
      $generator->apply($results);
      $this->fail('A path through a symbolic link was not refused.');
    }
    catch (IOException $exception) {
      $this->assertSame(sprintf('%s/module/src/Swapped is a symbolic link, so nothing was written. Replace it with a real file or directory.', $this->scratch), $exception->getMessage());
    }

    $this->assertSame('outside', file_get_contents($this->scratch . '/outside/Target.php'));
    $this->assertFileDoesNotExist($this->scratch . '/outside/New.php');
  }

  /**
   * Data provider for testApplyThroughLink.
   */
  public static function dataProviderApplyThroughLink(): \Iterator {
    yield 'created file' => [['src/Swapped/New.php', 'src/Swapped/Target.php'], [FileResult::CREATED, FileResult::UPDATED]];
    yield 'updated file' => [['src/Swapped/Target.php'], [FileResult::UPDATED]];
    yield 'deleted file' => [[], [FileResult::DELETED]];
  }

  /**
   * Tests a module directory that is itself a link is written to.
   */
  public function testCompareInLinkedModule(): void {
    $generator = new Generator($this->scratch . '/templates');
    $files = [new GeneratedFile('ct', 'src/Page.php', 'file.twig', ['value' => 'generated'])];

    $results = $generator->compare(self::scheme(), $files, ['ct' => $this->scratch . '/module-link']);
    $generator->apply($results);

    $this->assertSame(FileResult::CREATED, $results[0]->status);
    $this->assertSame('generated', file_get_contents($this->scratch . '/module/src/Page.php'));
  }

  /**
   * Gets a scheme whose templates live in the 'stub' directory.
   */
  protected static function scheme(): HierarchySchemeInterface {
    return new class() implements HierarchySchemeInterface {

      /**
       * {@inheritdoc}
       */
      public function id(): string {
        return 'stub';
      }

      /**
       * {@inheritdoc}
       */
      public function description(): string {
        return '[TEST] Stub scheme.';
      }

      /**
       * {@inheritdoc}
       */
      public function templateDirectory(): string {
        return 'stub';
      }

      /**
       * {@inheritdoc}
       */
      public function files(array $layers): array {
        return [];
      }

    };
  }

}
