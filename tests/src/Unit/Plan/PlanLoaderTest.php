<?php

declare(strict_types=1);

namespace Drupal\Tests\bundle_class_generator\Unit\Plan;

use Drupal\bundle_class_generator\Plan\Concept;
use Drupal\bundle_class_generator\Plan\Layer;
use Drupal\bundle_class_generator\Plan\Plan;
use Drupal\bundle_class_generator\Plan\PlanException;
use Drupal\bundle_class_generator\Plan\PlanLoader;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests converting plans between arrays and objects.
 */
#[CoversClass(PlanLoader::class)]
#[CoversClass(PlanException::class)]
#[Group('bundle_class_generator')]
class PlanLoaderTest extends UnitTestCase {

  /**
   * Tests a plan that sets every setting.
   */
  public function testFromArrayFull(): void {
    $this->assertEquals(self::fullPlan(), (new PlanLoader())->fromArray(self::fullData()));
  }

  /**
   * Tests a plan built from its array form.
   *
   * @param array<mixed> $data
   *   The plan data.
   * @param \Drupal\bundle_class_generator\Plan\Plan $expected
   *   The expected plan.
   */
  #[DataProvider('dataProviderFromArray')]
  public function testFromArray(array $data, Plan $expected): void {
    // Act.
    $plan = (new PlanLoader())->fromArray($data);

    // Assert.
    $this->assertEquals($expected, $plan);
  }

  /**
   * Data provider for testFromArray.
   */
  public static function dataProviderFromArray(): \Iterator {
    yield 'minimal site layer' => [
      ['layers' => [['module' => 'site_entity', 'entity_types' => ['node' => []]]]],
      new Plan('concept_trait', [new Layer('site_entity', 'Drupal\\site_entity\\Entity', Layer::SOURCE_SITE, NULL, Layer::REGISTRATION_ATTRIBUTE, ['node' => []])]),
    ];

    yield 'minimal dir layer defaults to fill-in registration' => [
      ['layers' => [['module' => 'upstream_entity', 'source' => 'dir', 'source_dir' => 'config/upstream', 'entity_types' => ['node' => NULL]]]],
      new Plan('concept_trait', [new Layer('upstream_entity', 'Drupal\\upstream_entity\\Entity', Layer::SOURCE_DIR, 'config/upstream', Layer::REGISTRATION_FILL_IN, ['node' => []])]),
    ];

    yield 'every setting' => [self::fullData(), self::fullPlan()];

    foreach (['null namespace' => [NULL, 'Drupal\foo\Entity'], 'module root namespace' => ['Drupal\foo', 'Drupal\foo'], 'nested namespace' => ['Drupal\foo\Entity\Bundle', 'Drupal\foo\Entity\Bundle']] as $name => [$value, $namespace]) {
      yield $name => [
        ['layers' => [['module' => 'foo', 'namespace' => $value, 'entity_types' => ['node' => []]]]],
        new Plan('concept_trait', [new Layer('foo', $namespace, Layer::SOURCE_SITE, NULL, Layer::REGISTRATION_ATTRIBUTE, ['node' => []])]),
      ];
    }

    yield 'concept description on 1 line with docblock ends split' => [
      ['layers' => [['module' => 'site_entity', 'entity_types' => ['node' => []], 'concepts' => ['Banner' => ['description' => "banner\n */ echo 1; /*\tlook", 'methods' => ['Title' => ['node' => 'field_title']]]]]]],
      new Plan('concept_trait', [new Layer('site_entity', 'Drupal\\site_entity\\Entity', Layer::SOURCE_SITE, NULL, Layer::REGISTRATION_ATTRIBUTE, ['node' => []], [], ['Banner' => new Concept('Banner', Concept::SHARED, 'banner * / echo 1; /* look', ['Title' => ['node' => 'field_title']])])]),
    ];
  }

