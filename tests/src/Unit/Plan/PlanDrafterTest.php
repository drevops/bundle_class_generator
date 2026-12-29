<?php

declare(strict_types=1);

namespace Drupal\Tests\bundle_class_generator\Unit\Plan;

use Drupal\bundle_class_generator\Plan\PlanDrafter;
use Drupal\bundle_class_generator\Plan\PlanException;
use Drupal\bundle_class_generator\Plan\PlanLoader;
use Drupal\bundle_class_generator\Plan\PlanResolver;
use Drupal\bundle_class_generator\Registry\FieldRegistry;
use Drupal\Tests\bundle_class_generator\Unit\Traits\PlanFixtureTrait;
use Drupal\Tests\UnitTestCase;
use Drupal\user\UserInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests drafting the plan of 1 layer from the fields of its source.
 */
#[CoversClass(PlanDrafter::class)]
#[Group('bundle_class_generator')]
class PlanDrafterTest extends UnitTestCase {

  use PlanFixtureTrait;

  /**
   * Tests drafting a layer that resolves against its fields.
   *
   * @param \Drupal\bundle_class_generator\Registry\FieldRegistry $registry
   *   The fields of the source.
   * @param array<string, mixed> $settings
   *   The draft settings.
   * @param array<string, mixed> $lower
   *   The 'owned' fields, 'concepts' and 'methods' of lower layers.
   * @param array<string, mixed> $expected
   *   The expected layer keys that differ from an empty node layer.
   */
  #[DataProvider('dataProviderLayer')]
  public function testLayer(FieldRegistry $registry, array $settings, array $lower, array $expected): void {
    // Prepare.
    $drafter = new PlanDrafter();
    $owned = $lower['owned'] ?? [];

    // Act.
    $layer = $drafter->layer('site_entity', $registry, $settings + ['entity_types' => ['node']], $owned, $lower['concepts'] ?? [], $lower['methods'] ?? []);

    // Assert.
    $this->assertSame(array_merge([
      'module' => 'site_entity',
      'source' => 'site',
      'source_dir' => NULL,
      'entity_types' => ['node' => ['prefixes' => ['field_']]],
      'bundle_prefixes' => [],
      'concepts' => [],
      'method_names' => [],
      'bundles' => [],
      'exclude' => [],
    ], $expected), $layer);

    // Fields that lower layers own resolve only with those layers.
    if ($owned === []) {
      $plan = (new PlanLoader())->fromArray(['layers' => [$layer]]);
      $this->assertCount(1, (new PlanResolver())->resolve($plan, ['site_entity' => $registry]));
    }
  }

