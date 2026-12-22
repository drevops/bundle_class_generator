<?php

declare(strict_types=1);

namespace Drupal\harbour_entity\Entity\BlockContent;

/**
 * Defines the location label fields of content blocks.
 */
interface LocationLabelFieldInterface {

  /**
   * Gets the 'Location' value.
   *
   * @return string|null
   *   The value, or NULL when the field is empty.
   */
  public function getLocation(): ?string;

  /**
   * Sets the 'Location' value.
   *
   * @param string|null $value
   *   The value, or NULL to empty the field.
   */
  public function setLocation(?string $value): static;

}