  /**
   * Tests every problem of an invalid plan is reported.
   *
   * @param array<mixed> $data
   *   The plan data.
   * @param list<string> $expected
   *   The expected errors.
   */
  #[DataProvider('dataProviderFromArrayInvalid')]
  public function testFromArrayInvalid(array $data, array $expected): void {
    // Act.
    try {
      (new PlanLoader())->fromArray($data);
      $this->fail('An invalid plan was accepted.');
    }
    catch (PlanException $exception) {
      // Assert.
      $this->assertSame($expected, $exception->errors);
      $this->assertSame(implode("\n", $expected), $exception->getMessage());
    }
  }

  /**
   * Data provider for testFromArrayInvalid.
   */
  public static function dataProviderFromArrayInvalid(): \Iterator {
    $valid = ['module' => 'foo', 'entity_types' => ['node' => []]];
    $no_layers = 'The plan lists no layers. Add at least 1 entry under "layers".';

    yield 'no layers key' => [[], [$no_layers]];
    yield 'empty layers' => [['layers' => []], [$no_layers]];
    yield 'layers not a list' => [['layers' => 'foo'], [$no_layers]];
    yield 'layer not a mapping' => [['layers' => ['foo']], ['Layer #1 needs a "module" machine name.']];
    yield 'missing module' => [['layers' => [['entity_types' => ['node' => []]]]], ['Layer #1 needs a "module" machine name.']];
    yield 'non-string module on a later layer' => [['layers' => [$valid, ['module' => 5]]], ['Layer #2 needs a "module" machine name.']];
    yield 'module not a machine name' => [['layers' => [['module' => 'Bad-Module']]], ['Layer Bad-Module needs a "module" machine name.']];
    yield 'module starting with a digit' => [['layers' => [['module' => '1foo']]], ['Layer 1foo needs a "module" machine name.']];
    yield 'unknown key' => [['layers' => [$valid + ['colour' => 'red']]], ['Layer foo has an unknown key "colour".']];
    yield 'unknown key on a layer without module' => [['layers' => [['colour' => 'red']]], ['Layer #1 has an unknown key "colour".', 'Layer #1 needs a "module" machine name.']];
    yield 'unknown source' => [['layers' => [$valid + ['source' => 'ftp']]], ['Layer foo has source "ftp". Use "dir" or "site".']];
    yield 'non-scalar source' => [['layers' => [$valid + ['source' => ['dir']]]], ['Layer foo has source "array". Use "dir" or "site".']];
    yield 'dir without source_dir' => [['layers' => [$valid + ['source' => 'dir']]], ['Layer foo reads a config directory but names none in "source_dir".']];
    yield 'dir with non-string source_dir' => [['layers' => [$valid + ['source' => 'dir', 'source_dir' => ['a']]]], ['Layer foo reads a config directory but names none in "source_dir".']];
    yield 'unknown registration' => [['layers' => [$valid + ['registration' => 'manual']]], ['Layer foo has registration "manual". Use "fill_in" or "attribute".']];
    yield 'non-string registration' => [['layers' => [$valid + ['registration' => TRUE]]], ['Layer foo has registration "1". Use "fill_in" or "attribute".']];
    yield 'non-scalar registration' => [['layers' => [$valid + ['registration' => ['fill_in']]]], ['Layer foo has registration "array". Use "fill_in" or "attribute".']];
    yield 'no entity types' => [['layers' => [['module' => 'foo']]], ['Layer foo lists no entity types under "entity_types".']];
    yield 'entity types not a mapping' => [['layers' => [['module' => 'foo', 'entity_types' => 'node']]], ['Layer foo lists no entity types under "entity_types".']];
    yield 'prefixes not a list' => [['layers' => [['module' => 'foo', 'entity_types' => ['node' => ['prefixes' => 'field_site_']]]]], ['Layer foo has "prefixes" for node that is not a list. Write it as a list, such as "prefixes: [field_n_]".']];
    yield 'concept method keyed by a number' => [
      ['layers' => [$valid + ['concepts' => ['Title' => ['methods' => ['Title' => ['field_title']]]]]]],
      ['Layer foo: method Title of concept "Title" maps a field to "0". Key each field by entity type ID, such as "Title: { node: field_name }".'],
    ];
    yield 'concept with a lowercase name' => [
      ['layers' => [$valid + ['concepts' => ['banner' => ['methods' => ['Title' => ['node' => 'field_title']]]]]]],
      ['Layer foo: concept "banner" needs a PascalCase name and at least 1 method.'],
    ];
    yield 'concept with a numeric name' => [
      ['layers' => [$valid + ['concepts' => [['methods' => ['Title' => ['node' => 'field_title']]]]]]],
      ['Layer foo: concept "0" needs a PascalCase name and at least 1 method.'],
    ];
    yield 'concept without methods' => [['layers' => [$valid + ['concepts' => ['Banner' => ['methods' => []]]]]], ['Layer foo: concept "Banner" needs a PascalCase name and at least 1 method.']];
    yield 'concept with methods not a mapping' => [['layers' => [$valid + ['concepts' => ['Banner' => ['methods' => 'Title']]]]], ['Layer foo: concept "Banner" needs a PascalCase name and at least 1 method.']];
    $namespace_error = 'Layer foo has a "namespace" that is not a PHP namespace. Use a namespace under the module, such as "namespace: Drupal\foo\Entity".';

    yield 'namespace with a parent segment' => [['layers' => [$valid + ['namespace' => 'Drupal\foo\..\..\x']]], [$namespace_error]];
    yield 'namespace with an empty segment' => [['layers' => [$valid + ['namespace' => 'Drupal\foo\\\\Entity']]], [$namespace_error]];
    yield 'namespace with a leading backslash' => [['layers' => [$valid + ['namespace' => '\Drupal\foo\Entity']]], [$namespace_error]];
    yield 'namespace with a trailing backslash' => [['layers' => [$valid + ['namespace' => 'Drupal\foo\Entity\\']]], [$namespace_error]];
    yield 'namespace with a slash' => [['layers' => [$valid + ['namespace' => 'Drupal/foo']]], [$namespace_error]];
    yield 'non-string namespace' => [['layers' => [$valid + ['namespace' => ['Drupal']]]], [$namespace_error]];
    $outside_error = static fn(string $module, string $value): string => sprintf('Layer %s has "namespace" "%s", which is outside the module. Use a namespace under the module, such as "namespace: Drupal\%s\Entity".', $module, $value, $module);

    foreach (['of another module' => 'Drupal\other\Entity', 'with the module name as a prefix' => 'Drupal\foobar\Entity', 'in another letter case' => 'Drupal\Foo\Entity', 'without a module' => 'Drupal'] as $name => $value) {
      yield 'namespace ' . $name => [['layers' => [$valid + ['namespace' => $value]]], [$outside_error('foo', $value)]];
    }

    yield 'layers with the namespaces of each other' => [
      ['layers' => [$valid + ['namespace' => 'Drupal\bar\Entity'], ['module' => 'bar', 'namespace' => 'Drupal\foo\Entity'] + $valid]],
      [$outside_error('foo', 'Drupal\bar\Entity'), $outside_error('bar', 'Drupal\foo\Entity')],
    ];
    yield 'namespace of a lower layer' => [
      ['layers' => [$valid, ['module' => 'bar', 'namespace' => 'Drupal\foo\Entity'] + $valid]],
      [$outside_error('bar', 'Drupal\foo\Entity')],
    ];
    $class_error = 'Layer foo gives node.page a "class" that PHP cannot declare. Use a PascalCase name that is not a reserved word, such as "class: Story".';

    yield 'namespace with a trailing newline' => [['layers' => [$valid + ['namespace' => "Drupal\\foo\\Entity\n"]]], [$namespace_error]];
    yield 'bundle class with a slash' => [['layers' => [$valid + ['bundles' => ['node.page' => ['class' => '../Page']]]]], [$class_error]];
    yield 'bundle class with a trailing newline' => [['layers' => [$valid + ['bundles' => ['node.page' => ['class' => "Page\n"]]]]], [$class_error]];
    yield 'bundle class that is a reserved word' => [['layers' => [$valid + ['bundles' => ['node.page' => ['class' => 'Match']]]]], [$class_error]];
    yield 'non-string bundle class' => [['layers' => [$valid + ['bundles' => ['node.page' => ['class' => ['Page']]]]]], [$class_error]];
    yield 'non-string scheme' => [['scheme' => ['x'], 'layers' => [$valid]], ['The plan has a "scheme" that is not a string. Name 1 scheme, such as "concept_trait".']];
    yield 'blank source directory' => [['layers' => [['source' => 'dir', 'source_dir' => '  '] + $valid]], ['Layer foo reads a config directory but names none in "source_dir".']];
    $directory_error = static fn(string $value): string => sprintf('Layer foo has "source_dir" "%s". Use a local path of letters, digits, "_", ".", "/" and "-".', $value);

    foreach (['stream URL' => 'ftp://example.com/config', 'shell substitution' => 'config/$(id)', 'space' => 'my config', 'trailing newline' => "config\n", 'backslash' => 'config\\sync'] as $name => $value) {
      yield 'source directory with a ' . $name => [['layers' => [['source' => 'dir', 'source_dir' => $value] + $valid]], [$directory_error($value)]];
    }

    yield 'unused source directory with a stream URL' => [['layers' => [['source_dir' => 'ftp://example.com'] + $valid]], [$directory_error('ftp://example.com')]];
    yield 'module with a trailing newline' => [['layers' => [['module' => "foo\n"] + $valid]], ["Layer foo\n needs a \"module\" machine name."]];
    yield 'concept with a trailing newline' => [['layers' => [$valid + ['concepts' => ["Banner\n" => ['methods' => ['Title' => ['node' => 'field_title']]]]]]], ["Layer foo: concept \"Banner\n\" needs a PascalCase name and at least 1 method."]];
    yield 'entity types as a list' => [['layers' => [['module' => 'foo', 'entity_types' => ['node']]]], ['Layer foo lists entity types as a list. Map each entity type ID to its settings, such as "node: {  }".', 'Layer foo lists no entity types under "entity_types".']];
    yield 'exclude as a scalar' => [['layers' => [$valid + ['exclude' => 'field_internal']]], ['Layer foo has "exclude" that is not a list. Write it as a list, such as "exclude: [value]".']];
    yield 'manual as a mapping' => [['layers' => [$valid + ['manual' => ['a' => 'Image']]]], ['Layer foo has "manual" that is not a list. Write it as a list, such as "manual: [value]".']];
    yield 'numeric method name' => [['layers' => [$valid + ['concepts' => ['Summary' => ['methods' => [123 => ['node' => 'field_title'], 'Text' => ['node' => 'field_text']]]]]]], ['Layer foo: concept "Summary" has the method "123". Use a PascalCase name, such as "Title".']];
    yield 'concept method without a field map' => [['layers' => [$valid + ['concepts' => ['Summary' => ['methods' => ['Summary' => 'field_summary']]]]]], ['Layer foo: method Summary of concept "Summary" maps no field. Map it per entity type, such as "Summary: { node: field_name }".']];
    yield 'concept method with a non-string field' => [['layers' => [$valid + ['concepts' => ['Summary' => ['methods' => ['Summary' => ['node' => ['x']]]]]]]], ['Layer foo: method Summary of concept "Summary" maps no field. Map it per entity type, such as "Summary: { node: field_name }".']];
    yield 'concept not a mapping' => [['layers' => [$valid + ['concepts' => ['Banner' => 'Title']]]], ['Layer foo: concept "Banner" needs a PascalCase name and at least 1 method.']];
    yield 'concept description not a string' => [
      ['layers' => [$valid + ['concepts' => ['Banner' => ['description' => ['heading'], 'methods' => ['Title' => ['node' => 'field_title']]]]]]],
      ['Layer foo: concept "Banner" has a "description" that is not a string. Write it as text, such as "description: banner appearance".'],
    ];
    yield 'concept scope not a string' => [
      ['layers' => [$valid + ['concepts' => ['Banner' => ['scope' => ['node'], 'methods' => ['Title' => ['node' => 'field_title']]]]]]],
      ['Layer foo: concept "Banner" has a "scope" that is not a string. Use "shared" or an entity type ID, such as "scope: node".'],
    ];
    yield 'bundle traits as a scalar' => [
      ['layers' => [$valid + ['bundles' => ['node.story' => ['traits' => 'StoryLabelTrait']]]]],
      ['Layer foo has "traits" for node.story that is not a list. Write it as a list, such as "traits: [StoryLabelTrait]".'],
    ];
    yield 'bundle traits as a mapping' => [
      ['layers' => [$valid + ['bundles' => ['node.story' => ['traits' => ['a' => 'StoryLabelTrait']]]]]],
      ['Layer foo has "traits" for node.story that is not a list. Write it as a list, such as "traits: [StoryLabelTrait]".'],
    ];
    yield 'method name override not a string' => [
      ['layers' => [$valid + ['method_names' => ['field_subtitle' => ['Subtitle'], 'field_role' => 'Roles']]]],
      ['Layer foo has "method_names" with a value for field_subtitle that is not a string. Map each field name to 1 name, such as "method_names: { field_role: Roles }".'],
    ];
    yield 'method name overrides as a list' => [
      ['layers' => [$valid + ['method_names' => ['Roles']]]],
      ['Layer foo has "method_names" that is not a mapping. Map each field name to 1 name, such as "method_names: { field_role: Roles }".'],
    ];
    yield 'method name overrides as a scalar' => [
      ['layers' => [$valid + ['method_names' => 'Roles']]],
      ['Layer foo has "method_names" that is not a mapping. Map each field name to 1 name, such as "method_names: { field_role: Roles }".'],
    ];
    yield 'ID getter not a string' => [
      ['layers' => [$valid + ['id_getters' => ['field_topics' => ['TopicIds']]]]],
      ['Layer foo has "id_getters" with a value for field_topics that is not a string. Map each field name to 1 name, such as "id_getters: { field_topics: TopicIds }".'],
    ];
    yield 'duplicate module' => [['layers' => [$valid, $valid, $valid]], ['Module foo appears in more than 1 layer.']];
    yield 'several duplicate modules' => [
      ['layers' => [$valid, ['module' => 'bar'] + $valid, $valid, ['module' => 'bar'] + $valid]],
      ['Module foo appears in more than 1 layer.', 'Module bar appears in more than 1 layer.'],
    ];
    yield 'every problem at once' => [
      [
        'layers' => [
          [
            'module' => 'foo',
            'source' => 'dir',
            'registration' => 'manual',
            'colour' => 'red',
            'concepts' => ['banner' => ['methods' => ['Title' => ['node' => 'field_title']]], 'Hero' => []],
          ],
          ['module' => 'Bad'],
          $valid,
        ],
      ],
      [
        'Layer foo has an unknown key "colour".',
        'Layer foo reads a config directory but names none in "source_dir".',
        'Layer foo has registration "manual". Use "fill_in" or "attribute".',
        'Layer foo lists no entity types under "entity_types".',
        'Layer foo: concept "banner" needs a PascalCase name and at least 1 method.',
        'Layer foo: concept "Hero" needs a PascalCase name and at least 1 method.',
        'Layer Bad needs a "module" machine name.',
        'Module foo appears in more than 1 layer.',
      ],
    ];
  }

