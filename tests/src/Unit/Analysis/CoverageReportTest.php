<?php

declare(strict_types=1);

namespace Drupal\Tests\bundle_class_generator\Unit\Analysis;

use BcgCore\CoreEntity;
use BcgCore\CoreEntityInterface;
use Drupal\bcg_fixture_site\Entity\Node\Story as SiteStory;
use Drupal\bcg_fixture_upstream\Entity\Node\LandingPage;
use Drupal\bundle_class_generator\Analysis\CoverageReport;
use Drupal\bundle_class_generator\Analysis\CoverageResult;
use Drupal\bundle_class_generator\Manifest\Manifest;
use Drupal\bundle_class_generator\Manifest\ManifestRepository;
use Drupal\bundle_class_generator\Plan\PlanException;
use Drupal\bundle_class_generator\Registry\Bundle;
use Drupal\bundle_class_generator\Registry\EntityTypeInfo;
use Drupal\bundle_class_generator\Registry\Field;
use Drupal\bundle_class_generator\Registry\FieldRegistry;
use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Extension\ModuleExtensionList;
use Drupal\Tests\bundle_class_generator\Unit\Fixtures\InspectorTrait;
use Drupal\Tests\bundle_class_generator\Unit\Fixtures\RelatedStory;
use Drupal\Tests\bundle_class_generator\Unit\Fixtures\TestExtension;
use Drupal\Tests\UnitTestCase;
use org\bovigo\vfs\vfsStream;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests reporting which module covers each field of each bundle.
 */
#[CoversClass(CoverageReport::class)]
#[Group('bundle_class_generator')]
class CoverageReportTest extends UnitTestCase {

  use InspectorTrait;

  /**
   * The fields of each fixture bundle.
   */
  protected const array BUNDLE_FIELDS = [
    'fx_home' => ['field_fx_hero'],
    'fx_plain' => ['field_fx_body'],
    'fx_story' => [
      'field_fx_author_name',
      'field_fx_meta_tags',
      'field_fx_subtitle',
      'field_fx_tags',
      'field_fx_uncovered',
      'field_fxs_cli_note',
      'field_fxs_label',
    ],
  ];

  /**
   * Tests building the coverage of every bundle in a registry.
   *
   * @param list<string> $bundles
   *   The bundles to keep.
   * @param list<string> $expected_rows
   *   The expected rows as 'bundle|field|status|accessors|modules'.
   * @param list<string> $expected_failures
   *   The expected failures.
   */
  #[DataProvider('dataProviderBuild')]
  public function testBuild(array $bundles, array $expected_rows, array $expected_failures): void {
    // Act.
    $result = $this->createReport()->build($this->createRegistry(), $bundles, ['field_fxs_cli_*', 'field_fx_subtitle'], ['bcg_fixture_site']);

    // Assert.
    $this->assertSame($expected_rows, array_map(self::describe(...), $result->rows));
    $this->assertSame($expected_failures, $result->failures());
    $this->assertSame(['bcg_fixture_site'], $result->siteModules);
  }

  /**
   * Data provider for testBuild.
   */
  public static function dataProviderBuild(): \Iterator {
    $upstream = 'bcg_fixture_upstream';
    $site = 'bcg_fixture_site';

    yield 'every bundle' => [
      [],
      [
        'node.fx_home|' . LandingPage::class . '|field_fx_hero|covered|getHero(), setHero()|' . $upstream,
        'node.fx_plain||field_fx_body|excluded||',
        'node.fx_story|' . SiteStory::class . '|field_fx_author_name|covered|getAuthorName(), setAuthorName()|' . $upstream,
        'node.fx_story|' . SiteStory::class . '|field_fx_meta_tags|excluded||',
        'node.fx_story|' . SiteStory::class . '|field_fx_subtitle|covered|getSubtitle(), setSubtitle()|' . $upstream,
        'node.fx_story|' . SiteStory::class . '|field_fx_tags|covered|getTagIds(), getTags(), setTags()|' . $upstream,
        'node.fx_story|' . SiteStory::class . '|field_fx_uncovered|uncovered||',
        'node.fx_story|' . SiteStory::class . '|field_fxs_cli_note|excluded||',
        'node.fx_story|' . SiteStory::class . '|field_fxs_label|covered|getStoryLabel()|' . $site,
        'node.fx_story|' . SiteStory::class . '|field_fx_title_text|stale|getHeadline(), setHeadline()|' . $upstream,
        'node.fx_story|' . SiteStory::class . '|field_fxs_reading_time|stale|getReadingTime(), setReadingTime()|' . $site,
      ],
      [
        'node.fx_story: field_fx_uncovered has no accessor.',
        'node.fx_story: field_fxs_reading_time is read by getReadingTime(), setReadingTime(), but the bundle does not carry it.',
      ],
    ];
    yield 'bundle filter' => [
      ['fx_home'],
      ['node.fx_home|' . LandingPage::class . '|field_fx_hero|covered|getHero(), setHero()|' . $upstream],
      [],
    ];
  }

