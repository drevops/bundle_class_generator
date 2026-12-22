<?php

declare(strict_types=1);

namespace Drupal\Tests\bundle_class_generator\Traits;

use Symfony\Component\Process\Process;

/**
 * Runs PHPCS and PHPStan on a directory with the configuration of the build.
 */
trait LinterTrait {

  /**
   * Asserts that the code in a directory passes PHPCS and PHPStan.
   *
   * @param string $directory
   *   The absolute path of the directory.
   */
  protected function assertPassesLinters(string $directory): void {
    $reports = $this->lint($directory);

    $this->assertEmpty($reports, "The code fails a linter:\n" . implode("\n", $reports));
  }

  /**
   * Runs PHPCS and PHPStan on a directory.
   *
   * @param string $directory
   *   The absolute path of the directory.
   *
   * @return array<string, string>
   *   The output of each linter that fails, keyed by its name.
   */
  protected function lint(string $directory): array {
    $commands = [
      'phpcs' => ['vendor/bin/phpcs', '--standard=phpcs.xml', '--no-colors', $directory],
      'phpstan' => ['vendor/bin/phpstan', 'analyze', '--configuration=phpstan.neon', '--no-progress', '--no-ansi', $directory],
    ];
    $processes = [];

    foreach ($commands as $linter => $command) {
      $processes[$linter] = new Process($command, dirname($this->root), NULL, NULL, 300);
      $processes[$linter]->start();
    }

    $reports = [];

    foreach ($processes as $linter => $process) {
      if ($process->wait() !== 0) {
        $reports[$linter] = sprintf("%s exits with code %d:\n%s\n%s", $linter, $process->getExitCode(), $process->getOutput(), $process->getErrorOutput());
      }
    }

    return $reports;
  }

}
