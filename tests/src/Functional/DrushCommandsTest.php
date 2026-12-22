<?php

declare(strict_types=1);

namespace Drupal\Tests\bundle_class_generator\Functional;

use Drupal\bundle_class_generator\Drush\Commands\BundleClassGeneratorCommands;
use Drupal\Component\Serialization\Yaml;
use Drupal\field\Entity\FieldConfig;
use Drupal\field\Entity\FieldStorageConfig;
use Drupal\node\Entity\Node;
use Drupal\node\Entity\NodeType;
use Drupal\taxonomy\Entity\Vocabulary;
use Drupal\Tests\BrowserTestBase;
use Drush\TestTraits\DrushTestTrait;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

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
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['node', 'field', 'text', 'taxonomy', 'bundle_class_generator'];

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
      FieldStorageConfig::create(['field_name' => $field_name, 'entity_type' => 'node', 'type' => $type, 'settings' => $settings, 'cardinality' => $type === 'entity_reference' ? -1 : 1])->save();

      foreach ($bundles as $bundle) {
        FieldConfig::create(['field_name' => $field_name, 'entity_type' => 'node', 'bundle' => $bundle, 'label' => ucfirst(substr($field_name, 6))])->save();
      }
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
    // Write the draft plan.
    $this->drush('bcg:plan', ['yoursite_entity']);
    $this->assertStringContainsString('Created yoursite_entity/bundle_class_generator.manifest.yml.', $this->getOutput());

    $plan = Yaml::decode((string) file_get_contents($this->moduleDirectory . '/bundle_class_generator.manifest.yml'))['plan'];
    $this->assertSame(['node' => ['prefixes' => ['field_']]], $plan['entity_types']);
    $this->assertSame(['Subtitle' => ['scope' => 'node', 'methods' => ['Subtitle' => ['node' => 'field_subtitle']]]], $plan['concepts']);

    // A second run keeps the plan.
    $this->drush('bcg:plan', ['yoursite_entity'], [], NULL, NULL, 1);
    $this->assertStringContainsString('Module yoursite_entity already has a bundle_class_generator.manifest.yml.', $this->getOutput());

    // Validate and generate.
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
