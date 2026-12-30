<?php

declare(strict_types=1);

namespace Drupal\Tests\bundle_class_generator\Functional;

use Drupal\bundle_class_generator\Accessor\AccessorKinds;
use Drupal\bundle_class_generator\Drush\Commands\BundleClassGeneratorCommands;
use Drupal\Component\Serialization\Yaml;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\taxonomy\Entity\Vocabulary;
use Drupal\Tests\BrowserTestBase;
use Drupal\Tests\bundle_class_generator\Traits\LinterTrait;
use Drush\TestTraits\DrushTestTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Symfony\Component\Finder\Finder;

/**
 * Runs the Drush commands from a plan to working bundle classes.
 *
 * The site matches the use case in README.md: 'article' and 'event' share
 * 'field_subtitle', only 'article' carries 'field_tags' and only 'event'
 * carries 'field_venue'. The classes go into a 'yoursite_entity' module in the
 * test site's directory.
 */
#[CoversClass(BundleClassGeneratorCommands::class)]
#[Group('bundle_class_generator')]
#[RunTestsInSeparateProcesses]
class DrushCommandsTest extends BrowserTestBase {

  use DrushTestTrait;
  use LinterTrait;

  /**
   * The fixture config directory, relative to the Drupal root.
   */
  protected const string FIXTURE_DIR = 'modules/custom/bundle_class_generator/tests/fixtures/config';

  /**
   * The files 'bcg:generate' writes, in the order it lists them.
   */
  protected const array FILES = [
    'src/Entity/FieldTrait.php',
    'src/Entity/BundleGuardTrait.php',
    'src/Entity/Node/NodeInterface.php',
    'src/Entity/Node/AbstractNode.php',
    'src/Entity/Node/SubtitleFieldInterface.php',
    'src/Entity/Node/SubtitleFieldTrait.php',
    'src/Entity/Node/Article.php',
    'src/Entity/Node/Event.php',
    'tests/src/Unit/YoursiteEntityFieldAccessorTest.php',
  ];

  /**
   * The type, storage settings and cardinality of a field per accessor kind.
   */
  protected const array KIND_FIELDS = [
    'bool' => ['boolean', [], 1],
    'date' => ['datetime', [], 1],
    'daterange' => ['daterange', [], 1],
    'entities' => ['entity_reference', ['target_type' => 'taxonomy_term'], -1],
    'entity' => ['entity_reference', ['target_type' => 'user'], 1],
    'image' => ['image', [], 1],
    'int' => ['integer', [], 1],
    'link' => ['link', [], 1],
    'links' => ['link', [], -1],
    'string' => ['string', [], 1],
    'strings' => ['string', [], -1],
    'text' => ['text_long', [], 1],
  ];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['node', 'field', 'text', 'taxonomy', 'datetime_range', 'link', 'image', 'bundle_class_generator'];

  /**
   * The absolute directory of the module that receives the classes.
   */
  protected string $moduleDirectory;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    Vocabulary::create(['vid' => 'tags', 'name' => 'Tags'])->save();
    NodeType::create(['type' => 'article', 'name' => 'Article'])->save();
    NodeType::create(['type' => 'event', 'name' => 'Event'])->save();

    $fields = [
      'field_subtitle' => ['string', [], ['article', 'event']],
      'field_venue' => ['string', [], ['event']],
      'field_tags' => ['entity_reference', ['target_type' => 'taxonomy_term'], ['article']],
    ];

    foreach ($fields as $field_name => [$type, $settings, $bundles]) {
      $this->createNodeField($field_name, $type, $settings, $type === 'entity_reference' ? -1 : 1, $bundles);
    }

