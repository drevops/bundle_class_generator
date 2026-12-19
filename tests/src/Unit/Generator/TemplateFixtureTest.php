<?php

declare(strict_types=1);

namespace Drupal\Tests\bundle_class_generator\Unit\Generator;

use Drupal\node\Entity\Node;
use Drupal\datetime\Plugin\Field\FieldType\DateTimeItemInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Field\FieldDefinitionInterface;
use Drupal\Core\Field\FieldStorageDefinitionInterface;
use Drupal\Core\TypedData\DataDefinitionInterface;
use Drupal\Core\Field\EntityReferenceFieldItemListInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\node\NodeInterface;
use Drupal\Core\Hook\Attribute\Hook;
use Drupal\Core\Entity\Attribute\Bundle;
use Drupal\taxonomy\TermInterface;
use Drupal\user\UserInterface;
use Drupal\link\LinkItemInterface;
use Drupal\image\Plugin\Field\FieldType\ImageItem;
use Drupal\file\FileInterface;
use Drupal\datetime_range\Plugin\Field\FieldType\DateRangeItem;
use Drupal\Core\Datetime\DrupalDateTime;
use Drupal\bundle_class_generator\Generator\Generator;
use Drupal\bundle_class_generator\Scheme\ConceptTraitScheme;
use Drupal\bundle_class_generator\Scheme\GeneratedFile;
use Drupal\Tests\UnitTestCase;
use org\bovigo\vfs\vfsStream;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Twig\Error\RuntimeError;

/**
 * Tests each template renders the expected PHP from known variables.
 *
 * Set UPDATE_FIXTURES=1 to rewrite the expected files from the templates.
 */
#[CoversClass(Generator::class)]
#[Group('bundle_class_generator')]
class TemplateFixtureTest extends UnitTestCase {

  /**
   * The directory holding the expected output.
   */
  protected const string EXPECTED_DIRECTORY = __DIR__ . '/../../../fixtures/templates/expected';

  /**
   * The imports of the field trait scaffold.
   */
  protected const array FIELD_TRAIT_IMPORTS = [DrupalDateTime::class, EntityInterface::class, EntityReferenceFieldItemListInterface::class, FieldItemListInterface::class, DateTimeItemInterface::class, LinkItemInterface::class];

  /**
   * The class Page the fill-in hook assigns, and the classes a bundle can have.
   */
  protected const string RUNTIME_ENTITY_CLASSES = <<<'PHP'
    <?php

    declare(strict_types=1);

    namespace Drupal\bcg_runtime\Entity;

    use Drupal\Core\Entity\Attribute\Bundle;

    #[Bundle(entityType: 'node', bundle: 'page')]
    class AttributedPage {

      public const string BUNDLE = 'page';

    }

    class FilledInPage extends AttributedPage {}

    class Page extends FilledInPage {}

    class CustomPage extends Page {}

    class LegacyPage {

      public const string BUNDLE = 'page';

    }

    PHP;

  /**
   * Returns a callable that runs the fill-in hook on bundle info.
   */
  protected const string RUNTIME_HOOK_RUNNER = <<<'PHP'
    <?php

    declare(strict_types=1);

    use Drupal\bcg_runtime\Hook\EntityBundleInfoAlterHook;

    return static function (array $bundles): array {
      (new EntityBundleInfoAlterHook())->alter($bundles);

      return $bundles;
    };

    PHP;

  /**
   * A class using the field trait, with 1 field holding the given items.
   */
  protected const string RUNTIME_FIELD_TRAIT_USER = <<<'PHP'
    <?php

    declare(strict_types=1);

    namespace Drupal\bcg_runtime\Entity;

    use Drupal\Core\Field\FieldItemListInterface;

    final class FieldTraitUser {

      use FieldTrait;

      public function __construct(protected FieldItemListInterface $items) {}

      public function hasField(string $field_name): bool {
        return TRUE;
      }

