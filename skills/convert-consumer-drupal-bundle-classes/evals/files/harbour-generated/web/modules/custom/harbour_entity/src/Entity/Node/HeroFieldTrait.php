<?php

declare(strict_types=1);

namespace Drupal\harbour_entity\Entity\Node;

use Drupal\file\FileInterface;
use Drupal\image\Plugin\Field\FieldType\ImageItem;

/**
 * Provides the hero fields of content items.
 *
 * Implements HeroFieldInterface by reading 'field_hero_image' and
 * 'field_hero_caption'.
 */
trait HeroFieldTrait {

  /**
   * {@inheritdoc}
   */
  public function getHeroImage(): ?ImageItem {
    $item = $this->getFieldItems('field_hero_image')?->first();

    return $item instanceof ImageItem && !$item->isEmpty() ? $item : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function setHeroImage(?FileInterface $file, string $alt = ''): static {
    $this->set('field_hero_image', $file instanceof FileInterface ? ['entity' => $file, 'alt' => $alt] : NULL);

    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getHeroCaption(): ?string {
    return $this->getFieldString('field_hero_caption');
  }

  /**
   * {@inheritdoc}
   */
  public function setHeroCaption(?string $value): static {
    $this->set('field_hero_caption', $value);

    return $this;
  }

}