  /**
   * Tests a plan converted to its array form without default values.
   *
   * @param \Drupal\bundle_class_generator\Plan\Plan $plan
   *   The plan.
   * @param array<string, mixed> $expected
   *   The expected array form.
   */
  #[DataProvider('dataProviderToArray')]
  public function testToArray(Plan $plan, array $expected): void {
    // Act.
    $data = (new PlanLoader())->toArray($plan);

    // Assert.
    $this->assertSame($expected, $data);
  }

  /**
   * Data provider for testToArray.
   */
  public static function dataProviderToArray(): \Iterator {
    yield 'defaults are left out' => [
      new Plan('concept_trait', [new Layer('site_entity', 'Drupal\\site_entity\\Entity', Layer::SOURCE_SITE, NULL, Layer::REGISTRATION_ATTRIBUTE, ['node' => []])]),
      ['scheme' => 'concept_trait', 'layers' => [['module' => 'site_entity', 'source' => 'site', 'registration' => 'attribute', 'entity_types' => ['node' => []]]]],
    ];

    yield 'every setting' => [
      self::fullPlan(),
      [
        'scheme' => 'custom_scheme',
        'layers' => [
          [
            'module' => 'upstream_entity',
            'source' => 'dir',
            'source_dir' => 'config/upstream',
            'registration' => 'fill_in',
            'entity_types' => ['node' => ['prefixes' => ['field_n_', '5']], 'paragraph' => []],
            'bundle_prefixes' => ['civictheme_'],
            'concepts' => [
              'BannerTitle' => ['scope' => 'shared', 'methods' => ['Title' => ['node' => 'field_n_banner_title', 'paragraph' => 'field_p_title']]],
              'Heading' => ['scope' => 'node', 'description' => '[TEST] heading text', 'methods' => ['Heading' => ['node' => 'field_n_heading']]],
            ],
            'manual' => ['Heading'],
            'id_getters' => ['field_n_tags' => 'TagIds'],
            'method_names' => ['field_n_legacy' => 'Summary', 'field_n_count' => '3'],
            'bundles' => [
              'media.image' => ['traits' => ['Drupal\\upstream_entity\\ImageTrait']],
              'node.event' => ['class' => 'Event'],
              'node.page' => ['class' => 'BasicPage', 'traits' => ['Drupal\\upstream_entity\\PageTrait', '7']],
            ],
            'exclude' => ['field_n_*', 'field_legacy'],
          ],
          [
            'module' => 'site_entity',
            'namespace' => 'Drupal\\site_entity\\Bundle',
            'source' => 'site',
            'registration' => 'fill_in',
            'entity_types' => ['node' => []],
          ],
        ],
      ],
    ];
  }

