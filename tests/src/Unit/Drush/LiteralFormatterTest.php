<?php

declare(strict_types=1);

namespace Drupal\Tests\bundle_class_generator\Unit\Drush;

use Drupal\bundle_class_generator\Drush\LiteralFormatter;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * Tests printing the values of a result as text.
 */
#[CoversClass(LiteralFormatter::class)]
#[Group('bundle_class_generator')]
class LiteralFormatterTest extends UnitTestCase {

  /**
   * Tests text with marked cells.
   */
  #[DataProvider('dataProviderMark')]
  public function testMark(string $cell, int $width, string $expected): void {
    // Prepare.
    $formatter = new LiteralFormatter(TRUE);

    // Act.
    $output = $formatter->formatAndWrap('<info>Label</info> ' . $formatter->mark($cell), $width);

    // Assert.
    $this->assertSame("\e[32mLabel\e[39m " . $expected, $output);
  }

  /**
   * Data provider for testMark.
   */
  public static function dataProviderMark(): \Iterator {
    yield 'plain text' => ['Title', 0, 'Title'];
    yield 'style tag' => ['<error>Title</error>', 0, '<error>Title</error>'];
    yield 'inline style' => ['<options=conceal>Title</>', 0, '<options=conceal>Title</>'];
    yield 'link' => ['<href=https://example.com>Title</>', 0, '<href=https://example.com>Title</>'];
    yield 'backslash before a tag' => ['\<info>Title', 0, '\<info>Title'];
    yield 'wrapped' => ['<b>', 6, "\n<b>"];
  }

  /**
   * Tests text without marked cells is printed as it is.
   */
  public function testUnmarked(): void {
    $formatter = new LiteralFormatter(TRUE);

    $this->assertSame('{"label": "<info>\\\\Title</info>"}', $formatter->format('{"label": "<info>\\\\Title</info>"}'));
    $this->assertSame('', $formatter->formatAndWrap(NULL, 0));
  }

}