      public function get(string $field_name): FieldItemListInterface {
        return $this->items;
      }

      public function targetIds(): array {
        return $this->getFieldTargetIds('field_references');
      }

    }

    PHP;

  /**
   * Returns a callable that reads the target IDs of the given items.
   */
  protected const string RUNTIME_FIELD_TRAIT_RUNNER = <<<'PHP'
    <?php

    declare(strict_types=1);

    use Drupal\bcg_runtime\Entity\FieldTraitUser;
    use Drupal\Core\Field\FieldItemListInterface;

    return static fn(FieldItemListInterface $items): array => (new FieldTraitUser($items))->targetIds();

    PHP;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    vfsStream::setup('root', NULL, ['ct_entity' => []]);
  }

  /**
   * Tests a template renders its expected fixture.
   *
   * @param string $template
   *   The template, relative to the scheme template directory.
   * @param array<string, mixed> $variables
   *   The template variables.
   * @param string $fixture
   *   The expected file name, without the '.php.txt' suffix.
   */
  #[DataProvider('dataProviderTemplate')]
  public function testTemplate(string $template, array $variables, string $fixture): void {
    // Prepare.
    $expected_file = self::EXPECTED_DIRECTORY . '/' . $fixture . '.php.txt';

    // Act.
    $actual = $this->render($template, $variables);

    // Assert.
    if (getenv('UPDATE_FIXTURES')) {
      file_put_contents($expected_file, $actual);
    }

    $this->assertFileExists($expected_file);
    $this->assertSame(file_get_contents($expected_file), $actual);
    $this->assertPhpParses($actual);
    $this->assertStringNotContainsString('bundle_class_generator', $actual, 'Generated code does not depend on the generator.');
  }

  /**
   * Data provider for testTemplate.
   */
  public static function dataProviderTemplate(): \Iterator {
    yield 'concept interface with every kind' => [
      'concept-interface.php.twig',
      [
        'namespace' => 'Drupal\ct_entity\Entity',
        'imports' => [DrupalDateTime::class, DateRangeItem::class, FileInterface::class, ImageItem::class, LinkItemInterface::class, 'Drupal\node\NodeInterface as UpstreamNodeInterface', UserInterface::class],
        'description' => 'example',
        'entity_words' => ['content items', 'paragraphs'],
        'name' => 'Example',
        'accessors' => self::allAccessors(),
      ],
      'concept-interface',
    ];

    yield 'concept trait with every kind' => [
      'concept-trait.php.twig',
      [
        'namespace' => 'Drupal\ct_entity\Entity\Node',
        'imports' => [DrupalDateTime::class, DateRangeItem::class, FileInterface::class, ImageItem::class, LinkItemInterface::class, 'Drupal\node\NodeInterface as UpstreamNodeInterface', TermInterface::class, UserInterface::class],
        'description' => 'example',
        'entity_words' => 'content items',
        'interface' => '\Drupal\ct_entity\Entity\ExampleFieldInterface',
        'fields' => array_map(static fn(array $accessor): string => "'" . $accessor['field'] . "'", self::allAccessors()),
        'name' => 'Example',
        'accessors' => self::allAccessors(),
      ],
      'concept-trait',
    ];

    yield 'bundle class with attribute and every kind' => [
      'bundle-class.php.twig',
      self::bundleClassVariables([
        'imports' => [DrupalDateTime::class, Bundle::class, 'Drupal\ct_entity\Entity\SummaryFieldInterface', DateRangeItem::class, FileInterface::class, ImageItem::class, LinkItemInterface::class, 'Drupal\node\NodeInterface as UpstreamNodeInterface', TermInterface::class, UserInterface::class],
        'attribute' => TRUE,
        'interfaces' => ['HeadingFieldInterface', 'SummaryFieldInterface'],
        'traits' => ['HeadingFieldTrait', 'SummaryFieldTrait', 'PageExtraTrait'],
        'accessors' => self::allAccessors(),
      ]),
      'bundle-class-attribute',
    ];

    yield 'bundle class filled in with wrapped interfaces' => [
      'bundle-class.php.twig',
      self::bundleClassVariables([
        'imports' => [],
        'interfaces' => ['BannerContentFieldInterface', 'BannerFieldInterface', 'ComponentsFieldInterface', 'HideTagsFieldInterface', 'LastUpdatedFieldInterface'],
        'implements_inline' => FALSE,
        'traits' => ['BannerContentFieldTrait', 'BannerFieldTrait', 'ComponentsFieldTrait', 'HideTagsFieldTrait', 'LastUpdatedFieldTrait'],
        'accessors' => [self::accessor('string', 'field_n_client', 'Client', 'Client')],
      ]),
      'bundle-class-fill-in',
    ];

    yield 'bundle class override without members' => [
      'bundle-class.php.twig',
      self::bundleClassVariables([
        'namespace' => 'Drupal\do_entity\Entity\Node',
        'imports' => [Bundle::class, 'Drupal\ct_entity\Entity\Node\Page as CtEntityPage'],
        'attribute' => TRUE,
        'parent' => 'CtEntityPage',
        'bundle' => '',
      ]),
      'bundle-class-override-empty',
    ];

    yield 'bundle class override with methods' => [
      'bundle-class.php.twig',
      self::bundleClassVariables([
        'namespace' => 'Drupal\do_entity\Entity\Node',
        'imports' => ['Drupal\ct_entity\Entity\Node\Page as CtEntityPage'],
        'parent' => 'CtEntityPage',
        'bundle' => '',
        'accessors' => [self::accessor('int', 'field_do_rating', 'Rating', 'Rating')],
      ]),
      'bundle-class-override-methods',
    ];

    yield 'bundle info alter hook' => [
      'bundle-info-alter-hook.php.twig',
      [
        'namespace' => 'Drupal\ct_entity\Hook',
        'imports' => [Bundle::class, Hook::class, 'Drupal\ct_entity\Entity\Node\Page', 'Drupal\ct_entity\Entity\Paragraph\Card', 'Drupal\ct_entity\Entity\Paragraph\Page as ParagraphPage'],
        'module' => 'ct_entity',
        'bundle_attribute' => 'Bundle',
        'class_map' => ['node' => ['Page'], 'paragraph' => ['Card', 'ParagraphPage']],
      ],
      'bundle-info-alter-hook',
    ];

    yield 'accessor test with every kind' => [
      'accessor-test.php.twig',
      [
        'namespace' => 'Drupal\Tests\ct_entity\Unit',
        'imports' => ['Drupal\ct_entity\Entity\Node\Page as NodePage', NodeInterface::class, TermInterface::class, UserInterface::class],
        'module' => 'ct_entity',
        'class_name' => 'CtEntityFieldAccessorTest',
        'covers' => ['NodePage'],
        'rows' => array_map(static fn(array $accessor): array => ['alias' => 'NodePage', 'target' => $accessor['target'] === '' ? '' : (string) preg_replace('/^Upstream/', '', $accessor['target']), 'a' => $accessor], self::allAccessors()),
      ],
      'accessor-test',
    ];

    yield 'accessor test with values only' => [
      'accessor-test.php.twig',
      [
        'namespace' => 'Drupal\Tests\do_entity\Unit',
        'imports' => ['Drupal\do_entity\Entity\Node\Page as NodePage', 'Drupal\do_entity\Entity\Node\Project as NodeProject'],
        'module' => 'do_entity',
        'class_name' => 'DoEntityFieldAccessorTest',
        'covers' => ['NodePage', 'NodeProject'],
        'rows' => [
          ['alias' => 'NodePage', 'target' => '', 'a' => self::accessor('string', 'field_do_client', 'Client', 'Client')],
          ['alias' => 'NodeProject', 'target' => '', 'a' => self::accessor('int', 'field_do_rating', 'Rating', 'Rating')],
        ],
      ],
      'accessor-test-values',
    ];

    yield 'field trait scaffold' => [
      'scaffold/field-trait.php.twig',
      [
        'namespace' => 'Drupal\ct_entity\Entity',
        'imports' => self::FIELD_TRAIT_IMPORTS,
      ],
      'scaffold-field-trait',
    ];

    yield 'bundle guard trait scaffold' => [
      'scaffold/bundle-guard-trait.php.twig',
      ['namespace' => 'Drupal\ct_entity\Entity', 'imports' => []],
      'scaffold-bundle-guard-trait',
    ];

    yield 'entity interface scaffold' => [
      'scaffold/entity-interface.php.twig',
      [
        'namespace' => 'Drupal\ct_entity\Entity\Node',
        'imports' => ['Drupal\node\NodeInterface as UpstreamNodeInterface'],
        'label' => 'content item',
        'name' => 'NodeInterface',
        'core_interface' => 'UpstreamNodeInterface',
      ],
      'scaffold-entity-interface',
    ];

    yield 'abstract base scaffold' => [
      'scaffold/abstract-base.php.twig',
      [
        'namespace' => 'Drupal\ct_entity\Entity\Node',
        'imports' => ['Drupal\ct_entity\Entity\BundleGuardTrait', 'Drupal\ct_entity\Entity\FieldTrait', Node::class],
        'label' => 'content item',
        'name' => 'AbstractNode',
        'core_class' => 'Node',
        'interface' => 'NodeInterface',
      ],
      'scaffold-abstract-base',
    ];
  }

  /**
   * Tests every accessor kind renders valid code in every mode.
   *
   * @param string $template
   *   The template rendering the mode.
   * @param array<string, mixed> $variables
   *   The template variables.
   * @param list<string> $expected
   *   Snippets the code contains.
   */
  #[DataProvider('dataProviderAccessorKind')]
  public function testAccessorKind(string $template, array $variables, array $expected): void {
    // Act.
    $actual = $this->render($template, $variables);

    // Assert.
    $this->assertPhpParses($actual);

    foreach ($expected as $snippet) {
      $this->assertStringContainsString($snippet, $actual);
    }
  }

  /**
   * Data provider for testAccessorKind.
   */
  public static function dataProviderAccessorKind(): \Iterator {
    $imports = [DrupalDateTime::class, DateRangeItem::class, FileInterface::class, ImageItem::class, LinkItemInterface::class, 'Drupal\node\NodeInterface as UpstreamNodeInterface', TermInterface::class, UserInterface::class];

    foreach (self::allAccessors() as $accessor) {
      $label = $accessor['kind'] . ' ' . $accessor['field'];
      $getter = 'public function get' . $accessor['method'] . '(';
      $setter = 'public function set' . $accessor['method'] . '(';
      $ids = $accessor['id_getter'] ? ['public function get' . $accessor['id_getter'] . '(): array'] : [];
      $reads = "('" . $accessor['field'] . "'";

      yield $label . ' declaration' => [
        'concept-interface.php.twig',
        ['namespace' => 'Drupal\ct_entity\Entity', 'imports' => $imports, 'description' => 'example', 'entity_words' => ['content items'], 'name' => 'Example', 'accessors' => [$accessor]],
        [$getter, $setter, ...$ids],
      ];

      yield $label . ' implementation' => [
        'concept-trait.php.twig',
        ['namespace' => 'Drupal\ct_entity\Entity\Node', 'imports' => $imports, 'description' => 'example', 'entity_words' => 'content items', 'interface' => 'ExampleFieldInterface', 'fields' => ["'" . $accessor['field'] . "'"], 'name' => 'Example', 'accessors' => [$accessor]],
        [$reads, $getter, $setter, ...$ids],
      ];

      yield $label . ' method' => [
        'bundle-class.php.twig',
        self::bundleClassVariables(['imports' => $imports, 'accessors' => [$accessor]]),
        [$reads, $getter, $setter, ...$ids],
      ];
    }
  }

  /**
   * Tests a long label falls back to a generic summary line.
   */
  public function testLongLabelSummary(): void {
    // Act.
    $actual = $this->render('concept-interface.php.twig', ['namespace' => 'Drupal\ct_entity\Entity', 'imports' => [], 'description' => 'example', 'entity_words' => ['content items'], 'name' => 'Example', 'accessors' => [self::accessor('string', 'field_long', 'LongLabel', str_repeat('Long ', 14))]]);

    // Assert.
    $this->assertStringContainsString("   * Gets the value.\n", $actual);
    $this->assertStringContainsString("   * Sets the value.\n", $actual);
  }

  /**
   * Tests a single-reference accessor has no target ID getter block.
   */
  public function testEntityIdGetterIsUnsupported(): void {
    // Assert.
    $this->expectException(RuntimeError::class);
    $this->expectExceptionMessage('Block "ids" on template "accessor/entity.twig" does not exist');

    // Act.
    $this->render('concept-interface.php.twig', ['namespace' => 'Drupal\ct_entity\Entity', 'imports' => [], 'description' => 'example', 'entity_words' => ['content items'], 'name' => 'Example', 'accessors' => [self::accessor('entity', 'field_author', 'Author', 'Author', 'AuthorId', 'UserInterface', '\\' . UserInterface::class)]]);
  }

  /**
   * Tests the fill-in hook assigns a class only where it may.
   *
   * @param array<string, array<string, array<string, string>>> $bundles
   *   The bundle info before the hook runs.
   * @param array<string, array<string, array<string, string>>> $expected
   *   The bundle info after the hook runs.
   */
  #[DataProvider('dataProviderBundleInfoAlterHook')]
  public function testBundleInfoAlterHook(array $bundles, array $expected): void {
    // Prepare.
    $this->load(self::RUNTIME_ENTITY_CLASSES, 'Drupal\bcg_runtime\Entity\Page');
    $this->load($this->render('bundle-info-alter-hook.php.twig', ['namespace' => 'Drupal\bcg_runtime\Hook', 'imports' => [Bundle::class, Hook::class, 'Drupal\bcg_runtime\Entity\Page'], 'module' => 'bcg_runtime', 'bundle_attribute' => 'Bundle', 'class_map' => ['node' => ['Page']]]), 'Drupal\bcg_runtime\Hook\EntityBundleInfoAlterHook');
    $alter = $this->load(self::RUNTIME_HOOK_RUNNER);
    $this->assertIsCallable($alter);

    // Act.
    $actual = $alter($bundles);

    // Assert.
    $this->assertSame($expected, $actual);
  }

  /**
   * Data provider for testBundleInfoAlterHook.
   */
  public static function dataProviderBundleInfoAlterHook(): \Iterator {
    $namespace = 'Drupal\bcg_runtime\Entity\\';

    yield 'bundle without a class gets the class' => [
      ['node' => ['page' => ['label' => 'Page']]],
      ['node' => ['page' => ['label' => 'Page', 'class' => $namespace . 'Page']]],
    ];

    yield 'class the module class extends is replaced' => [
      ['node' => ['page' => ['class' => $namespace . 'FilledInPage']]],
      ['node' => ['page' => ['class' => $namespace . 'Page']]],
    ];

    yield 'class with #[Bundle] the module class extends is kept' => [
      ['node' => ['page' => ['class' => $namespace . 'AttributedPage']]],
      ['node' => ['page' => ['class' => $namespace . 'AttributedPage']]],
    ];

    yield 'unrelated class is kept' => [
      ['node' => ['page' => ['class' => $namespace . 'LegacyPage']]],
      ['node' => ['page' => ['class' => $namespace . 'LegacyPage']]],
    ];

    yield 'class that does not exist is kept' => [
      ['node' => ['page' => ['class' => $namespace . 'MissingPage']]],
      ['node' => ['page' => ['class' => $namespace . 'MissingPage']]],
    ];

    yield 'class extending the module class is kept' => [
      ['node' => ['page' => ['class' => $namespace . 'CustomPage']]],
      ['node' => ['page' => ['class' => $namespace . 'CustomPage']]],
    ];

    yield 'missing bundle gets no entry' => [
      ['node' => ['article' => ['label' => 'Article']]],
      ['node' => ['article' => ['label' => 'Article']]],
    ];

    yield 'missing entity type gets no entry' => [
      ['user' => ['user' => ['label' => 'User']]],
      ['user' => ['user' => ['label' => 'User']]],
    ];
  }

  /**
   * Tests the field trait reads target IDs in the type of the target's IDs.
   *
   * @param string $data_type
   *   The data type of the 'target_id' property.
   * @param list<array<string, mixed>> $values
   *   The values of the field items.
   * @param list<int|string> $expected
   *   The target IDs.
   */
  #[DataProvider('dataProviderFieldTargetIds')]
  public function testFieldTargetIds(string $data_type, array $values, array $expected): void {
    // Prepare.
    $this->load($this->render('scaffold/field-trait.php.twig', ['namespace' => 'Drupal\bcg_runtime\Entity', 'imports' => self::FIELD_TRAIT_IMPORTS]), 'Drupal\bcg_runtime\Entity\FieldTrait');
    $this->load(self::RUNTIME_FIELD_TRAIT_USER, 'Drupal\bcg_runtime\Entity\FieldTraitUser');
    $read = $this->load(self::RUNTIME_FIELD_TRAIT_RUNNER);
    $this->assertIsCallable($read);

    $property = $this->createStub(DataDefinitionInterface::class);
    $property->method('getDataType')->willReturn($data_type);
    $storage = $this->createStub(FieldStorageDefinitionInterface::class);
    $storage->method('getPropertyDefinition')->willReturn($property);
    $definition = $this->createStub(FieldDefinitionInterface::class);
    $definition->method('getFieldStorageDefinition')->willReturn($storage);
    $items = $this->createStub(FieldItemListInterface::class);
    $items->method('getValue')->willReturn($values);
    $items->method('getFieldDefinition')->willReturn($definition);

    // Act.
    $actual = $read($items);

    // Assert.
    $this->assertSame($expected, $actual);
  }

  /**
   * Data provider for testFieldTargetIds.
   */
  public static function dataProviderFieldTargetIds(): \Iterator {
    yield 'integer IDs are cast and empty items dropped' => ['integer', [['target_id' => '3'], ['target_id' => NULL], ['target_id' => '1'], ['target_id' => '']], [3, 1]];
    yield 'string IDs are kept' => ['string', [['target_id' => 'editor'], ['target_id' => 'administrator']], ['editor', 'administrator']];
    yield 'numeric string IDs stay strings' => ['string', [['target_id' => '42']], ['42']];
    yield 'empty field' => ['integer', [], []];
  }

  /**
   * Renders a template of the concept trait scheme through the generator.
   *
   * @param string $template
   *   The template.
   * @param array<string, mixed> $variables
   *   The template variables.
   */
  protected function render(string $template, array $variables): string {
    $results = (new Generator())->compare(new ConceptTraitScheme(), [new GeneratedFile('ct_entity', 'src/Rendered.php', $template, $variables)], ['ct_entity' => vfsStream::url('root/ct_entity')]);

    return $results[0]->new;
  }

  /**
   * Runs PHP code from a file, unless an earlier run declared its class.
   *
   * @param string $code
   *   The PHP code.
   * @param string|null $declares
   *   The class or trait the code declares, if any.
   *
   * @return mixed
   *   What the code returns.
   */
  protected function load(string $code, ?string $declares = NULL): mixed {
    if ($declares !== NULL && (class_exists($declares, FALSE) || trait_exists($declares, FALSE))) {
      return NULL;
    }

    $file = vfsStream::url('root/ct_entity/' . md5($code) . '.php');
    file_put_contents($file, $code);

    return require $file;
  }

  /**
   * Asserts PHP code parses.
   */
  protected function assertPhpParses(string $code): void {
    try {
      $this->assertNotEmpty(token_get_all($code, TOKEN_PARSE));
    }
    catch (\ParseError $error) {
      $this->fail(sprintf('The rendered code does not parse: %s on line %d.', $error->getMessage(), $error->getLine()));
    }

    $this->addToAssertionCount(1);
  }

  /**
   * Builds the variables of the bundle class template.
   *
   * @param array<string, mixed> $overrides
   *   Variables replacing the defaults.
   *
   * @return array<string, mixed>
   *   The variables.
   */
  protected static function bundleClassVariables(array $overrides = []): array {
    return $overrides + [
      'namespace' => 'Drupal\ct_entity\Entity\Node',
      'imports' => [],
      'label' => 'Page',
      'bundle_label' => 'content type',
      'attribute' => FALSE,
      'entity_type' => 'node',
      'class_name' => 'Page',
      'parent' => 'AbstractNode',
      'interfaces' => [],
      'implements_inline' => TRUE,
      'traits' => [],
      'bundle' => 'page',
      'accessors' => [],
    ];
  }

  /**
   * Lists an accessor of every kind, and the variants some kinds have.
   *
   * @return list<array<string, mixed>>
   *   The accessor variables.
   */
  protected static function allAccessors(): array {
    return [
      self::accessor('string', 'field_c_title', 'Title', 'Heading'),
      self::accessor('string', 'field_c_long', 'LongLabel', 'A label so long that the summary line of its getter no longer fits'),
      self::accessor('text', 'field_c_body', 'Body', 'Body'),
      self::accessor('strings', 'field_c_keywords', 'Keywords', 'Keywords'),
      self::accessor('int', 'field_c_weight', 'Weight', 'Weight'),
      self::accessor('bool', 'field_c_featured', 'Featured', 'Featured'),
      self::accessor('link', 'field_c_link', 'Link', 'Link'),
      self::accessor('links', 'field_c_links', 'Links', 'Links'),
      self::accessor('date', 'field_c_date', 'Date', 'Date'),
      self::accessor('daterange', 'field_c_period', 'Period', 'Period'),
      self::accessor('image', 'field_c_image', 'Image', 'Image'),
      self::accessor('entity', 'field_c_author', 'Author', 'Author', NULL, 'UserInterface', '\\' . UserInterface::class),
      self::accessor('entity', 'field_c_parent', 'ParentPage', 'Parent page', NULL, 'UpstreamNodeInterface', '\\' . NodeInterface::class),
      self::accessor('entities', 'field_c_topics', 'Topics', 'Topics', NULL, 'TermInterface', '\\' . TermInterface::class),
      self::accessor('entities', 'field_c_related', 'Related', 'Related', 'RelatedIds', 'UpstreamNodeInterface', '\\' . NodeInterface::class),
    ];
  }

  /**
   * Builds the variables of 1 accessor.
   */
  protected static function accessor(string $kind, string $field, string $method, string $label, ?string $id_getter = NULL, string $target = '', string $target_fqcn = ''): array {
    $names = ['DateRangeItem', 'DrupalDateTime', 'FileInterface', 'ImageItem', 'LinkItemInterface'];

    return [
      'names' => array_combine($names, $names),
      'kind' => $kind,
      'field' => $field,
      'label' => "'" . $label . "'",
      'method' => $method,
      'id_getter' => $id_getter,
      'target' => $target,
      'target_fqcn' => $target_fqcn,
    ];
  }

}