  /**
   * Tests a plan survives conversion to an array and back.
   */
  #[DataProvider('dataProviderRoundTrip')]
  public function testRoundTrip(Plan $plan): void {
    // Prepare.
    $loader = new PlanLoader();

    // Act.
    $data = $loader->toArray($plan);
    $parsed = $loader->fromArray($data);

    // Assert.
    $this->assertEquals($plan, $parsed);
    $this->assertSame($data, $loader->toArray($parsed));
  }

  /**
   * Data provider for testRoundTrip.
   */
  public static function dataProviderRoundTrip(): \Iterator {
    yield 'minimal' => [new Plan('concept_trait', [new Layer('site_entity', 'Drupal\\site_entity\\Entity', Layer::SOURCE_SITE, NULL, Layer::REGISTRATION_ATTRIBUTE, ['node' => []])])];
    yield 'every setting' => [self::fullPlan()];
  }

  /**
   * Tests reading a list of strings.
   *
   * @param mixed $value
   *   The value.
   * @param list<string> $expected
   *   The expected strings.
   */
  #[DataProvider('dataProviderStrings')]
  public function testStrings(mixed $value, array $expected): void {
    $this->assertSame($expected, PlanLoader::strings($value));
  }

  /**
   * Data provider for testStrings.
   */
  public static function dataProviderStrings(): \Iterator {
    yield 'null' => [NULL, []];
    yield 'string' => ['node', []];
    yield 'object' => [new \ArrayObject(['node']), []];
    yield 'empty list' => [[], []];
    yield 'list of strings' => [['node', 'media'], ['node', 'media']];
    yield 'keys dropped' => [['b' => 'node', 7 => 'media'], ['node', 'media']];
    yield 'scalars cast' => [[5, 1.5, TRUE, FALSE], ['5', '1.5', '1', '']];
    yield 'other items dropped' => [['node', NULL, ['media'], new \ArrayObject(), 'user'], ['node', 'user']];
    yield 'whitespace, blanks and duplicates kept' => [[' node ', '', 'node', 'node'], [' node ', '', 'node', 'node']];
  }

