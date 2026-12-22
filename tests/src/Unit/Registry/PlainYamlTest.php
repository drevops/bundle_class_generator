<?php

declare(strict_types=1);

namespace Drupal\Tests\bundle_class_generator\Unit\Registry;

use Drupal\bundle_class_generator\Registry\PlainYaml;
use Drupal\Component\Serialization\Exception\InvalidDataTypeException;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests decoding YAML without tags.
 */
#[CoversClass(PlainYaml::class)]
#[Group('bundle_class_generator')]
class PlainYamlTest extends UnitTestCase {

  /**
   * Tests decoding plain YAML.
   */
  #[DataProvider('dataProviderDecode')]
  public function testDecode(string $yaml, mixed $expected): void {
    $this->assertSame($expected, PlainYaml::decode($yaml));
  }

  /**
   * Data provider for testDecode.
   */
  public static function dataProviderDecode(): \Iterator {
    yield 'mapping' => ["a: 1\nb: [x, 'y']\nc: {  }\n", ['a' => 1, 'b' => ['x', 'y'], 'c' => []]];
    yield 'scalar' => ['text', 'text'];
    yield 'empty' => ['', NULL];
  }

  /**
   * Tests YAML that is refused.
   */
  #[DataProvider('dataProviderDecodeRefused')]
  public function testDecodeRefused(string $yaml): void {
    $this->expectException(InvalidDataTypeException::class);

    PlainYaml::decode($yaml);
  }

  /**
   * Data provider for testDecodeRefused.
   */
  public static function dataProviderDecodeRefused(): \Iterator {
    yield 'invalid YAML' => ["a: [\n"];
    yield 'PHP constant' => ["a: !php/const PHP_OS\n"];
    yield 'PHP enum' => ["a: !php/enum 'Random\\IntervalBoundary::ClosedOpen'\n"];
    yield 'PHP object' => ["a: !php/object 'O:8:\"stdClass\":0:{}'\n"];
  }

}
