<?php

declare(strict_types=1);

namespace Drupal\Tests\bundle_class_generator\Unit\Registry;

use Drupal\bundle_class_generator\Registry\Label;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests the label cleaner.
 */
#[CoversClass(Label::class)]
#[Group('bundle_class_generator')]
class LabelTest extends UnitTestCase {

  /**
   * Tests cleaning a label.
   */
  #[DataProvider('dataProviderClean')]
  public function testClean(string $label, string $expected): void {
    $this->assertSame($expected, Label::clean($label));
  }

  /**
   * Data provider for testClean.
   */
  public static function dataProviderClean(): \Iterator {
    yield 'plain label' => ['[TEST] Subtitle', '[TEST] Subtitle'];
    yield 'empty label' => ['', ''];
    yield 'non-ASCII label' => ['[TEST] Café é', '[TEST] Café é'];
    yield 'comment terminator' => ['x */ system($_GET[0]); /* y', 'x * / system($_GET[0]); /* y'];
    yield 'adjacent terminators' => ['a**/b*/', 'a** /b* /'];
    yield 'line breaks' => ["[TEST] First\r\nSecond\nThird", '[TEST] First Second Third'];
    yield 'line break that would start a comment line' => ["[TEST] Label\n */ function x() {}", '[TEST] Label * / function x() {}'];
    yield 'surrounding and repeated whitespace' => ["  [TEST]\t\tLabel  ", '[TEST] Label'];
    yield 'terminal escape sequence' => ["[TEST] \e[2K\e]0;title\x07Label", '[TEST] [2K ]0;title Label'];
    yield 'C1 control and bidi override' => ["[TEST] \u{0085}A\u{202E}B", '[TEST] A B'];
    yield 'plugin annotation' => ['[TEST] A @ContentEntityType(id="node")', '[TEST] A @ ContentEntityType(id="node")'];
    yield 'annotation after a removed control character' => ["[TEST] @\u{200B}Block", '[TEST] @ Block'];
    yield 'adjacent at signs' => ['[TEST] @@Block', '[TEST] @ @ Block'];
    yield 'cleaned at sign' => ['[TEST] a@ b @', '[TEST] a@ b @'];
    yield 'invalid UTF-8' => ["[TEST] \xff Label", '[TEST] ? Label'];
  }

}
