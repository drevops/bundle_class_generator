<?php

declare(strict_types=1);

namespace Drupal\harbour_entity\Entity\Node;

/**
 * Defines the featured fields of content items.
 */
interface FeaturedFieldInterface {

  /**
   * Checks the 'Featured' setting.
   *
   * @return bool
   *   TRUE when the setting is on, FALSE when it is off or empty.
   */
  public function getFeatured(): bool;

  /**
   * Sets the 'Featured' setting.
   *
   * @param bool $value
   *   TRUE to turn the setting on.
   */
  public function setFeatured(bool $value): static;

}
