<?php

declare(strict_types=1);

namespace Drupal\Tests\bundle_class_generator\Unit\Scheme;

use Drupal\Core\Entity\EntityInterface;
use Drupal\link\LinkItemInterface;
use Drupal\node\NodeInterface;
use Drupal\bundle_class_generator\Scheme\Imports;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests tracking the classes a generated file imports.
 */
#[CoversClass(Imports::class)]
#[Group('bundle_class_generator')]
class ImportsTest extends UnitTestCase {

  /**
   * Tests the names a file uses for classes and the imports it gets.
   *
   * @param list<string> $reserved
   *   Short names declared in the file's namespace.
   * @param list<array{0: string, 1?: string}> $calls
   *   The arguments of each name() call.
   * @param list<string> $expected_names
   *   The name each call returns.
   * @param list<string> $expected_lines
   *   The import lines.
   */
  #[DataProvider('dataProviderName')]
  public function testName(array $reserved, array $calls, array $expected_names, array $expected_lines): void {
    // Prepare.
    $imports = new Imports('Drupal\ct\Entity\Node', $reserved);

    // Act.
    $names = array_map(static fn(array $arguments): string => $imports->name(...$arguments), $calls);

    // Assert.
    $this->assertSame($expected_names, $names);
    $this->assertSame($expected_lines, $imports->lines());
  }

  /**
   * Data provider for testName.
   */
  public static function dataProviderName(): \Iterator {
    yield '3 classes sharing a short name get unique aliases' => [
      [],
      [['Drupal\one\Entity\Item'], ['Drupal\two\Entity\Item'], ['Drupal\three\Entity\Item']],
      ['Item', 'UpstreamItem', 'UpstreamItem2'],
      ['Drupal\one\Entity\Item', 'Drupal\three\Entity\Item as UpstreamItem2', 'Drupal\two\Entity\Item as UpstreamItem'],
    ];

    yield 'a short name differing only in case is taken' => [
      ['item'],
      [['Drupal\one\Entity\Item']],
      ['UpstreamItem'],
      ['Drupal\one\Entity\Item as UpstreamItem'],
    ];

    yield 'same namespace is not imported' => [
      [],
      [['Drupal\ct\Entity\Node\Page']],
      ['Page'],
      [],
    ];

    yield 'other namespace is imported' => [
      [],
      [[NodeInterface::class]],
      ['NodeInterface'],
      [NodeInterface::class],
    ];

    yield 'leading backslash is stripped' => [
      [],
      [['\Drupal\node\NodeInterface']],
      ['NodeInterface'],
      [NodeInterface::class],
    ];

    yield 'global class is imported by its name' => [
      [],
      [['Exception']],
      ['Exception'],
      ['Exception'],
    ];

    yield 'reserved short name gets the default prefix' => [
      ['NodeInterface'],
      [[NodeInterface::class]],
      ['UpstreamNodeInterface'],
      ['Drupal\node\NodeInterface as UpstreamNodeInterface'],
    ];

    yield 'reserved short name gets a given prefix' => [
      ['Page'],
      [['Drupal\ct_entity\Entity\Node\Page', 'CtEntity']],
      ['CtEntityPage'],
      ['Drupal\ct_entity\Entity\Node\Page as CtEntityPage'],
    ];

    yield 'short name taken by an earlier import' => [
      [],
      [[NodeInterface::class], ['Drupal\ct\NodeInterface', 'Ct']],
      ['NodeInterface', 'CtNodeInterface'],
      ['Drupal\ct\NodeInterface as CtNodeInterface', NodeInterface::class],
    ];

    yield 'repeated class keeps its first name' => [
      ['NodeInterface'],
      [[NodeInterface::class], [NodeInterface::class, 'Other']],
      ['UpstreamNodeInterface', 'UpstreamNodeInterface'],
      ['Drupal\node\NodeInterface as UpstreamNodeInterface'],
    ];

    yield 'imports are sorted case-insensitively' => [
      [],
      [[LinkItemInterface::class], [EntityInterface::class], ['Drupal\bundle_class_generator\Example']],
      ['LinkItemInterface', 'EntityInterface', 'Example'],
      ['Drupal\bundle_class_generator\Example', EntityInterface::class, LinkItemInterface::class],
    ];
  }

  /**
   * Tests importing a class under a given alias.
   *
   * @param list<array{0: 'alias'|'name', 1: list<string>}> $calls
   *   The method and the arguments of each call.
   * @param list<string> $expected_names
   *   The name each call returns.
   * @param list<string> $expected_lines
   *   The import lines.
   */
  #[DataProvider('dataProviderAlias')]
  public function testAlias(array $calls, array $expected_names, array $expected_lines): void {
    // Prepare.
    $imports = new Imports('Drupal\Tests\ct\Unit', ['CtFieldAccessorTest']);

    // Act.
    $names = array_map(static fn(array $call): string => $call[0] === 'alias' ? $imports->alias(...$call[1]) : $imports->name(...$call[1]), $calls);

    // Assert.
    $this->assertSame($expected_names, $names);
    $this->assertSame($expected_lines, $imports->lines());
  }

  /**
   * Data provider for testAlias.
   */
  public static function dataProviderAlias(): \Iterator {
    yield 'alias is kept by later name calls' => [
      [['alias', ['\Drupal\ct\Entity\Node\Page', 'NodePage']], ['name', ['Drupal\ct\Entity\Node\Page']], ['alias', ['Drupal\ct\Entity\Paragraph\Card', 'Card']]],
      ['NodePage', 'NodePage', 'Card'],
      ['Drupal\ct\Entity\Node\Page as NodePage', 'Drupal\ct\Entity\Paragraph\Card'],
    ];

    yield 'alias replaces the name an earlier call returned' => [
      [['name', ['Drupal\ct\Entity\Node\Page']], ['alias', ['Drupal\ct\Entity\Node\Page', 'NodePage']], ['name', ['Drupal\ct\Entity\Node\Page']]],
      ['Page', 'NodePage', 'NodePage'],
      ['Drupal\ct\Entity\Node\Page as NodePage'],
    ];

    yield 'alias is not checked against reserved names' => [
      [['alias', ['Drupal\ct\Entity\Node\Page', 'CtFieldAccessorTest']], ['name', ['Drupal\ct\CtFieldAccessorTest']]],
      ['CtFieldAccessorTest', 'UpstreamCtFieldAccessorTest'],
      ['Drupal\ct\CtFieldAccessorTest as UpstreamCtFieldAccessorTest', 'Drupal\ct\Entity\Node\Page as CtFieldAccessorTest'],
    ];
  }

}