  /**
   * Tests rendering a result as a text table.
   */
  public function testRenderTable(): void {
    // Prepare.
    $report = $this->createReport();
    $result = $report->build($this->createRegistry(), [], ['field_fxs_cli_*'], ['bcg_fixture_site']);

    // Act.
    $output = $report->render($result, 'table');

    // Assert.
    $this->assertStringStartsWith("Coverage per module\n\nbcg_fixture_site\n\nField                 Bundles\n--------------------  --------\nnode.field_fxs_label  fx_story\n\nbcg_fixture_upstream\n\n", $output);
    $this->assertStringContainsString("node.field_fx_hero         fx_home\n", $output);
    $this->assertStringContainsString("\nCoverage per bundle\n\nBundle", $output);
    $this->assertMatchesRegularExpression('/^node\.fx_plain +\(none\) +field_fx_body +excluded$/m', $output);
    $this->assertMatchesRegularExpression('/^node\.fx_story +' . preg_quote(SiteStory::class, '/') . ' +field_fxs_reading_time +stale +getReadingTime\(\), setReadingTime\(\) +bcg_fixture_site$/m', $output);
    $this->assertStringContainsString("\n5 covered, 1 uncovered, 3 excluded, 2 stale.\n", $output);
    $this->assertStringEndsWith("[error] node.fx_story: field_fx_uncovered has no accessor.\n[error] node.fx_story: field_fxs_reading_time is read by getReadingTime(), setReadingTime(), but the bundle does not carry it.\n", $output);
    $this->assertStringNotContainsString('## ', $output);
  }

  /**
   * Tests rendering a result as Markdown, filtered by module and status.
   *
   * @param list<string> $modules
   *   The modules to keep in the per-module section.
   * @param string $show
   *   The rows to keep in the combined section.
   * @param list<string> $present
   *   Strings the output contains.
   * @param list<string> $absent
   *   Strings the output does not contain.
   */
  #[DataProvider('dataProviderRenderMarkdown')]
  public function testRenderMarkdown(array $modules, string $show, array $present, array $absent): void {
    // Prepare.
    $report = $this->createReport();
    $result = $report->build($this->createRegistry(), [], ['field_fxs_cli_*'], []);

    // Act.
    $output = $report->render($result, 'markdown', $modules, $show);

    // Assert.
    $this->assertStringContainsString("## Coverage per bundle\n\n| Bundle | Class | Field | Status | Accessors | Modules |\n|---|---|---|---|---|---|\n", $output);
    $this->assertStringContainsString("\n5 covered, 1 uncovered, 3 excluded, 2 stale.\n", $output);

    foreach ($present as $string) {
      $this->assertStringContainsString($string, $output);
    }

    foreach ($absent as $string) {
      $this->assertStringNotContainsString($string, $output);
    }
  }

  /**
   * Data provider for testRenderMarkdown.
   */
  public static function dataProviderRenderMarkdown(): \Iterator {
    yield 'every module and row' => [
      [],
      'all',
      [
        "## Coverage per module\n\n### bcg_fixture_site\n\n| Field | Bundles |\n|---|---|\n| node.field_fxs_label | fx_story |\n",
        "### bcg_fixture_upstream\n\n",
        '| node.fx_plain | (none) | field_fx_body | excluded |  |  |',
        '| field_fx_hero | covered |',
        "[error] node.fx_story: field_fx_uncovered has no accessor.\n",
      ],
      ['[error] node.fx_story: field_fxs_reading_time'],
    ];
    yield 'module filter' => [
      ['bcg_fixture_site'],
      'all',
      ['### bcg_fixture_site', '| field_fx_hero | covered |'],
      ['### bcg_fixture_upstream'],
    ];
    yield 'stale rows only' => [
      [],
      CoverageResult::STALE,
      ['| field_fx_title_text | stale |', '| field_fxs_reading_time | stale |'],
      ['## Coverage per module', '### ', '| field_fx_hero | covered |', '| field_fx_body | excluded |'],
    ];
  }

  /**
   * Tests the sections of a text table filtered by status.
   *
   * @param list<string> $bundles
   *   The bundles to report on.
   * @param string $show
   *   The rows to keep.
   * @param non-empty-string $expected
   *   The start of the output.
   */
  #[DataProvider('dataProviderRenderShow')]
  public function testRenderShow(array $bundles, string $show, string $expected): void {
    // Prepare.
    $report = $this->createReport();
    $result = $report->build($this->createRegistry(), $bundles, [], []);

    // Act.
    $output = $report->render($result, 'table', [], $show);

    // Assert.
    $this->assertStringStartsWith($expected, $output);
  }

