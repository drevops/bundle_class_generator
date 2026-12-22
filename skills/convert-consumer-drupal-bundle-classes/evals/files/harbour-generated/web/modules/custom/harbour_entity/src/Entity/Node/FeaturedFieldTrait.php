<?php

declare(strict_types=1);

namespace Drupal\harbour_entity\Entity\Node;

/**
 * Provides the featured fields of content items.
 *
 * Implements FeaturedFieldInterface by reading 'field_featured'.
 */
trait FeaturedFieldTrait {

  /**
   * {@inheritdoc}
   */
  public function getFeatured(): bool {
    return $this->getFieldBoolean('field_featured');
  }

  /**
   * {@inheritdoc}
   */
  public function setFeatured(bool $value): static {
    $this->set('field_featured', $value);

    return $this;
  }

}
