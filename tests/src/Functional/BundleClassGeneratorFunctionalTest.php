<?php

declare(strict_types=1);

namespace Drupal\Tests\bundle_class_generator\Functional;

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Group;
use Drupal\Tests\BrowserTestBase;

/**
 * Tests the functionality of BundleClassGeneratorForm.
 *
 * @coversDefaultClass \Drupal\bundle_class_generator\Form\BundleClassGeneratorForm
 *
 * @group bundle_class_generator
 */
#[Group('bundle_class_generator')]
#[RunTestsInSeparateProcesses]
class BundleClassGeneratorFunctionalTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['bundle_class_generator'];

  /**
   * Tests that text saved through the settings form renders in <noscript>.
   */
  public function testGetText(): void {
    $account = $this->drupalCreateUser(['administer site configuration']);
    $this->assertNotEmpty($account);
    $this->drupalLogin($account);

    $this->drupalGet('admin/config/development/bundle_class_generator');

    $edit = [
      'text' => '<p>This is test content.</p>',
    ];
    $this->submitForm($edit, 'Save configuration');
    $this->assertSession()->statusMessageContains('The configuration options have been saved.');

    $this->drupalGet('<front>');
    $this->assertSession()->responseContains('<noscript>This is test content.</noscript>');
  }

}