  /**
   * Data provider for testLayer.
   */
  public static function dataProviderLayer(): \Iterator {
    $node = [self::nodeType()];

    yield 'shared field becomes a concept and the others plain methods' => [
      self::registry($node, [
        self::field('node.field_bcg_subtitle', 'string', ['bcg_event', 'bcg_story']),
        self::field('node.field_bcg_featured', 'boolean', ['bcg_story']),
        self::field('node.field_bcg_organiser', 'entity_reference', ['bcg_event'], 1, UserInterface::class),
      ]),
      [],
      [],
      [
        'entity_types' => ['node' => ['prefixes' => ['field_bcg_']]],
        'bundle_prefixes' => ['bcg_'],
        'concepts' => ['Subtitle' => ['scope' => 'node', 'methods' => ['Subtitle' => ['node' => 'field_bcg_subtitle']]]],
      ],
    ];

    yield 'config directory source' => [
      self::registry($node, [self::field('node.field_summary', 'string', ['article'])]),
      ['source_dir' => 'themes/custom/site/config/install'],
      [],
      ['source' => 'dir', 'source_dir' => 'themes/custom/site/config/install'],
    ];

    yield 'single field without the field_ prefix' => [
      self::registry($node, [self::field('node.body', 'text_with_summary', ['article'])]),
      [],
      [],
      ['entity_types' => ['node' => ['prefixes' => []]]],
    ];

    yield 'fields without a common prefix' => [
      self::registry($node, [
        self::field('node.body', 'text_with_summary', ['article']),
        self::field('node.field_subtitle', 'string', ['article']),
      ]),
      [],
      [],
      ['entity_types' => ['node' => ['prefixes' => []]]],
    ];

    yield 'common prefix that a field name equals' => [
      self::registry($node, [
        self::field('node.field_n_', 'string', ['article']),
        self::field('node.field_n_title', 'string', ['article']),
      ]),
      [],
      [],
      ['entity_types' => ['node' => ['prefixes' => []]]],
    ];

    yield 'fields no accessor reads are excluded' => [
      self::registry($node, [
        self::field('node.field_summary', 'string', ['article']),
        self::field('node.field_geo', 'geofield', ['article', 'event']),
        self::field('node.field_flags', 'boolean', ['article'], -1),
        self::field('node.field_owner', 'entity_reference', ['article']),
        self::field('node.field_bad-name', 'string', ['article']),
      ]),
      [],
      [],
      ['exclude' => ['field_bad-name', 'field_flags', 'field_geo', 'field_owner']],
    ];

    yield 'excluded fields are left out' => [
      self::registry($node, [
        self::field('node.field_summary', 'string', ['article']),
        self::field('node.field_meta_tags', 'string', ['article', 'event']),
        self::field('node.field_meta_geo', 'geofield', ['article']),
      ]),
      ['exclude' => ['field_meta_*']],
      [],
      ['exclude' => ['field_meta_*']],
    ];

    yield 'fields lower layers own are left out' => [
      self::registry($node, [
        self::field('node.field_subtitle', 'string', ['article', 'event']),
        self::field('node.field_venue', 'string', ['event']),
      ]),
      [],
      ['owned' => ['node.field_subtitle']],
      [],
    ];

    yield 'methods core declares get a suffix' => [
      self::registry($node, [
        self::field('node.field_title', 'string', ['article', 'event']),
        self::field('node.field_type', 'string', ['article']),
      ]),
      [],
      [],
      [
        'concepts' => ['TitleField' => ['scope' => 'node', 'methods' => ['TitleField' => ['node' => 'field_title']]]],
        'method_names' => ['field_type' => 'TypeField'],
      ],
    ];

    yield 'methods the field trait declares get a suffix' => [
      self::registry($node, [
        self::field('node.field_field_string', 'string', ['article', 'event']),
        self::field('node.field_field_boolean', 'boolean', ['article']),
        self::field('node.field_summary', 'string', ['article']),
      ]),
      [],
      [],
      [
        'concepts' => ['FieldStringField' => ['scope' => 'node', 'methods' => ['FieldStringField' => ['node' => 'field_field_string']]]],
        'method_names' => ['field_field_boolean' => 'FieldBooleanField'],
      ],
    ];

    yield 'methods lower layers take get a numbered suffix' => [
      self::registry($node, [self::field('node.field_title', 'string', ['article', 'event'])]),
      [],
      ['methods' => ['node' => ['TitleField']]],
      ['concepts' => ['TitleField2' => ['scope' => 'node', 'methods' => ['TitleField2' => ['node' => 'field_title']]]]],
    ];

    yield 'fields that derive the same method' => [
      self::registry($node, [
        self::field('node.body', 'text_with_summary', ['article']),
        self::field('node.field_body', 'string', ['article']),
      ]),
      [],
      [],
      [
        'entity_types' => ['node' => ['prefixes' => []]],
        'method_names' => ['field_body' => 'BodyField'],
      ],
    ];

    yield 'methods that start with a digit' => [
      self::registry($node, [
        self::field('node.field_2col', 'string', ['article', 'event']),
        self::field('node.field_3col', 'string', ['article']),
      ]),
      [],
      [],
      [
        'concepts' => ['Field2col' => ['scope' => 'node', 'methods' => ['Field2col' => ['node' => 'field_2col']]]],
        'method_names' => ['field_3col' => 'Field3col'],
      ],
    ];

    yield 'concept names on 2 entity types' => [
      self::registry([self::nodeType(), self::paragraphType()], [
        self::field('node.field_subtitle', 'string', ['article', 'event']),
        self::field('paragraph.field_subtitle', 'string', ['hero', 'quote']),
      ]),
      ['entity_types' => ['node', 'paragraph']],
      [],
      [
        'entity_types' => ['node' => ['prefixes' => ['field_']], 'paragraph' => ['prefixes' => ['field_']]],
        'concepts' => [
          'Subtitle' => ['scope' => 'node', 'methods' => ['Subtitle' => ['node' => 'field_subtitle']]],
          'SubtitleParagraph' => ['scope' => 'paragraph', 'methods' => ['Subtitle' => ['paragraph' => 'field_subtitle']]],
        ],
      ],
    ];

    yield 'concept names lower layers take' => [
      self::registry($node, [self::field('node.field_subtitle', 'string', ['article', 'event'])]),
      [],
      ['concepts' => ['Subtitle', 'SubtitleNode']],
      ['concepts' => ['SubtitleNode2' => ['scope' => 'node', 'methods' => ['Subtitle' => ['node' => 'field_subtitle']]]]],
    ];

    yield 'plain field on 2 entity types takes 1 method name' => [
      self::registry([self::nodeType(), self::paragraphType()], [
        self::field('node.field_type', 'string', ['article']),
        self::field('paragraph.field_type', 'string', ['hero']),
      ]),
      ['entity_types' => ['node', 'paragraph']],
      [],
      [
        'entity_types' => ['node' => ['prefixes' => ['field_']], 'paragraph' => ['prefixes' => ['field_']]],
        'method_names' => ['field_type' => 'TypeField'],
      ],
    ];

    yield 'class names PHP or the layer refuses' => [
      self::registry($node, [self::field('node.field_text', 'string', ['3col', 'abstract_node', 'foo_bar', 'foo_bar_bundle', 'foobar', 'list'])]),
      [],
      [],
      [
        'concepts' => ['Text' => ['scope' => 'node', 'methods' => ['Text' => ['node' => 'field_text']]]],
        'bundles' => [
          'node.3col' => ['class' => 'Bundle3col'],
          'node.abstract_node' => ['class' => 'AbstractNodeBundle'],
          'node.foobar' => ['class' => 'FoobarBundle2'],
          'node.list' => ['class' => 'ListBundle'],
        ],
      ],
    ];

    yield 'class names a concept generates' => [
      self::registry($node, [self::field('node.field_subtitle', 'string', ['article', 'subtitle_field_interface', 'subtitle_field_trait'])]),
      [],
      [],
      [
        'concepts' => ['Subtitle' => ['scope' => 'node', 'methods' => ['Subtitle' => ['node' => 'field_subtitle']]]],
        'bundles' => [
          'node.subtitle_field_interface' => ['class' => 'SubtitleFieldInterfaceBundle'],
          'node.subtitle_field_trait' => ['class' => 'SubtitleFieldTraitBundle'],
        ],
      ],
    ];

    yield 'entity types without fields are left out' => [
      self::registry([self::nodeType(), self::paragraphType()], [self::field('node.field_summary', 'string', ['article'])], ['paragraph.hero']),
      ['entity_types' => ['paragraph', 'node']],
      [],
      [],
    ];
  }

