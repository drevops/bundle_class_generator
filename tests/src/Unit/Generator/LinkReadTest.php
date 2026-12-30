<?php

declare(strict_types=1);

namespace Drupal\Tests\bundle_class_generator\Unit\Generator;

use Drupal\bundle_class_generator\Analysis\ClassInspector;
use Drupal\bundle_class_generator\Analysis\MigrationReport;
use Drupal\bundle_class_generator\Generator\LinkGuard;
use Drupal\bundle_class_generator\Manifest\Manifest;
use Drupal\bundle_class_generator\Manifest\ManifestRepository;
use Drupal\bundle_class_generator\Plan\PlanException;
use Drupal\bundle_class_generator\Plan\PlanExporter;
use Drupal\bundle_class_generator\Registry\ConfigDirectoryFieldSource;
use Drupal\bundle_class_generator\Registry\EntityTypeInfo;
use Drupal\bundle_class_generator\Registry\EntityTypeResolverInterface;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Entity\EntityTypeBundleInfoInterface;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\node\Entity\Node;
use Drupal\node\NodeInterface;
use Drupal\Tests\bundle_class_generator\Unit\Fixtures\TestExtension;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Tests the readers refuse symbolic links that leave what they read.
 *
 * The virtual file system has no links, so these tests use a scratch
 * directory on disk.
 */
#[CoversClass(LinkGuard::class)]
#[CoversClass(ConfigDirectoryFieldSource::class)]
#[CoversClass(ManifestRepository::class)]
#[CoversClass(MigrationReport::class)]
#[CoversClass(PlanExporter::class)]
#[Group('bundle_class_generator')]
class LinkReadTest extends UnitTestCase {

  /**
   * A scratch directory holding a Drupal root and files outside it.
   */
  protected string $scratch;

  /**
   * The real path of a module directory inside the scratch root.
   */
  protected string $module;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->scratch = $this->root . '/sites/simpletest/bcg-link-read-' . getmypid();
    $this->module = $this->scratch . '/root/modules/custom/ct';
    (new Filesystem())->remove($this->scratch);
    $this->write('root/modules/custom/ct/ct.info.yml', '');
    $this->write('outside/Target.php', "<?php\n\nnamespace Drupal\\ct\\Entity\\Node;\n\nclass Target {\n}\n");
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    (new Filesystem())->remove($this->scratch);

