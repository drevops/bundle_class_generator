<?php

declare(strict_types=1);

namespace Drupal\Tests\bundle_class_generator\Kernel;

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Group;
use Drupal\Core\Form\FormState;
use Drupal\KernelTests\KernelTestBase;
use Drupal\bundle_class_generator\Form\BundleClassGeneratorForm;

/**
 * Tests the BundleClassGeneratorForm class.
 *
 * @group bundle_class_generator
 */
#[Group('bundle_class_generator')]
#[RunTestsInSeparateProcesses]
class BundleClassGeneratorFormKernelTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['bundle_class_generator'];

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->config('bundle_class_generator.settings')
      ->set('text', 'Saved text.')
      ->save();
  }

  /**
   * Tests that the form shows the saved text.
   */
  public function testBuildForm(): void {
    $form = $this->container->get('form_builder')->getForm(BundleClassGeneratorForm::class);

    $this->assertEquals('bundle_class_generator_settings_form', $form['#form_id']);
    $this->assertEquals('textarea', $form['text']['#type']);
    $this->assertEquals('Saved text.', $form['text']['#default_value']);
  }

  /**
   * Tests that submitting the form saves the text.
   */
  public function testSubmitForm(): void {
    $form_state = (new FormState())->setValues(['text' => 'Submitted text.']);

    $this->container->get('form_builder')->submitForm(BundleClassGeneratorForm::class, $form_state);

    $this->assertEquals([], $form_state->getErrors());
    $this->assertEquals('Submitted text.', $this->config('bundle_class_generator.settings')->get('text'));
  }

}
