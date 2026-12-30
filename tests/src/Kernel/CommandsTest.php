<?php

declare(strict_types=1);

namespace Drupal\Tests\bundle_class_generator\Kernel;

use Consolidation\OutputFormatters\FormatterManager;
use Consolidation\OutputFormatters\Options\FormatterOptions;
use Drupal\bundle_class_generator\Drush\Commands\BundleClassGeneratorCommands;
use Drupal\bundle_class_generator\Drush\LiteralRows;
use Drupal\bundle_class_generator\Manifest\Manifest;
use Drupal\bundle_class_generator\Manifest\ManifestRepository;
use Drupal\bundle_class_generator\PlanRunner;
use Drupal\Component\Serialization\Yaml;
use Drupal\Core\Entity\EntityTypeBundleInfoInterface;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\node\Entity\NodeType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Tests the Drush commands with the module's real services.
 */
#[CoversClass(BundleClassGeneratorCommands::class)]
#[CoversClass(PlanRunner::class)]
#[Group('bundle_class_generator')]
#[RunTestsInSeparateProcesses]
class CommandsTest extends BundleClassGeneratorKernelTestBase {

  /**
   * The fixture config directory, relative to the Drupal root.
   */
  protected const string FIXTURE_DIR = 'modules/custom/bundle_class_generator/tests/fixtures/config';

  /**
   * The output the command under test wrote.
   */
  protected BufferedOutput $buffer;

