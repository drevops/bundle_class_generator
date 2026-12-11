<?php

declare(strict_types=1);

namespace Drupal\Tests\bundle_class_generator\FunctionalJavascript;

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Group;

/**
 * Smoke test validating the WebDriver and screenshot pipeline.
 *
 * @group bundle_class_generator
 */
#[Group('bundle_class_generator')]
#[RunTestsInSeparateProcesses]
class BundleClassGeneratorSmokeFunctionalJavascriptTest extends BundleClassGeneratorFunctionalJavascriptTestBase {

  /**
   * Tests WebDriver connectivity and screenshot generation.
   */
  public function testSmokeWebDriver(): void {
    // Verify unauthenticated page renders.
    $this->drupalGet('/user/login');
    $this->createAutoScreenshot();

    // Create user and log in.
    $account = $this->drupalCreateUser(['administer site configuration']);
    $this->assertNotEmpty($account);
    $this->drupalLogin($account);

    // Verify authenticated page renders.
    $this->drupalGet('<front>');
    $this->createAutoScreenshot();

    // Verify the extension's library is attached.
    $this->assertJsCondition('typeof Drupal !== "undefined" && typeof Drupal.behaviors.bundleClassGenerator !== "undefined"');
  }

}
