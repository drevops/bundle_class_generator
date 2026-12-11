<?php

declare(strict_types=1);

namespace Drupal\Tests\bundle_class_generator\Kernel;

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Group;
use Drupal\KernelTests\KernelTestBase;

/**
 * Tests the BundleClassGeneratorService class.
 *
 * @group bundle_class_generator
 */
#[Group('bundle_class_generator')]
#[RunTestsInSeparateProcesses]
class BundleClassGeneratorServiceKernelTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['bundle_class_generator'];

  /**
   * The BundleClassGeneratorService instance.
   *
   * @var \Drupal\bundle_class_generator\BundleClassGeneratorService
   */
  protected $bundleClassGeneratorService;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installConfig(['bundle_class_generator']);

    $this->config('bundle_class_generator.settings')
      ->set('text', '<p>This is <strong>bold</strong> text.</p>')
      ->save();

    $this->bundleClassGeneratorService = $this->container->get('bundle_class_generator.service');
  }

  /**
   * Tests the getText method of BundleClassGeneratorService.
   */
  public function testGetText(): void {
    $text = $this->bundleClassGeneratorService->getText();

    // Assert that the text is sanitized and contains no HTML tags.
    $this->assertEquals('This is bold text.', $text);
  }

}