    // A module in the site directory is discovered by this test site only.
    $this->moduleDirectory = $this->root . '/' . $this->siteDirectory . '/modules/yoursite_entity';
    mkdir($this->moduleDirectory, 0777, TRUE);
    file_put_contents($this->moduleDirectory . '/yoursite_entity.info.yml', "name: Site entity\ntype: module\ncore_version_requirement: ^11 || ^12\ndependencies:\n  - drupal:node\n  - drupal:taxonomy\n");
    $this->drush('cache:rebuild');
  }

  /**
   * Tests planning, generating, registering and using the bundle classes.
   */
  public function testPlanToBundleClasses(): void {
    $this->drush('bcg:plan', ['yoursite_entity']);
    $this->assertStringContainsString('Created yoursite_entity/bundle_class_generator.manifest.yml.', $this->getOutput());

    $plan = Yaml::decode((string) file_get_contents($this->moduleDirectory . '/bundle_class_generator.manifest.yml'))['plan'];
    $this->assertSame(['node' => ['prefixes' => ['field_']]], $plan['entity_types']);
    $this->assertSame(['Subtitle' => ['scope' => 'node', 'methods' => ['Subtitle' => ['node' => 'field_subtitle']]]], $plan['concepts']);

    // A second run keeps the plan.
    $this->drush('bcg:plan', ['yoursite_entity'], [], NULL, NULL, 1);
    $this->assertStringContainsString('Module yoursite_entity already has a bundle_class_generator.manifest.yml.', $this->getOutput());

    $this->drush('bcg:validate', ['yoursite_entity']);
    $this->assertSame('The plan is valid.', $this->getOutput());

    $this->drush('bcg:generate', ['yoursite_entity']);
    $output = $this->getOutput();

    foreach (self::FILES as $file) {
      $this->assertStringContainsString('created yoursite_entity/' . $file, $output);
      $this->assertFileExists($this->moduleDirectory . '/' . $file);
    }

    $this->assertGeneratedCode('src/Entity/Node/AbstractNode.php', ['abstract class AbstractNode extends Node implements NodeInterface {', 'use BundleGuardTrait;', 'use FieldTrait;']);
    $this->assertGeneratedCode('src/Entity/Node/SubtitleFieldInterface.php', ['interface SubtitleFieldInterface {', 'public function getSubtitle(): ?string;', 'public function setSubtitle(?string $value): static;']);
    $this->assertGeneratedCode('src/Entity/Node/SubtitleFieldTrait.php', ['trait SubtitleFieldTrait {', 'public function getSubtitle(): ?string {']);
    $this->assertGeneratedCode('src/Entity/Node/Article.php', ['#[Bundle(', 'class Article extends AbstractNode implements SubtitleFieldInterface {', 'use SubtitleFieldTrait;', "public const string BUNDLE = 'article';", 'public function getTags(): array {', 'public function setTags(array $values): static {']);
    $this->assertGeneratedCode('src/Entity/Node/Event.php', ['class Event extends AbstractNode implements SubtitleFieldInterface {', "public const string BUNDLE = 'event';", 'public function getVenue(): ?string {', 'public function setVenue(?string $value): static {']);

    $this->drush('bcg:generate', ['yoursite_entity'], ['check' => NULL]);
    $this->assertStringContainsString('files are current.', $this->getOutput());

    // Install the module so Drupal loads the classes for their bundles.
    $this->drush('pm:install', ['yoursite_entity']);
    $this->drush('cache:rebuild');

    $this->drush('bcg:diagram', [], ['entity-type' => 'node', 'module' => 'yoursite_entity']);
    $this->assertSame(implode("\n", [
      'Drupal\yoursite_entity\Entity\Node\Article (node.article)',
      '|-- extends Drupal\yoursite_entity\Entity\Node\AbstractNode',
      '|-- implements',
      '|   |-- Drupal\yoursite_entity\Entity\Node\NodeInterface',
      '|   `-- Drupal\yoursite_entity\Entity\Node\SubtitleFieldInterface',
      '`-- uses traits from yoursite_entity',
      '    |-- Drupal\yoursite_entity\Entity\Node\SubtitleFieldTrait',
      '    |-- Drupal\yoursite_entity\Entity\BundleGuardTrait',
      '    `-- Drupal\yoursite_entity\Entity\FieldTrait',
      '',
      'Drupal\yoursite_entity\Entity\Node\Event (node.event)',
      '|-- extends Drupal\yoursite_entity\Entity\Node\AbstractNode',
      '|-- implements',
      '|   |-- Drupal\yoursite_entity\Entity\Node\NodeInterface',
      '|   `-- Drupal\yoursite_entity\Entity\Node\SubtitleFieldInterface',
      '`-- uses traits from yoursite_entity',
      '    |-- Drupal\yoursite_entity\Entity\Node\SubtitleFieldTrait',
      '    |-- Drupal\yoursite_entity\Entity\BundleGuardTrait',
      '    `-- Drupal\yoursite_entity\Entity\FieldTrait',
    ]), $this->getOutput());

    // Read and write fields through the generated methods, as README.md does.
    $this->drush('php:eval', ['$node = ' . Node::class . '::create(["type" => "event", "title" => "Launch"]); $node->setSubtitle("Q3")->setVenue("Town hall")->save(); $loaded = ' . Node::class . '::load($node->id()); print get_class($loaded) . "|" . ($loaded instanceof \Drupal\yoursite_entity\Entity\Node\SubtitleFieldInterface ? $loaded->getSubtitle() : "") . "|" . $loaded->getVenue();']);
    $this->assertSame('Drupal\yoursite_entity\Entity\Node\Event|Q3|Town hall', $this->getOutput());

    foreach (['bcg:diagram' => [], 'bcg:migration' => ['yoursite_entity']] as $command => $arguments) {
      $this->drush($command, $arguments, ['entity-type' => 'missing'], NULL, NULL, 1);
      $this->assertSame('[error] Entity type missing does not exist.', $this->getOutput(), $command);
    }

    $this->assertPassesLinters(dirname($this->moduleDirectory));
  }

  /**
   * Tests renaming a bundle class only in letter case.
   *
   * The preview differs between a case-sensitive and a case-insensitive
   * filesystem. The files after the run are the same on both.
   */
  public function testRenameClassInLetterCase(): void {
    $this->drush('bcg:plan', ['yoursite_entity']);
    $this->drush('bcg:generate', ['yoursite_entity']);

    $directory = $this->moduleDirectory . '/src/Entity/Node';
    $manifest_file = $this->moduleDirectory . '/bundle_class_generator.manifest.yml';
    $manifest = Yaml::decode((string) file_get_contents($manifest_file));
    $manifest['plan']['bundles']['node.event']['class'] = 'EVENT';
    file_put_contents($manifest_file, Yaml::encode($manifest));

    $this->drush('bcg:generate', ['yoursite_entity'], ['dry-run' => NULL]);
    $this->assertMatchesRegularExpression('#^(created|updated) yoursite_entity/src/Entity/Node/EVENT\.php$#m', $this->getOutput());
    $this->drush('bcg:generate', ['yoursite_entity'], ['check' => NULL], NULL, NULL, BundleClassGeneratorCommands::EXIT_OUTDATED);
    $this->assertContains('Event.php', scandir($directory) ?: [], 'A preview renames nothing.');

    $this->drush('bcg:generate', ['yoursite_entity']);
    $names = scandir($directory) ?: [];
    $this->assertContains('EVENT.php', $names);
    $this->assertNotContains('Event.php', $names);
    $this->assertGeneratedCode('src/Entity/Node/EVENT.php', ['class EVENT extends AbstractNode implements SubtitleFieldInterface {', 'public function getVenue(): ?string {']);

    $files = Yaml::decode((string) file_get_contents($manifest_file))['files'];
    $this->assertArrayHasKey('src/Entity/Node/EVENT.php', $files);
    $this->assertArrayNotHasKey('src/Entity/Node/Event.php', $files);

    $this->drush('bcg:generate', ['yoursite_entity'], ['check' => NULL]);
    $this->assertStringContainsString('files are current.', $this->getOutput());
  }

  /**
   * Tests that a namespace outside the module is printed as an error.
   */
  public function testNamespaceOutsideModule(): void {
    $this->drush('bcg:plan', ['yoursite_entity']);

    $manifest_file = $this->moduleDirectory . '/bundle_class_generator.manifest.yml';
    $manifest = Yaml::decode((string) file_get_contents($manifest_file));
    $manifest['plan']['namespace'] = 'Drupal\other\Entity';
    file_put_contents($manifest_file, Yaml::encode($manifest));
    $error = '[error] Layer yoursite_entity has "namespace" "Drupal\other\Entity", which is outside the module. Use a namespace under the module, such as "namespace: Drupal\yoursite_entity\Entity".';

    $this->drush('bcg:validate', [], [], NULL, NULL, 1);
    $this->assertSame($error, $this->getOutput());

    $this->drush('bcg:generate', [], [], NULL, NULL, 1);
    $this->assertSame($error, $this->getOutput());
    $this->assertDirectoryDoesNotExist($this->moduleDirectory . '/src');

    // The error goes to stderr, so the formatted output stays empty.
    foreach (['table', 'json'] as $format) {
      $this->drush('bcg:status', [], ['format' => $format], NULL, NULL, 1);
      $this->assertSame('', $this->getOutput(), $format);
      $this->assertSame($error, trim($this->getErrorOutput()), $format);
    }

    $manifest['plan']['namespace'] = 'Drupal\yoursite_entity\Entity';
    file_put_contents($manifest_file, Yaml::encode($manifest));
    $this->drush('bcg:status', [], ['format' => 'json']);
    $rows = json_decode($this->getOutput(), TRUE, 512, JSON_THROW_ON_ERROR);
    $this->assertContains('src/Entity/FieldTrait.php', array_column($rows, 'path'));
  }

  /**
   * Tests that a label with a console tag is listed as text.
   */
  public function testFieldsPrintLabelsAsText(): void {
    FieldConfig::loadByName('node', 'event', 'field_venue')?->set('label', '<info>Venue</info>')->save();

    foreach (['table', 'json', 'csv'] as $format) {
      $this->drush('bcg:fields', [], ['entity-type' => 'node', 'bundle' => 'event', 'format' => $format]);
      $this->assertStringContainsString($format === 'json' ? '<info>Venue' : '<info>Venue</info>', $this->getOutput(), $format);
    }

    $this->drush('bcg:fields', [], ['entity-type' => 'node', 'bundle' => 'event', 'field' => 'label']);
    $this->assertStringContainsString('<info>Venue</info>', $this->getOutput());
  }

  /**
   * Tests the fields command prints rows to stdout and errors to stderr.
   */
  public function testFieldsOutput(): void {
    $errors = [
      '[error] Entity type missing does not exist.' => ['entity-type' => 'missing'],
      '[error] --source=dir needs --dir. Name the config directory to read.' => ['source' => 'dir'],
      '[error] Cannot read the config directory ' . $this->root . '/modules/missing.' => ['source' => 'dir', 'dir' => 'modules/missing'],
    ];

    foreach ($errors as $error => $options) {
      foreach (['table', 'json'] as $format) {
        $this->drush('bcg:fields', [], $options + ['format' => $format], NULL, NULL, 1);
        $this->assertSame('', $this->getOutput(), $format);
        $this->assertSame($error, trim($this->getErrorOutput()), $format);
      }
    }

    $this->drush('bcg:fields', [], ['entity-type' => 'node', 'format' => 'json']);
    $rows = json_decode($this->getOutput(), TRUE, 512, JSON_THROW_ON_ERROR);
    $this->assertSame(['field_subtitle', 'field_tags', 'field_subtitle', 'field_venue'], array_column($rows, 'field'));
    $this->assertSame('', trim($this->getErrorOutput()));

    $this->drush('bcg:fields', [], ['bundle' => 'missing', 'format' => 'table']);
    $this->assertStringContainsString('Entity type', $this->getOutput());
    $this->assertStringNotContainsString('<info>', $this->getOutput());
    $this->drush('bcg:fields', [], ['bundle' => 'missing', 'format' => 'json']);
    $this->assertSame('[]', $this->getOutput());

    $this->drush('bcg:coverage', [], ['entity-type' => 'missing'], NULL, NULL, 1);
    $this->assertSame('[error] Entity type missing does not exist.', $this->getOutput());

    foreach ([[], ['dir' => '']] as $options) {
      $this->drush('bcg:coverage', [], $options + ['source' => 'dir', 'check' => NULL], NULL, NULL, 1);
      $this->assertSame('[error] --source=dir needs --dir. Name the config directory to read.', $this->getOutput());
    }
  }

  /**
   * Tests planning and generating from a config directory a theme could ship.
   *
   * A config directory source defaults to 'fill_in' registration, so the
   * classes carry no #[Bundle] and a generated alter hook registers them.
   */
  public function testPlanFromConfigDirectory(): void {
    $this->drush('bcg:plan', ['yoursite_entity'], ['source-dir' => self::FIXTURE_DIR, 'entity-types' => 'node', 'exclude' => 'field_bcg_featured']);
    $this->assertStringContainsString('Created yoursite_entity/bundle_class_generator.manifest.yml.', $this->getOutput());

    $plan = Yaml::decode((string) file_get_contents($this->moduleDirectory . '/bundle_class_generator.manifest.yml'))['plan'];
    $this->assertSame('dir', $plan['source']);
    $this->assertSame(self::FIXTURE_DIR, $plan['source_dir']);
    $this->assertSame('fill_in', $plan['registration']);
    $this->assertSame(['node' => ['prefixes' => ['field_bcg_']]], $plan['entity_types']);
    $this->assertSame(['bcg_'], $plan['bundle_prefixes']);
    $this->assertSame(['field_bcg_featured'], $plan['exclude']);

    $this->drush('bcg:generate', ['yoursite_entity']);
    $output = $this->getOutput();
    $files = [
      'src/Entity/Node/SubtitleFieldInterface.php',
      'src/Entity/Node/SubtitleFieldTrait.php',
      'src/Entity/Node/Event.php',
      'src/Entity/Node/Story.php',
      'src/Hook/EntityBundleInfoAlterHook.php',
      'tests/src/Unit/YoursiteEntityFieldAccessorTest.php',
    ];

    foreach ($files as $file) {
      $this->assertStringContainsString('created yoursite_entity/' . $file, $output);
    }

    $this->assertGeneratedCode('src/Entity/Node/Event.php', ['class Event extends AbstractNode implements SubtitleFieldInterface {', 'public function getOrganiser(): ?UserInterface {']);
    $this->assertGeneratedCode('src/Hook/EntityBundleInfoAlterHook.php', ['final class EntityBundleInfoAlterHook {', "#[Hook('entity_bundle_info_alter')]", 'Event::class,', 'Story::class,']);
    $this->assertStringNotContainsString('#[Bundle(', (string) file_get_contents($this->moduleDirectory . '/src/Entity/Node/Story.php'));
    $this->assertStringNotContainsString('Featured', (string) file_get_contents($this->moduleDirectory . '/src/Entity/Node/Story.php'), 'An excluded field gets no accessor.');

    $this->assertPassesLinters(dirname($this->moduleDirectory));
  }

  /**
   * Tests that the code of every accessor kind passes PHPCS and PHPStan.
   *
   * Both bundles share 1 field of each kind, which a concept interface and
   * trait read. 'event' has 1 more field of each kind, which its class reads.
   */
  public function testEveryAccessorKindPassesLinters(): void {
    $this->assertEqualsCanonicalizing(AccessorKinds::KINDS, array_keys(self::KIND_FIELDS), 'Every accessor kind has a field.');

    foreach (self::KIND_FIELDS as $kind => [$type, $settings, $cardinality]) {
      $this->createNodeField('field_shared_' . $kind, $type, $settings, $cardinality, ['article', 'event']);
      $this->createNodeField('field_own_' . $kind, $type, $settings, $cardinality, ['event']);
    }

    $this->drush('bcg:plan', ['yoursite_entity']);

    $manifest_file = $this->moduleDirectory . '/bundle_class_generator.manifest.yml';
    $manifest = Yaml::decode((string) file_get_contents($manifest_file));
    $manifest['plan']['id_getters'] = ['field_shared_entities' => 'SharedEntitiesIds', 'field_own_entities' => 'OwnEntitiesIds'];
    file_put_contents($manifest_file, Yaml::encode($manifest));

    $this->drush('bcg:generate', ['yoursite_entity']);

    foreach (array_keys(self::KIND_FIELDS) as $kind) {
      $this->assertGeneratedCode('src/Entity/Node/SharedBoolFieldInterface.php', ['public function getShared' . ucfirst($kind) . '(']);
      $this->assertGeneratedCode('src/Entity/Node/SharedBoolFieldTrait.php', ['public function getShared' . ucfirst($kind) . '(']);
      $this->assertGeneratedCode('src/Entity/Node/Event.php', ['public function getOwn' . ucfirst($kind) . '(']);
    }

    $this->assertGeneratedCode('src/Entity/Node/SharedBoolFieldTrait.php', ['public function getSharedEntitiesIds(): array {']);
    $this->assertGeneratedCode('src/Entity/Node/Event.php', ['public function getOwnEntitiesIds(): array {']);

    $this->assertPassesLinters(dirname($this->moduleDirectory));
  }

  /**
   * Tests that a class extending a lower layer's class passes the linters.
   */
  public function testOverrideClassPassesLinters(): void {
    $this->drush('bcg:plan', ['yoursite_entity'], ['source-dir' => self::FIXTURE_DIR, 'entity-types' => 'node']);
    $this->drush('bcg:generate', ['yoursite_entity']);

    NodeType::create(['type' => 'bcg_event', 'name' => 'Event'])->save();
    $this->createNodeField('field_rating', 'integer', [], 1, ['bcg_event']);

    $upper_directory = dirname($this->moduleDirectory) . '/upper_entity';
    mkdir($upper_directory);
    file_put_contents($upper_directory . '/upper_entity.info.yml', "name: Upper entity\ntype: module\ncore_version_requirement: ^11 || ^12\ndependencies:\n  - yoursite_entity:yoursite_entity\n");
    $this->drush('cache:rebuild');

    $this->drush('bcg:plan', ['upper_entity']);
    $this->drush('bcg:generate', ['upper_entity']);

    $content = (string) file_get_contents($upper_directory . '/src/Entity/Node/BcgEvent.php');
    $this->assertStringContainsString('use Drupal\yoursite_entity\Entity\Node\Event as YoursiteEntityEvent;', $content);
    $this->assertStringContainsString('class BcgEvent extends YoursiteEntityEvent', $content);
    $this->assertStringContainsString('public function getRating(): ?int {', $content);

    $this->assertPassesLinters(dirname($this->moduleDirectory));
  }

  /**
   * Tests that custom members survive a merge and the result passes linters.
   *
   * Each fixture holds the members to add to the generated file at its path.
   */
  public function testMergedCodePassesLinters(): void {
    $this->drush('bcg:plan', ['yoursite_entity']);
    $this->drush('bcg:generate', ['yoursite_entity']);

    $customs = [];

    foreach ((new Finder())->files()->in(dirname(__DIR__, 2) . '/fixtures/merge')->name('*.php.txt') as $fixture) {
      $customs[substr($fixture->getRelativePathname(), 0, -strlen('.txt'))] = $fixture->getContents();
    }

    $this->assertArrayHasKey('src/Entity/Node/NodeInterface.php', $customs);
    $edited = [];

    foreach ($customs as $file => $custom) {
      $path = $this->moduleDirectory . '/' . $file;
      $generated = (string) file_get_contents($path);
      $this->assertStringEndsWith("\n\n}\n", $generated);
      $edited[$file] = substr($generated, 0, -strlen("}\n")) . $custom . "\n}\n";
      file_put_contents($path, $edited[$file]);
    }

    $this->drush('bcg:generate', ['yoursite_entity'], ['modified' => 'fail', 'check' => NULL]);
    $this->assertStringContainsString('files are current.', $this->getOutput());

    // A new shared field changes the concept interface and trait, and a new
    // field on 1 bundle changes its class.
    $this->createNodeField('field_summary', 'string', [], 1, ['article', 'event']);
    $this->createNodeField('field_code', 'string', [], 1, ['article']);
    $manifest_file = $this->moduleDirectory . '/bundle_class_generator.manifest.yml';
    $manifest = Yaml::decode((string) file_get_contents($manifest_file));
    $manifest['plan']['concepts']['Subtitle']['methods']['Summary'] = ['node' => 'field_summary'];
    file_put_contents($manifest_file, Yaml::encode($manifest));

    $this->drush('bcg:generate', ['yoursite_entity'], ['modified' => 'fail', 'check' => NULL], NULL, NULL, BundleClassGeneratorCommands::EXIT_OUTDATED);
    $this->drush('bcg:generate', ['yoursite_entity'], ['modified' => 'fail']);
    $this->assertGeneratedCode('src/Entity/Node/SubtitleFieldInterface.php', ['public function getSummary(): ?string;']);
    $this->assertGeneratedCode('src/Entity/Node/SubtitleFieldTrait.php', ['public function getSummary(): ?string {']);
    $this->assertGeneratedCode('src/Entity/Node/Article.php', ['public function getCode(): ?string {']);

    foreach ($customs as $file => $custom) {
      $this->assertStringEndsWith("\n\n" . $custom . "\n}\n", (string) file_get_contents($this->moduleDirectory . '/' . $file), $file . ' keeps its custom members.');
    }

    $this->assertStringEqualsFile($this->moduleDirectory . '/src/Entity/Node/NodeInterface.php', $edited['src/Entity/Node/NodeInterface.php']);

    $this->drush('bcg:generate', ['yoursite_entity'], ['modified' => 'fail', 'check' => NULL]);
    $this->assertStringContainsString('files are current.', $this->getOutput());

    $this->assertPassesLinters(dirname($this->moduleDirectory));
  }

  /**
   * Creates a node field and adds it to bundles.
   *
   * @param string $field_name
   *   The field name.
   * @param string $type
   *   The field type.
   * @param array<string, mixed> $settings
   *   The storage settings.
   * @param int $cardinality
   *   The number of values, or -1 for unlimited.
   * @param list<string> $bundles
   *   The bundles that carry the field.
   */
  protected function createNodeField(string $field_name, string $type, array $settings, int $cardinality, array $bundles): void {
    FieldStorageConfig::create(['field_name' => $field_name, 'entity_type' => 'node', 'type' => $type, 'settings' => $settings, 'cardinality' => $cardinality])->save();

    foreach ($bundles as $bundle) {
      FieldConfig::create(['field_name' => $field_name, 'entity_type' => 'node', 'bundle' => $bundle, 'label' => ucfirst(substr($field_name, 6))])->save();
    }
  }

  /**
   * Asserts that a generated file contains each of some lines.
   *
   * @param string $file
   *   The path relative to the module directory.
   * @param list<string> $lines
   *   The trimmed lines the file contains.
   */
  protected function assertGeneratedCode(string $file, array $lines): void {
    $content = (string) file_get_contents($this->moduleDirectory . '/' . $file);

    foreach ($lines as $line) {
      $this->assertStringContainsString($line, $content, sprintf('%s contains "%s".', $file, $line));
    }
  }

}
