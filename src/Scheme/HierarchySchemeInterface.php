<?php

declare(strict_types=1);

namespace Drupal\bundle_class_generator\Scheme;

/**
 * Decides where generated code goes and what each file contains.
 *
 * The generator depends only on this interface, so a different class
 * structure needs a new scheme and no change to the generator.
 */
interface HierarchySchemeInterface {

  /**
   * Gets the ID plans use to name the scheme.
   */
  public function id(): string;

  /**
   * Gets a 1-sentence description of the structure the scheme produces.
   */
  public function description(): string;

  /**
   * Gets the directory under templates/ that holds the scheme's templates.
   */
  public function templateDirectory(): string;

  /**
   * Lists the files to render for resolved layers.
   *
   * @param list<\Drupal\bundle_class_generator\Plan\ResolvedLayer> $layers
   *   The resolved layers, from upstream to site.
   *
   * @return list<\Drupal\bundle_class_generator\Scheme\GeneratedFile>
   *   The files, in a stable order.
   */
  public function files(array $layers): array;

}
