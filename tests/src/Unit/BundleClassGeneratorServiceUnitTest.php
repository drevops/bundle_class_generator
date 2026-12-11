<?php

declare(strict_types=1);

namespace Drupal\Tests\bundle_class_generator\Unit;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\DataProvider;
use Drupal\Tests\UnitTestCase;
use Drupal\bundle_class_generator\BundleClassGeneratorService;

/**
 * Tests the BundleClassGeneratorService class.
 *
 * @group bundle_class_generator
 */
#[Group('bundle_class_generator')]
class BundleClassGeneratorServiceUnitTest extends UnitTestCase {

  /**
   * Tests the getText method of BundleClassGeneratorService.
   *
   * @covers \Drupal\bundle_class_generator\BundleClassGeneratorService::getText
   *
   * @dataProvider dataProviderGetText
   */
  #[DataProvider('dataProviderGetText')]
  public function testGetText(array $settings, string $expected): void {
    $service = new BundleClassGeneratorService($this->getConfigFactoryStub(['bundle_class_generator.settings' => $settings]));

    $this->assertSame($expected, $service->getText());
  }

  /**
   * Provides data for testing the getText method.
   */
  public static function dataProviderGetText(): array {
    return [
      [['text' => '<p>This is <strong>bold</strong> text.</p>'], 'This is bold text.'],
      [['text' => ''], ''],
      [[], ''],
    ];
  }

  /**
   * Tests the sanitize method of BundleClassGeneratorService.
   *
   * @covers \Drupal\bundle_class_generator\BundleClassGeneratorService::sanitize
   *
   * @dataProvider dataProviderSanitize
   */
  #[DataProvider('dataProviderSanitize')]
  public function testSanitize(string $input, string $expected): void {
    $this->assertEquals($expected, BundleClassGeneratorService::sanitize($input));
  }

  /**
   * Provides data for testing the sanitize method.
   */
  public static function dataProviderSanitize(): array {
    return [
      ['', ''],
      ['<p>This is <strong>bold</strong> text.</p>', 'This is bold text.'],
      ['<div><span>This is some <em>italic</em> text.</span></div>', 'This is some italic text.'],
      ['<script>alert("Hello!");</script>', 'alert("Hello!");'],
    ];
  }

}