  /**
   * Data provider for testRenderShow.
   */
  public static function dataProviderRenderShow(): \Iterator {
    $totals = "\n1 covered, 0 uncovered, 0 excluded, 0 stale.\n";

    yield 'uncovered rows' => [[], CoverageResult::UNCOVERED, "Coverage per bundle\n\nBundle"];
    yield 'no uncovered rows' => [['fx_home'], CoverageResult::UNCOVERED, "Coverage per bundle\n\nNo uncovered fields.\n" . $totals];
    yield 'no stale rows' => [['fx_home'], CoverageResult::STALE, "Coverage per bundle\n\nNo stale fields.\n" . $totals];
    yield 'covered rows' => [['fx_home'], CoverageResult::COVERED, "Coverage per module\n\nbcg_fixture_upstream\n"];
    yield 'no rows' => [['fx_missing'], CoverageReport::SHOW_ALL, "Coverage per module\n\nCoverage per bundle\n\nNo fields.\n"];
  }

  /**
   * Tests rendering a result as JSON.
   */
  public function testRenderJson(): void {
    // Prepare.
    $report = $this->createReport();
    $result = $report->build($this->createRegistry(), [], ['field_fxs_cli_*'], ['bcg_fixture_site']);

    // Act.
    $output = $report->render($result, 'json', ['bcg_fixture_upstream'], CoverageResult::UNCOVERED);
    $data = json_decode($output, TRUE);

    // Assert.
    $this->assertStringEndsWith("}\n", $output);
    $this->assertStringContainsString('"class": "Drupal\\\\bcg_fixture_site\\\\Entity\\\\Node\\\\Story"', $report->render($result, 'json'));
    $this->assertIsArray($data);
    $this->assertSame(['modules', 'bundles', 'totals', 'failures'], array_keys($data));
    $this->assertSame([
      'bcg_fixture_upstream' => [
        'node.field_fx_author_name' => ['fx_story'],
        'node.field_fx_hero' => ['fx_home'],
        'node.field_fx_subtitle' => ['fx_story'],
        'node.field_fx_tags' => ['fx_story'],
      ],
    ], $data['modules']);
    $this->assertSame(['field_fx_uncovered'], array_column($data['bundles'], 'field'));
    $this->assertSame(['covered' => 5, 'uncovered' => 1, 'excluded' => 3, 'stale' => 2], $data['totals']);
    $this->assertCount(2, $data['failures']);
  }

  /**
   * Tests a read through a referenced entity does not count for the bundle.
   *
   * @param list<string> $field_names
   *   The fields the bundle carries.
   * @param list<string> $expected_rows
   *   The expected rows as 'bundle|field|status|accessors|modules'.
   */
  #[DataProvider('dataProviderBuildReferencedRead')]
  public function testBuildReferencedRead(array $field_names, array $expected_rows): void {
    // Prepare.
    $inspector = $this->createInspector(['node' => ['fx_related' => ['label' => '[TEST] Related', 'class' => RelatedStory::class]]]);
    $report = new CoverageReport($inspector, $this->createManifests([]));
    $entity_type = new EntityTypeInfo('node', 'Node', CoreEntity::class, 'content item', 'content type', 'node.type', CoreEntityInterface::class);
    $registry = new FieldRegistry([$entity_type], [new Bundle('node', 'fx_related', '[TEST] Related', $field_names), new Bundle('node', 'fx_story', '[TEST] Story', ['field_fx_subtitle'])], [
      new Field('node', 'field_fx_related', '[TEST] Related', 'entity_reference', -1, 'node', CoreEntityInterface::class, ['fx_related']),
      new Field('node', 'field_fx_subtitle', '[TEST] Subtitle', 'string', 1, NULL, NULL, in_array('field_fx_subtitle', $field_names, TRUE) ? ['fx_related', 'fx_story'] : ['fx_story']),
    ]);

    // Act.
    $result = $report->build($registry, ['fx_related'], [], []);

    // Assert.
    $this->assertSame($expected_rows, array_map(self::describe(...), $result->rows));
  }

  /**
   * Data provider for testBuildReferencedRead.
   */
  public static function dataProviderBuildReferencedRead(): \Iterator {
    $prefix = 'node.fx_related|' . RelatedStory::class . '|';

    yield 'field the bundle does not carry' => [['field_fx_related'], [$prefix . 'field_fx_related|covered|getRelatedSubtitle()|Tests']];
    yield 'field the bundle carries' => [
      ['field_fx_related', 'field_fx_subtitle'],
      [$prefix . 'field_fx_related|covered|getRelatedSubtitle()|Tests', $prefix . 'field_fx_subtitle|uncovered||'],
    ];
  }

