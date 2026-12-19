<?php

declare(strict_types=1);

namespace Drupal\Tests\bundle_class_generator\Unit\Plan;

use Drupal\bcg_fixture_legacy\Entity\Node\LegacyFormatTrait;
use Drupal\bcg_fixture_upstream\Entity\Node\SubtitleFieldTrait;
use Drupal\bcg_fixture_upstream\Entity\Node\TagsFieldTrait;
use Drupal\bundle_class_generator\Plan\Layer;
use Drupal\bundle_class_generator\Plan\PlanException;
use Drupal\bundle_class_generator\Plan\PlanExporter;
use Drupal\bundle_class_generator\Plan\PlanLoader;
use Drupal\Tests\bundle_class_generator\Unit\Fixtures\Export\Node\Article;
use Drupal\Tests\bundle_class_generator\Unit\Fixtures\Export\Node\Event;
use Drupal\Tests\bundle_class_generator\Unit\Fixtures\Export\Node\Meeting;
use Drupal\Tests\bundle_class_generator\Unit\Fixtures\Export\Node\Note;
use Drupal\Tests\bundle_class_generator\Unit\Fixtures\Export\Node\Report;
use Drupal\Tests\bundle_class_generator\Unit\Fixtures\ExportAccessorsTrait;
use Drupal\Tests\bundle_class_generator\Unit\Fixtures\FixtureRoot;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests rebuilding a plan from the code modules already contain.
 */
#[CoversClass(PlanExporter::class)]
#[Group('bundle_class_generator')]
class PlanExporterTest extends UnitTestCase {

  /**
   * Tests exporting the fixture layers.
   */
  public function testExportFixtures(): void {
    // Prepare.
    FixtureRoot::register();
    $exporter = new PlanExporter();
    $upstream_settings = ['namespace' => 'Drupal\bcg_fixture_upstream\Entity', 'entity_types' => ['node', 'media'], 'exclude' => ['field_fx_meta_*'], 'manual' => ['Tags', 'Missing']];

    // Act.
    $upstream = $exporter->layer('bcg_fixture_upstream', FixtureRoot::modulePath('bcg_fixture_upstream'), $upstream_settings);
    $site = $exporter->layer('bcg_fixture_site', FixtureRoot::modulePath('bcg_fixture_site'), []);
    $plan = (new PlanLoader())->fromArray(['layers' => [$upstream, $site]]);

    // Assert.
    $this->assertSame([
      'scheme' => 'concept_trait',
      'layers' => [
        [
          'module' => 'bcg_fixture_upstream',
          'source' => 'site',
          'registration' => 'attribute',
          'entity_types' => ['node' => ['prefixes' => ['field_fx_']], 'media' => []],
          'bundle_prefixes' => ['fx_'],
          'concepts' => [
            'Subtitle' => ['scope' => 'shared', 'methods' => ['Subtitle' => ['node' => 'field_fx_subtitle']]],
            'Tags' => ['scope' => 'node', 'description' => 'tagging', 'methods' => ['Tags' => ['node' => 'field_fx_tags']]],
          ],
          'manual' => ['Tags'],
          'method_names' => ['field_fx_title_text' => 'Headline'],
          'bundles' => ['node.fx_home' => ['class' => 'LandingPage']],
          'exclude' => ['field_fx_meta_*'],
        ],
        [
          'module' => 'bcg_fixture_site',
          'source' => 'site',
          'registration' => 'attribute',
          'entity_types' => ['node' => ['prefixes' => ['field_fxs_']]],
          'bundle_prefixes' => ['fx_'],
          'bundles' => ['node.fx_story' => ['traits' => ['StoryLabelTrait']]],
        ],
      ],
    ], (new PlanLoader())->toArray($plan));
  }

  /**
   * Tests a module whose code holds no plan the exporter can write is refused.
   *
   * @param string $module
   *   The module.
   * @param string $path
   *   The module directory, relative to the fixture root.
   * @param string $message
   *   The expected error.
   */
  #[DataProvider('dataProviderExportRefused')]
  public function testExportRefused(string $module, string $path, string $message): void {
    // Prepare.
    FixtureRoot::register();

    // Assert.
    $this->expectException(PlanException::class);
    $this->expectExceptionMessage($message);

    // Act.
    (new PlanExporter())->layer($module, FixtureRoot::path() . $path, []);
  }

