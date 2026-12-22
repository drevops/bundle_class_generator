<?php

declare(strict_types=1);

namespace Drupal\harbour_entity\Entity\Node;

use Drupal\node\NodeInterface as UpstreamNodeInterface;

/**
 * Provides the location fields of content items.
 *
 * Implements LocationFieldInterface by reading 'field_location'.
 */
trait LocationFieldTrait {

  /**
   * {@inheritdoc}
   */
  public function getLocation(): ?UpstreamNodeInterface {
    $entity = $this->getFieldReferencedEntity('field_location');

    return $entity instanceof UpstreamNodeInterface ? $entity : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function setLocation(?UpstreamNodeInterface $value): static {
    $this->set('field_location', $value);

    return $this;
  }

}
