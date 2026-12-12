<?php

declare(strict_types=1);

namespace Drupal\Tests\bundle_class_generator\Unit;

use Drupal\bundle_class_generator\Generator\Generator;
use Drupal\bundle_class_generator\Manifest\Manifest;
use Drupal\bundle_class_generator\Manifest\ManifestRepository;
use Drupal\bundle_class_generator\Plan\PlanException;
use Drupal\bundle_class_generator\Plan\PlanExporter;
use Drupal\bundle_class_generator\PlanRunner;
use Drupal\bundle_class_generator\Registry\EntityTypeResolverInterface;
use Drupal\bundle_class_generator\Registry\FieldSourceInterface;
use Drupal\bundle_class_generator\Registry\RegistryFactory;
use Drupal\bundle_class_generator\Scheme\ConceptTraitScheme;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Component\Serialization\Yaml;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Tests\bundle_class_generator\Unit\Fixtures\TestExtension;
use Drupal\Tests\UnitTestCase;
use org\bovigo\vfs\vfsStream;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the plans of a project whose modules hold no manifest.
 */
#[CoversClass(PlanRunner::class)]
#[Group('bundle_class_generator')]
class PlanRunnerTest extends UnitTestCase {

  /**
   * Tests validating without manifests.
   *
   * @param list<string> $modules
   *   The modules whose chains to validate.
   * @param string $message
   *   The expected error.
   */
  #[DataProvider('dataProviderValidateWithoutManifests')]
  public function testValidateWithoutManifests(array $modules, string $message): void {
    $this->assertSame([$message], $this->createRunner()->validate($modules));
  }

  /**
   * Data provider for testValidateWithoutManifests.
   */
  public static function dataProviderValidateWithoutManifests(): \Iterator {
    yield 'every chain' => [[], 'No module has a bundle_class_generator.manifest.yml. Run "drush bcg:export MODULE" to create one.'];
    yield 'a named module' => [['site_entity'], 'Module site_entity has no bundle_class_generator.manifest.yml.'];
  }

  /**
   * Tests a check without manifests fails instead of reporting no changes.
   */
  public function testCompareWithoutManifests(): void {
    // Assert.
    $this->expectException(PlanException::class);
    $this->expectExceptionMessage('No module has a bundle_class_generator.manifest.yml. Run "drush bcg:export MODULE" to create one.');

    // Act.
    $this->createRunner()->compare();
  }

  /**
   * Tests a chain whose plan cannot be built does not stop the other chains.
   */
  public function testValidateEveryChain(): void {
    // Prepare.
    $plan = ['scheme' => 'concept_trait', 'source' => 'site', 'entity_types' => ['node' => []]];
    $files = ['src/A.php' => ['hash' => 'a', 'members' => []]];
    $manifest = static fn(array $plan, string $checksum): string => Yaml::encode(['format' => 1, 'generated_at' => '2026-01-01T00:00:00Z', 'plan' => $plan, 'files' => $files, 'checksum' => $checksum]);
    vfsStream::setup('root', NULL, [
      'modules' => [
        'upstream' => ['upstream.info.yml' => '', Manifest::FILENAME => $manifest($plan, ManifestRepository::checksum($files))],
        'site' => ['site.info.yml' => '', Manifest::FILENAME => $manifest(['scheme' => 'other'] + $plan, ManifestRepository::checksum($files))],
        'standalone' => ['standalone.info.yml' => '', Manifest::FILENAME => $manifest(['scheme' => 'other'] + $plan, '0')],
      ],
    ]);
    $extensions = [];

    foreach (['upstream' => [], 'site' => ['upstream'], 'standalone' => []] as $module => $requires) {
      $extensions[$module] = new TestExtension('vfs://root', 'module', 'modules/' . $module . '/' . $module . '.info.yml');
      $extensions[$module]->requires = array_fill_keys($requires, TRUE);
    }

    // Act.
    $errors = $this->createRunner($extensions, 'vfs://root')->validate();

    // Assert.
    $this->assertEqualsCanonicalizing([
      'The manifests name different schemes: concept_trait, other. Use 1 scheme for every layer.',
      'The plan names scheme "other". Available schemes: concept_trait.',
      'The files section of standalone/bundle_class_generator.manifest.yml does not match its checksum. Generation falls back to comparing renders, and the next run rewrites the record.',
    ], $errors);
  }

  /**
   * Creates a runner over a project, by default one without manifests.
   *
   * @param array<string, \Drupal\Core\Extension\Extension> $extensions
   *   The modules, keyed by name.
   * @param string $root
   *   The Drupal root.
   */
  protected function createRunner(array $extensions = [], string $root = '/[TEST] root'): PlanRunner {
    $module_list = $this->createMock(ModuleExtensionList::class);
    $module_list->method('getList')->willReturn($extensions);
    $registry_factory = new RegistryFactory($this->createMock(EntityTypeResolverInterface::class), $this->createMock(FieldSourceInterface::class), $root);
    $repository = new ManifestRepository($module_list, $root, $this->createMock(TimeInterface::class));

    return new PlanRunner($module_list, $registry_factory, new PlanExporter(), new Generator(), new ConceptTraitScheme(), $repository, $root);
  }

}