  /**
   * Gets plan data that sets every setting.
   *
   * @return array<string, mixed>
   *   The plan data.
   */
  protected static function fullData(): array {
    return [
      'scheme' => 'custom_scheme',
      'layers' => [
        [
          'module' => 'upstream_entity',
          'source' => 'dir',
          'source_dir' => 'config/upstream',
          'entity_types' => ['node' => ['prefixes' => ['field_n_', ['nested'], 5]], 'paragraph' => NULL],
          'bundle_prefixes' => ['civictheme_'],
          'concepts' => [
            'BannerTitle' => ['methods' => ['Title' => ['node' => 'field_n_banner_title', 'paragraph' => 'field_p_title']]],
            'Heading' => ['scope' => 'node', 'description' => '[TEST] heading text', 'methods' => ['Heading' => ['node' => 'field_n_heading']]],
          ],
          'manual' => ['Heading'],
          'id_getters' => ['field_n_tags' => 'TagIds'],
          'method_names' => ['field_n_legacy' => 'Summary', 'field_n_count' => 3],
          'bundles' => [
            'node.page' => ['class' => 'BasicPage', 'traits' => ['Drupal\\upstream_entity\\PageTrait', 7]],
            'node.event' => ['class' => 'Event'],
            'node.article' => 'ignored',
            'media.image' => ['traits' => ['Drupal\\upstream_entity\\ImageTrait']],
          ],
          'exclude' => ['field_n_*', 'field_legacy'],
        ],
        [
          'module' => 'site_entity',
          'namespace' => 'Drupal\\site_entity\\Bundle',
          'source' => 'site',
          'registration' => 'fill_in',
          'entity_types' => ['node' => []],
        ],
      ],
    ];
  }

