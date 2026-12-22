<?php

declare(strict_types=1);

namespace Drupal\bundle_class_generator\Registry;

/**
 * Describes a configurable field and the bundles that carry it.
 */
final readonly class Field {

  /**
   * The label of the field on the first bundle carrying it, cleaned.
   */
  public string $label;

  /**
   * The field storage type, cleaned.
   */
  public string $type;

  /**
   * The entity type a reference field points at, cleaned, or NULL.
   */
  public ?string $targetType;

  /**
   * Constructs the description.
   *
   * @param string $entityType
   *   The entity type ID.
   * @param string $name
   *   The field name.
   * @param string $label
   *   The label of the field on the first bundle carrying it.
   * @param string $type
   *   The field storage type, such as 'string' or 'entity_reference'.
   * @param int $cardinality
   *   The storage cardinality, -1 for unlimited.
   * @param string|null $target_type
   *   The entity type a reference field points at, or NULL.
   * @param class-string|null $targetInterface
   *   The interface of the target entity type, or NULL when unknown.
   * @param list<string> $bundles
   *   The bundles carrying the field, sorted.
   */
  public function __construct(
    public string $entityType,
    public string $name,
    string $label,
    string $type,
    public int $cardinality,
    ?string $target_type,
    public ?string $targetInterface,
    public array $bundles,
  ) {
    $this->label = Label::clean($label);
    $this->type = Label::clean($type);
    $this->targetType = $target_type === NULL ? NULL : Label::clean($target_type);
  }

  /**
   * Gets the key identifying the field across entity types.
   */
  public function key(): string {
    return $this->entityType . '.' . $this->name;
  }

}