  /**
   * Tests manifests whose exclusions cannot be read fail the report.
   *
   * @param array<string, string> $manifests
   *   The YAML of each manifest, keyed by module directory.
   * @param list<string> $expected_errors
   *   The expected errors.
   */
  #[DataProvider('dataProviderBuildWithInvalidManifest')]
  public function testBuildWithInvalidManifest(array $manifests, array $expected_errors): void {
    // Prepare.
    $report = $this->createReport($manifests);

    // Act.
    try {
      $report->build($this->createRegistry(), ['fx_story'], [], []);
      $this->fail('A report was built over invalid manifests.');
    }
    catch (PlanException $exception) {
      // Assert.
      $this->assertSame($expected_errors, $exception->errors);
    }
  }

  /**
   * Data provider for testBuildWithInvalidManifest.
   */
  public static function dataProviderBuildWithInvalidManifest(): \Iterator {
    yield 'manifest that does not load' => [['site' => "format: 2\n"], ['site/bundle_class_generator.manifest.yml has format 2. This generator reads format 1.', 'site/bundle_class_generator.manifest.yml has no "plan" mapping.']];
    yield 'exclusions that are not a list' => [
      ['upstream' => "format: 1\nplan:\n  exclude: field_fx_body\n", 'site' => "format: 1\nplan:\n  exclude: { body: field_fx_body }\n"],
      [
        'Layer upstream has "exclude" that is not a list. Write it as a list, such as "exclude: [value]".',
        'Layer site has "exclude" that is not a list. Write it as a list, such as "exclude: [value]".',
      ],
    ];
  }

  /**
   * Creates the report over the fixture classes and manifests.
   *
   * @param array<string, string>|null $manifests
   *   The YAML of each manifest, keyed by module directory, or NULL for the
   *   default manifests.
   */
  protected function createReport(?array $manifests = NULL): CoverageReport {
    $inspector = $this->createInspector([
      'node' => [
        'fx_home' => ['label' => '[TEST] Home', 'class' => LandingPage::class],
        'fx_plain' => ['label' => '[TEST] Plain'],
        'fx_story' => ['label' => '[TEST] Story', 'class' => SiteStory::class],
      ],
    ]);

    return new CoverageReport($inspector, $this->createManifests($manifests ?? [
      'upstream' => "format: 1\nplan:\n  exclude: [field_fx_body]\n",
      'site' => "format: 1\nplan:\n  exclude: ['field_fx_meta_*']\n",
    ]));
  }

  /**
   * Creates a repository over manifest files in a virtual directory.
   *
   * @param array<string, string> $manifests
   *   The YAML of each manifest, keyed by module directory, upstream first.
   */
  protected function createManifests(array $manifests): ManifestRepository {
    vfsStream::setup('root', NULL, array_map(static fn(string $yaml): array => [Manifest::FILENAME => $yaml], $manifests));
    $extensions = [];
    $previous = [];

    foreach (array_keys($manifests) as $directory) {
      $extension = new TestExtension('vfs://root', 'module', $directory . '/' . $directory . '.info.yml');
      $extension->requires = array_fill_keys($previous, TRUE);
      $extensions[$directory] = $extension;
      $previous[] = $directory;
    }

    $module_list = $this->createMock(ModuleExtensionList::class);
    $module_list->method('getList')->willReturn($extensions);

    return new ManifestRepository($module_list, 'vfs://root', $this->createMock(TimeInterface::class));
  }

  /**
   * Creates the registry of the fixture bundles.
   */
  protected function createRegistry(): FieldRegistry {
    $entity_type = new EntityTypeInfo('node', 'Node', CoreEntity::class, 'content item', 'content type', 'node.type', CoreEntityInterface::class);
    $bundles = [];
    $carried = [];

    foreach (self::BUNDLE_FIELDS as $bundle => $field_names) {
      $bundles[] = new Bundle('node', $bundle, '[TEST] ' . $bundle, $field_names);

      foreach ($field_names as $field_name) {
        $carried[$field_name][] = $bundle;
      }
    }

    $fields = [];

    foreach ($carried as $field_name => $bundle_names) {
      $fields[] = new Field('node', (string) $field_name, '[TEST] ' . $field_name, 'string', 1, NULL, NULL, $bundle_names);
    }

    return new FieldRegistry([$entity_type], $bundles, $fields);
  }

  /**
   * Describes a coverage row as 1 string.
   *
   * @param array<string, mixed> $row
   *   The row.
   */
  protected static function describe(array $row): string {
    return implode('|', [$row['entity_type'] . '.' . $row['bundle'], $row['class'], $row['field'], $row['status'], implode(', ', $row['accessors']), implode(', ', $row['modules'])]);
  }

}
