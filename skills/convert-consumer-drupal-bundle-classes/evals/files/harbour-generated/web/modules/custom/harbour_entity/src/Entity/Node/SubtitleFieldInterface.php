<?php

declare(strict_types=1);

namespace Drupal\harbour_entity\Entity\Node;

/**
 * Defines the subtitle fields of content items.
 */
interface SubtitleFieldInterface {

  /**
   * Gets the 'Subtitle' value.
   *
   * @return string|null
   *   The value, or NULL when the field is empty.
   */
  public function getSubtitle(): ?string;

  /**
   * Sets the 'Subtitle' value.
   *
   * @param string|null $value
   *   The value, or NULL to empty the field.
   */
  public function setSubtitle(?string $value): static;

}
