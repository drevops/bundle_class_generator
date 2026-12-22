<?php

declare(strict_types=1);

namespace Drupal\harbour_entity\Entity\BlockContent;

/**
 * Provides the location label fields of content blocks.
 *
 * Implements LocationLabelFieldInterface by reading 'field_location'.
 */
trait LocationLabelFieldTrait {

  /**
   * {@inheritdoc}
   */
  public function getLocation(): ?string {
    return $this->getFieldString('field_location');
  }

  /**
   * {@inheritdoc}
   */
  public function setLocation(?string $value): static {
    $this->set('field_location', $value);

    return $this;
  }

}
