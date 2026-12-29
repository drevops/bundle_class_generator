<?php

declare(strict_types=1);

namespace Drupal\Tests\bundle_class_generator\Unit\Generator;

use Drupal\bundle_class_generator\Generator\FileResult;
use Drupal\bundle_class_generator\Generator\Generator;
use Drupal\bundle_class_generator\Merge\MergePolicy;
use Drupal\bundle_class_generator\Scheme\ConceptTraitScheme;
use Drupal\bundle_class_generator\Scheme\GeneratedFile;
use Drupal\Tests\bundle_class_generator\Unit\Fixtures\CaseInsensitiveStream;
use Drupal\Tests\UnitTestCase;
use org\bovigo\vfs\vfsStream;
use org\bovigo\vfs\vfsStreamWrapper;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Tests generated files whose names change only in letter case.
 *
 * The virtual filesystems behave the same on every platform. The real disk is
 * case-insensitive or case-sensitive, depending on the platform.
 */
#[CoversClass(Generator::class)]
#[CoversClass(FileResult::class)]
#[Group('bundle_class_generator')]
class GeneratorCaseTest extends UnitTestCase {

  /**
   * A virtual filesystem where 2 letter cases of a name are 2 files.
   */
  protected const string SENSITIVE = 'sensitive';

  /**
   * A virtual filesystem where 2 letter cases of a name are 1 file.
   */
  protected const string INSENSITIVE = 'insensitive';

  /**
   * The filesystem of the platform the test runs on.
   */
  protected const string DISK = 'disk';

  /**
   * The directory holding the module and the templates.
   */
  protected string $scratch;

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    if ($this->scratch === vfsStream::url('root')) {
      vfsStreamWrapper::unregister();
    }
    else {
      (new Filesystem())->remove($this->scratch);
    }