    parent::tearDown();
  }

  /**
   * Tests a manifest that is a link is reported instead of read.
   */
  public function testManifest(): void {
    // Prepare.
    $this->write('outside/manifest.yml', "format: 1\nplan: {  }\n");
    symlink($this->scratch . '/outside/manifest.yml', $this->module . '/' . Manifest::FILENAME);

    // Act.
    try {
      $this->repository()->read(['ct']);
      $this->fail('A linked manifest was read.');
    }
    catch (PlanException $exception) {
      // Assert.
      $this->assertSame([sprintf('%s/%s is a symbolic link, so nothing was written. Replace it with a real file or directory.', $this->module, Manifest::FILENAME)], $exception->errors);
    }
  }

  /**
   * Tests a config file that is a link is reported instead of read.
   */
  public function testConfigFile(): void {
    // Prepare.
    $this->write('outside/page.yml', "name: '[TEST] Outside'\n");
    mkdir($this->scratch . '/config');
    symlink($this->scratch . '/outside/page.yml', $this->scratch . '/config/node.type.page.yml');
    $resolver = $this->createMock(EntityTypeResolverInterface::class);
    $resolver->method('entityType')->willReturn(new EntityTypeInfo('node', 'Node', Node::class, '[TEST] item', '[TEST] type', 'node.type', NodeInterface::class));

    // Assert.
    $this->expectException(\RuntimeException::class);
    $this->expectExceptionMessage('config/node.type.page.yml is a symbolic link.');

    // Act.
    (new ConfigDirectoryFieldSource($this->scratch . '/config', $resolver))->read(['node']);
  }

  /**
   * Tests exporting a module that holds a link is refused.
   *
   * @param string $target
   *   The target of the link, relative to the scratch directory.
   * @param string $link
   *   The link, relative to the module directory.
   */
  #[DataProvider('dataProviderExport')]
  public function testExport(string $target, string $link): void {
    // Prepare.
    (new Filesystem())->mkdir(dirname($this->module . '/' . $link));
    symlink($this->scratch . '/' . $target, $this->module . '/' . $link);

    // Assert.
    $this->expectException(IOException::class);
    $this->expectExceptionMessage($this->module . '/' . $link . ' is a symbolic link');

    // Act.
    (new PlanExporter())->layer('ct', $this->module, []);
  }

  /**
   * Data provider for testExport.
   */
  public static function dataProviderExport(): \Iterator {
    yield 'linked file' => ['outside/Target.php', 'src/Entity/Node/Target.php'];
    yield 'linked file that is not PHP' => ['outside/Target.php', 'src/Entity/Node/Target.txt'];
    yield 'linked directory above the scanned one' => ['outside', 'src'];
    yield 'linked directory that is scanned' => ['outside', 'src/Entity'];
  }

  /**
   * Tests the migration report refuses a recorded path through a link.
   */
  public function testGeneratedClasses(): void {
    // Prepare.
    mkdir($this->module . '/src');
    symlink($this->scratch . '/outside', $this->module . '/src/Linked');
    $files = ['src/Linked/Target.php' => ['hash' => 'x', 'members' => []]];
    $repository = $this->repository();
    $this->write('root/modules/custom/ct/' . Manifest::FILENAME, $repository->encode(new Manifest('ct', $this->module, [], $files)));

    // Assert.
    $this->expectException(IOException::class);
    $this->expectExceptionMessage($this->module . '/src/Linked is a symbolic link');

    // Act.
    $this->report($repository)->build('ct', [], []);
  }

  /**
   * Tests which links the search for call sites follows.
   */
  public function testSourceFiles(): void {
    // Prepare.
    $this->write('root/modules/custom/ct/ct.module', '');
    $this->write('root/modules/custom/ct/src/Own.php', '');
    $this->write('root/modules/custom/ct/node_modules/skipped.php', '');
    $this->write('root/modules/custom/ct/notes.txt', '');
    symlink($this->scratch . '/outside', $this->module . '/src/linked');
    symlink($this->scratch . '/outside/Target.php', $this->module . '/linked.inc');
    symlink($this->module, $this->module . '/src/parent');
    symlink($this->scratch . '/missing', $this->module . '/broken.php');

    // An extension that is linked as a whole.
    $this->write('projects/whole/whole.info.yml', '');
    $this->write('projects/whole/src/Whole.php', '');
    symlink($this->scratch . '/projects/whole', $this->scratch . '/root/modules/custom/whole');

    // An extension whose entries are linked 1 by 1.
    $this->write('projects/parts/parts.info.yml', '');
    $this->write('projects/parts/parts.module', '');
    $this->write('projects/parts/src/Part.php', '');
    mkdir($this->scratch . '/root/modules/custom/parts');

    foreach (['parts.info.yml', 'parts.module', 'src'] as $name) {
      symlink($this->scratch . '/projects/parts/' . $name, $this->scratch . '/root/modules/custom/parts/' . $name);
    }

    // A linked info file whose target is no info file of the same name.
    $this->write('outside/notes.txt', '');
    $this->write('root/modules/custom/renamed/renamed.info.yml', '');
    $this->write('root/modules/custom/renamed/renamed.module', '');
    symlink($this->scratch . '/outside/notes.txt', $this->scratch . '/root/modules/custom/renamed/0.info.yml');
    symlink($this->scratch . '/outside/Target.php', $this->scratch . '/root/modules/custom/renamed/target.php');

    // A directory outside an extension that holds no extension.
    symlink($this->scratch . '/outside', $this->scratch . '/root/modules/custom/other');

    // Act.
    $sources = (new \ReflectionMethod(MigrationReport::class, 'sourceFiles'))->invoke($this->report($this->repository()));

    // Assert.
    $directory = $this->scratch . '/root/modules/custom/';
    $this->assertSame([
      'ct/ct.module',
      'ct/src/Own.php',
      'parts/parts.module',
      'parts/src/Part.php',
      'renamed/renamed.module',
      'whole/src/Whole.php',
    ], array_map(static fn(int|string $path): string => substr((string) $path, strlen($directory)), array_keys($sources)));
  }

  /**
   * Writes a file below the scratch directory.
   */
  protected function write(string $path, string $content): void {
    (new Filesystem())->dumpFile($this->scratch . '/' . $path, $content);
  }

  /**
   * Creates a repository over the module in the scratch root.
   */
  protected function repository(): ManifestRepository {
    $list = $this->createMock(ModuleExtensionList::class);
    $list->method('getList')->willReturn(['ct' => new TestExtension($this->scratch . '/root', 'module', 'modules/custom/ct/ct.info.yml')]);

    return new ManifestRepository($list, $this->scratch . '/root', $this->createMock(TimeInterface::class));
  }

  /**
   * Creates a migration report over the scratch root.
   */
  protected function report(ManifestRepository $repository): MigrationReport {
    $resolver = $this->createMock(EntityTypeResolverInterface::class);
    $inspector = new ClassInspector($this->createMock(EntityTypeBundleInfoInterface::class), $this->scratch . '/root', $resolver);

    return new MigrationReport($inspector, $repository, $this->scratch . '/root', $resolver);
  }

}
