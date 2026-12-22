<?php

declare(strict_types=1);

namespace Drupal\Tests\bundle_class_generator\Unit\Traits;

use Drupal\Tests\bundle_class_generator\Traits\LinterTrait;
use Drupal\Tests\UnitTestCase;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\ExpectationFailedException;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Tests the linter helper against code that passes and code that fails.
 */
#[CoversNothing]
#[Group('bundle_class_generator')]
class LinterTraitTest extends UnitTestCase {

  use LinterTrait;

  /**
   * The directory holding the code to lint.
   */
  protected const string FIXTURE_DIRECTORY = __DIR__ . '/../../../fixtures/linter';

  /**
   * The absolute path of the linted directory.
   */
  protected string $directory;

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    // Functional tests generate modules under the same parent directory, so a
    // configured exclusion of it fails these tests too.
    $this->directory = $this->root . '/sites/simpletest/' . uniqid('bcg_linter_') . '/modules';
    (new Filesystem())->mkdir($this->directory . '/bcg_linter/src');
  }

  /**
   * {@inheritdoc}
   */
  protected function tearDown(): void {
    (new Filesystem())->remove(dirname($this->directory));

    parent::tearDown();
  }

  /**
   * Tests that each linter reports its own violations and no others.
   *
   * @param string $fixture
   *   The fixture file name, without the '.php.txt' suffix.
   * @param array<string, string> $expected
   *   A part of the output of each linter that fails, keyed by its name.
   */
  #[DataProvider('dataProviderLint')]
  public function testLint(string $fixture, array $expected): void {
    // Prepare.
    $this->copyFixture($fixture);

    // Act.
    $actual = $this->lint($this->directory);

    // Assert.
    $this->assertSame(array_keys($expected), array_keys($actual), implode("\n", $actual));

    foreach ($expected as $linter => $message) {
      $this->assertStringContainsString($message, $actual[$linter]);
      $this->assertStringContainsString('Counter.php', $actual[$linter]);
    }
  }

  /**
   * Data provider for testLint.
   */
  public static function dataProviderLint(): \Iterator {
    $phpcs = 'Drupal.Commenting.FunctionComment.Missing';
    $phpstan = 'return.type';

    yield 'passing code' => ['passing', []];
    yield 'PHPCS error' => ['phpcs-error', ['phpcs' => $phpcs]];
    yield 'PHPCS warning' => ['phpcs-warning', ['phpcs' => 'VariableAnalysis.CodeAnalysis.VariableAnalysis.UnusedVariable']];
    yield 'PHPStan error' => ['phpstan-error', ['phpstan' => $phpstan]];
    yield 'PHPCS and PHPStan errors' => ['phpcs-phpstan-error', ['phpcs' => $phpcs, 'phpstan' => $phpstan]];
  }

  /**
   * Tests that a directory without PHP files fails both linters.
   */
  public function testLintWithoutFiles(): void {
    $this->assertSame(['phpcs', 'phpstan'], array_keys($this->lint($this->directory)));
  }

  /**
   * Tests that the assertion accepts passing code.
   */
  public function testAssertionPasses(): void {
    $this->copyFixture('passing');

    $this->assertPassesLinters($this->directory);
  }

  /**
   * Tests that the assertion fails with the output of both linters.
   */
  public function testAssertionFails(): void {
    // Prepare.
    $this->copyFixture('phpcs-phpstan-error');
    $message = '';

    // Act.
    try {
      $this->assertPassesLinters($this->directory);
    }
    catch (ExpectationFailedException $exception) {
      $message = $exception->getMessage();
    }

    // Assert.
    $this->assertStringContainsString('Drupal.Commenting.FunctionComment.Missing', $message);
    $this->assertStringContainsString('return.type', $message);
  }

  /**
   * Copies a fixture into the linted directory as a PHP file.
   */
  protected function copyFixture(string $fixture): void {
    (new Filesystem())->copy(self::FIXTURE_DIRECTORY . '/' . $fixture . '.php.txt', $this->directory . '/bcg_linter/src/Counter.php');
  }

}