    parent::tearDown();
  }

  /**
   * Tests a rename leaves 1 file under the new name on every filesystem.
   *
   * @param string $filesystem
   *   The filesystem.
   * @param list<string>|null $statuses
   *   The expected results, or NULL when they depend on the platform.
   */
  #[DataProvider('dataProviderRename')]
  public function testRename(string $filesystem, ?array $statuses): void {
    $old = self::page('Story', ['getA' => 'a']);
    $new = self::page('STORY', ['getA' => 'a']);
    $generator = $this->createGenerator($filesystem, ['src/Story.php' => $old, 'src/Gone.php' => $old, 'src/Hand.php' => $old]);
    $records = ['src/Story.php' => $generator->record($old), 'src/Gone.php' => $generator->record($old)];

    $results = $this->compare($generator, 'src/STORY.php', $new, $records);

    $this->assertSame(['Gone.php', 'Hand.php', 'Story.php'], $this->names('src'), 'A comparison changes nothing.');

    if ($statuses !== NULL) {
      $this->assertSame($statuses, self::statuses($results));
    }

    $generator->apply($results);

    $this->assertSame(['Hand.php', 'STORY.php'], $this->names('src'));
    $this->assertSame($new, file_get_contents($this->scratch . '/ct/src/STORY.php'));
    $this->assertSame($generator->record($new), $results[0]->record);

    $again = $this->compare($generator, 'src/STORY.php', $new, ['src/STORY.php' => $generator->record($new)]);
    $this->assertSame(['src/STORY.php:unchanged'], self::statuses($again));
  }

  /**
   * Data provider for testRename.
   */
  public static function dataProviderRename(): \Iterator {
    yield 'case-sensitive' => [self::SENSITIVE, ['src/STORY.php:created', 'src/Story.php:deleted', 'src/Gone.php:deleted']];
    yield 'case-insensitive' => [self::INSENSITIVE, ['src/STORY.php:updated', 'src/Gone.php:deleted']];
    yield 'real disk' => [self::DISK, NULL];
  }

  /**
   * Tests the merge policies apply to the members of a renamed file.
   *
   * @param array<string, string> $methods
   *   The methods of the file on disk.
   * @param \Drupal\bundle_class_generator\Merge\MergePolicy $policy
   *   The policy.
   * @param array<string, string> $expected
   *   The methods of the renamed file.
   * @param list<string> $recorded
   *   The recorded methods.
   */
  #[DataProvider('dataProviderRenamePolicies')]
  public function testRenamePolicies(array $methods, MergePolicy $policy, array $expected, array $recorded): void {
    $generator = $this->createGenerator(self::INSENSITIVE, ['src/Story.php' => self::page('Story', $methods)]);
    $records = ['src/Story.php' => $generator->record(self::page('Story', ['getA' => 'a', 'getB' => 'b']))];

    $results = $this->compare($generator, 'src/STORY.php', self::page('STORY', ['getA' => 'a']), $records, $policy);
    $generator->apply($results);

    $this->assertSame(['src/STORY.php:updated'], self::statuses($results));
    $this->assertSame([], $results[0]->failures);
    $this->assertSame(['STORY.php'], $this->names('src'));
    $this->assertSame(self::page('STORY', $expected), file_get_contents($this->scratch . '/ct/src/STORY.php'));
    $this->assertSame(['declaration', ...$recorded], array_keys($results[0]->record['members'] ?? []));
  }

  /**
   * Data provider for testRenamePolicies.
   */
  public static function dataProviderRenamePolicies(): \Iterator {
    $unedited = ['getA' => 'a', 'getB' => 'b'];
    $edited = ['getA' => 'edited', 'getB' => 'edited', 'getCustom' => 'custom'];

    yield 'unedited' => [$unedited, new MergePolicy(), ['getA' => 'a'], ['method getA']];
    yield 'unedited, obsolete kept' => [$unedited, new MergePolicy(obsolete: MergePolicy::KEEP), $unedited, ['method getA', 'method getB']];
    yield 'edited, kept' => [$edited, new MergePolicy(), $edited, ['method getA', 'method getB']];
    yield 'edited, overwritten' => [$edited, new MergePolicy(MergePolicy::OVERWRITE), ['getA' => 'a', 'getCustom' => 'custom'], ['method getA']];
  }

  /**
   * Tests the 'fail' policy names the edited member under the new path.
   */
  public function testRenameFails(): void {
    $generator = $this->createGenerator(self::INSENSITIVE, ['src/Story.php' => self::page('Story', ['getA' => 'edited'])]);
    $records = ['src/Story.php' => $generator->record(self::page('Story', ['getA' => 'a']))];

    $results = $this->compare($generator, 'src/STORY.php', self::page('STORY', ['getA' => 'a']), $records, new MergePolicy(MergePolicy::FAIL));

    $this->assertCount(1, $results);
    $this->assertSame('src/STORY.php', $results[0]->path);
    $this->assertSame(['method getA is modified'], $results[0]->failures);
  }

  /**
   * Tests an edited file stays beside the new one when both names can exist.
   */
  public function testRenameEditedCaseSensitive(): void {
    $edited = self::page('Story', ['getA' => 'edited']);
    $generator = $this->createGenerator(self::SENSITIVE, ['src/Story.php' => $edited]);
    $records = ['src/Story.php' => $generator->record(self::page('Story', ['getA' => 'a']))];

    $results = $this->compare($generator, 'src/STORY.php', self::page('STORY', ['getA' => 'a']), $records);
    $generator->apply($results);

    $this->assertSame(['src/STORY.php:created', 'src/Story.php:unchanged'], self::statuses($results));
    $this->assertSame(['STORY.php', 'Story.php'], $this->names('src'));
    $this->assertSame($edited, file_get_contents($this->scratch . '/ct/src/Story.php'));
  }

  /**
   * Tests a file whose content is kept as a whole still gets the new name.
   */
  public function testRenameKeepsContent(): void {
    $edited = self::page('Story', ['getA' => 'a']) . "\nfunction custom() {}\n";
    $generator = $this->createGenerator(self::INSENSITIVE, ['src/Story.php' => $edited]);
    $records = ['src/Story.php' => $generator->record(self::page('Story', ['getA' => 'a']))];

    $results = $this->compare($generator, 'src/STORY.php', self::page('STORY', ['getA' => 'a']), $records);
    $diff = $generator->diff($results[0]);
    $generator->apply($results);

    $this->assertSame(['src/STORY.php:updated'], self::statuses($results));
    $this->assertStringStartsWith("--- a/ct/src/Story.php\n+++ b/ct/src/STORY.php\n", $diff);
    $this->assertSame(['STORY.php'], $this->names('src'));
    $this->assertSame($edited, file_get_contents($this->scratch . '/ct/src/STORY.php'));
  }

  /**
   * Tests paths whose spelling differs between the plan, record and disk.
   *
   * @param string $disk
   *   The path on disk.
   * @param string $recorded
   *   The recorded path.
   * @param string $produced
   *   The path the plan produces.
   * @param string $directory
   *   The directory to list.
   * @param list<string> $expected
   *   The names in the directory after the run.
   */
  #[DataProvider('dataProviderSpellings')]
  public function testSpellings(string $disk, string $recorded, string $produced, string $directory, array $expected): void {
    $old = self::page('Story', ['getA' => 'a']);
    $new = self::page('STORY', ['getA' => 'a']);
    $generator = $this->createGenerator(self::INSENSITIVE, [$disk => $old]);

    $results = $this->compare($generator, $produced, $new, [$recorded => $generator->record($old)]);
    $generator->apply($results);

    $this->assertSame([$produced . ':updated'], self::statuses($results));
    $this->assertSame($expected, $this->names($directory));
    $this->assertSame($new, file_get_contents($this->scratch . '/ct/' . $produced));
  }

  /**
   * Data provider for testSpellings.
   */
  public static function dataProviderSpellings(): \Iterator {
    yield 'recorded under the new name' => ['src/Story.php', 'src/STORY.php', 'src/STORY.php', 'src', ['STORY.php']];
    yield 'renamed by hand before the run' => ['src/STORY.php', 'src/Story.php', 'src/STORY.php', 'src', ['STORY.php']];
    yield 'directory in another letter case' => ['src/Entity/Story.php', 'src/Entity/Story.php', 'src/entity/Story.php', 'src/Entity', ['Story.php']];
  }

  /**
   * Tests a recorded alias of a produced file does not retire that file.
   *
   * The long s has no lowercase form of its own, but a case-insensitive
   * filesystem matches it with the letter s.
   */
  #[DataProvider('dataProviderAlias')]
  public function testAlias(string $filesystem): void {
    // Prepare.
    $render = self::page('News', ['getA' => 'a']);
    $edited = self::page('News', ['getA' => 'a', 'getCustom' => 'custom']);
    $generator = $this->createGenerator($filesystem, ['src/News.php' => $edited, 'src/Gone.php' => $render]);
    $records = ["src/New\u{017F}.php" => $generator->record($edited), 'src/Gone.php' => $generator->record($render)];

    // Act.
    $results = $this->compare($generator, 'src/News.php', $render, $records);
    $generator->apply($results);

    // Assert.
    $this->assertSame(['src/News.php:unchanged', 'src/Gone.php:deleted'], self::statuses($results));
    $this->assertSame(['News.php'], $this->names('src'));
    $this->assertSame($edited, file_get_contents($this->scratch . '/ct/src/News.php'));
  }

  /**
   * Data provider for testAlias.
   */
  public static function dataProviderAlias(): \Iterator {
    yield 'case-sensitive' => [self::SENSITIVE];
    yield 'case-insensitive' => [self::INSENSITIVE];
    yield 'real disk' => [self::DISK];
  }

  /**
   * Tests a file edited after the comparison is neither renamed nor written.
   */
  #[DataProvider('dataProviderRenameChanged')]
  public function testRenameChanged(string $filesystem): void {
    $old = self::page('Story', ['getA' => 'a']);
    $generator = $this->createGenerator($filesystem, ['src/Story.php' => $old]);
    $results = $this->compare($generator, 'src/STORY.php', self::page('STORY', ['getA' => 'a']), ['src/Story.php' => $generator->record($old)]);
    file_put_contents($this->scratch . '/ct/src/Story.php', 'edited since');
    $message = '';

    try {
      $generator->apply($results);
    }
    catch (IOException $exception) {
      $message = $exception->getMessage();
    }

    $this->assertStringContainsString('changed after it was compared, so nothing was written.', $message);
    $this->assertSame(['Story.php'], $this->names('src'));
    $this->assertSame('edited since', file_get_contents($this->scratch . '/ct/src/Story.php'));
  }

  /**
   * Data provider for testRenameChanged.
   */
  public static function dataProviderRenameChanged(): \Iterator {
    yield 'case-sensitive' => [self::SENSITIVE];
    yield 'case-insensitive' => [self::INSENSITIVE];
    yield 'real disk' => [self::DISK];
  }

  /**
   * Tests a link that replaces the file after the comparison is refused.
   */
  public function testRenameThroughLink(): void {
    $old = self::page('Story', ['getA' => 'a']);
    $generator = $this->createGenerator(self::DISK, ['src/Story.php' => $old]);
    $results = $this->compare($generator, 'src/STORY.php', self::page('STORY', ['getA' => 'a']), ['src/Story.php' => $generator->record($old)]);
    file_put_contents($this->scratch . '/Outside.php', $old);
    unlink($this->scratch . '/ct/src/Story.php');
    symlink($this->scratch . '/Outside.php', $this->scratch . '/ct/src/Story.php');
    $message = '';

    try {
      $generator->apply($results);
    }
    catch (IOException $exception) {
      $message = $exception->getMessage();
    }

    $this->assertStringContainsString('is a symbolic link, so nothing was written.', $message);
    $this->assertSame(['Story.php'], $this->names('src'));
    $this->assertSame($old, file_get_contents($this->scratch . '/Outside.php'));
  }

  /**
   * Tests a file keeps its content when it can't get its new name.
   *
   * @param non-empty-list<string> $refused
   *   The names no file can be renamed to.
   * @param string $expected
   *   The pattern of the name the file is left with.
   */
  #[DataProvider('dataProviderRenameRefused')]
  public function testRenameRefused(array $refused, string $expected): void {
    $old = self::page('Story', ['getA' => 'edited']);
    $filesystem = new class($refused) extends Filesystem {

      /**
       * @param list<string> $refused
       *   The names no file can be renamed to.
       */
      public function __construct(protected array $refused) {}

      /**
       * {@inheritdoc}
       */
      public function rename(string $origin, string $target, bool $overwrite = FALSE): void {
        if (in_array(basename($target), $this->refused, TRUE)) {
          throw new IOException(sprintf('Cannot rename "%s" to "%s".', $origin, $target));
        }

        parent::rename($origin, $target, $overwrite);
      }

    };
    $generator = $this->createGenerator(self::INSENSITIVE, ['src/Story.php' => $old], $filesystem);
    $results = $this->compare($generator, 'src/STORY.php', self::page('STORY', ['getA' => 'a']), ['src/Story.php' => $generator->record($old)]);
    $message = '';

    try {
      $generator->apply($results);
    }
    catch (IOException $exception) {
      $message = $exception->getMessage();
    }

    $names = $this->names('src');
    $this->assertCount(1, $names);
    $this->assertMatchesRegularExpression($expected, $names[0]);
    $this->assertSame($old, file_get_contents($this->scratch . '/ct/src/' . $names[0]));
    $this->assertStringContainsString(sprintf('to "%s/ct/src/%s"', $this->scratch, $refused[array_key_last($refused)]), $message);
    $this->assertStringContainsString('Cannot rename "' . $this->scratch . '/ct/src/STORY.php', $message);
  }

  /**
   * Data provider for testRenameRefused.
   */
  public static function dataProviderRenameRefused(): \Iterator {
    yield 'gets its old name back' => [['STORY.php'], '/^Story\.php$/'];
    yield 'stays under the temporary name in the message' => [['STORY.php', 'Story.php'], '/^STORY\.php.+$/'];
  }

  /**
   * Creates a generator and a module with files on a filesystem.
   *
   * @param string $filesystem
   *   The filesystem.
   * @param array<string, string> $files
   *   The content of each file, keyed by path relative to the module.
   * @param \Symfony\Component\Filesystem\Filesystem $writer
   *   The service the generator changes files with.
   */
  protected function createGenerator(string $filesystem, array $files, Filesystem $writer = new Filesystem()): Generator {
    if ($filesystem === self::DISK) {
      $this->scratch = $this->root . '/sites/simpletest/bcg-case-' . getmypid();
      (new Filesystem())->remove($this->scratch);
    }
    else {
      vfsStream::setup('root');
      $this->scratch = vfsStream::url('root');
    }

    if ($filesystem === self::INSENSITIVE) {
      CaseInsensitiveStream::mount();
    }

    mkdir($this->scratch . '/templates/' . ConceptTraitScheme::ID, 0777, TRUE);
    file_put_contents($this->scratch . '/templates/' . ConceptTraitScheme::ID . '/file.twig', '{{ value }}');

    foreach ($files as $path => $content) {
      $directory = dirname($this->scratch . '/ct/' . $path);

      if (!is_dir($directory)) {
        mkdir($directory, 0777, TRUE);
      }

      file_put_contents($this->scratch . '/ct/' . $path, $content);
    }

    return new Generator($this->scratch . '/templates', $writer);
  }

  /**
   * Compares 1 rendered file and the recorded files with the module.
   *
   * @param \Drupal\bundle_class_generator\Generator\Generator $generator
   *   The generator.
   * @param string $path
   *   The path of the rendered file.
   * @param string $render
   *   The render.
   * @param array<string, array{hash: string, members: array<string, string>}> $records
   *   The recorded files.
   * @param \Drupal\bundle_class_generator\Merge\MergePolicy $policy
   *   The policy.
   *
   * @return list<\Drupal\bundle_class_generator\Generator\FileResult>
   *   The results.
   */
  protected function compare(Generator $generator, string $path, string $render, array $records, MergePolicy $policy = new MergePolicy()): array {
    return $generator->compare(new ConceptTraitScheme(), [new GeneratedFile('ct', $path, 'file.twig', ['value' => $render])], ['ct' => $this->scratch . '/ct'], NULL, ['ct' => $records], $policy);
  }

  /**
   * Lists the names in a directory of the module as the filesystem has them.
   *
   * @return list<string>
   *   The sorted names.
   */
  protected function names(string $directory): array {
    $names = array_values(array_diff(scandir($this->scratch . '/ct/' . $directory) ?: [], ['.', '..']));
    sort($names);

    return $names;
  }

  /**
   * Summarizes results as 'path:status'.
   *
   * @param list<\Drupal\bundle_class_generator\Generator\FileResult> $results
   *   The results.
   *
   * @return list<string>
   *   The summaries.
   */
  protected static function statuses(array $results): array {
    return array_map(static fn(FileResult $result): string => $result->path . ':' . $result->status, $results);
  }

  /**
   * Builds a class with methods returning strings.
   *
   * @param string $class
   *   The class name.
   * @param array<string, string> $methods
   *   The value each method returns, keyed by method name.
   */
  protected static function page(string $class, array $methods): string {
    $code = sprintf("<?php\n\nnamespace Drupal\\x;\n\nclass %s {\n", $class);

    foreach ($methods as $name => $value) {
      $code .= sprintf("\n  public function %s(): string {\n    return '%s';\n  }\n", $name, $value);
    }

    return $code . "\n}\n";
  }

}
