<?php

declare(strict_types=1);

namespace Drupal\bundle_class_generator\Registry;

/**
 * Reads bundles and fields into a registry.
 */
interface FieldSourceInterface {

  /**
   * Reads the bundles and fields of some entity types.
   *
   * @param list<string> $entity_type_ids
   *   The entity type IDs.
   *
   * @throws \Drupal\bundle_class_generator\Registry\FieldSourceException
   *   When the source cannot be read.
   * @throws \Drupal\bundle_class_generator\Registry\EntityTypeException
   *   When an entity type does not exist, or the source rejects it because it
   *   cannot hold fields.
   */
  public function read(array $entity_type_ids): FieldRegistry;

}
