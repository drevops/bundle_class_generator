<?php

declare(strict_types=1);

namespace Drupal\bundle_class_generator\Registry;

use Drupal\bundle_class_generator\Plan\Layer;
use Drupal\bundle_class_generator\Plan\Plan;
use Symfony\Component\Filesystem\Path;

/**
 * Builds the field registry each layer of a plan reads from.
 */
final readonly class RegistryFactory {

  public function __construct(
    protected EntityTypeResolverInterface $entityTypeResolver,
    protected FieldSourceInterface $fieldSource,
    protected string $root,
  ) {}

  /**
   * Creates the source of a config directory.
   *
   * @param string $directory
   *   The directory, absolute or relative to the Drupal root.
   */
  public function directorySource(string $directory): FieldSourceInterface {
    return new ConfigDirectoryFieldSource(Path::isAbsolute($directory) ? $directory : $this->root . '/' . $directory, $this->entityTypeResolver);
  }

  /**
   * Creates the source of the active site.
   */
  public function siteSource(): FieldSourceInterface {
    return $this->fieldSource;
  }

  /**
   * Reads the registry of every layer of a plan.
   *
   * @return array<string, \Drupal\bundle_class_generator\Registry\FieldRegistry>
   *   The registries, keyed by module.
   *
   * @throws \Drupal\bundle_class_generator\Registry\FieldSourceException
   *   When a source cannot be read.
   * @throws \Drupal\bundle_class_generator\Registry\EntityTypeException
   *   When a layer names an entity type whose fields cannot be read.
   */
  public function forPlan(Plan $plan): array {
    $registries = [];

    foreach ($plan->layers as $layer) {
      // Windows reads a path that starts with 2 slashes as a remote host.
      $directory = (string) preg_replace('#^/{2,}#', '/', (string) $layer->sourceDir);
      $source = $layer->source === Layer::SOURCE_DIR ? $this->directorySource($directory) : $this->siteSource();
      $registries[$layer->module] = $source->read(array_keys($layer->entityTypes));
    }

    return $registries;
  }

}