  /**
   * Data provider for testExportRefused.
   */
  public static function dataProviderExportRefused(): \Iterator {
    yield 'hand-written classes only' => ['bcg_fixture_legacy', '/modules/custom/bcg_fixture_legacy', 'Module bcg_fixture_legacy contains no bundle class or concept trait under Drupal\bcg_fixture_legacy\Entity.'];
    yield 'no src directory' => ['bcg_fixture_nosrc', '/core', 'Module bcg_fixture_nosrc contains no bundle class or concept trait under Drupal\bcg_fixture_nosrc\Entity.'];
    yield 'mixed registration' => ['bcg_fixture_mixed', '/modules/custom/bcg_fixture_mixed', 'Module bcg_fixture_mixed registers Drupal\bcg_fixture_mixed\Entity\Node\Article with #[Bundle] and its other bundle classes through EntityBundleInfoAlterHook. A layer uses 1 registration, so give every class #[Bundle] or none before you export it.'];
    yield 'concept interface without a trait' => ['bcg_fixture_orphan', '/modules/custom/bcg_fixture_orphan', 'Module bcg_fixture_orphan contains no bundle class or concept trait under Drupal\bcg_fixture_orphan\Entity.'];
  }

  /**
   * Tests a namespace outside the exported module is refused.
   *
   * @param string $namespace
   *   The namespace setting.
   */
  #[DataProvider('dataProviderExportNamespaceOutsideModule')]
  public function testExportNamespaceOutsideModule(string $namespace): void {
    // Prepare.
    FixtureRoot::register();

    // Assert.
    $this->expectException(PlanException::class);
    $this->expectExceptionMessage(sprintf('Namespace %s is outside the bcg_fixture_ids module. Use a namespace under Drupal\bcg_fixture_ids, such as Drupal\bcg_fixture_ids\Entity.', $namespace));

    // Act.
    (new PlanExporter())->layer('bcg_fixture_ids', FixtureRoot::modulePath('bcg_fixture_ids'), ['namespace' => $namespace]);
  }

  /**
   * Data provider for testExportNamespaceOutsideModule.
   */
  public static function dataProviderExportNamespaceOutsideModule(): \Iterator {
    yield 'another module' => ['Drupal\bcg_fixture_upstream\Entity'];
    yield 'no Drupal prefix' => ['Acme\Bundles'];
    yield 'a single segment' => ['Acme'];
  }

  /**
   * Tests a field 2 classes of 1 entity type name differently is refused.
   *
   * @param list<class-string> $classes
   *   The bundle classes, in declaration order.
   * @param string $message
   *   The expected error.
   */
  #[DataProvider('dataProviderExportBundleConflict')]
  public function testExportBundleConflict(array $classes, string $message): void {
    // Prepare.
    FixtureRoot::register();

    // Assert.
    $this->expectException(PlanException::class);
    $this->expectExceptionMessage($message);

    // Act.
    (new \ReflectionMethod(PlanExporter::class, 'bundles'))->invoke(new PlanExporter(), array_fill_keys($classes, 'class'), 'Drupal\Tests\bundle_class_generator\Unit\Fixtures\Export', ['Node' => 'node']);
  }

  /**
   * Data provider for testExportBundleConflict.
   */
  public static function dataProviderExportBundleConflict(): \Iterator {
    yield 'different methods' => [
      [Article::class, Note::class],
      'Field node.field_subtitle has the methods Subtitle, Summary in different bundle classes, which 1 plan cannot name. Give the methods 1 name before you export.',
    ];
    yield 'different ID getters' => [
      [Event::class, Meeting::class],
      'Field node.field_topics has the ID getters TopicIds, TopicKeys in different bundle classes, which 1 plan cannot name. Give the ID getters 1 name before you export.',
    ];
  }

  /**
   * Tests a class without an ID getter keeps the one another class declares.
   */
  public function testExportBundleIdGetterMerged(): void {
    // Prepare.
    FixtureRoot::register();

    // Act.
    [, , , $plain] = (new \ReflectionMethod(PlanExporter::class, 'bundles'))->invoke(new PlanExporter(), [Report::class => 'class', Event::class => 'class'], 'Drupal\Tests\bundle_class_generator\Unit\Fixtures\Export', ['Node' => 'node']);

    // Assert.
    $this->assertSame(['field_topics' => ['method' => 'Topics', 'id_getter' => 'TopicIds']], $plain['node']);
  }

  /**
   * Tests the entity types and the source come from the code and settings.
   */
  public function testExportDerivedSettings(): void {
    // Prepare.
    FixtureRoot::register();

    // Act.
    $layer = (new PlanExporter())->layer('bcg_fixture_ids', FixtureRoot::modulePath('bcg_fixture_ids'), ['source_dir' => 'modules/custom/bcg_fixture_ids/config']);

    // Assert.
    $this->assertSame(['node'], array_keys($layer['entity_types']));
    $this->assertSame(Layer::SOURCE_DIR, $layer['source']);
    $this->assertSame('modules/custom/bcg_fixture_ids/config', $layer['source_dir']);
    $this->assertSame(Layer::REGISTRATION_ATTRIBUTE, $layer['registration']);
  }