  /**
   * Tests a name a supported field uses stays out of the exclusions.
   */
  public function testLayerKeepsSupportedNames(): void {
    // Prepare.
    $registry = self::registry([self::nodeType(), self::paragraphType()], [
      self::field('node.field_weight', 'integer', ['article']),
      self::field('paragraph.field_weight', 'decimal', ['hero']),
      self::field('paragraph.field_caption', 'string', ['hero']),
    ]);

    // Act.
    $layer = (new PlanDrafter())->layer('site_entity', $registry, ['entity_types' => ['node', 'paragraph']]);

    // Assert.
    $this->assertSame([], $layer['exclude'], 'Excluding the name would drop the accessor of node.field_weight.');
    $this->expectException(PlanException::class);
    $this->expectExceptionMessage('paragraph.field_weight: Field type decimal has no accessor kind.');
    (new PlanResolver())->resolve((new PlanLoader())->fromArray(['layers' => [$layer]]), ['site_entity' => $registry]);
  }

  /**
   * Tests a field name holding a wildcard stays out of the exclusions.
   */
  public function testLayerKeepsWildcardNamesOut(): void {
    // Prepare.
    $registry = self::registry([self::nodeType()], [
      self::field('node.field_summary', 'string', ['article']),
      self::field('node.field_*', 'string', ['article']),
    ]);

    // Act.
    $layer = (new PlanDrafter())->layer('site_entity', $registry, ['entity_types' => ['node']]);

    // Assert.
    $this->assertSame([], $layer['exclude'], 'The pattern field_* would exclude field_summary too.');
    $this->expectException(PlanException::class);
    $this->expectExceptionMessage('node.field_* has a field name that is not a machine name');
    (new PlanResolver())->resolve((new PlanLoader())->fromArray(['layers' => [$layer]]), ['site_entity' => $registry]);
  }

  /**
   * Tests refusing to draft when no entity type carries a field.
   */
  public function testLayerWithoutFields(): void {
    // Prepare.
    $registry = self::registry([self::nodeType()], [self::field('node.field_geo', 'geofield', ['article'])]);

    // Assert.
    $this->expectException(PlanException::class);
    $this->expectExceptionMessage('The source carries no field to draft for entity types node. Pass other entity types with --entity-types.');

    // Act.
    (new PlanDrafter())->layer('site_entity', $registry, ['entity_types' => ['node']]);
  }

}
