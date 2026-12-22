<?php

declare(strict_types=1);

namespace Drupal\harbour_entity\Entity\Node;

/**
 * Provides the subtitle fields of content items.
 *
 * Implements SubtitleFieldInterface by reading 'field_subtitle'.
 */
trait SubtitleFieldTrait {

  /**
   * {@inheritdoc}
   */
  public function getSubtitle(): ?string {
    return $this->getFieldString('field_subtitle');
  }

  /**
   * {@inheritdoc}
   */
  public function setSubtitle(?string $value): static {
    $this->set('field_subtitle', $value);

    return $this;
  }

}