  /**
   * Tests method names of a field that differ between entity types.
   *
   * A method name override applies on every entity type, so the exporter
   * keeps a prefix per entity type rather than an override.
   *
   * @param array<string, array<string, string>> $methods
   *   Plain method names, keyed by entity type ID and field name.
   * @param array<string, list<string>> $expected_prefixes
   *   The expected prefixes, keyed by entity type ID.
   * @param array<string, string> $expected_names
   *   The expected method name overrides.
   */
  #[DataProvider('dataProviderMethodNames')]
  public function testMethodNames(array $methods, array $expected_prefixes, array $expected_names): void {
    $plain = array_map(static fn(array $by_field): array => array_map(static fn(string $method): array => ['method' => $method, 'id_getter' => NULL], $by_field), $methods);

    [$prefixes, $names] = (new \ReflectionMethod(PlanExporter::class, 'methodNames'))->invoke(new PlanExporter(), $plain, array_keys($methods));

    $this->assertSame($expected_prefixes, $prefixes);
    $this->assertSame($expected_names, $names);
  }

  /**
   * Data provider for testMethodNames.
   */
  public static function dataProviderMethodNames(): \Iterator {
    yield 'differing methods resolved with a prefix' => [
      ['node' => ['field_x_teaser_text' => 'Text', 'field_foo_a' => 'A', 'field_foo_b' => 'B'], 'paragraph' => ['field_x_teaser_text' => 'TeaserText']],
      ['node' => ['field_foo_', 'field_x_teaser_'], 'paragraph' => ['field_x_']],
      [],
    ];
    yield 'same override on every entity type' => [
      ['node' => ['field_x_role' => 'Roles'], 'paragraph' => ['field_x_role' => 'Roles']],
      ['node' => [], 'paragraph' => []],
      ['field_x_role' => 'Roles'],
    ];
  }

  /**
   * Tests a generated ID getter keeps its name whatever its suffix.
   */
  public function testExportConceptIdGetter(): void {
    FixtureRoot::register();

    $layer = (new PlanLoader())->fromArray(['layers' => [(new PlanExporter())->layer('bcg_fixture_ids', FixtureRoot::modulePath('bcg_fixture_ids'), ['entity_types' => ['node']])]])->layer('bcg_fixture_ids');

    $this->assertSame(['field_fx_related' => 'RelatedKeys'], $layer->idGetters);
    $this->assertSame(['Related'], array_keys($layer->concepts), 'An interface without a concept trait is not a concept.');
    $this->assertSame(['Related' => ['node' => 'field_fx_related']], $layer->concepts['Related']->methods);
  }

  /**
   * Tests only a getter that returns target IDs is taken as an ID getter.
   */
  public function testAccessorsIdGetter(): void {
    // Act.
    $accessors = (new \ReflectionMethod(PlanExporter::class, 'accessors'))->invoke(new PlanExporter(), ExportAccessorsTrait::class);

    // Assert.
    $this->assertSame([
      'field_subtitle' => ['method' => 'Subtitle', 'id_getter' => NULL],
      'field_topics' => ['method' => 'Topics', 'id_getter' => 'TopicIds'],
    ], $accessors);
  }

  /**
   * Tests which traits count as concept traits.
   */
  #[DataProvider('dataProviderIsConceptTrait')]
  public function testIsConceptTrait(string $trait, bool $expected): void {
    FixtureRoot::register();

    $this->assertSame($expected, (new \ReflectionMethod(PlanExporter::class, 'isConceptTrait'))->invoke(new PlanExporter(), $trait));
  }

  /**
   * Data provider for testIsConceptTrait.
   */
  public static function dataProviderIsConceptTrait(): \Iterator {
    yield 'shared concept with the interface 1 level up' => [SubtitleFieldTrait::class, TRUE];
    yield 'concept with the interface beside it' => [TagsFieldTrait::class, TRUE];
    yield 'hand-written trait with the suffix but no interface' => ['Drupal\bcg_fixture_upstream\Entity\Node\StandaloneFieldTrait', FALSE];
    yield 'hand-written trait without the suffix' => [LegacyFormatTrait::class, FALSE];
  }

  /**
   * Tests a field whose methods no prefix can tell apart is refused.
   */
  public function testMethodNamesConflict(): void {
    $plain = ['node' => ['field_x_title' => ['method' => 'Heading', 'id_getter' => NULL]], 'paragraph' => ['field_x_title' => ['method' => 'Title', 'id_getter' => NULL]]];

    $this->expectException(PlanException::class);
    $this->expectExceptionMessage('Field field_x_title has the methods Heading, Title on different entity types, which 1 plan cannot name. Rename the field on 1 entity type.');

    (new \ReflectionMethod(PlanExporter::class, 'methodNames'))->invoke(new PlanExporter(), $plain, ['node', 'paragraph']);
  }

}