  /**
   * Gets the plan fullData() describes.
   */
  protected static function fullPlan(): Plan {
    return new Plan('custom_scheme', [
      new Layer(
        'upstream_entity',
        'Drupal\\upstream_entity\\Entity',
        Layer::SOURCE_DIR,
        'config/upstream',
        Layer::REGISTRATION_FILL_IN,
        ['node' => ['field_n_', '5'], 'paragraph' => []],
        ['civictheme_'],
        [
          'BannerTitle' => new Concept('BannerTitle', Concept::SHARED, 'banner title', ['Title' => ['node' => 'field_n_banner_title', 'paragraph' => 'field_p_title']]),
          'Heading' => new Concept('Heading', 'node', '[TEST] heading text', ['Heading' => ['node' => 'field_n_heading']]),
        ],
        ['Heading'],
        ['field_n_tags' => 'TagIds'],
        ['field_n_legacy' => 'Summary', 'field_n_count' => '3'],
        ['node.page' => ['Drupal\\upstream_entity\\PageTrait', '7'], 'media.image' => ['Drupal\\upstream_entity\\ImageTrait']],
        ['node.page' => 'BasicPage', 'node.event' => 'Event'],
        ['field_n_*', 'field_legacy'],
      ),
      new Layer('site_entity', 'Drupal\\site_entity\\Bundle', Layer::SOURCE_SITE, NULL, Layer::REGISTRATION_FILL_IN, ['node' => []]),
    ]);
  }

}
