<?php

declare(strict_types=1);

namespace Drupal\harbour_entity\Entity\Node;

use Drupal\node\NodeInterface as UpstreamNodeInterface;

/**
 * Defines the location fields of content items.
 */
interface LocationFieldInterface {

  /**
   * Gets the entity 'Location' references.
   *
   * @return \Drupal\node\NodeInterface|null
   *   The entity, or NULL when the field is empty or the entity is gone.
   */
  public function getLocation(): ?UpstreamNodeInterface;

  /**
   * Sets the entity 'Location' references.
   *
   * @param \Drupal\node\NodeInterface|null $value
   *   The entity, or NULL to empty the field.
   */
  public function setLocation(?UpstreamNodeInterface $value): static;

}
