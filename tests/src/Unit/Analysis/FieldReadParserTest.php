<?php

declare(strict_types=1);

namespace Drupal\Tests\bundle_class_generator\Unit\Analysis;

use Drupal\bundle_class_generator\Analysis\FieldReadParser;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests finding the fields a method body refers to.
 */
#[CoversClass(FieldReadParser::class)]
#[Group('bundle_class_generator')]
class FieldReadParserTest extends UnitTestCase {

  /**
   * Tests parsing method bodies.
   *
   * @param string $code
   *   The method source.
   * @param list<string> $expected
   *   The expected field names.
   */
  #[DataProvider('dataProviderParse')]
  public function testParse(string $code, array $expected): void {
    $this->assertSame($expected, (new FieldReadParser())->parse($code));
  }

  /**
   * Data provider for testParse.
   */
  public static function dataProviderParse(): \Iterator {
    yield 'get' => [self::method('return $this->get(\'field_a\')->value;'), ['field_a']];
    yield 'set' => [self::method('$this->set(\'field_a\', 1);'), ['field_a']];
    yield 'hasField' => [self::method('return $this->hasField(\'field_a\');'), ['field_a']];
    yield 'typed reader' => [self::method('return $this->getFieldString(\'field_a\');'), ['field_a']];
    yield 'typed reader of references' => [self::method('return $this->getFieldReferencedEntities(\'field_a\');'), ['field_a']];
    yield 'getField itself' => [self::method('return $this->getField(\'field_a\');'), ['field_a']];
    yield 'property fetch' => [self::method('return $this->field_a->value;'), ['field_a']];
    yield 'property fetch on another entity' => [self::method('return $node->field_a;'), ['field_a']];
    yield 'property fetch under a nullsafe fetch' => [self::method('return $this->field_a?->value;'), ['field_a']];
    yield 'base field names pass, callers filter them' => [self::method('return $this->get(\'title\');'), ['title']];
    yield 'order of first appearance, no duplicates' => [
      self::method('$this->set(\'field_b\', $this->get(\'field_a\')); return $this->field_b->value . $this->getFieldString(\'field_c\') . $this->get(\'field_a\');'),
      ['field_b', 'field_a', 'field_c'],
    ];
    yield 'several methods' => [self::method('return $this->get(\'field_a\');') . self::method('return $this->get(\'field_b\');', 'other'), ['field_a', 'field_b']];
    yield 'variable argument' => [self::method('return $this->get($name);'), []];
    yield 'no argument' => [self::method('return $this->get();'), []];
    yield 'concatenated argument' => [self::method('return $this->get(\'field_\' . $name);'), []];
    yield 'unknown method' => [self::method('return $this->load(\'field_a\');'), []];
    yield 'method with a reader prefix' => [self::method('return $this->getter(\'field_a\');'), []];
    yield 'dynamic method name' => [self::method('return $this->$method(\'field_a\');'), []];
    yield 'static call' => [self::method("return self::get('field_a');"), []];
    yield 'function call' => [self::method("return get('field_a');"), []];
    yield 'nullsafe method call' => [self::method('return $this?->get(\'field_a\');'), ['field_a']];
    yield 'nullsafe property fetch' => [self::method('return $node?->field_b;'), ['field_b']];
    yield 'dynamic property' => [self::method('return $this->{\'field_a\'};'), []];
    yield 'property without the field prefix' => [self::method('return $this->values;'), []];
    yield 'name that is not a machine name' => [self::method('return $this->get(\'Field A\');'), []];
    yield 'first-class callable' => [self::method('return array_map($this->get(...), [\'field_a\']);'), []];
    yield 'no code' => ['', []];
    yield 'syntax error' => [self::method('return $this->get(\'field_a\''), []];
  }

  /**
   * Tests listing only the fields a body writes through set().
   */
  public function testWrites(): void {
    // Prepare.
    $code = self::method("if (\$this->hasField('field_c') && \$this->field_d) {\n      \$this->set('field_a', \$this->get('field_b'));\n    }\n    return \$this;", 'setA');

    // Act.
    $writes = (new FieldReadParser())->writes($code);

    // Assert.
    $this->assertSame(['field_a'], $writes);
  }

  /**
   * Tests listing only the fields a body reads on $this.
   */
  public function testDirectReads(): void {
    // Prepare.
    $code = self::method("return \$this->get('field_author')->entity->get('field_name')->value . \$this?->field_title . \$node->field_body;");

    // Act.
    $reads = (new FieldReadParser())->directReads($code);

    // Assert.
    $this->assertSame(['field_author', 'field_title'], $reads);
  }

  /**
   * Tests finding a call to an access check.
   */
  #[DataProvider('dataProviderChecksAccess')]
  public function testChecksAccess(string $code, bool $expected): void {
    $this->assertSame($expected, (new FieldReadParser())->checksAccess($code));
  }

  /**
   * Data provider for testChecksAccess.
   */
  public static function dataProviderChecksAccess(): \Iterator {
    yield 'entity access' => [self::method('return $node->access(\'view\') ? $node : NULL;'), TRUE];
    yield 'nullsafe entity access' => [self::method('return $node?->access(\'view\');'), TRUE];
    yield 'create access' => [self::method('return $handler->createAccess();'), TRUE];
    yield 'parent access' => [self::method("return parent::access('view');"), TRUE];
    yield 'self access' => [self::method("return self::access('view');"), TRUE];
    yield 'static access' => [self::method("return static::access('view');"), TRUE];
    yield 'published status' => [self::method('return $node->isPublished();'), TRUE];
    yield 'field read' => [self::method('return $this->get(\'field_access\')->value;'), FALSE];
    yield 'name that starts with access' => [self::method('return $this->accessor();'), FALSE];
    yield 'syntax error' => [self::method('return $node->access('), FALSE];
  }

  /**
   * Wraps a body in a method declaration.
   */
  protected static function method(string $body, string $name = 'read'): string {
    return '  public function ' . $name . '(): mixed {' . "\n    " . $body . "\n  }\n";
  }

}
