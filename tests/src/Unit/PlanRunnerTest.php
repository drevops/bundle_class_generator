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
use Drupal\Tests\bundle_class_generator\Unit\Traits\PlanFixtureTrait;
use Drupal\taxonomy\TermInterface;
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

  use PlanFixtureTrait;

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
    yield 'every chain' => [[], 'No module has a bundle_class_generator.manifest.yml. Run "drush bcg:plan MODULE" to create one, or "drush bcg:export MODULE" for a module that holds bundle classes.'];
    yield 'a named module' => [['site_entity'], 'Module site_entity has no bundle_class_generator.manifest.yml.'];
  }

  /**
   * Tests a check without manifests fails instead of reporting no changes.
   *
   * @param list<string> $modules
   *   The modules to compare.
   */
  #[DataProvider('dataProviderCompareWithoutManifests')]
  public function testCompareWithoutManifests(array $modules): void {
    // Assert.
    $this->expectException(PlanException::class);
    $this->expectExceptionMessage('No module has a bundle_class_generator.manifest.yml. Run "drush bcg:plan MODULE" to create one, or "drush bcg:export MODULE" for a module that holds bundle classes.');

    // Act.
    $this->createRunner()->compare($modules);
  }

  /**
   * Data provider for testCompareWithoutManifests.
   */
  public static function dataProviderCompareWithoutManifests(): \Iterator {
    yield 'every module' => [[]];
    yield 'a named module' => [['site_entity']];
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
   * Tests drafting a layer on top of an upstream layer.
   */
  public function testDraft(): void {
    // Prepare.
    $topics = self::field('node.field_topics', 'entity_reference', ['article'], -1, TermInterface::class);
    $upstream = self::registry([self::nodeType()], [
      self::field('node.field_subtitle', 'string', ['article', 'event']),
      self::field('node.field_teaser', 'string', ['article']),
      $topics,
    ]);
    $site = self::registry([self::nodeType()], [
      self::field('node.field_subtitle', 'string', ['article', 'event']),
      self::field('node.field_teaser', 'string', ['article']),
      $topics,
      self::field('node.teaser', 'string', ['event']),
      self::field('node.topic_ids', 'string', ['event']),
      self::field('node.field_venue', 'string', ['event']),
    ]);
    $source = $this->createMock(FieldSourceInterface::class);
    // The draft reads the upstream source, then the site source, and then
    // both again to resolve the chain.
    $source->method('read')->willReturnOnConsecutiveCalls($upstream, $site, $upstream, $site);
    $runner = $this->createRunner($this->draftProject(FALSE), 'vfs://root', $source);

    // Act.
    $draft = $runner->draft('site', ['entity_types' => ['node']]);

    // Assert.
    $this->assertSame([], $draft['errors']);
    $this->assertSame('created', $draft['file']->status);
    $manifest = Yaml::decode($draft['file']->new);
    $this->assertNull($manifest['generated_at'], 'A draft precedes the first generation.');
    $plan = $manifest['plan'];
    $this->assertSame(['node' => []], $plan['entity_types']);
    $this->assertSame([], $plan['concepts'] ?? [], 'Fields the upstream layer owns get no concept.');
    $this->assertSame(['teaser' => 'TeaserField', 'topic_ids' => 'TopicIdsField'], $plan['method_names'], 'A method or ID getter the upstream layer generates is not reused.');
  }

  /**
   * Tests the problems that stop a draft.
   *
   * @param bool $site_manifest
   *   Whether the site module already has a manifest.
   * @param string $module
   *   The module to draft.
   * @param string $message
   *   The expected error.
   */
  #[DataProvider('dataProviderDraftErrors')]
  public function testDraftErrors(bool $site_manifest, string $module, string $message): void {
    // Prepare.
    $source = $this->createMock(FieldSourceInterface::class);
    $source->method('read')->willThrowException(new \RuntimeException('[TEST] Cannot read the source.'));
    $runner = $this->createRunner($this->draftProject($site_manifest), 'vfs://root', $source);

    // Assert.
    $this->expectException(PlanException::class);
    $this->expectExceptionMessage($message);

    // Act.
    $runner->draft($module, ['entity_types' => ['node']]);
  }

  /**
   * Data provider for testDraftErrors.
   */
  public static function dataProviderDraftErrors(): \Iterator {
    yield 'unknown module' => [FALSE, 'missing', 'Module missing does not exist.'];
    yield 'existing manifest' => [TRUE, 'site', 'Module site already has a bundle_class_generator.manifest.yml. Edit its plan section, or add --force to replace it with a new draft.'];
    yield 'unreadable upstream source' => [FALSE, 'site', '[TEST] Cannot read the source.'];
    yield 'unreadable source' => [FALSE, 'upstream_free', '[TEST] Cannot read the source.'];
  }

  /**
   * Tests the problems that stop an export before it reads the code.
   *
   * @param string $module
   *   The module to export.
   * @param string $message
   *   The expected error.
   */
  #[DataProvider('dataProviderExportErrors')]
  public function testExportErrors(string $module, string $message): void {
    // Prepare.
    $runner = $this->createRunner($this->draftProject(TRUE), 'vfs://root');

    // Assert.
    $this->expectException(PlanException::class);
    $this->expectExceptionMessage($message);

    // Act.
    $runner->export($module, []);
  }

  /**
   * Data provider for testExportErrors.
   */
  public static function dataProviderExportErrors(): \Iterator {
    yield 'unknown module' => ['missing', 'Module missing does not exist.'];
    yield 'existing manifest' => ['site', 'Module site already has a bundle_class_generator.manifest.yml. Edit its plan section, or add --force to rebuild it from the code.'];
  }

  /**
   * Tests a namespace outside a lower layer's module stops a draft.
   */
  public function testDraftLowerNamespaceOutsideModule(): void {
    // Prepare.
    $runner = $this->createRunner($this->draftProject(FALSE, ['namespace' => 'Drupal\site\Entity']), 'vfs://root');

    // Assert.
    $this->expectException(PlanException::class);
    $this->expectExceptionMessage('Layer upstream has "namespace" "Drupal\site\Entity", which is outside the module.');

    // Act.
    $runner->draft('site', ['entity_types' => ['node']]);
  }

  /**
   * Builds a project with an upstream layer and a site module above it.
   *
   * @param bool $site_manifest
   *   Whether the site module has a manifest too.
   * @param array<string, mixed> $upstream_settings
   *   Plan settings to add to the upstream layer.
   *
   * @return array<string, \Drupal\Core\Extension\Extension>
   *   The modules, keyed by name.
   */
  protected function draftProject(bool $site_manifest, array $upstream_settings = []): array {
    $files = [];
    $manifest = static fn(array $plan): string => Yaml::encode(['format' => 1, 'generated_at' => '2026-01-01T00:00:00Z', 'plan' => $plan, 'files' => $files, 'checksum' => ManifestRepository::checksum($files)]);
    $upstream_plan = ['scheme' => 'concept_trait', 'source' => 'site', 'entity_types' => ['node' => ['prefixes' => ['field_']]], 'concepts' => ['Subtitle' => ['scope' => 'node', 'methods' => ['Subtitle' => ['node' => 'field_subtitle']]]], 'id_getters' => ['field_topics' => 'TopicIds']];
    $site = ['site.info.yml' => ''];

    if ($site_manifest) {
      $site[Manifest::FILENAME] = $manifest(['scheme' => 'concept_trait', 'source' => 'site', 'entity_types' => ['node' => []]]);
    }

    vfsStream::setup('root', NULL, [
      'modules' => [
        'upstream' => ['upstream.info.yml' => '', Manifest::FILENAME => $manifest($upstream_settings + $upstream_plan)],
        'site' => $site,
        'upstream_free' => ['upstream_free.info.yml' => ''],
      ],
    ]);
    $extensions = [];

    foreach (['upstream' => [], 'site' => ['upstream'], 'upstream_free' => []] as $module => $requires) {
      $extensions[$module] = new TestExtension('vfs://root', 'module', 'modules/' . $module . '/' . $module . '.info.yml');
      $extensions[$module]->requires = array_fill_keys($requires, TRUE);
    }

    return $extensions;
  }

  /**
   * Creates a runner over a project, by default one without manifests.
   *
   * @param array<string, \Drupal\Core\Extension\Extension> $extensions
   *   The modules, keyed by name.
   * @param string $root
   *   The Drupal root.
   * @param \Drupal\bundle_class_generator\Registry\FieldSourceInterface|null $source
   *   The source of the active site's fields.
   */
  protected function createRunner(array $extensions = [], string $root = '/[TEST] root', ?FieldSourceInterface $source = NULL): PlanRunner {
    $module_list = $this->createMock(ModuleExtensionList::class);
    $module_list->method('getList')->willReturn($extensions);
    $module_list->method('exists')->willReturnCallback(static fn(string $module): bool => isset($extensions[$module]));
    $module_list->method('getPath')->willReturnCallback(static fn(string $module): string => $extensions[$module]->getPath());
    $registry_factory = new RegistryFactory($this->createMock(EntityTypeResolverInterface::class), $source ?? $this->createMock(FieldSourceInterface::class), $root);
    $repository = new ManifestRepository($module_list, $root, $this->createMock(TimeInterface::class));

    return new PlanRunner($module_list, $registry_factory, new PlanExporter(), new Generator(), new ConceptTraitScheme(), $repository, $root);
  }

}