  /**
   * A scratch directory for plans and generated files.
   */
  protected string $scratch;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->scratch = $this->siteDirectory . '/bcg';
    mkdir($this->scratch, 0777, TRUE);
  }

  /**
   * Tests the field list from the site and from a config directory.
   *
   * @param array<string, mixed> $options
   *   The command options.
   * @param list<string> $expected
   *   The expected 'bundle.field' rows.
   */
  #[DataProvider('dataProviderFields')]
  public function testFields(array $options, array $expected): void {
    $rows = $this->fieldRows($this->command(), $options + ['source' => 'site', 'dir' => NULL, 'entity-type' => 'node', 'bundle' => NULL, 'exclude' => NULL, 'groups' => FALSE, 'format' => 'table']);

    $this->assertSame($expected, array_map(static fn(array $row): string => $row['bundle'] . '.' . $row['field'], $rows));
  }

  /**
   * Data provider for testFields.
   */
  public static function dataProviderFields(): \Iterator {
    yield 'site' => [[], ['bcg_event.field_bcg_organiser', 'bcg_event.field_bcg_subtitle', 'bcg_story.field_bcg_featured', 'bcg_story.field_bcg_subtitle']];
    yield 'default entity types the site defines' => [['entity-type' => NULL], ['bcg_event.field_bcg_organiser', 'bcg_event.field_bcg_subtitle', 'bcg_story.field_bcg_featured', 'bcg_story.field_bcg_subtitle']];
    yield 'config directory' => [['source' => 'dir', 'dir' => self::FIXTURE_DIR], ['bcg_event.field_bcg_organiser', 'bcg_event.field_bcg_subtitle', 'bcg_story.field_bcg_featured', 'bcg_story.field_bcg_subtitle']];
    yield 'bundle and exclusion' => [['bundle' => 'bcg_story', 'exclude' => 'field_bcg_feat*'], ['bcg_story.field_bcg_subtitle']];
    yield 'groups of a bundle' => [['bundle' => 'bcg_event', 'groups' => TRUE], ['bcg_event.field_bcg_organiser', 'bcg_event.field_bcg_subtitle', '(group).field_bcg_subtitle', '(group).field_bcg_organiser']];
    yield 'groups without excluded fields' => [['exclude' => 'field_bcg_subtitle', 'groups' => TRUE], ['bcg_event.field_bcg_organiser', 'bcg_story.field_bcg_featured', '(group).field_bcg_featured', '(group).field_bcg_organiser']];
  }

  /**
   * Tests exporting a manifest, refusing to replace it, and forcing it.
   */
  public function testExport(): void {
    $command = $this->command();
    $manifest = $this->moduleDirectory() . '/' . Manifest::FILENAME;
    $original = (string) file_get_contents($manifest);
    $options = ['source-dir' => NULL, 'entity-types' => NULL, 'exclude' => NULL, 'manual' => NULL, 'force' => FALSE];

    $this->assertSame(1, $command->export('bcg_test_generated', $options));
    $this->assertStringContainsString('[error] Module bcg_test_generated already has a bundle_class_generator.manifest.yml.', $this->buffer->fetch());

    try {
      $this->assertSame(0, $command->export('bcg_test_generated', ['force' => TRUE] + $options));
      $this->assertStringContainsString('bcg_test_generated/bundle_class_generator.manifest.yml.', $this->buffer->fetch());
      $this->assertStringContainsString('source_dir: ' . self::FIXTURE_DIR, (string) file_get_contents($manifest), 'Settings not given as options are kept from the manifest.');
      $this->assertStringContainsString('Subtitle:', (string) file_get_contents($manifest));

      unlink($manifest);
      $this->container->get('bundle_class_generator.manifest_repository')->reset();
      $this->assertSame(0, $command->export('bcg_test_generated', ['source-dir' => self::FIXTURE_DIR, 'entity-types' => 'node', 'exclude' => 'field_bcg_x', 'manual' => ''] + $options));
      $this->assertStringContainsString('Created bcg_test_generated/bundle_class_generator.manifest.yml.', $this->buffer->fetch());
      $this->assertStringContainsString('- field_bcg_x', (string) file_get_contents($manifest));

      file_put_contents($manifest, "format: 2\n");
      $this->container->get('bundle_class_generator.manifest_repository')->reset();
      $this->assertSame(1, $command->export('bcg_test_generated', $options));
      $this->assertStringContainsString('[error] bcg_test_generated/bundle_class_generator.manifest.yml has format 2.', $this->buffer->fetch());
      $this->assertSame(0, $command->export('bcg_test_generated', ['source-dir' => self::FIXTURE_DIR, 'entity-types' => 'node', 'force' => TRUE] + $options), 'Forcing rebuilds a manifest that does not load.');
      $this->assertStringContainsString('Updated bcg_test_generated/bundle_class_generator.manifest.yml.', $this->buffer->fetch());
      $this->assertStringContainsString('Subtitle:', (string) file_get_contents($manifest));
    }
    finally {
      file_put_contents($manifest, $original);
    }

    $this->assertSame(1, $command->export('bcg_test_missing', $options));
    $this->assertStringContainsString('[error] Module bcg_test_missing does not exist.', $this->buffer->fetch());
  }

  /**
   * Tests drafting a manifest, refusing to replace it, and forcing it.
   */
  public function testDraft(): void {
    $command = $this->command();
    $repository = $this->container->get('bundle_class_generator.manifest_repository');
    $legacy = $this->legacyManifest();
    $generated = $this->moduleDirectory() . '/' . Manifest::FILENAME;
    $original = (string) file_get_contents($generated);
    $options = ['source-dir' => NULL, 'entity-types' => NULL, 'exclude' => NULL, 'force' => FALSE];

    try {
      $this->assertSame(0, $command->plan('bcg_test_legacy', $options));
      $output = $this->buffer->fetch();
      $this->assertStringContainsString('Created bcg_test_legacy/bundle_class_generator.manifest.yml.', $output);
      $this->assertStringContainsString('Edit the plan to rename concepts and adjust groupings, then run "drush bcg:validate" and "drush bcg:generate".', $output);
      $draft = Yaml::decode((string) file_get_contents($legacy))['plan'];
      $expected = Yaml::decode($original)['plan'];

      foreach (['entity_types', 'bundle_prefixes', 'concepts'] as $key) {
        $this->assertSame($expected[$key], $draft[$key], sprintf('The draft %s match the plan the fixture classes were generated from.', $key));
      }

      $repository->reset();
      $this->assertSame(1, $command->plan('bcg_test_legacy', $options));
      $this->assertStringContainsString('[error] Module bcg_test_legacy already has a bundle_class_generator.manifest.yml. Edit its plan section, or add --force to replace it with a new draft.', $this->buffer->fetch());

      $this->assertSame(0, $command->plan('bcg_test_legacy', ['source-dir' => self::FIXTURE_DIR, 'entity-types' => 'node', 'exclude' => 'field_bcg_featured', 'force' => TRUE] + $options));
      $this->assertStringContainsString('Updated bcg_test_legacy/bundle_class_generator.manifest.yml.', $this->buffer->fetch());
      $this->assertStringContainsString('source_dir: ' . self::FIXTURE_DIR, (string) file_get_contents($legacy));
      $this->assertStringContainsString('- field_bcg_featured', (string) file_get_contents($legacy));

      $repository->reset();
      $this->assertSame(0, $command->plan('bcg_test_generated', ['source-dir' => self::FIXTURE_DIR, 'force' => TRUE] + $options));
      $this->assertStringContainsString('src/Entity/Node/Story.php:', (string) file_get_contents($generated), 'Replacing a manifest that loads keeps its record of generated files.');
      $this->assertStringContainsString("generated_at: '2026-01-01T00:00:00Z'", (string) file_get_contents($generated), 'Replacing a manifest keeps the date of its last generation.');

      // A directory in place of the manifest cannot be written as a file.
      unlink($legacy);
      mkdir($legacy);
      $repository->reset();
      $this->assertSame(1, $command->plan('bcg_test_legacy', $options));
      $this->assertStringContainsString('[error] ', $this->buffer->fetch());
    }
    finally {
      file_put_contents($generated, $original);

      if (is_dir($legacy)) {
        rmdir($legacy);
      }
      elseif (is_file($legacy)) {
        unlink($legacy);
      }
    }

    $this->assertSame(1, $command->plan('bcg_test_legacy', ['entity-types' => 'node_type'] + $options));
    $this->assertStringContainsString('[error] Entity type node_type cannot hold fields.', $this->buffer->fetch());
    $this->assertFileDoesNotExist($legacy);

    $this->assertSame(1, $command->plan('bcg_test_missing', $options));
    $this->assertStringContainsString('[error] Module bcg_test_missing does not exist.', $this->buffer->fetch());
  }

  /**
   * Tests a draft that does not resolve is written with its problems.
   */
  public function testDraftResolutionErrors(): void {
    NodeType::create(['type' => 'bcg-bad', 'name' => '[TEST] Bad'])->save();
    $legacy = $this->legacyManifest();

    try {
      $this->assertSame(1, $this->command()->plan('bcg_test_legacy', ['source-dir' => NULL, 'entity-types' => 'node', 'exclude' => NULL, 'force' => FALSE]));
      $output = $this->buffer->fetch();
      $this->assertStringContainsString('Created bcg_test_legacy/bundle_class_generator.manifest.yml.', $output);
      $this->assertStringContainsString('Edit the plan until "drush bcg:validate" passes:', $output);
      $this->assertStringContainsString('[error] node.bcg-bad has a bundle name that is not a machine name', $output);
      $this->assertFileExists($legacy);
    }
    finally {
      if (is_file($legacy)) {
        unlink($legacy);
      }
    }
  }

  /**
   * Tests validating the manifests.
   *
   * @param string $search
   *   Text to replace in the manifest.
   * @param string $replace
   *   The replacement.
   * @param string $format
   *   The output format.
   * @param int $expected_code
   *   The expected exit code.
   * @param string $expected_output
   *   Text the output contains.
   */
  #[DataProvider('dataProviderValidate')]
  public function testValidate(string $search, string $replace, string $format, int $expected_code, string $expected_output): void {
    $manifest = $this->moduleDirectory() . '/' . Manifest::FILENAME;
    $original = (string) file_get_contents($manifest);
    file_put_contents($manifest, str_replace($search, $replace, $original));

    try {
      $this->assertSame($expected_code, $this->command()->validate('bcg_test_generated', ['format' => $format]));
      $this->assertStringContainsString($expected_output, $this->buffer->fetch());
    }
    finally {
      file_put_contents($manifest, $original);
    }
  }

  /**
   * Data provider for testValidate.
   */
  public static function dataProviderValidate(): \Iterator {
    yield 'valid' => ['', '', 'table', 0, 'The plan is valid.'];
    yield 'valid as json' => ['', '', 'json', 0, '"valid": true'];
    yield 'invalid' => ['node: field_bcg_subtitle', 'node: field_bcg_missing', 'table', 1, '[error] Concept Subtitle names node.field_bcg_missing'];
    yield 'unknown format' => ['', '', 'yaml', 1, '[error] --format is "yaml". Use table, json.'];
    yield 'invalid as json' => ['node: field_bcg_subtitle', 'node: field_bcg_missing', 'json', 1, '"valid": false'];
    yield 'unknown scheme' => ['scheme: concept_trait', 'scheme: other', 'table', 1, 'The plan names scheme "other".'];
    yield 'unreadable source' => [self::FIXTURE_DIR, 'modules/missing', 'table', 1, 'Cannot read the config directory'];
    yield 'entity type that cannot hold fields' => ["source: dir\n  source_dir: " . self::FIXTURE_DIR . "\n  registration: fill_in\n  entity_types:\n    node:", "source: site\n  entity_types:\n    node_type:", 'table', 1, '[error] Entity type node_type cannot hold fields.'];
    yield 'record edited by hand' => ['checksum: ', "checksum: 0\nx: ", 'table', 1, 'does not match its checksum'];
  }

  /**
   * Tests validating reports the errors of every chain at once.
   */
  public function testValidateEveryChain(): void {
    $manifest = $this->moduleDirectory() . '/' . Manifest::FILENAME;
    $original = (string) file_get_contents($manifest);
    $legacy = $this->root . '/' . $this->container->get('extension.list.module')->getPath('bcg_test_legacy') . '/' . Manifest::FILENAME;
    file_put_contents($manifest, str_replace(['node: field_bcg_subtitle', 'checksum: '], ['node: field_bcg_missing', "checksum: 0\nx: "], $original));
    file_put_contents($legacy, "format: 1\nplan:\n  source: dir\n  source_dir: " . self::FIXTURE_DIR . "\n  entity_types:\n    node: {  }\n  concepts:\n    Absent:\n      scope: node\n      methods:\n        Absent:\n          node: field_bcg_absent\n");

    try {
      $this->assertSame(1, $this->command()->validate('', ['format' => 'table']));
      $output = $this->buffer->fetch();
      $this->assertStringContainsString('[error] Concept Subtitle names node.field_bcg_missing', $output);
      $this->assertStringContainsString('[error] Concept Absent names node.field_bcg_absent', $output);
      $this->assertStringContainsString('[error] The files section of bcg_test_generated/bundle_class_generator.manifest.yml does not match its checksum.', $output);
    }
    finally {
      file_put_contents($manifest, $original);
      unlink($legacy);
    }
  }

  /**
   * Tests each command that builds a plan refuses a foreign namespace.
   */
  public function testNamespaceOutsideModule(): void {
    // Prepare.
    $manifest = $this->moduleDirectory() . '/' . Manifest::FILENAME;
    $original = (string) file_get_contents($manifest);
    $edited = str_replace("plan:\n", "plan:\n  namespace: Drupal\\other\\Entity\n", $original);
    $command = $this->command();
    $error = '[error] Layer bcg_test_generated has "namespace" "Drupal\other\Entity", which is outside the module. Use a namespace under the module, such as "namespace: Drupal\bcg_test_generated\Entity".' . "\n";
    $generate_options = ['modified' => 'keep', 'missing' => 'restore', 'obsolete' => 'delete', 'dry-run' => FALSE, 'diff' => FALSE, 'check' => FALSE, 'destination' => NULL, 'templates' => NULL, 'no-tests' => TRUE];

    try {
      file_put_contents($manifest, $edited);

      // Act and assert.
      $this->assertSame(1, $command->validate('bcg_test_generated', ['format' => 'table']));
      $this->assertSame($error, $this->buffer->fetch());
      $this->assertSame(1, $command->status('bcg_test_generated', ['all' => FALSE, 'format' => 'table']));
      $this->assertSame($error, $this->buffer->fetch());
      $this->assertSame(1, $command->generate('bcg_test_generated', $generate_options));
      $this->assertSame($error, $this->buffer->fetch());
      $this->assertSame(1, $command->export('bcg_test_generated', ['source-dir' => NULL, 'entity-types' => NULL, 'exclude' => NULL, 'manual' => NULL, 'force' => TRUE]));
      $this->assertStringContainsString('[error] Namespace Drupal\other\Entity is outside the bcg_test_generated module.', $this->buffer->fetch());
      $this->assertSame($edited, file_get_contents($manifest));
    }
    finally {
      file_put_contents($manifest, $original);
    }
  }

  /**
   * Tests generating into a destination and into the module.
   */
  public function testGenerate(): void {
    $command = $this->command();
    $options = ['modified' => 'keep', 'missing' => 'restore', 'obsolete' => 'delete', 'dry-run' => FALSE, 'diff' => FALSE, 'check' => FALSE, 'destination' => $this->scratch . '/out', 'templates' => NULL, 'no-tests' => FALSE];

    $this->assertSame(0, $command->generate('bcg_test_generated', ['dry-run' => TRUE, 'diff' => TRUE] + $options));
    $this->assertStringContainsString('+++ b/bcg_test_generated/src/Entity/Node/Story.php', $this->buffer->fetch());
    $this->assertDirectoryDoesNotExist($this->scratch . '/out');

    $this->assertSame(0, $command->generate('bcg_test_generated', $options));
    $this->assertStringContainsString('Changed 10 of 10 files.', $this->buffer->fetch());
    $this->assertFileExists($this->scratch . '/out/bcg_test_generated/tests/src/Unit/BcgTestGeneratedFieldAccessorTest.php');

    $this->assertSame(1, $command->generate('other', $options));
    $this->assertStringContainsString('[error] Module other has no bundle_class_generator.manifest.yml.', $this->buffer->fetch());

    $this->assertSame(1, $command->generate('bcg_test_generated', ['templates' => $this->scratch . '/missing'] + $options));
    $this->assertStringContainsString('[error] The template directory', $this->buffer->fetch());

    $this->assertSame(1, $command->generate('bcg_test_generated', ['modified' => 'merge'] + $options));
    $this->assertStringContainsString('[error] --modified is "merge". Use keep, overwrite, fail.', $this->buffer->fetch());

    $story = $this->scratch . '/out/bcg_test_generated/src/Entity/Node/Story.php';
    chmod($story, 0000);

    try {
      $this->assertSame(1, $command->generate('bcg_test_generated', $options), 'A file that cannot be read is reported instead of escaping.');
      $this->assertMatchesRegularExpression('/^\[error\] .*Story\.php/m', $this->buffer->fetch());
    }
    finally {
      chmod($story, 0644);
    }
  }

  /**
   * Tests each policy on a module whose generated code was edited by hand.
   */
  public function testGeneratePolicies(): void {
    $command = $this->command();
    $story = $this->moduleDirectory() . '/src/Entity/Node/Story.php';
    $event = $this->moduleDirectory() . '/src/Entity/Node/Event.php';
    $manifest = $this->moduleDirectory() . '/' . Manifest::FILENAME;
    $originals = array_map(file_get_contents(...), ['story' => $story, 'event' => $event, 'manifest' => $manifest]);
    $options = ['modified' => 'keep', 'missing' => 'restore', 'obsolete' => 'delete', 'dry-run' => FALSE, 'diff' => FALSE, 'check' => FALSE, 'destination' => NULL, 'templates' => NULL, 'no-tests' => TRUE];
    $edited = str_replace("return \$this->getFieldBoolean('field_bcg_featured');", "return (bool) \$this->getFieldBoolean('field_bcg_featured');", (string) $originals['story']);
    $edited = str_replace("\n}\n", "\n  /**\n   * Gets the label.\n   */\n  public function label(): string {\n    return '[TEST] Story';\n  }\n\n}\n", $edited);

    try {
      file_put_contents($story, $edited);
      unlink($event);

      $this->assertSame(1, $command->generate('bcg_test_generated', ['modified' => 'fail'] + $options));
      $output = $this->buffer->fetch();
      $this->assertStringContainsString('[error] bcg_test_generated/src/Entity/Node/Story.php: method getFeatured is modified.', $output);
      $this->assertSame($edited, file_get_contents($story), 'Nothing is written when the policy fails.');

      $this->assertSame(0, $command->generate('bcg_test_generated', ['missing' => 'keep-deleted'] + $options));
      $output = $this->buffer->fetch();
      $this->assertStringContainsString("kept bcg_test_generated/src/Entity/Node/Story.php\n  modified method getFeatured\n  custom method label", $output);
      $this->assertFileDoesNotExist($event);
      $this->assertSame($edited, file_get_contents($story));

      $rows = $this->statusRows($command, TRUE);
      $states = array_map(static fn(array $row): string => $row['path'] . ':' . $row['state'] . ':' . $row['member'] . ':' . $row['member_state'], $rows);
      $this->assertContains('src/Entity/Node/Story.php:modified:method getFeatured:modified', $states);
      $this->assertContains('src/Entity/Node/Story.php:modified:method label:custom', $states);
      $this->assertContains('src/Entity/Node/Event.php:missing::', $states);
      $this->assertContains('src/Entity/Node/AbstractNode.php:current::', $states);

      $this->assertSame(0, $command->generate('bcg_test_generated', ['modified' => 'overwrite'] + $options));
      $this->assertStringContainsString('created bcg_test_generated/src/Entity/Node/Event.php', $this->buffer->fetch());
      $this->assertStringContainsString('public function label(): string', (string) file_get_contents($story), 'Overwriting keeps custom members.');
      $this->assertStringNotContainsString('(bool)', (string) file_get_contents($story));
    }
    finally {
      file_put_contents($story, $originals['story']);
      file_put_contents($event, $originals['event']);
      file_put_contents($manifest, $originals['manifest']);
    }
  }

  /**
   * Tests an outdated base file is reported and updated around custom code.
   */
  public function testOutdatedBaseFile(): void {
    $command = $this->command();
    $repository = $this->container->get('bundle_class_generator.manifest_repository');
    $trait = $this->moduleDirectory() . '/src/Entity/FieldTrait.php';
    $manifest = $this->moduleDirectory() . '/' . Manifest::FILENAME;
    $original = (string) file_get_contents($trait);
    $original_manifest = (string) file_get_contents($manifest);
    $options = ['modified' => 'fail', 'missing' => 'restore', 'obsolete' => 'delete', 'dry-run' => FALSE, 'diff' => FALSE, 'check' => TRUE, 'destination' => NULL, 'templates' => NULL, 'no-tests' => TRUE];
    $outdated = str_replace('function getFieldBoolean(', 'function getFieldBooleanOld(', $original, $count);
    $this->assertSame(1, $count);
    $status = fn(): array => array_map(static fn(array $row): string => implode(':', [$row['path'], $row['state'], $row['member'], $row['member_state']]), $this->statusRows($command));

    try {
      // Record the outdated file, as a run of an earlier template would.
      $data = Yaml::decode($original_manifest);
      $data['files']['src/Entity/FieldTrait.php'] = $this->container->get(PlanRunner::class)->generator()->record($outdated);
      $data['checksum'] = ManifestRepository::checksum($data['files']);
      file_put_contents($trait, $outdated);
      file_put_contents($manifest, Yaml::encode($data));
      $repository->reset();

      $this->assertEqualsCanonicalizing([
        'src/Entity/FieldTrait.php:stale:method getFieldBoolean:new',
        'src/Entity/FieldTrait.php:stale:method getFieldBooleanOld:obsolete',
        'tests/src/Unit/BcgTestGeneratedFieldAccessorTest.php:new::',
      ], $status());
      $this->assertSame(BundleClassGeneratorCommands::EXIT_OUTDATED, $command->generate('bcg_test_generated', $options));
      $this->assertStringContainsString('updated bcg_test_generated/src/Entity/FieldTrait.php', $this->buffer->fetch());

      // A custom method in the outdated file survives the update.
      $custom = "  /**\n   * Gets the custom value.\n   */\n  protected function getCustom(): string {\n    return '[TEST] Custom';\n  }\n\n}\n";
      file_put_contents($trait, substr($outdated, 0, (int) strrpos($outdated, '}')) . $custom);
      $this->assertContains('src/Entity/FieldTrait.php:conflict:method getCustom:custom', $status());
      $this->assertSame(0, $command->generate('bcg_test_generated', ['check' => FALSE] + $options));
      $updated = (string) file_get_contents($trait);
      $this->assertStringContainsString('function getCustom()', $updated);
      $this->assertStringContainsString('function getFieldBoolean(', $updated);
      $this->assertStringNotContainsString('getFieldBooleanOld', $updated);
    }
    finally {
      file_put_contents($trait, $original);
      file_put_contents($manifest, $original_manifest);
    }
  }

  /**
   * Tests the status command prints the error of a broken manifest.
   */
  public function testStatusError(): void {
    $manifest = $this->moduleDirectory() . '/' . Manifest::FILENAME;
    $original = (string) file_get_contents($manifest);
    file_put_contents($manifest, "format: 2\n");

    try {
      $this->assertSame(1, $this->command()->status('bcg_test_generated', ['all' => FALSE, 'format' => 'table']));
      $this->assertStringContainsString('[error] bcg_test_generated/bundle_class_generator.manifest.yml has format 2.', $this->buffer->fetch());
    }
    finally {
      file_put_contents($manifest, $original);
    }
  }

  /**
   * Tests the check passes on the fixture module and fails on drift.
   */
  public function testGenerateCheck(): void {
    $command = $this->command();
    $options = ['modified' => 'keep', 'missing' => 'restore', 'obsolete' => 'delete', 'dry-run' => FALSE, 'diff' => TRUE, 'check' => TRUE, 'destination' => NULL, 'templates' => NULL, 'no-tests' => TRUE];

    $this->assertSame(0, $command->generate('bcg_test_generated', $options));
    $this->assertStringContainsString('All 10 files are current.', $this->buffer->fetch());

    // A template override changes every rendered bundle class.
    mkdir($this->scratch . '/templates');
    file_put_contents($this->scratch . '/templates/bundle-class.php.twig', "<?php\n\n// [TEST] Drift.\n");

    $this->assertSame(BundleClassGeneratorCommands::EXIT_OUTDATED, $command->generate('bcg_test_generated', ['templates' => $this->scratch . '/templates'] + $options));
    $output = $this->buffer->fetch();
    $this->assertStringContainsString('3 of 10 files are out of date.', $output);
    $this->assertStringContainsString('+// [TEST] Drift.', $output);
  }

  /**
   * Tests the check passes on a custom method in an empty interface body.
   */
  public function testGenerateCheckCustomMemberInEmptyBody(): void {
    $command = $this->command();
    $interface = $this->moduleDirectory() . '/src/Entity/Node/NodeInterface.php';
    $original = (string) file_get_contents($interface);
    $options = ['modified' => 'fail', 'missing' => 'restore', 'obsolete' => 'delete', 'dry-run' => FALSE, 'diff' => TRUE, 'check' => TRUE, 'destination' => NULL, 'templates' => NULL, 'no-tests' => TRUE];
    $edited = str_replace("{\n\n}", "{\n\n  /**\n   * Gets the custom value.\n   */\n  public function getCustom(): string;\n\n}", $original, $count);
    $this->assertSame(1, $count);

    try {
      file_put_contents($interface, $edited);

      $this->assertSame(0, $command->generate('bcg_test_generated', $options));
      $this->assertStringContainsString('All 10 files are current.', $this->buffer->fetch());

      $this->assertSame(0, $command->generate('bcg_test_generated', ['check' => FALSE] + $options));
      $this->assertSame($edited, file_get_contents($interface));
    }
    finally {
      file_put_contents($interface, $original);
    }
  }

  /**
   * Tests write failures and the warning about an edited record.
   */
  public function testWriteFailures(): void {
    $command = $this->command();
    $manifest = $this->moduleDirectory() . '/' . Manifest::FILENAME;
    $original = (string) file_get_contents($manifest);
    $options = ['modified' => 'keep', 'missing' => 'restore', 'obsolete' => 'delete', 'dry-run' => TRUE, 'diff' => FALSE, 'check' => FALSE, 'destination' => NULL, 'templates' => NULL, 'no-tests' => TRUE];

    try {
      file_put_contents($manifest, str_replace('checksum: ', "checksum: 0\nunused: ", $original));
      $this->assertSame(0, $command->generate('bcg_test_generated', $options));
      $this->assertStringContainsString('[warning] The record in bcg_test_generated/bundle_class_generator.manifest.yml does not match its checksum', $this->buffer->fetch());

      // A directory in place of the manifest cannot be written as a file.
      unlink($manifest);
      mkdir($manifest);
      $this->container->get('bundle_class_generator.manifest_repository')->reset();
      $this->assertSame(1, $command->export('bcg_test_generated', ['source-dir' => self::FIXTURE_DIR, 'entity-types' => NULL, 'exclude' => NULL, 'manual' => NULL, 'force' => FALSE]));
      $this->assertStringContainsString('[error] ', $this->buffer->fetch());
    }
    finally {
      if (is_dir($manifest)) {
        rmdir($manifest);
      }

      file_put_contents($manifest, $original);
    }

    // A file in place of the destination cannot hold module directories.
    file_put_contents($this->scratch . '/blocked', '');
    $this->container->get('bundle_class_generator.manifest_repository')->reset();
    $this->assertSame(1, $command->generate('bcg_test_generated', ['dry-run' => FALSE, 'destination' => $this->scratch . '/blocked'] + $options));
    $this->assertStringContainsString('[error] ', $this->buffer->fetch());
  }

  /**
   * Tests a module name in the checksum warning is printed as text.
   */
  public function testChecksumWarningWithControlCharacters(): void {
    // Prepare.
    $repository = $this->container->get('bundle_class_generator.manifest_repository');
    $name = "bcg_\u{009B}2K\u{202E}";
    (new \ReflectionProperty($repository, 'manifests'))->setValue($repository, [$name => new Manifest($name, $this->scratch, [], [], NULL, FALSE)]);
    $command = $this->command();

    // Act.
    (new \ReflectionMethod($command, 'warnUntrusted'))->invoke($command);

    // Assert.
    $this->assertSame("[warning] The record in bcg_\u{FFFD}2K\u{FFFD}/bundle_class_generator.manifest.yml does not match its checksum, so files were compared with fresh renders.\n", $this->buffer->fetch());
  }

  /**
   * Tests a manifest that is a symbolic link is neither written nor compared.
   */
  public function testManifestThroughLink(): void {
    $command = $this->command();
    $manifest = $this->moduleDirectory() . '/' . Manifest::FILENAME;
    $original = (string) file_get_contents($manifest);
    // The site directory is virtual, so a link to it would not resolve.
    $outside = $this->root . '/sites/simpletest/bcg-manifest-link-' . getmypid();
    $target = $outside . '/' . Manifest::FILENAME;
    $message = sprintf('[error] %s is a symbolic link, so nothing was written.', $manifest);
    $options = ['modified' => 'keep', 'missing' => 'restore', 'obsolete' => 'delete', 'dry-run' => FALSE, 'diff' => FALSE, 'check' => FALSE, 'destination' => NULL, 'templates' => NULL, 'no-tests' => TRUE];

    try {
      (new Filesystem())->mkdir($outside);
      file_put_contents($target, $original);
      unlink($manifest);
      symlink($target, $manifest);
      $this->container->get('bundle_class_generator.manifest_repository')->reset();

      $this->assertSame(1, $command->generate('bcg_test_generated', $options));
      $this->assertStringContainsString($message, $this->buffer->fetch());

      $this->assertSame(1, $command->generate('bcg_test_generated', ['dry-run' => TRUE] + $options), 'A dry run reports the link too.');
      $this->assertStringContainsString($message, $this->buffer->fetch());

      $this->assertSame(1, $command->export('bcg_test_generated', ['source-dir' => NULL, 'entity-types' => NULL, 'exclude' => NULL, 'manual' => NULL, 'force' => TRUE]));
      $this->assertStringContainsString($message, $this->buffer->fetch());

      $this->assertSame($original, file_get_contents($target));
    }
    finally {
      if (is_link($manifest)) {
        unlink($manifest);
      }

      file_put_contents($manifest, $original);
      (new Filesystem())->remove($outside);
    }
  }

  /**
   * Tests untrusted text is printed without terminal controls or tags.
   *
   * @param string $value
   *   The scheme the manifest names.
   * @param string $expected
   *   The value the output shows.
   */
  #[DataProvider('dataProviderPrintedText')]
  public function testPrintedText(string $value, string $expected): void {
    $manifest = $this->moduleDirectory() . '/' . Manifest::FILENAME;
    $original = (string) file_get_contents($manifest);
    file_put_contents($manifest, str_replace('scheme: concept_trait', 'scheme: ' . json_encode($value), $original));

    try {
      $this->assertSame(1, $this->command()->validate('bcg_test_generated', ['format' => 'table']));
      $this->assertStringContainsString('The plan names scheme "' . $expected . '".', $this->buffer->fetch());

      $this->assertSame(1, $this->command()->status('bcg_test_generated', ['all' => FALSE, 'format' => 'table']));
      $this->assertStringContainsString('The plan names scheme "' . $expected . '".', $this->buffer->fetch());
    }
    finally {
      file_put_contents($manifest, $original);
    }
  }

  /**
   * Tests the cells of a formatted result are printed as text.
   */
  #[DataProvider('dataProviderFormattedText')]
  public function testFormattedText(string $format, string $expected): void {
    // Prepare.
    $command = $this->command();
    $rows = [['label' => "<info>A</info>\e[2K\n\u{202E}", 'cardinality' => 1]];
    $manager = new FormatterManager();
    $manager->addDefaultFormatters();
    $manager->addDefaultSimplifiers();

    // Act.
    $result = (new \ReflectionMethod($command, 'rows'))->invoke($command, $rows);
    $manager->write($this->buffer, $format, $result, new FormatterOptions([FormatterOptions::FIELD_LABELS => ['label' => 'Label', 'cardinality' => 'Cardinality']]));
    $output = $this->buffer->fetch();

    // Assert.
    $this->assertStringContainsString($expected, $output);
    $this->assertDoesNotMatchRegularExpression('/[^\P{Cc}\r\n\t]/u', $output);
  }

  /**
   * Data provider for testFormattedText.
   */
  public static function dataProviderFormattedText(): \Iterator {
    $text = "<info>A</info>\u{FFFD}[2K\u{FFFD}\u{FFFD}";

    yield 'table' => ['table', $text];
    yield 'csv' => ['csv', $text];
    yield 'tsv' => ['tsv', $text];
    yield 'string' => ['string', $text];
    yield 'yaml' => ['yaml', $text];
    yield 'json' => ['json', '"cardinality": 1'];
    yield 'json tags' => ['json', '<info>A'];
  }

  /**
   * Tests the fields and status commands print names as text.
   */
  public function testCommandCells(): void {
    // Prepare.
    FieldConfig::loadByName('node', 'bcg_event', 'field_bcg_subtitle')?->set('label', '<info>Title</info>')->save();
    $command = $this->command();
    $manager = new FormatterManager();
    $manager->addDefaultFormatters();

    // Act.
    $fields = $command->fields(['source' => 'site', 'dir' => NULL, 'entity-type' => 'node', 'bundle' => 'bcg_event', 'exclude' => NULL, 'groups' => FALSE, 'format' => 'table']);
    $manager->write($this->buffer, 'table', $fields, new FormatterOptions());
    $fields_output = $this->buffer->fetch();
    $status = $command->status('bcg_test_generated', ['all' => TRUE, 'format' => 'table']);
    $manager->write($this->buffer, 'table', $status, new FormatterOptions());

    // Assert.
    $this->assertStringContainsString('<info>Title</info>', $fields_output);
    $this->assertStringContainsString('src/Entity/Node/Story.php', $this->buffer->fetch());
  }

  /**
   * Tests a bundle name and a file path are cleaned before they are printed.
   */
  public function testCommandCellsWithControlCharacters(): void {
    // Prepare.
    NodeType::create(['type' => "bcg_\e[2K", 'name' => '[TEST] Control'])->save();
    FieldConfig::create(['field_name' => 'field_bcg_subtitle', 'entity_type' => 'node', 'bundle' => "bcg_\e[2K", 'label' => '[TEST] Subtitle'])->save();
    $manifest = $this->moduleDirectory() . '/' . Manifest::FILENAME;
    $original = (string) file_get_contents($manifest);
    $data = Yaml::decode($original);
    $data['plan']['bundles']['node.bcg_story']['class'] = "Sto\u{202E}ry";

    // Act.
    try {
      file_put_contents($manifest, Yaml::encode($data));
      $status = $this->statusRows($this->command());
    }
    finally {
      file_put_contents($manifest, $original);
    }

    $fields = $this->fieldRows($this->command(), ['source' => 'site', 'dir' => NULL, 'entity-type' => 'node', 'bundle' => NULL, 'exclude' => NULL, 'groups' => FALSE, 'format' => 'table']);

    // Assert.
    $this->assertContains("src/Entity/Node/Sto\u{FFFD}ry.php", array_column($status, 'path'));
    $this->assertContains("bcg_\u{FFFD}[2K", array_column($fields, 'bundle'));
  }

  /**
   * Data provider for testPrintedText.
   */
  public static function dataProviderPrintedText(): \Iterator {
    yield 'escape sequence' => ["x\e[2Ky", "x\u{FFFD}[2Ky"];
    yield 'carriage return' => ["x\ry", "x\u{FFFD}y"];
    yield 'C1 control and bidi override' => ["x\u{009B}2K\u{202E}y", "x\u{FFFD}2K\u{FFFD}y"];
    yield 'console tag' => ['<info>x</info>', '<info>x</info>'];
    yield 'line breaks, tab and non-ASCII text' => ["é\r\n\tx\n", "é\r\n\tx\n"];
  }

  /**
   * Tests listing the schemes.
   */
  public function testSchemes(): void {
    $this->assertSame(0, $this->command()->schemes());
    $this->assertStringStartsWith('concept_trait  An abstract class per entity type', $this->buffer->fetch());
  }

  /**
   * Tests the coverage report and its check.
   */
  public function testCoverage(): void {
    $command = $this->command();
    $options = ['source' => 'site', 'dir' => NULL, 'module' => NULL, 'entity-type' => 'node', 'bundle' => NULL, 'exclude' => NULL, 'show' => 'all', 'check' => TRUE, 'site-modules' => 'bcg_test_generated', 'format' => 'table'];

    $this->assertSame(0, $command->coverage($options));
    $this->assertStringContainsString('4 covered, 0 uncovered, 0 excluded, 0 stale.', $this->buffer->fetch());

    $this->assertSame(0, $command->coverage(['source' => 'dir', 'dir' => self::FIXTURE_DIR, 'format' => 'markdown'] + $options), 'The literal field names in generated bodies are found.');
    $this->assertStringContainsString('## Coverage per bundle', $this->buffer->fetch());

    $this->assertSame(0, $command->coverage(['show' => 'uncovered'] + $options));
    $this->assertSame("Coverage per bundle\n\nNo uncovered fields.\n\n4 covered, 0 uncovered, 0 excluded, 0 stale.\n", $this->buffer->fetch());
    $this->assertSame(1, $command->coverage(['show' => 'missing'] + $options));
    $this->assertStringContainsString('[error] --show is "missing". Use all, covered, uncovered, excluded, stale.', $this->buffer->fetch());
    $this->assertSame(1, $command->coverage(['source' => 'dri'] + $options));
    $this->assertStringContainsString('[error] --source is "dri". Use site, dir.', $this->buffer->fetch());
    $this->assertSame(1, $command->coverage(['format' => 'yaml'] + $options));
    $this->assertStringContainsString('[error] --format is "yaml". Use table, json, markdown.', $this->buffer->fetch());

    FieldStorageConfig::create(['field_name' => 'field_bcg_extra', 'entity_type' => 'node', 'type' => 'string'])->save();
    FieldConfig::create(['field_name' => 'field_bcg_extra', 'entity_type' => 'node', 'bundle' => 'bcg_story', 'label' => '[TEST] Extra'])->save();

    $this->assertSame(1, $command->coverage(['format' => 'json'] + $options));
    $this->assertStringContainsString('node.bcg_story: field_bcg_extra has no accessor.', $this->buffer->fetch());
    $this->assertSame(0, $command->coverage(['check' => FALSE] + $options), 'Without the check, a gap is only reported.');
    $this->buffer->fetch();

    $this->assertSame(1, $command->coverage(['source' => 'dir', 'dir' => 'modules/missing'] + $options));
    $this->assertStringContainsString('[error] Cannot read the config directory', $this->buffer->fetch());

    $manifest = $this->moduleDirectory() . '/' . Manifest::FILENAME;
    $original = (string) file_get_contents($manifest);

    try {
      file_put_contents($manifest, "format: 2\n");
      $this->container->get('bundle_class_generator.manifest_repository')->reset();
      $this->assertSame(1, $command->coverage(['check' => FALSE] + $options), 'A manifest that does not load fails instead of losing its exclusions.');
      $this->assertStringContainsString('[error] bcg_test_generated/bundle_class_generator.manifest.yml has format 2.', $this->buffer->fetch());
    }
    finally {
      file_put_contents($manifest, $original);
    }
  }

  /**
   * Tests the fields and coverage commands print the error of a wrong source.
   *
   * @param array<string, mixed> $options
   *   The options both commands take.
   * @param string $expected
   *   The error, where '%s' is the Drupal root.
   */
  #[DataProvider('dataProviderSourceErrors')]
  public function testSourceErrors(array $options, string $expected): void {
    $command = $this->command();
    $options += ['source' => 'site', 'dir' => NULL, 'entity-type' => 'node', 'bundle' => NULL, 'exclude' => NULL, 'format' => 'table'];
    $error = '[error] ' . sprintf($expected, $this->root) . "\n";

    $this->assertSame(1, $command->fields($options + ['groups' => FALSE]));
    $this->assertSame($error, $this->buffer->fetch());

    $this->assertSame(1, $command->coverage($options + ['module' => NULL, 'show' => 'all', 'check' => FALSE, 'site-modules' => NULL]));
    $this->assertSame($error, $this->buffer->fetch());
  }

  /**
   * Data provider for testSourceErrors.
   */
  public static function dataProviderSourceErrors(): \Iterator {
    yield 'unknown source' => [['source' => 'dri'], '--source is "dri". Use site, dir.'];
    yield 'unknown entity type on the site' => [['entity-type' => 'missing'], 'Entity type missing does not exist.'];
    yield 'unknown entity type after a known one' => [['entity-type' => 'node,missing'], 'Entity type missing does not exist.'];
    yield 'unknown entity type with a config directory' => [['source' => 'dir', 'dir' => self::FIXTURE_DIR, 'entity-type' => 'missing'], 'Entity type missing does not exist.'];
    yield 'control character in the entity type' => [['entity-type' => "missing\e[2K"], "Entity type missing\u{FFFD}[2K does not exist."];
    yield 'entity type that cannot hold fields' => [['entity-type' => 'node_type'], 'Entity type node_type cannot hold fields.'];
    yield 'config directory not given' => [['source' => 'dir'], '--source=dir needs --dir. Name the config directory to read.'];
    yield 'empty config directory option' => [['source' => 'dir', 'dir' => ''], '--source=dir needs --dir. Name the config directory to read.'];
    yield 'unreadable config directory' => [['source' => 'dir', 'dir' => 'modules/missing'], 'Cannot read the config directory %s/modules/missing.'];
  }

  /**
   * Tests entity types without a field to list are not errors.
   */
  #[DataProvider('dataProviderEntityTypesWithoutRows')]
  public function testEntityTypesWithoutRows(string $source, string $entity_type): void {
    $command = $this->command();
    $options = ['source' => $source, 'dir' => self::FIXTURE_DIR, 'entity-type' => $entity_type, 'bundle' => NULL, 'exclude' => NULL, 'format' => 'table'];

    $this->assertSame([], $this->fieldRows($command, $options + ['groups' => TRUE]));
    $this->assertSame(0, $command->coverage($options + ['module' => NULL, 'show' => 'all', 'check' => TRUE, 'site-modules' => NULL]));
    $this->assertStringContainsString('No fields.', $this->buffer->fetch());
  }

  /**
   * Data provider for testEntityTypesWithoutRows.
   */
  public static function dataProviderEntityTypesWithoutRows(): \Iterator {
    yield 'content entity type on the site' => ['site', 'user'];
    yield 'content entity type with a config directory' => ['dir', 'user'];
    yield 'config entity type with a config directory' => ['dir', 'node_type'];
  }

  /**
   * Tests the fields command does not catch an internal fault.
   *
   * @param class-string<\Exception> $class
   *   The exception class of the fault.
   */
  #[DataProvider('dataProviderFieldsInternalFault')]
  public function testFieldsInternalFault(string $class): void {
    $fault = new $class('[TEST] Fault');
    $bundle_info = $this->createMock(EntityTypeBundleInfoInterface::class);
    $bundle_info->method('getBundleInfo')->willThrowException($fault);
    $this->container->set('entity_type.bundle.info', $bundle_info);

    $this->expectExceptionObject($fault);

    $this->command()->fields(['source' => 'site', 'dir' => NULL, 'entity-type' => 'node', 'bundle' => NULL, 'exclude' => NULL, 'groups' => FALSE, 'format' => 'table']);
  }

  /**
   * Data provider for testFieldsInternalFault.
   */
  public static function dataProviderFieldsInternalFault(): \Iterator {
    yield 'runtime exception' => [\RuntimeException::class];
    yield 'invalid argument exception' => [\InvalidArgumentException::class];
  }

  /**
   * Tests drawing the diagram to the output and to a file.
   */
  public function testDiagram(): void {
    $command = $this->command();
    $options = ['format' => 'mermaid', 'entity-type' => 'node', 'bundle' => 'bcg_story', 'module' => NULL, 'methods' => TRUE, 'output' => NULL];

    $this->assertSame(0, $command->diagram($options));
    $this->assertStringContainsString('class Drupal_bcg_test_generated_Entity_Node_Story["Story"]', $this->buffer->fetch());

    $this->assertSame(1, $command->diagram(['format' => 'png'] + $options));
    $this->assertStringContainsString('[error] --format is "png". Use ascii, mermaid.', $this->buffer->fetch());

    $file = $this->scratch . '/diagram.txt';
    $this->assertSame(0, $command->diagram(['format' => 'ascii', 'output' => $file] + $options));
    $this->assertStringContainsString('Drupal\bcg_test_generated\Entity\Node\Story (node.bcg_story)', (string) file_get_contents($file));
    $this->buffer->fetch();

    // The site directory is virtual, so a link needs a directory on disk.
    $directory = $this->root . '/sites/simpletest/bcg-diagram-link-' . getmypid();

    try {
      (new Filesystem())->dumpFile($directory . '/target.txt', 'outside');
      symlink($directory . '/target.txt', $directory . '/diagram.txt');
      $this->assertSame(1, $command->diagram(['output' => $directory . '/diagram.txt'] + $options));
      $this->assertStringContainsString('/diagram.txt is a symbolic link, so nothing was written.', $this->buffer->fetch());
      $this->assertSame('outside', file_get_contents($directory . '/target.txt'));
    }
    finally {
      (new Filesystem())->remove($directory);
    }

    // A file cannot be written below a path that is itself a file.
    $this->assertSame(1, $command->diagram(['output' => $file . '/diagram.txt'] + $options));
    $this->assertStringContainsString('[error] ', $this->buffer->fetch());
  }

  /**
   * Tests the migration report and its failure on a module without classes.
   */
  public function testMigrationReport(): void {
    $command = $this->command();

    $this->assertSame(0, $command->migrationReport('bcg_test_generated', ['entity-type' => 'node', 'bundle' => NULL, 'format' => 'table']));
    $this->assertStringContainsString('No bundle is claimed by a class other than the generated one.', $this->buffer->fetch());

    $this->assertSame(1, $command->migrationReport('bcg_test_generated', ['entity-type' => NULL, 'bundle' => NULL, 'format' => 'yaml']));
    $this->assertStringContainsString('[error] --format is "yaml". Use table, json, markdown.', $this->buffer->fetch());

    $this->assertSame(1, $command->migrationReport('bundle_class_generator', ['entity-type' => NULL, 'bundle' => NULL, 'format' => 'json']));
    $this->assertStringContainsString('[error] Module bundle_class_generator has no bundle_class_generator.manifest.yml.', $this->buffer->fetch());
  }

  /**
   * Tests the diagram and migration commands reject an unknown entity type.
   */
  #[DataProvider('dataProviderReportUnknownEntityType')]
  public function testReportUnknownEntityType(string $entity_type, string $expected): void {
    $command = $this->command();
    $options = ['entity-type' => $entity_type, 'bundle' => NULL];
    $file = $this->scratch . '/diagram.txt';

    foreach ([NULL, $file] as $output) {
      $this->assertSame(1, $command->diagram($options + ['format' => 'ascii', 'module' => NULL, 'methods' => FALSE, 'output' => $output]));
      $this->assertSame($expected, $this->buffer->fetch());
    }

    $this->assertFileDoesNotExist($file);

    $this->assertSame(1, $command->migrationReport('bcg_test_generated', $options + ['format' => 'table']));
    $this->assertSame($expected, $this->buffer->fetch());
  }

  /**
   * Data provider for testReportUnknownEntityType.
   */
  public static function dataProviderReportUnknownEntityType(): \Iterator {
    yield 'only entity type' => ['missing', "[error] Entity type missing does not exist.\n"];
    yield 'after a known entity type' => ['node,missing', "[error] Entity type missing does not exist.\n"];
    yield 'control character' => ["missing\e[2K", "[error] Entity type missing\u{FFFD}[2K does not exist.\n"];
  }

  /**
   * Tests an existing entity type without bundle classes is not an error.
   */
  #[DataProvider('dataProviderReportWithoutBundleClasses')]
  public function testReportWithoutBundleClasses(string $entity_type): void {
    $command = $this->command();
    $options = ['entity-type' => $entity_type, 'bundle' => NULL];

    $this->assertSame(0, $command->diagram($options + ['format' => 'ascii', 'module' => NULL, 'methods' => FALSE, 'output' => NULL]));
    $this->assertSame('', $this->buffer->fetch());

    $this->assertSame(0, $command->migrationReport('bcg_test_generated', $options + ['format' => 'table']));
    $this->assertSame("No bundle is claimed by a class other than the generated one.\n", $this->buffer->fetch());
  }

  /**
   * Data provider for testReportWithoutBundleClasses.
   */
  public static function dataProviderReportWithoutBundleClasses(): \Iterator {
    yield 'content entity type' => ['user'];
    yield 'config entity type' => ['node_type'];
  }

  /**
   * Creates the command with a fresh output buffer.
   */
  protected function command(): BundleClassGeneratorCommands {
    $command = BundleClassGeneratorCommands::create($this->container);
    $this->buffer = new BufferedOutput();
    $command->setInput(new ArrayInput([]));
    $command->setOutput($this->buffer);

    return $command;
  }

  /**
   * Runs the fields command and gets its rows.
   *
   * @param \Drupal\bundle_class_generator\Drush\Commands\BundleClassGeneratorCommands $command
   *   The command.
   * @param array<string, mixed> $options
   *   The command options.
   *
   * @return array<array<string, int|string>>
   *   The rows, keyed by field.
   */
  protected function fieldRows(BundleClassGeneratorCommands $command, array $options): array {
    $rows = $command->fields($options);
    $this->assertInstanceOf(LiteralRows::class, $rows);

    return $rows->getArrayCopy();
  }

  /**
   * Runs the status command on the fixture module and gets its rows.
   *
   * @return array<array<string, int|string>>
   *   The rows, keyed by field.
   */
  protected function statusRows(BundleClassGeneratorCommands $command, bool $all = FALSE): array {
    $rows = $command->status('bcg_test_generated', ['all' => $all, 'format' => 'table']);
    $this->assertInstanceOf(LiteralRows::class, $rows);

    return $rows->getArrayCopy();
  }

  /**
   * Gets the manifest path of the module that holds the legacy classes.
   */
  protected function legacyManifest(): string {
    return $this->root . '/' . $this->container->get('extension.list.module')->getPath('bcg_test_legacy') . '/' . Manifest::FILENAME;
  }

  /**
   * Gets the directory of the fixture module.
   */
  protected function moduleDirectory(): string {
    return $this->root . '/' . $this->container->get('extension.list.module')->getPath('bcg_test_generated');
  }

}
