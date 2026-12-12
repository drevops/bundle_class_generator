<?php

declare(strict_types=1);

namespace Drupal\bundle_class_generator\Registry;

/**
 * Describes an entity type the way generated code refers to it.
 */
final readonly class EntityTypeInfo {

  /**
   * The lowercase singular label, cleaned.
   */
  public string $label;

  /**
   * The lowercase label of its bundles, cleaned.
   */
  public string $bundleLabel;

  /**
   * Constructs the description.
   *
   * @param string $id
   *   The entity type ID, such as 'node'.
   * @param string $namespace
   *   The sub-namespace of its classes, such as 'Node'.
   * @param class-string $coreClass
   *   The class core loads when no bundle class applies.
   * @param string $label
   *   The lowercase singular label, such as 'content item'.
   * @param string $bundle_label
   *   The lowercase label of its bundles, such as 'content type'.
   * @param string $bundleConfigPrefix
   *   The config prefix of its bundle definitions, such as 'node.type'.
   * @param class-string $coreInterface
   *   The interface of the core class, such as \Drupal\node\NodeInterface.
   */
  public function __construct(
    public string $id,
    public string $namespace,
    public string $coreClass,
    string $label,
    string $bundle_label,
    public string $bundleConfigPrefix,
    public string $coreInterface,
  ) {
    $this->label = Label::clean($label);
    $this->bundleLabel = Label::clean($bundle_label);
  }

}
